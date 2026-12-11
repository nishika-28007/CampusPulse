<?php
$pageTitle = "Activity Details";
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/progression_helper.php';

$eventId = (int)($_GET['id'] ?? 0);
if (!$eventId) {
    redirect(BASE_URL . '/student/events.php');
}

// 1. Fetch Event with Venue & Club details
$stmt = $pdo->prepare("
    SELECT e.*, v.venue_name, v.building_block, v.floor_level, v.landmark, v.facilities, v.seating_capacity,
           c.club_name, c.faculty_advisor, c.contact_email, c.category AS club_category
    FROM events e
    JOIN venues v ON e.venue_id = v.id
    JOIN clubs c ON e.club_id = c.id
    WHERE e.id = ?
");
$stmt->execute([$eventId]);
$event = $stmt->fetch();

if (!$event) {
    echo "<div class='glass-card p-8 text-center'><h2 class='text-lg font-bold text-white'>Event Not Found</h2></div>";
    require_once __DIR__ . '/../includes/footer.php';
    exit();
}

// 2. Fetch Active User Registration Status & Pass PIN
$regStmt = $pdo->prepare("SELECT * FROM event_registrations WHERE event_id = ? AND user_id = ? AND is_deleted = 0 AND status NOT IN ('cancelled', 'expired')");
$regStmt->execute([$eventId, $currentUser['id']]);
$userRegistration = $regStmt->fetch();

// 2b. Progression & Image Data Helpers
$eventBannerUrl = getStudentEventImageUrl($event);
$compProgression = ($event['event_type'] === 'competition' && $userRegistration) 
    ? getStudentCompetitionProgression($pdo, $eventId, (int)$userRegistration['id']) 
    : null;

// 2c. Lifecycle Status & Certificate Resolution
$lifecycle = getStudentEventLifecycleStatus($event, $userRegistration, $compProgression);

$hasAttended = ($userRegistration && ($userRegistration['status'] ?? '') === 'checked_in');
$isEventCompleteForStudent = ($hasAttended && $lifecycle['is_ended'] && $lifecycle['status_key'] !== 'result_awaited');

$certStmt = $pdo->prepare("
    SELECT * 
    FROM certificates 
    WHERE event_id = ? AND user_id = ? AND is_revoked = 0 
    ORDER BY (certificate_type = 'winner') DESC, (certificate_type = 'runner_up') DESC, id DESC 
    LIMIT 1
");
$certStmt->execute([$eventId, $currentUser['id']]);
$userCertificate = $certStmt->fetch();

$isCertAvailable = false;
$certNotAvailableYet = false;

if ($hasAttended && $lifecycle['is_ended']) {
    if ($lifecycle['status_key'] !== 'result_awaited' && $userCertificate && empty($userCertificate['is_revoked'])) {
        $isCertAvailable = true;
    } elseif ($lifecycle['status_key'] !== 'result_awaited' && (!empty($event['certificates_released']) || !empty($userRegistration['certificate_issued']))) {
        $isCertAvailable = true;
        if (!$userCertificate) {
            $userCertificate = [
                'certificate_code' => 'CERT-' . date('Y', strtotime($event['event_date'])) . '-' . str_pad($userRegistration['id'], 5, '0', STR_PAD_LEFT),
                'certificate_type' => ($lifecycle['status_key'] === 'winner') ? 'winner' : (($lifecycle['status_key'] === 'runner_up') ? 'runner_up' : 'participation'),
                'title' => ($lifecycle['status_key'] === 'winner') ? 'Certificate of Achievement — 1st Place Winner' : (($lifecycle['status_key'] === 'runner_up') ? 'Certificate of Achievement — 2nd Place Runner-Up' : 'Certificate of Participation'),
                'achievement_desc' => 'Verified attendance and successful participation in campus event session.',
                'recipient_name' => $currentUser['full_name'],
                'issue_date' => $event['event_date'],
            ];
        }
    } else {
        $certNotAvailableYet = true;
    }
} else {
    $userCertificate = null;
}

$canShowFeedback = (
    $userRegistration &&
    ($userRegistration['status'] ?? '') === 'checked_in' &&
    $lifecycle['is_ended'] &&
    !$lifecycle['is_upcoming'] &&
    !$lifecycle['is_live'] &&
    $lifecycle['status_key'] !== 'result_awaited'
);

// 3. Fetch Existing Feedback
$fbStmt = $pdo->prepare("SELECT * FROM event_feedback WHERE event_id = ? AND user_id = ?");
$fbStmt->execute([$eventId, $currentUser['id']]);
$userFeedback = $fbStmt->fetch();

$decodedFeedback = null;
if ($userFeedback && !empty($userFeedback['comments'])) {
    $decodedFeedback = json_decode($userFeedback['comments'], true);
}

// 4. Fetch Total Active Confirmed Seats Count (Waitlist excluded)
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM event_registrations WHERE event_id = ? AND is_deleted = 0 AND is_waitlist = 0 AND status IN ('registered', 'approved', 'checked_in')");
$countStmt->execute([$eventId]);
$totalBookedSeats = (int)$countStmt->fetchColumn();

$wlCountStmt = $pdo->prepare("SELECT COUNT(*) FROM event_registrations WHERE event_id = ? AND is_deleted = 0 AND (status = 'waitlisted' OR is_waitlist = 1) AND status NOT IN ('cancelled', 'expired', 'registered', 'approved', 'checked_in')");
$wlCountStmt->execute([$eventId]);
$totalWaitlistedSeats = (int)$wlCountStmt->fetchColumn();

$regError = '';
$regErrorType = 'error';
$regEligibilityError = null;
$eventEligibility = checkStudentEventEligibility($pdo, (int)$currentUser['id'], $event);

// 5. Handle Action: Register or Join Waitlist (Transactional Capacity Enforcement)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_register'])) {
    $regValidation = validateStudentEventRegistration($pdo, (int)$currentUser['id'], $event);
    if (!$regValidation['allowed']) {
        $regError = $regValidation['error'];
        $regErrorType = $regValidation['flash_type'] ?? 'error';
        $regEligibilityError = $regValidation['eligibility_error'] ?? null;
    } else {
        $pdo->beginTransaction();
        try {
            $lockStmt = $pdo->prepare("SELECT max_seats FROM events WHERE id = ? FOR UPDATE");
            $lockStmt->execute([$eventId]);
            $lockedMaxSeats = (int)$lockStmt->fetchColumn();

            $occStmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM event_registrations
                WHERE event_id = ? AND is_deleted = 0 AND is_waitlist = 0 AND status IN ('registered', 'approved', 'checked_in')
            ");
            $occStmt->execute([$eventId]);
            $occupiedNow = (int)$occStmt->fetchColumn();

            $oldRegStmt = $pdo->prepare("SELECT id, status, is_deleted FROM event_registrations WHERE event_id = ? AND user_id = ? LIMIT 1 FOR UPDATE");
            $oldRegStmt->execute([$eventId, $currentUser['id']]);
            $existingReg = $oldRegStmt->fetch(PDO::FETCH_ASSOC);

            if ($existingReg && (int)$existingReg['is_deleted'] === 0 && !in_array($existingReg['status'], ['cancelled', 'expired'], true)) {
                $pdo->rollBack();
                setFlash('info', $existingReg['status'] === 'waitlisted'
                    ? 'You are already on the Waitlist for this event.'
                    : 'You are already registered for this activity.');
                redirect(BASE_URL . '/student/event_detail.php?id=' . $eventId);
            }

            $passPin = generatePassPin();
            if ($occupiedNow >= $lockedMaxSeats) {
                $posStmt = $pdo->prepare("
                    SELECT COALESCE(MAX(waitlist_position), 0) + 1
                    FROM event_registrations
                    WHERE event_id = ? AND is_deleted = 0 AND (status = 'waitlisted' OR is_waitlist = 1)
                ");
                $posStmt->execute([$eventId]);
                $nextPos = (int)$posStmt->fetchColumn();

                if ($existingReg) {
                    $updReg = $pdo->prepare("
                        UPDATE event_registrations
                        SET pass_pin = ?, status = 'waitlisted', competition_round = 'registered',
                            is_deleted = 0, deleted_at = NULL, is_waitlist = 1, waitlist_position = ?,
                            confirmation_status = 'none', confirmation_deadline = NULL, registered_at = NOW()
                        WHERE id = ?
                    ");
                    $updReg->execute([$passPin, $nextPos, (int)$existingReg['id']]);
                } else {
                    $insStmt = $pdo->prepare("
                        INSERT INTO event_registrations (event_id, user_id, pass_pin, status, competition_round, is_waitlist, waitlist_position, confirmation_status, is_deleted)
                        VALUES (?, ?, ?, 'waitlisted', 'registered', 1, ?, 'none', 0)
                    ");
                    $insStmt->execute([$eventId, $currentUser['id'], $passPin, $nextPos]);
                }
                $pdo->commit();
                setFlash('info', 'Event is full. You have been added to the Waitlist.');
            } else {
                if ($existingReg) {
                    $updReg = $pdo->prepare("
                        UPDATE event_registrations
                        SET pass_pin = ?, status = 'registered', competition_round = 'registered',
                            is_deleted = 0, deleted_at = NULL, is_waitlist = 0, waitlist_position = 0,
                            confirmation_status = 'confirmed', confirmation_deadline = NULL, registered_at = NOW()
                        WHERE id = ?
                    ");
                    $updReg->execute([$passPin, (int)$existingReg['id']]);
                } else {
                    $insStmt = $pdo->prepare("
                        INSERT INTO event_registrations (event_id, user_id, pass_pin, status, competition_round, is_waitlist, waitlist_position, confirmation_status, is_deleted)
                        VALUES (?, ?, ?, 'registered', 'registered', 0, 0, 'confirmed', 0)
                    ");
                    $insStmt->execute([$eventId, $currentUser['id'], $passPin]);
                }
                $pdo->commit();
                setFlash('success', 'Registration Confirmed! Your Digital Event Pass with 4-Digit PIN is ready below.');
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Waitlist/Registration error: ' . $e->getMessage());
            setFlash('error', 'Unable to process registration right now. Please try again.');
        }
        redirect(BASE_URL . '/student/event_detail.php?id=' . $eventId);
    }
}

// 5b. Handle Action: Cancel Confirmed Registration or Leave Waitlist
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_cancel_registration'])) {
    if ($userRegistration && ($userRegistration['status'] ?? '') !== 'checked_in') {
        $wasWaitlist = (($userRegistration['status'] ?? '') === 'waitlisted' || !empty($userRegistration['is_waitlist']));
        $cancStmt = $pdo->prepare("
            UPDATE event_registrations
            SET status = 'cancelled', is_waitlist = 0, confirmation_status = 'none'
            WHERE id = ? AND user_id = ?
        ");
        $cancStmt->execute([(int)$userRegistration['id'], (int)$currentUser['id']]);
        setFlash('info', $wasWaitlist
            ? 'You have left the waitlist for this event.'
            : 'Your registration has been cancelled and your seat is now released.');
    }
    redirect(BASE_URL . '/student/event_detail.php?id=' . $eventId);
}

// 6. Handle Action: Simulate Gate Check-in (Instant Verification for Testing/Demo)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_simulate_checkin'])) {
    if ($userRegistration) {
        $upd = $pdo->prepare("UPDATE event_registrations SET status = 'checked_in' WHERE event_id = ? AND user_id = ?");
        $upd->execute([$eventId, $currentUser['id']]);
        setFlash('success', 'Gate Check-in Verified! Your attendance is recorded and post-event actions are unlocked.');
        redirect(BASE_URL . '/student/event_detail.php?id=' . $eventId);
    }
}

// 7. Handle Action: Submit Event Feedback
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_feedback'])) {
    if (!$userRegistration || ($userRegistration['status'] ?? '') !== 'checked_in') {
        setFlash('error', 'Feedback is only open to students who attended the event.');
        redirect(BASE_URL . '/student/event_detail.php?id=' . $eventId);
    }

    if (!$canShowFeedback) {
        setFlash('error', 'Feedback can only be submitted after event completion and official result publishing.');
        redirect(BASE_URL . '/student/event_detail.php?id=' . $eventId);
    }

    $ratingOverall = max(1, min(5, (int)($_POST['rating_overall'] ?? $_POST['rating'] ?? 5)));
    $ratingOrg     = max(1, min(5, (int)($_POST['rating_org'] ?? 5)));
    $ratingContent = max(1, min(5, (int)($_POST['rating_content'] ?? 5)));
    $ratingVenue   = max(1, min(5, (int)($_POST['rating_venue'] ?? 5)));
    $userRemarks   = trim(sanitize($_POST['comments'] ?? ''));

    $feedbackData = [
        'overall'      => $ratingOverall,
        'organization' => $ratingOrg,
        'content'      => $ratingContent,
        'venue'        => $ratingVenue,
        'remarks'      => $userRemarks,
        'submitted_at' => date('Y-m-d H:i:s')
    ];
    $encodedComments = json_encode($feedbackData, JSON_UNESCAPED_UNICODE);

    $fbIns = $pdo->prepare("INSERT INTO event_feedback (event_id, user_id, rating, comments) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE rating = ?, comments = ?");
    $fbIns->execute([$eventId, $currentUser['id'], $ratingOverall, $encodedComments, $ratingOverall, $encodedComments]);

    setFlash('success', 'Thank you for your feedback! Your evaluation has been submitted.');
    redirect(BASE_URL . '/student/event_detail.php?id=' . $eventId);
}

// Parse facilities array
$facilityList = array_filter(array_map('trim', explode(',', $event['facilities'] ?? '')));

// Fetch unread schedule update notification for this event & student
$schedNotifStmt = $pdo->prepare("
    SELECT id, title, message, created_at
    FROM user_notifications
    WHERE user_id = ? AND type = 'event_schedule_update' AND reference_id = ? AND is_read = 0
    ORDER BY id DESC
    LIMIT 1
");
$schedNotifStmt->execute([$currentUser['id'], $eventId]);
$eventScheduleAlert = $schedNotifStmt->fetch(PDO::FETCH_ASSOC);
?>

<!-- Back Link -->
<div class="mb-4">
    <a href="<?= BASE_URL ?>/student/events.php" class="inline-flex items-center gap-2 text-xs font-bold text-slate-400 hover:text-cyan-400 transition-colors">
        <i class="fa-solid fa-arrow-left"></i> Back to Activities Explorer
    </a>
</div>

<?php if (!empty($regError)): ?>
    <div id="registration-error-banner" class="mb-6 p-4 rounded-2xl text-xs font-bold flex items-center gap-3 border shadow-lg <?= $regErrorType === 'info' ? 'bg-cyan-950/90 text-cyan-200 border-cyan-500/40' : 'bg-rose-950/90 text-rose-200 border-rose-500/40' ?>">
        <i class="fa-solid <?= $regErrorType === 'info' ? 'fa-circle-info text-cyan-400' : 'fa-circle-exclamation text-rose-400' ?> text-base shrink-0"></i>
        <span><?= htmlspecialchars($regError) ?></span>
    </div>
<?php endif; ?>

<?php if (!empty($eventScheduleAlert)): ?>
    <div id="event-schedule-update-banner" class="mb-6 p-4 sm:p-5 rounded-2xl bg-amber-950/60 border border-amber-400/40 shadow-lg flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-start gap-3">
            <i class="fa-solid fa-calendar-day text-amber-300 text-lg mt-0.5 shrink-0"></i>
            <div>
                <h3 class="text-xs font-black text-amber-200 uppercase tracking-wider"><?= htmlspecialchars($eventScheduleAlert['title']) ?></h3>
                <p class="text-xs text-amber-100 mt-1"><?= htmlspecialchars($eventScheduleAlert['message']) ?></p>
            </div>
        </div>
        <a href="<?= BASE_URL ?>/student/read_notif.php?id=<?= (int)$eventScheduleAlert['id'] ?>" class="px-3.5 py-2 rounded-xl bg-amber-500/20 hover:bg-amber-500/30 text-amber-200 border border-amber-400/40 text-xs font-bold shrink-0">
            Mark Read
        </a>
    </div>
<?php endif; ?>

<!-- Main Detail Card -->
<div class="glass-card p-6 sm:p-8 space-y-8">
    
    <!-- ==========================================
         SECTION 1: EVENT BANNER, INFO & VENUE
         ========================================== -->
    <div class="space-y-6">
        <!-- Event Banner Image Showcase -->
        <div class="relative w-full h-56 sm:h-72 md:h-80 rounded-2xl overflow-hidden border border-white/10 shadow-2xl bg-black/60 group">
            <img src="<?= htmlspecialchars($eventBannerUrl) ?>" 
                 alt="<?= htmlspecialchars($event['title']) ?>" 
                 class="w-full h-full object-cover group-hover:scale-[1.02] transition-transform duration-500"
                 onerror="this.onerror=null; this.src='<?= BASE_URL ?>/assets/images/events/default.svg';">
            <div class="absolute inset-0 bg-gradient-to-t from-[#070b16] via-transparent to-transparent opacity-90"></div>
            <div class="absolute top-4 left-4 flex items-center gap-2">
                <span class="px-3.5 py-1.5 rounded-xl text-xs font-black uppercase tracking-wider backdrop-blur-md shadow-lg border <?= $event['event_type'] === 'workshop' ? 'bg-amber-500/85 text-white border-amber-400/40' : ($event['event_type'] === 'competition' ? 'bg-rose-500/85 text-white border-rose-400/40' : 'bg-cyan-500/90 text-slate-950 border-cyan-400/40') ?>">
                    <?= htmlspecialchars(str_replace('_', ' ', $event['event_type'])) ?>
                </span>
                <?php if (!empty($event['banner_image'])): ?>
                    <span class="px-3 py-1 bg-black/70 backdrop-blur-md text-emerald-300 border border-emerald-400/40 rounded-xl text-xs font-bold flex items-center gap-1.5 shadow-md">
                        <i class="fa-solid fa-camera"></i>
                        <span>Official Event Photo</span>
                    </span>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Top Header Details -->
        <div class="border-b border-white/[0.08] pb-6">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
                <span class="px-3 py-1 rounded-xl text-xs font-black uppercase tracking-wider <?= $event['event_type'] === 'workshop' ? 'tag-gold text-amber-300 border border-amber-500/40' : ($event['event_type'] === 'competition' ? 'tag-rose text-rose-300 border border-rose-500/40' : 'tag-cyan text-cyan-300 border border-cyan-500/40') ?>">
                    <?= htmlspecialchars(str_replace('_', ' ', $event['event_type'])) ?>
                </span>
                <div class="flex items-center gap-2 text-xs font-bold text-slate-300 bg-white/[0.03] px-3.5 py-1.5 rounded-xl border border-white/[0.06]">
                    <i class="fa-regular fa-clock text-cyan-400"></i>
                    <span><?= date('h:i A', strtotime($event['start_time'])) ?> - <?= date('h:i A', strtotime($event['end_time'])) ?></span>
                </div>
            </div>

            <h1 class="text-2xl sm:text-3xl font-black text-white leading-tight">
                <?= htmlspecialchars($event['title']) ?>
            </h1>

            <div class="mt-4 flex flex-wrap items-center gap-4 text-xs font-medium text-slate-400">
                <span class="flex items-center gap-1.5 font-bold text-indigo-300">
                    <i class="fa-solid fa-people-roof text-indigo-400"></i>
                    <?= htmlspecialchars($event['club_name']) ?>
                </span>
                <span>&bull;</span>
                <span class="flex items-center gap-1.5 text-slate-300">
                    <i class="fa-regular fa-calendar-check text-cyan-400"></i>
                    <?= date('l, d F Y', strtotime($event['event_date'])) ?>
                </span>
                <span>&bull;</span>
                <span class="flex items-center gap-1.5 text-slate-300">
                    <i class="fa-solid fa-chair text-slate-500"></i>
                    <?= $totalBookedSeats ?> / <?= $event['max_seats'] ?> Seats Booked
                </span>
            </div>
        </div>

        <!-- Description -->
        <div>
            <h2 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-2">About This Activity</h2>
            <p class="text-slate-300 text-sm leading-relaxed whitespace-pre-line"><?= htmlspecialchars($event['description']) ?></p>
        </div>

        <!-- Dynamic Section: If WORKSHOP, show Trainer & Topics -->
        <?php if ($event['event_type'] === 'workshop' && !empty($event['trainer_name'])): ?>
            <div class="bg-amber-950/20 border border-amber-500/30 rounded-2xl p-5 space-y-3">
                <h3 class="text-xs font-black text-amber-300 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-chalkboard-user text-amber-400"></i> Workshop Trainer & Topics
                </h3>
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-amber-500/20 text-amber-300 flex items-center justify-center font-bold">
                        <i class="fa-solid fa-user-tie"></i>
                    </div>
                    <div>
                        <p class="text-sm font-bold text-white"><?= htmlspecialchars($event['trainer_name']) ?></p>
                        <p class="text-xs text-amber-400/80"><?= htmlspecialchars($event['trainer_designation'] ?? 'Expert Speaker') ?></p>
                    </div>
                </div>
                <?php if (!empty($event['workshop_topics'])): ?>
                    <div class="pt-2 text-xs text-slate-300 border-t border-amber-500/20">
                        <span class="font-bold block mb-1 text-amber-200">Topics to be Covered:</span>
                        <p class="whitespace-pre-line"><?= htmlspecialchars($event['workshop_topics']) ?></p>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Dynamic Section: If COMPETITION, show Rules & Rounds -->
        <?php if ($event['event_type'] === 'competition'): ?>
            <div class="bg-rose-950/20 border border-rose-500/30 rounded-2xl p-5 space-y-3">
                <h3 class="text-xs font-black text-rose-300 uppercase tracking-wider flex items-center gap-2">
                    <i class="fa-solid fa-trophy text-rose-400"></i> Competition Rules & Round Structure
                </h3>
                <?php if (!empty($event['competition_rules'])): ?>
                    <div class="text-xs text-slate-300">
                        <span class="font-bold block mb-1 text-rose-200">Official Rules:</span>
                        <p class="whitespace-pre-line"><?= htmlspecialchars($event['competition_rules']) ?></p>
                    </div>
                <?php endif; ?>
                <?php if (!empty($event['rounds_info'])): ?>
                    <div class="pt-2 text-xs text-slate-300 border-t border-rose-500/20">
                        <span class="font-bold block mb-1 text-rose-200">Round Progression:</span>
                        <p class="whitespace-pre-line"><?= htmlspecialchars($event['rounds_info']) ?></p>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Event Venue & Directions -->
        <div class="luxe-card p-6 border border-white/10 bg-[#090e1a] space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-3 border-b border-white/10">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-rose-500/20 text-rose-400 flex items-center justify-center text-base border border-rose-500/30">
                        <i class="fa-solid fa-map-location-dot"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-black text-white">Event Venue & Directions</h3>
                        <p class="text-xs text-slate-400"><?= htmlspecialchars($event['venue_name']) ?> &bull; <?= htmlspecialchars($event['building_block']) ?></p>
                    </div>
                </div>

                <button onclick="document.getElementById('venueFinderModal').classList.remove('hidden')" 
                        class="px-4 py-2.5 btn-cyan-gradient rounded-xl text-xs font-black uppercase tracking-wider flex items-center gap-2 shadow-md">
                    <i class="fa-solid fa-location-crosshairs"></i>
                    <span>📍 Find Event Venue</span>
                </button>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs text-slate-300">
                <div class="bg-black/40 p-3.5 rounded-xl border border-white/10">
                    <span class="text-slate-500 font-bold block mb-1">Building & Floor:</span>
                    <span class="font-bold text-white"><?= htmlspecialchars($event['building_block']) ?>, <?= htmlspecialchars($event['floor_level']) ?></span>
                </div>
                <div class="bg-black/40 p-3.5 rounded-xl border border-white/10">
                    <span class="text-slate-500 font-bold block mb-1">Landmark:</span>
                    <span class="font-bold text-slate-200"><?= htmlspecialchars($event['landmark']) ?></span>
                </div>
                <div class="bg-black/40 p-3.5 rounded-xl border border-white/10">
                    <span class="text-slate-500 font-bold block mb-1">Capacity:</span>
                    <span class="font-bold text-cyan-300 font-mono"><?= $event['seating_capacity'] ?> Seating Capacity</span>
                </div>
            </div>
        </div>
    </div>

    <!-- ==========================================
         SECTION 2: REGISTRATION STATUS / GATE PASS PIN
         ========================================== -->
    <div class="pt-4 border-t border-white/[0.08]">
        <?php if (!$userRegistration): ?>
            <?php $regUiCheck = validateStudentEventRegistration($pdo, (int)$currentUser['id'], $event); ?>
            <!-- Eligibility Summary Strip -->
            <div class="mb-4 p-4 rounded-2xl border flex flex-wrap items-center justify-between gap-3 <?= $eventEligibility['eligible'] ? 'bg-emerald-950/30 border-emerald-500/30' : 'bg-rose-950/30 border-rose-500/35' ?>">
                <div class="space-y-0.5">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider <?= $eventEligibility['eligible'] ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/35' : 'bg-rose-500/20 text-rose-300 border border-rose-500/40' ?>">
                            <i class="fa-solid <?= $eventEligibility['eligible'] ? 'fa-circle-check' : 'fa-ban' ?> mr-1"></i>
                            <?= $eventEligibility['eligible'] ? 'Eligible' : 'Not Eligible' ?>
                        </span>
                        <span class="text-xs font-bold text-white">Event Eligibility: <span class="text-cyan-300"><?= htmlspecialchars($eventEligibility['requirement_summary']) ?></span></span>
                    </div>
                    <p class="text-[11px] text-slate-300">
                        Your Profile: <strong class="text-white"><?= htmlspecialchars(trim($eventEligibility['student_course'] . ' • ' . $eventEligibility['student_semester'])) ?></strong>
                    </p>
                </div>
                <?php if (!$eventEligibility['eligible']): ?>
                    <button type="button" onclick="triggerEligibilityPopup()" class="px-3.5 py-2 rounded-xl bg-rose-500/20 hover:bg-rose-500/30 text-rose-200 border border-rose-500/40 text-xs font-bold transition-all">
                        View Eligibility Notice
                    </button>
                <?php endif; ?>
            </div>

            <!-- Not Registered yet -->
            <?php if (!$regUiCheck['allowed']): ?>
                <div class="glass-card p-6 sm:p-8 text-center border border-rose-500/30">
                    <div class="w-14 h-14 rounded-2xl bg-rose-500/15 text-rose-400 flex items-center justify-center text-2xl mx-auto mb-3 border border-rose-500/30">
                        <i class="fa-solid <?= !$eventEligibility['eligible'] ? 'fa-user-lock' : 'fa-calendar-xmark' ?>"></i>
                    </div>
                    <h3 class="text-lg font-black text-white"><?= !$eventEligibility['eligible'] ? 'Registration Not Available' : 'Registration Unavailable' ?></h3>
                    <p class="text-xs text-rose-200 mt-1.5 max-w-md mx-auto font-semibold"><?= htmlspecialchars($regUiCheck['error']) ?></p>
                    <?php if (!$eventEligibility['eligible']): ?>
                        <div class="mt-4">
                            <button type="button" disabled class="px-7 py-3 rounded-2xl bg-slate-800/80 text-slate-400 border border-white/10 text-xs font-black uppercase tracking-wider cursor-not-allowed">
                                <i class="fa-solid fa-ban mr-1.5"></i> Registration Disabled (Not Eligible)
                            </button>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($regUiCheck['conflict_event'])): ?>
                        <p class="text-[11px] text-slate-400 mt-2">
                            Conflicting event: <strong class="text-slate-200"><?= htmlspecialchars($regUiCheck['conflict_event']['title']) ?></strong>
                            (<?= date('d M Y', strtotime($regUiCheck['conflict_event']['event_date'])) ?>, <?= date('h:i A', strtotime($regUiCheck['conflict_event']['start_time'])) ?> - <?= date('h:i A', strtotime($regUiCheck['conflict_event']['end_time'])) ?>)
                        </p>
                    <?php endif; ?>
                </div>
            <?php elseif (!empty($regUiCheck['is_waitlist'])): ?>
                <div class="glass-card p-6 sm:p-8 text-center border border-amber-500/40 bg-amber-950/15">
                    <div class="w-14 h-14 rounded-2xl bg-amber-500/15 text-amber-300 flex items-center justify-center text-2xl mx-auto mb-3 border border-amber-500/35 shadow-[0_0_20px_rgba(245,158,11,0.2)]">
                        <i class="fa-solid fa-clock"></i>
                    </div>
                    <h3 class="text-lg font-black text-white">Event Capacity Full — Join the Waitlist</h3>
                    <p class="text-xs text-slate-300 mt-1 max-w-md mx-auto">
                        All <?= (int)$event['max_seats'] ?> confirmed seats are currently booked<?php if ($totalWaitlistedSeats > 0): ?> (<?= $totalWaitlistedSeats ?> student(s) waiting)<?php endif; ?>. Click below to join the Waitlist. You will receive your Digital Pass &amp; Gate PIN if an admin accepts your request when a seat opens.
                    </p>
                    <form method="POST" action="" class="mt-5">
                        <button type="submit" name="action_register" class="px-8 py-3.5 bg-gradient-to-r from-amber-400 to-orange-500 hover:from-amber-300 hover:to-orange-400 text-slate-950 rounded-2xl text-xs font-black uppercase tracking-wider shadow-xl shadow-amber-500/25 hover:-translate-y-0.5 transition-all">
                            <i class="fa-solid fa-user-clock mr-1.5"></i> Join Waitlist
                        </button>
                    </form>
                </div>
            <?php else: ?>
                <div class="glass-card p-6 sm:p-8 text-center border border-cyan-500/30">
                    <div class="w-14 h-14 rounded-2xl bg-cyan-500/15 text-cyan-400 flex items-center justify-center text-2xl mx-auto mb-3 border border-cyan-500/30 shadow-[0_0_20px_rgba(0,210,255,0.2)]">
                        <i class="fa-solid fa-ticket"></i>
                    </div>
                    <h3 class="text-lg font-black text-white">Ready to participate in this activity?</h3>
                    <p class="text-xs text-slate-400 mt-1 max-w-md mx-auto">Click below to reserve your seat and instantly receive your verified 4-digit Event Entry Pass PIN.</p>
                    <form method="POST" action="" class="mt-5">
                        <button type="submit" name="action_register" class="px-8 py-3.5 btn-cyan-gradient rounded-2xl text-xs font-black uppercase tracking-wider shadow-xl shadow-cyan-500/30 hover:-translate-y-0.5 transition-all">
                            <i class="fa-solid fa-ticket mr-1.5"></i> Confirm Registration & Generate Pass
                        </button>
                    </form>
                </div>
            <?php endif; ?>
        <?php elseif (($userRegistration['status'] ?? '') === 'waitlisted' || !empty($userRegistration['is_waitlist'])): ?>
            <!-- User is on the Waitlist: Hide Gate PIN until accepted -->
            <div class="bg-gradient-to-br from-[#1b1508] via-[#121629] to-[#080d1a] text-white rounded-3xl p-6 sm:p-7 border border-amber-500/45 shadow-2xl space-y-5">
                <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 pb-5 border-b border-white/10">
                    <div>
                        <span class="text-[10px] font-black text-amber-300 uppercase tracking-widest block">Waitlist Status</span>
                        <h3 class="text-xl sm:text-2xl font-black text-white mt-0.5"><?= htmlspecialchars($event['title']) ?></h3>
                        <p class="text-xs text-slate-300 mt-1">Student: <strong class="text-white"><?= htmlspecialchars($currentUser['full_name']) ?></strong> (<?= htmlspecialchars($currentUser['roll_number']) ?>)</p>
                    </div>
                    <span class="px-3.5 py-1.5 rounded-full text-xs font-black uppercase tracking-wider bg-amber-500/20 text-amber-300 border border-amber-400/45">
                        <i class="fa-solid fa-clock mr-1"></i> Waitlisted<?php if (!empty($userRegistration['waitlist_position'])): ?> &bull; #<?= (int)$userRegistration['waitlist_position'] ?><?php endif; ?>
                    </span>
                </div>

                <div class="p-4 rounded-2xl bg-amber-950/30 border border-amber-500/30 text-sm text-amber-100 leading-relaxed">
                    <strong class="text-amber-300 block mb-1">Event is full. You have been added to the Waitlist.</strong>
                    Your Digital Pass and Gate Check-in PIN are currently inactive and will be activated automatically if an administrator accepts your request when a seat becomes available.
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                    <div class="text-xs text-slate-300">
                        <strong>Date:</strong> <?= date('d M, Y', strtotime($event['event_date'])) ?> &bull;
                        <strong>Venue:</strong> <?= htmlspecialchars($event['venue_name']) ?>
                    </div>
                    <form method="POST" action="" onsubmit="return confirm('Leave the waitlist for this event?');">
                        <button type="submit" name="action_cancel_registration" class="px-4 py-2 rounded-xl bg-rose-500/15 hover:bg-rose-500/25 text-rose-200 border border-rose-500/35 text-xs font-bold transition-all cursor-pointer">
                            <i class="fa-solid fa-xmark mr-1"></i> Leave Waitlist
                        </button>
                    </form>
                </div>
            </div>
        <?php else: ?>
            <!-- User is Registered: Display Digital Pass Card -->
            <div class="bg-gradient-to-br from-[#0a1020] via-[#0e172e] to-[#080d1a] text-white rounded-3xl p-6 sm:p-7 border border-cyan-500/40 shadow-2xl relative overflow-hidden">
                <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 pb-5 border-b border-white/10">
                    <div>
                        <span class="text-[10px] font-black text-cyan-400 uppercase tracking-widest block">Official Verified Entry Pass</span>
                        <h3 class="text-xl sm:text-2xl font-black text-white mt-0.5"><?= htmlspecialchars($event['title']) ?></h3>
                        <p class="text-xs text-slate-300 mt-1">Attendee: <strong class="text-white"><?= htmlspecialchars($currentUser['full_name']) ?></strong> (<?= htmlspecialchars($currentUser['roll_number']) ?>)</p>
                    </div>
                    <div class="text-right">
                        <span class="px-3.5 py-1.5 rounded-full text-xs font-black uppercase tracking-wider <?= $userRegistration['status'] === 'checked_in' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-400/40 shadow-[0_0_15px_rgba(16,185,129,0.2)]' : 'bg-amber-500/20 text-amber-300 border border-amber-400/40' ?>">
                            <i class="fa-solid <?= $userRegistration['status'] === 'checked_in' ? 'fa-circle-check' : 'fa-clock' ?> mr-1"></i>
                            <?= $userRegistration['status'] === 'checked_in' ? 'Checked-In & Verified' : 'Registration Active' ?>
                        </span>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-5">
                    <div class="bg-black/50 backdrop-blur-md p-4 rounded-2xl border border-white/10">
                        <span class="text-[10px] text-cyan-300 uppercase tracking-wider block font-black">Gate Check-in PIN</span>
                        <span class="text-4xl font-black font-mono tracking-widest text-amber-400 block mt-1 drop-shadow-[0_0_15px_rgba(251,191,36,0.6)]"><?= htmlspecialchars($userRegistration['pass_pin']) ?></span>
                        <span class="text-[10px] text-slate-400 mt-1 block">Present this 4-digit code at the entrance desk for check-in.</span>
                    </div>

                    <div class="bg-black/50 backdrop-blur-md p-4 rounded-2xl border border-white/10 text-xs space-y-1.5 text-slate-300">
                        <p><strong class="text-white">Venue:</strong> <?= htmlspecialchars($event['venue_name']) ?></p>
                        <p><strong class="text-white">Date:</strong> <?= date('d M, Y', strtotime($event['event_date'])) ?></p>
                        <p><strong class="text-white">Time:</strong> <?= date('h:i A', strtotime($event['start_time'])) ?> - <?= date('h:i A', strtotime($event['end_time'])) ?></p>
                        
                        <?php if ($userRegistration['status'] !== 'checked_in'): ?>
                            <div class="pt-2 flex flex-col sm:flex-row gap-2">
                                <form method="POST" action="" class="flex-1">
                                    <button type="submit" name="action_simulate_checkin" class="w-full py-2 bg-emerald-950/80 hover:bg-emerald-900/90 text-emerald-300 border border-emerald-500/40 rounded-xl text-xs font-bold flex items-center justify-center gap-1.5 shadow-md transition-all cursor-pointer">
                                        <i class="fa-solid fa-qrcode"></i>
                                        <span>Simulate Gate Check-in</span>
                                    </button>
                                </form>
                                <form method="POST" action="" onsubmit="return confirm('Cancel your confirmed seat for this event?');">
                                    <button type="submit" name="action_cancel_registration" class="w-full sm:w-auto px-3.5 py-2 bg-rose-950/70 hover:bg-rose-900/80 text-rose-200 border border-rose-500/40 rounded-xl text-xs font-bold flex items-center justify-center gap-1.5 transition-all cursor-pointer">
                                        <i class="fa-solid fa-ban"></i>
                                        <span>Cancel Seat</span>
                                    </button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- ==========================================
         SECTION 3: ROUND-WISE TRACK PROGRESS (Multi-Round Only)
         ========================================== -->
    <?php if ($event['event_type'] === 'competition' && $userRegistration && $compProgression && $compProgression['has_rounds']): 
        $allRounds = $compProgression['rounds'];
        $completedRounds = $compProgression['completed_count'];
        $totalRounds = $compProgression['total_rounds'];
        $progressPct = $compProgression['progress_percent'];
    ?>
        <div id="competition-tracker" class="luxe-card p-6 sm:p-7 border-2 border-purple-500/40 bg-gradient-to-r from-[#0d0c22] via-[#141033] to-[#0d0c22] shadow-[0_0_35px_rgba(168,85,247,0.18)] space-y-6 transition-all duration-300">
            <!-- Header Bar -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-purple-500/20">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <span class="px-2.5 py-0.5 bg-purple-500/20 text-purple-300 rounded-md text-[10px] font-black uppercase tracking-wider border border-purple-500/40">
                            Tournament Bracket
                        </span>
                        <span class="text-xs text-slate-400 font-medium">&bull; Official Live Progression</span>
                    </div>
                    <h3 class="text-lg sm:text-xl font-black text-white flex items-center gap-2">
                        <i class="fa-solid fa-trophy text-amber-400"></i>
                        <span>Round-wise Track Progress</span>
                    </h3>
                </div>

                <div class="flex items-center gap-3">
                    <span class="px-3 py-1 bg-black/60 text-purple-300 rounded-xl text-xs font-mono font-bold border border-purple-500/30">
                        <?= $completedRounds ?> of <?= $totalRounds ?> Stages Evaluated
                    </span>
                    <a href="round_tracking.php?event_id=<?= (int)$eventId ?>" class="px-3.5 py-1.5 bg-purple-500/20 hover:bg-purple-500/30 text-purple-300 border border-purple-500/40 rounded-xl text-xs font-bold inline-flex items-center gap-1.5 transition-all">
                        <span>Dedicated Tracker</span>
                        <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i>
                    </a>
                </div>
            </div>

            <!-- Progression Bar -->
            <div class="space-y-2">
                <div class="flex items-center justify-between text-xs font-bold">
                    <span class="text-slate-300">Tournament Completion</span>
                    <span class="text-purple-400 font-mono"><?= $progressPct ?>%</span>
                </div>
                <div class="w-full h-2.5 bg-black/60 rounded-full overflow-hidden border border-purple-500/30 p-0.5">
                    <div class="h-full bg-gradient-to-r from-purple-500 to-cyan-400 rounded-full transition-all duration-700" style="width: <?= $progressPct ?>%"></div>
                </div>
            </div>

            <!-- Round Cards Grid -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 pt-2">
                <?php foreach ($allRounds as $rIdx => $rData): 
                    $rRound = $rData['round'];
                    $rStatus = $rData['status'];
                    $rLabel = $rData['status_label'];
                    $rTheme = $rData['status_theme'];
                    
                    $cardBorder = 'border-white/10';
                    $cardBg = 'bg-black/40';
                    if ($rStatus === 'qualified') {
                        $cardBorder = 'border-emerald-500/50 shadow-[0_0_20px_rgba(16,185,129,0.15)]';
                        $cardBg = 'bg-gradient-to-b from-[#0a1e18] to-black/60';
                    } elseif ($rStatus === 'eliminated') {
                        $cardBorder = 'border-rose-500/40 shadow-[0_0_20px_rgba(244,63,94,0.15)]';
                        $cardBg = 'bg-gradient-to-b from-[#200e14] to-black/60';
                    } elseif ($rStatus === 'unlocked') {
                        $cardBorder = 'border-cyan-400/60 shadow-[0_0_25px_rgba(0,210,255,0.2)] ring-1 ring-cyan-400/30';
                        $cardBg = 'bg-gradient-to-b from-[#081a28] to-black/60';
                    } elseif ($rStatus === 'awaited') {
                        $cardBorder = 'border-amber-500/50 shadow-[0_0_20px_rgba(245,158,11,0.15)]';
                        $cardBg = 'bg-gradient-to-b from-[#20180a] to-black/60';
                    }
                ?>
                    <div class="rounded-2xl p-4 sm:p-5 border <?= $cardBorder ?> <?= $cardBg ?> flex flex-col justify-between space-y-4 relative transition-all duration-300">
                        <!-- Top Meta -->
                        <div class="space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="px-2.5 py-0.5 rounded-lg text-[10px] font-mono font-black uppercase tracking-wider bg-purple-500/20 text-purple-300 border border-purple-500/40">
                                    Stage <?= $rData['round_number'] ?>
                                </span>
                                
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider <?= $rStatus === 'qualified' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-400/40' : ($rStatus === 'eliminated' ? 'bg-rose-500/20 text-rose-300 border border-rose-400/40' : ($rStatus === 'unlocked' ? 'bg-cyan-500/20 text-cyan-300 border border-cyan-400/40 animate-pulse' : ($rStatus === 'awaited' ? 'bg-amber-500/20 text-amber-300 border border-amber-400/40' : 'bg-slate-800 text-slate-400 border border-slate-700'))) ?>">
                                    <?= htmlspecialchars($rLabel) ?>
                                </span>
                            </div>

                            <h4 class="text-base font-black text-white leading-snug">
                                <?= htmlspecialchars($rData['round_name']) ?>
                            </h4>

                            <!-- Venue & Schedule -->
                            <div class="text-[11px] text-slate-400 space-y-1 pt-1">
                                <?php if (!empty($rData['event_datetime'])): ?>
                                    <p class="flex items-center gap-1.5 text-slate-300">
                                        <i class="fa-regular fa-clock text-cyan-400"></i>
                                        <span><?= date('d M, h:i A', strtotime($rData['event_datetime'])) ?></span>
                                    </p>
                                <?php endif; ?>
                                <?php if (!empty($rData['venue'])): ?>
                                    <p class="flex items-center gap-1.5 text-slate-400">
                                        <i class="fa-solid fa-location-dot text-rose-400"></i>
                                        <span><?= htmlspecialchars($rData['venue']) ?></span>
                                    </p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Mid Status & Score Box -->
                        <div class="bg-black/50 p-3.5 rounded-xl border border-white/5 space-y-2">
                            <?php if ($rStatus === 'qualified' || $rStatus === 'eliminated'): ?>
                                <div class="flex items-center justify-between text-xs">
                                    <span class="text-slate-400 font-medium">Published Score:</span>
                                    <span class="font-mono font-black text-sm <?= $rStatus === 'qualified' ? 'text-emerald-400' : 'text-rose-400' ?>">
                                        <?= $rData['score_display'] !== null ? $rData['score_display'] : '0' ?> <span class="text-slate-500 text-[10px]">/ <?= $rData['max_score'] ?></span>
                                    </span>
                                </div>
                                <?php if (!empty($rData['feedback_display'])): ?>
                                    <div class="pt-2 border-t border-white/10 text-[11px] text-slate-300">
                                        <span class="text-slate-400 font-bold block text-[10px] uppercase tracking-wider mb-0.5"><i class="fa-regular fa-comment-dots mr-1"></i> Jury Remarks:</span>
                                        <p class="italic text-slate-300 leading-relaxed">"<?= htmlspecialchars($rData['feedback_display']) ?>"</p>
                                    </div>
                                <?php endif; ?>
                            <?php elseif ($rStatus === 'awaited'): ?>
                                <div class="text-center py-2 space-y-1">
                                    <i class="fa-solid fa-hourglass-half text-amber-400 text-lg animate-bounce"></i>
                                    <p class="text-xs font-bold text-amber-300">Result Awaited</p>
                                    <p class="text-[10px] text-slate-400">Jury is reviewing scores. Marks hidden until published.</p>
                                </div>
                            <?php elseif ($rStatus === 'unlocked'): ?>
                                <div class="text-center py-2 space-y-1">
                                    <i class="fa-solid fa-bolt text-cyan-400 text-lg"></i>
                                    <p class="text-xs font-bold text-cyan-300">Ready to Compete</p>
                                    <p class="text-[10px] text-slate-400">Report to stage venue at the scheduled time.</p>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-2 space-y-1 text-slate-500">
                                    <i class="fa-solid fa-lock text-sm"></i>
                                    <p class="text-[11px] font-bold">Stage Locked</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Footer Step Indicator -->
                        <div class="pt-2.5 border-t border-white/10 flex items-center justify-between text-[11px] text-slate-400">
                            <span>Passing Threshold: <strong class="text-white"><?= $rData['passing_score'] ?> Marks</strong></span>
                            <?php if ($rStatus === 'qualified'): ?>
                                <span class="text-emerald-400 font-bold"><?= ($rIdx + 2 <= $totalRounds) ? ('Round ' . ($rIdx + 2) . ' Unlocked ✓') : 'Final Stage Cleared ✓' ?></span>
                            <?php elseif ($rStatus === 'eliminated'): ?>
                                <span class="text-rose-400 font-bold">Subsequent Rounds Locked</span>
                            <?php elseif ($rStatus === 'unlocked'): ?>
                                <span class="text-cyan-400 font-bold">Active Live Stage</span>
                            <?php else: ?>
                                <span>Awaiting Advancement</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- ==========================================
         SECTION 4: ACTUAL ATTENDANCE & PARTICIPATION STATUS
         ========================================== -->
    <div class="luxe-card p-6 sm:p-7 border border-white/10 bg-[#0a0f1d] space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-3 border-b border-white/10">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-<?= $lifecycle['badge_theme'] ?>-500/20 text-<?= $lifecycle['badge_theme'] ?>-400 flex items-center justify-center text-lg border border-<?= $lifecycle['badge_theme'] ?>-500/30 shadow-[0_0_15px_rgba(0,0,0,0.5)]">
                    <i class="<?= $lifecycle['badge_icon'] ?>"></i>
                </div>
                <div>
                    <span class="text-[10px] font-black text-slate-400 uppercase tracking-widest block">Participation Record</span>
                    <h3 class="text-base font-black text-white">Attendance & Participation Status</h3>
                </div>
            </div>

            <div>
                <span class="px-3.5 py-1.5 rounded-full text-xs font-black uppercase tracking-wider bg-<?= $lifecycle['badge_theme'] ?>-500/20 text-<?= $lifecycle['badge_theme'] ?>-300 border border-<?= $lifecycle['badge_theme'] ?>-500/40 shadow-sm">
                    <?= htmlspecialchars($lifecycle['label']) ?>
                </span>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
            <div class="bg-black/40 p-4 rounded-xl border border-white/10 sm:col-span-2 space-y-1">
                <span class="text-slate-400 font-bold block text-[11px] uppercase tracking-wider">Current Status Overview:</span>
                <p class="text-slate-200 text-xs sm:text-sm leading-relaxed"><?= htmlspecialchars($lifecycle['description']) ?></p>
            </div>
            <div class="bg-black/40 p-4 rounded-xl border border-white/10 space-y-1.5">
                <span class="text-slate-400 font-bold block text-[11px] uppercase tracking-wider">Verification Details:</span>
                <p class="text-slate-300"><strong class="text-white">Venue Check-in:</strong> <?= (!empty($userRegistration) && ($userRegistration['status'] ?? '') === 'checked_in') ? '<span class="text-emerald-400 font-bold">Verified ✓</span>' : '<span class="text-amber-400 font-bold">Not Recorded</span>' ?></p>
                <p class="text-slate-300"><strong class="text-white">Timeline:</strong> <?= $lifecycle['is_live'] ? '<span class="text-emerald-400 font-bold">Event Live</span>' : ($lifecycle['is_ended'] ? '<span class="text-slate-400">Concluded</span>' : '<span class="text-cyan-400">Upcoming</span>') ?></p>
            </div>
        </div>
    </div>

    <!-- ==========================================
         SECTION 5: FINAL PUBLISHED RESULT & ACHIEVEMENT
         ========================================== -->
    <div class="luxe-card p-6 sm:p-7 border border-white/10 bg-[#090d18] space-y-5">
        <div class="flex items-center justify-between pb-3 border-b border-white/10">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-indigo-500/20 text-indigo-400 flex items-center justify-center text-lg border border-indigo-500/30">
                    <i class="fa-solid fa-ranking-star"></i>
                </div>
                <div>
                    <span class="text-[10px] font-black text-slate-400 uppercase tracking-widest block">Official Outcome</span>
                    <h3 class="text-base font-black text-white">Competition Results & Final Standing</h3>
                </div>
            </div>
            
            <?php if ($lifecycle['status_key'] === 'winner'): ?>
                <span class="px-3 py-1 bg-amber-500/20 text-amber-300 border border-amber-500/40 rounded-xl text-xs font-black uppercase tracking-wider">🏆 1st Place Champion</span>
            <?php elseif ($lifecycle['status_key'] === 'runner_up'): ?>
                <span class="px-3 py-1 bg-slate-400/20 text-slate-200 border border-slate-400/40 rounded-xl text-xs font-black uppercase tracking-wider">🥈 1st Runner-Up</span>
            <?php elseif ($lifecycle['status_key'] === 'third_place'): ?>
                <span class="px-3 py-1 bg-amber-600/20 text-amber-300 border border-amber-600/40 rounded-xl text-xs font-black uppercase tracking-wider">🥉 2nd Runner-Up</span>
            <?php elseif ($lifecycle['status_key'] === 'eliminated'): ?>
                <span class="px-3 py-1 bg-rose-500/20 text-rose-300 border border-rose-500/40 rounded-xl text-xs font-black uppercase tracking-wider">❌ Concluded</span>
            <?php elseif ($lifecycle['status_key'] === 'result_awaited'): ?>
                <span class="px-3 py-1 bg-amber-500/20 text-amber-300 border border-amber-500/40 rounded-xl text-xs font-black uppercase tracking-wider">⏳ Evaluation Pending</span>
            <?php elseif ($lifecycle['status_key'] === 'not_attended'): ?>
                <span class="px-3 py-1 bg-rose-500/20 text-rose-400 border border-rose-500/40 rounded-xl text-xs font-black uppercase tracking-wider">Absent</span>
            <?php else: ?>
                <span class="px-3 py-1 bg-cyan-500/20 text-cyan-300 border border-cyan-500/40 rounded-xl text-xs font-black uppercase tracking-wider">Standard Standing</span>
            <?php endif; ?>
        </div>

        <?php if ($lifecycle['status_key'] === 'winner'): ?>
            <!-- 🏆 Winner Showcase -->
            <div class="p-6 rounded-2xl bg-gradient-to-r from-amber-950/40 via-amber-900/20 to-black/60 border-2 border-amber-500/50 shadow-[0_0_30px_rgba(245,158,11,0.2)] flex flex-col sm:flex-row items-center gap-6 text-center sm:text-left">
                <div class="w-20 h-20 rounded-2xl bg-gradient-to-tr from-amber-500 to-yellow-300 text-slate-950 flex items-center justify-center text-4xl shadow-xl shrink-0">
                    <i class="fa-solid fa-trophy"></i>
                </div>
                <div class="space-y-1 flex-1">
                    <span class="px-3 py-0.5 bg-amber-500/20 text-amber-300 rounded-full text-[10px] font-black uppercase tracking-wider border border-amber-500/40">
                        Official Champion & Winner
                    </span>
                    <h4 class="text-xl font-black text-white">First Place &bull; Gold Medalist</h4>
                    <p class="text-xs text-slate-300 leading-relaxed">
                        Congratulations! You have been officially awarded <strong>1st Place Champion</strong> by the jury. Your verified winner credentials and honors are released.
                    </p>
                </div>
            </div>

        <?php elseif ($lifecycle['status_key'] === 'runner_up'): ?>
            <!-- 🥈 Runner-Up Showcase -->
            <div class="p-6 rounded-2xl bg-gradient-to-r from-slate-800/40 via-slate-700/20 to-black/60 border-2 border-slate-400/50 shadow-[0_0_30px_rgba(148,163,184,0.15)] flex flex-col sm:flex-row items-center gap-6 text-center sm:text-left">
                <div class="w-20 h-20 rounded-2xl bg-gradient-to-tr from-slate-300 to-slate-100 text-slate-950 flex items-center justify-center text-4xl shadow-xl shrink-0">
                    <i class="fa-solid fa-medal"></i>
                </div>
                <div class="space-y-1 flex-1">
                    <span class="px-3 py-0.5 bg-slate-400/20 text-slate-200 rounded-full text-[10px] font-black uppercase tracking-wider border border-slate-400/40">
                        Official 1st Runner-Up
                    </span>
                    <h4 class="text-xl font-black text-white">Second Place &bull; Silver Medalist</h4>
                    <p class="text-xs text-slate-300 leading-relaxed">
                        Superb competitive performance! You have officially secured <strong>1st Runner-Up (2nd Place)</strong> in this tournament.
                    </p>
                </div>
            </div>

        <?php elseif ($lifecycle['status_key'] === 'third_place'): ?>
            <!-- 🥉 2nd Runner-Up Showcase -->
            <div class="p-6 rounded-2xl bg-gradient-to-r from-amber-900/40 via-amber-800/20 to-black/60 border-2 border-amber-600/50 shadow-[0_0_30px_rgba(217,119,6,0.15)] flex flex-col sm:flex-row items-center gap-6 text-center sm:text-left">
                <div class="w-20 h-20 rounded-2xl bg-gradient-to-tr from-amber-600 to-amber-400 text-slate-950 flex items-center justify-center text-4xl shadow-xl shrink-0">
                    <i class="fa-solid fa-award"></i>
                </div>
                <div class="space-y-1 flex-1">
                    <span class="px-3 py-0.5 bg-amber-600/20 text-amber-300 rounded-full text-[10px] font-black uppercase tracking-wider border border-amber-600/40">
                        Official 2nd Runner-Up
                    </span>
                    <h4 class="text-xl font-black text-white">Third Place &bull; Bronze Medalist</h4>
                    <p class="text-xs text-slate-300 leading-relaxed">
                        Splendid accomplishment! You have secured <strong>2nd Runner-Up (3rd Place)</strong> in this tournament.
                    </p>
                </div>
            </div>

        <?php elseif ($lifecycle['status_key'] === 'eliminated'): ?>
            <!-- ❌ Eliminated Outcome -->
            <div class="p-6 rounded-2xl bg-gradient-to-r from-rose-950/40 via-rose-900/20 to-black/60 border border-rose-500/40 flex flex-col sm:flex-row items-center gap-6 text-center sm:text-left">
                <div class="w-16 h-16 rounded-2xl bg-rose-500/20 text-rose-400 flex items-center justify-center text-3xl shrink-0 border border-rose-500/30">
                    <i class="fa-solid fa-circle-xmark"></i>
                </div>
                <div class="space-y-1 flex-1">
                    <span class="px-3 py-0.5 bg-rose-500/20 text-rose-300 rounded-full text-[10px] font-black uppercase tracking-wider border border-rose-500/40">
                        Elimination Recorded
                    </span>
                    <h4 class="text-lg font-black text-white">Journey Ended in <?= htmlspecialchars($lifecycle['elim_round'] ?? 'Preliminary Round') ?></h4>
                    <p class="text-xs text-slate-300 leading-relaxed">
                        Your tournament standing concluded in <strong><?= htmlspecialchars($lifecycle['elim_round'] ?? 'this round') ?></strong>. Your verified marks and jury critique have been published in the Track Progress breakdown above.
                    </p>
                </div>
            </div>

        <?php elseif ($lifecycle['status_key'] === 'result_awaited'): ?>
            <!-- ⏳ Result Awaited Outcome -->
            <div class="p-6 rounded-2xl bg-black/40 border border-amber-500/30 flex flex-col sm:flex-row items-center gap-6 text-center sm:text-left">
                <div class="w-16 h-16 rounded-2xl bg-amber-500/15 text-amber-400 flex items-center justify-center text-3xl shrink-0 border border-amber-500/30">
                    <i class="fa-solid fa-hourglass-half animate-pulse"></i>
                </div>
                <div class="space-y-1 flex-1">
                    <span class="px-3 py-0.5 bg-amber-500/20 text-amber-300 rounded-full text-[10px] font-black uppercase tracking-wider border border-amber-500/40">
                        Official Review Active
                    </span>
                    <h4 class="text-lg font-black text-white">Jury Evaluation In Progress</h4>
                    <p class="text-xs text-slate-300 leading-relaxed">
                        Your submission or participation has been received. Judges are currently finalizing evaluations. Final scores, advancement, and tournament outcomes will be displayed once published.
                    </p>
                </div>
            </div>

        <?php elseif ($lifecycle['status_key'] === 'not_attended'): ?>
            <!-- ❌ Absent Outcome -->
            <div class="p-5 rounded-2xl bg-black/40 border border-rose-500/20 flex items-center gap-4 text-xs text-slate-400">
                <div class="w-10 h-10 rounded-xl bg-rose-500/10 text-rose-400 flex items-center justify-center text-lg shrink-0 border border-rose-500/20">
                    <i class="fa-solid fa-user-xmark"></i>
                </div>
                <p>
                    <strong class="text-white">No Result Available:</strong> Attendance was not recorded for this student registration. Unattended activities do not generate competition standings or certificates.
                </p>
            </div>

        <?php elseif ($lifecycle['status_key'] === 'completed'): ?>
            <!-- 🎖️ Verified Participation / Workshop Completion -->
            <div class="p-5 rounded-2xl bg-gradient-to-r from-emerald-950/30 via-emerald-900/10 to-black/60 border border-emerald-500/30 flex flex-col sm:flex-row items-center gap-4 text-center sm:text-left">
                <div class="w-14 h-14 rounded-2xl bg-emerald-500/20 text-emerald-400 flex items-center justify-center text-2xl shrink-0 border border-emerald-500/30">
                    <i class="fa-solid fa-certificate"></i>
                </div>
                <div class="space-y-1 flex-1">
                    <span class="px-3 py-0.5 bg-emerald-500/20 text-emerald-300 rounded-full text-[10px] font-black uppercase tracking-wider border border-emerald-500/40">
                        Session Complete
                    </span>
                    <h4 class="text-base font-black text-white">Participation Requirements Fulfilled</h4>
                    <p class="text-xs text-slate-300 leading-relaxed">
                        You have attended and completed this activity. Your attendance is officially validated by the faculty coordinators.
                    </p>
                </div>
            </div>

        <?php else: ?>
            <!-- Upcoming / In Progress Information -->
            <div class="p-5 rounded-2xl bg-black/40 border border-white/10 flex items-center gap-4 text-xs text-slate-400">
                <div class="w-10 h-10 rounded-xl bg-cyan-500/10 text-cyan-400 flex items-center justify-center text-lg shrink-0 border border-cyan-500/20">
                    <i class="fa-solid fa-circle-info"></i>
                </div>
                <p>
                    <strong class="text-white">Results Pending Event Conclusion:</strong> Official outcomes, positions, and evaluated scores will be announced following the completion of the activity.
                </p>
            </div>
        <?php endif; ?>

        <?php 
        // 3. Realistic Competition Result: Published Marks & Jury Feedback Breakdown
        $publishedEvals = [];
        if ($compProgression && !empty($compProgression['rounds'])) {
            foreach ($compProgression['rounds'] as $rnd) {
                if ($rnd['is_published'] && $rnd['eval']) {
                    $publishedEvals[] = $rnd;
                }
            }
        }
        ?>

        <?php if (!empty($publishedEvals)): ?>
            <div class="pt-4 border-t border-white/10 space-y-3">
                <div class="flex items-center justify-between">
                    <h4 class="text-xs font-black text-cyan-400 uppercase tracking-widest flex items-center gap-2">
                        <i class="fa-solid fa-list-check"></i>
                        <span>Evaluated Stage Scores & Jury Feedback</span>
                    </h4>
                    <span class="text-[10px] font-mono text-slate-400 font-bold"><?= count($publishedEvals) ?> Stage(s) Published</span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                    <?php foreach ($publishedEvals as $pEval): 
                        $evStatus = $pEval['status'];
                        $isQual = ($evStatus === 'qualified');
                    ?>
                        <div class="bg-black/50 p-4 rounded-xl border <?= $isQual ? 'border-emerald-500/30' : 'border-rose-500/30' ?> space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="px-2 py-0.5 rounded text-[10px] font-mono font-black uppercase tracking-wider bg-white/5 text-slate-300 border border-white/10">
                                    Stage <?= $pEval['round_number'] ?>
                                </span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider <?= $isQual ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' : 'bg-rose-500/20 text-rose-300 border border-rose-500/40' ?>">
                                    <?= htmlspecialchars($pEval['status_label']) ?>
                                </span>
                            </div>

                            <div>
                                <h5 class="text-sm font-bold text-white"><?= htmlspecialchars($pEval['round_name']) ?></h5>
                                <div class="mt-1 flex items-baseline justify-between text-xs">
                                    <span class="text-slate-400 font-medium">Published Score:</span>
                                    <span class="font-mono font-black text-base <?= $isQual ? 'text-emerald-400' : 'text-rose-400' ?>">
                                        <?= $pEval['score_display'] !== null ? $pEval['score_display'] : '0' ?> 
                                        <span class="text-slate-500 text-xs font-normal">/ <?= $pEval['max_score'] ?> Marks</span>
                                    </span>
                                </div>
                                <div class="flex items-center justify-between text-[11px] text-slate-500 pt-0.5">
                                    <span>Cutoff / Threshold:</span>
                                    <span class="font-mono text-slate-400"><?= $pEval['passing_score'] ?> Marks</span>
                                </div>
                            </div>

                            <?php if (!empty($pEval['feedback_display'])): ?>
                                <div class="pt-2 border-t border-white/10 text-[11px] text-slate-300 space-y-1">
                                    <span class="text-[10px] uppercase font-bold text-slate-400 tracking-wider flex items-center gap-1">
                                        <i class="fa-regular fa-comment-dots text-cyan-400"></i>
                                        <span>Jury Feedback:</span>
                                    </span>
                                    <p class="italic text-slate-200 bg-slate-950/70 p-2.5 rounded-lg border border-white/5 leading-relaxed">
                                        "<?= htmlspecialchars($pEval['feedback_display']) ?>"
                                    </p>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- ==========================================
         SECTION 6: RELEASED CERTIFICATE
         ========================================== -->
    <div class="luxe-card p-6 sm:p-7 border border-white/10 bg-[#090e1a] space-y-5">
        <div class="flex items-center justify-between pb-3 border-b border-white/10">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-emerald-500/20 text-emerald-400 flex items-center justify-center text-lg border border-emerald-500/30">
                    <i class="fa-solid fa-award"></i>
                </div>
                <div>
                    <span class="text-[10px] font-black text-slate-400 uppercase tracking-widest block">Official Credential</span>
                    <h3 class="text-base font-black text-white">Released Certificate</h3>
                </div>
            </div>

            <?php if ($isCertAvailable && $userCertificate): ?>
                <span class="px-3 py-1 bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 rounded-xl text-xs font-black uppercase tracking-wider">
                    <i class="fa-solid fa-circle-check mr-1 text-emerald-400"></i> Certificate Available
                </span>
            <?php elseif ($certNotAvailableYet): ?>
                <span class="px-3 py-1 bg-amber-500/20 text-amber-300 border border-amber-500/40 rounded-xl text-xs font-black uppercase tracking-wider">
                    <i class="fa-solid fa-clock mr-1"></i> Certificate Not Available Yet
                </span>
            <?php elseif ($lifecycle['status_key'] === 'not_attended'): ?>
                <span class="px-3 py-1 bg-rose-500/20 text-rose-300 border border-rose-500/40 rounded-xl text-xs font-bold uppercase tracking-wider">
                    <i class="fa-solid fa-ban mr-1"></i> Not Eligible
                </span>
            <?php else: ?>
                <span class="px-3 py-1 bg-slate-800 text-slate-400 border border-white/10 rounded-xl text-xs font-bold uppercase tracking-wider">
                    <i class="fa-solid fa-lock mr-1"></i> Certificate Locked
                </span>
            <?php endif; ?>
        </div>

        <?php if ($isCertAvailable && $userCertificate): ?>
            <!-- Certificate Available Showcase -->
            <div class="p-6 rounded-2xl bg-gradient-to-r from-emerald-950/40 via-cyan-950/20 to-black/60 border-2 border-emerald-500/40 shadow-[0_0_25px_rgba(16,185,129,0.15)] flex flex-col md:flex-row items-start md:items-center justify-between gap-6">
                <div class="space-y-2 flex-1">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="px-3 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-emerald-500/20 text-emerald-300 border border-emerald-500/40">
                            <?= htmlspecialchars(strtoupper(str_replace('_', ' ', $userCertificate['certificate_type']))) ?> CERTIFICATE
                        </span>
                        <?php if (!empty($userCertificate['certificate_code'])): ?>
                            <span class="text-xs text-slate-400 font-mono">Ref: <?= htmlspecialchars($userCertificate['certificate_code']) ?></span>
                        <?php endif; ?>
                    </div>

                    <h4 class="text-xl font-black text-white">
                        <?= htmlspecialchars($userCertificate['title']) ?>
                    </h4>

                    <p class="text-xs text-slate-300 leading-relaxed max-w-2xl">
                        <?= htmlspecialchars($userCertificate['achievement_desc']) ?>
                    </p>

                    <div class="pt-1 flex items-center gap-4 text-[11px] text-slate-400">
                        <span>Issued To: <strong class="text-white"><?= htmlspecialchars($userCertificate['recipient_name'] ?: $currentUser['full_name']) ?></strong></span>
                        <span>&bull;</span>
                        <span>Issue Date: <strong class="text-slate-200"><?= date('d F, Y', strtotime($userCertificate['issue_date'])) ?></strong></span>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row items-center gap-3 shrink-0 w-full md:w-auto">
                    <?php 
                    $certLink = !empty($userCertificate['certificate_code']) 
                        ? BASE_URL . '/student/certificate.php?cert_code=' . urlencode($userCertificate['certificate_code'])
                        : BASE_URL . '/student/certificate.php?registration_id=' . (int)$userRegistration['id'];
                    ?>
                    <a href="<?= $certLink ?>" 
                       target="_blank" 
                       class="w-full sm:w-auto px-6 py-3 btn-cyan-gradient rounded-xl text-xs font-black uppercase tracking-wider flex items-center justify-center gap-2 shadow-xl shadow-cyan-500/20 hover:-translate-y-0.5 transition-all">
                        <i class="fa-solid fa-award"></i>
                        <span>View Certificate</span>
                        <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i>
                    </a>
                    <a href="<?= BASE_URL ?>/student/certificates.php" 
                       class="w-full sm:w-auto px-4 py-3 bg-slate-900 hover:bg-slate-800 text-slate-300 hover:text-white rounded-xl text-xs font-bold border border-white/10 text-center transition-all">
                        All Certificates
                    </a>
                </div>
            </div>

        <?php elseif ($lifecycle['status_key'] === 'not_attended'): ?>
            <div class="p-5 rounded-2xl bg-black/40 border border-rose-500/20 flex items-center gap-4 text-xs text-slate-400">
                <div class="w-10 h-10 rounded-xl bg-rose-500/10 text-rose-400 flex items-center justify-center text-lg shrink-0 border border-rose-500/20">
                    <i class="fa-solid fa-ban"></i>
                </div>
                <div>
                    <h5 class="font-bold text-white mb-0.5">Certificate Not Eligible</h5>
                    <p class="text-slate-400 leading-relaxed">Official verified certificates are exclusively awarded to students with confirmed venue check-in. Attendance was not recorded for this activity.</p>
                </div>
            </div>

        <?php elseif ($certNotAvailableYet): ?>
            <div class="p-5 rounded-2xl bg-black/40 border border-amber-500/20 flex items-center gap-4 text-xs text-slate-300">
                <div class="w-10 h-10 rounded-xl bg-amber-500/10 text-amber-400 flex items-center justify-center text-lg shrink-0 border border-amber-500/20">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                </div>
                <div>
                    <h5 class="font-bold text-white mb-0.5">Certificate Not Available Yet</h5>
                    <p class="text-slate-400 leading-relaxed">The organizing club and faculty coordinators are compiling the official credential register. Once certificates are finalized and published by the administration, your verified link will be unlocked here.</p>
                </div>
            </div>

        <?php else: ?>
            <div class="p-5 rounded-2xl bg-black/40 border border-white/10 flex items-center gap-4 text-xs text-slate-400">
                <div class="w-10 h-10 rounded-xl bg-slate-800 text-slate-400 flex items-center justify-center text-lg shrink-0 border border-white/5">
                    <i class="fa-solid fa-lock"></i>
                </div>
                <div>
                    <h5 class="font-bold text-slate-300 mb-0.5">Certificate Locked</h5>
                    <p class="text-slate-400 leading-relaxed">Credentials unlock only after the event has concluded, your attendance is verified, and the administration publishes official certificates.</p>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- ==========================================
         SECTION 7: EVENT FEEDBACK
         ========================================== -->
    <div class="luxe-card p-6 sm:p-7 border border-white/10 bg-[#090e1a] space-y-5">
        <div class="flex items-center justify-between pb-3 border-b border-white/10">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-cyan-500/20 text-cyan-400 flex items-center justify-center text-lg border border-cyan-500/30">
                    <i class="fa-regular fa-comment-dots"></i>
                </div>
                <div>
                    <span class="text-[10px] font-black text-slate-400 uppercase tracking-widest block">Attendee Review</span>
                    <h3 class="text-base font-black text-white">Event Feedback & Experience Rating</h3>
                </div>
            </div>

            <?php if ($userFeedback): ?>
                <span class="px-3 py-1 bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 rounded-xl text-xs font-black uppercase tracking-wider">
                    <i class="fa-solid fa-check mr-1"></i> Feedback Submitted
                </span>
            <?php elseif ($canShowFeedback): ?>
                <span class="px-3 py-1 bg-cyan-500/20 text-cyan-300 border border-cyan-500/40 rounded-xl text-xs font-bold uppercase tracking-wider">
                    <i class="fa-regular fa-pen-to-square mr-1"></i> Open for Review
                </span>
            <?php else: ?>
                <span class="px-3 py-1 bg-slate-800 text-slate-400 border border-white/10 rounded-xl text-xs font-bold uppercase tracking-wider">
                    <i class="fa-solid fa-lock mr-1"></i> Feedback Locked
                </span>
            <?php endif; ?>
        </div>

        <?php if ($canShowFeedback): ?>
            <?php if ($userFeedback): 
                $overallStars = (int)($decodedFeedback['overall'] ?? $userFeedback['rating'] ?? 5);
                $orgStars     = (int)($decodedFeedback['organization'] ?? 5);
                $contentStars = (int)($decodedFeedback['content'] ?? 5);
                $venueStars   = (int)($decodedFeedback['venue'] ?? 5);
                $remarks      = $decodedFeedback['remarks'] ?? $userFeedback['comments'] ?? '';
            ?>
                <!-- Submitted Feedback Summary -->
                <div class="bg-black/50 p-6 rounded-2xl border border-emerald-500/20 space-y-4">
                    <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 pb-3 border-b border-white/10">
                        <div>
                            <span class="text-[10px] text-emerald-400 uppercase font-black tracking-widest block">Your Evaluation Summary</span>
                            <div class="flex items-center gap-2 mt-1">
                                <span class="text-xl text-amber-400">
                                    <?= str_repeat('★', $overallStars) ?><?= str_repeat('☆', 5 - $overallStars) ?>
                                </span>
                                <span class="text-xs font-bold text-white">(<?= $overallStars ?> / 5 Overall Rating)</span>
                            </div>
                        </div>
                        <span class="text-xs text-slate-400">Submitted on <?= date('d M, Y', strtotime($userFeedback['submitted_at'])) ?></span>
                    </div>

                    <?php if ($decodedFeedback && isset($decodedFeedback['organization'])): ?>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs text-slate-300">
                            <div class="bg-slate-950/60 p-3 rounded-xl border border-white/5">
                                <span class="text-slate-500 font-bold block mb-1">Organization:</span>
                                <span class="text-amber-400 font-bold"><?= str_repeat('★', $orgStars) ?></span> <span class="text-slate-400">(<?= $orgStars ?>/5)</span>
                            </div>
                            <div class="bg-slate-950/60 p-3 rounded-xl border border-white/5">
                                <span class="text-slate-500 font-bold block mb-1">Content & Experience:</span>
                                <span class="text-amber-400 font-bold"><?= str_repeat('★', $contentStars) ?></span> <span class="text-slate-400">(<?= $contentStars ?>/5)</span>
                            </div>
                            <div class="bg-slate-950/60 p-3 rounded-xl border border-white/5">
                                <span class="text-slate-500 font-bold block mb-1">Venue & Facilities:</span>
                                <span class="text-amber-400 font-bold"><?= str_repeat('★', $venueStars) ?></span> <span class="text-slate-400">(<?= $venueStars ?>/5)</span>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($remarks)): ?>
                        <div class="pt-2 text-xs text-slate-300">
                            <span class="text-slate-400 font-bold block text-[11px] uppercase tracking-wider mb-1">Your Written Remarks:</span>
                            <p class="italic text-slate-200 bg-slate-950/80 p-3.5 rounded-xl border border-white/10 leading-relaxed">
                                "<?= nl2br(htmlspecialchars($remarks)) ?>"
                            </p>
                        </div>
                    <?php endif; ?>
                </div>

            <?php else: ?>
                <!-- Interactive Feedback Form -->
                <form method="POST" action="" class="space-y-5 bg-black/40 p-6 rounded-2xl border border-white/10">
                    <p class="text-xs text-slate-300 font-medium leading-relaxed">
                        Thank you for attending this activity! Please share your authentic feedback across the following criteria to help improve future campus events:
                    </p>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <!-- 1. Overall Rating -->
                        <div class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-300">
                                1. Overall Event Rating <span class="text-cyan-400">*</span>
                            </label>
                            <select name="rating_overall" class="w-full px-3.5 py-2.5 bg-slate-900 border border-white/15 rounded-xl text-xs font-bold text-white focus:border-cyan-400 focus:outline-none">
                                <option value="5">⭐⭐⭐⭐⭐ 5 Stars - Outstanding Experience</option>
                                <option value="4" selected>⭐⭐⭐⭐ 4 Stars - Very Good</option>
                                <option value="3">⭐⭐⭐ 3 Stars - Average / Met Expectations</option>
                                <option value="2">⭐⭐ 2 Stars - Needs Improvement</option>
                                <option value="1">⭐ 1 Star - Unsatisfactory</option>
                            </select>
                        </div>

                        <!-- 2. Organization Rating -->
                        <div class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-300">
                                2. Event Organization & Punctuality <span class="text-cyan-400">*</span>
                            </label>
                            <select name="rating_org" class="w-full px-3.5 py-2.5 bg-slate-900 border border-white/15 rounded-xl text-xs font-bold text-white focus:border-cyan-400 focus:outline-none">
                                <option value="5" selected>⭐⭐⭐⭐⭐ 5 Stars - Smooth & On Schedule</option>
                                <option value="4">⭐⭐⭐⭐ 4 Stars - Well Managed</option>
                                <option value="3">⭐⭐⭐ 3 Stars - Moderate Organization</option>
                                <option value="2">⭐⭐ 2 Stars - Disorganized</option>
                                <option value="1">⭐ 1 Star - Poorly Organized</option>
                            </select>
                        </div>

                        <!-- 3. Content / Competition Experience -->
                        <div class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-300">
                                3. Content Quality & Challenge Level <span class="text-cyan-400">*</span>
                            </label>
                            <select name="rating_content" class="w-full px-3.5 py-2.5 bg-slate-900 border border-white/15 rounded-xl text-xs font-bold text-white focus:border-cyan-400 focus:outline-none">
                                <option value="5" selected>⭐⭐⭐⭐⭐ 5 Stars - Highly Engaging & Insightful</option>
                                <option value="4">⭐⭐⭐⭐ 4 Stars - Informative & Good Quality</option>
                                <option value="3">⭐⭐⭐ 3 Stars - Acceptable</option>
                                <option value="2">⭐⭐ 2 Stars - Below Average</option>
                                <option value="1">⭐ 1 Star - Not Useful</option>
                            </select>
                        </div>

                        <!-- 4. Venue & Arrangements -->
                        <div class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-300">
                                4. Venue Comfort & Facilities <span class="text-cyan-400">*</span>
                            </label>
                            <select name="rating_venue" class="w-full px-3.5 py-2.5 bg-slate-900 border border-white/15 rounded-xl text-xs font-bold text-white focus:border-cyan-400 focus:outline-none">
                                <option value="5" selected>⭐⭐⭐⭐⭐ 5 Stars - Excellent Seating & Tech</option>
                                <option value="4">⭐⭐⭐⭐ 4 Stars - Comfortable & Functional</option>
                                <option value="3">⭐⭐⭐ 3 Stars - Adequate</option>
                                <option value="2">⭐⭐ 2 Stars - Cramped or Tech Issues</option>
                                <option value="1">⭐ 1 Star - Inadequate Facilities</option>
                            </select>
                        </div>
                    </div>

                    <!-- Written Remarks -->
                    <div class="space-y-1.5">
                        <label class="block text-xs font-bold text-slate-300">
                            Written Comments & Suggestions (Optional)
                        </label>
                        <textarea name="comments" rows="3" placeholder="Share your key learnings, highlights, or suggestions for the organizers..." class="w-full px-3.5 py-2.5 bg-slate-900 border border-white/15 rounded-xl text-xs text-white placeholder-slate-500 focus:border-cyan-400 focus:outline-none leading-relaxed"></textarea>
                    </div>

                    <div class="pt-2">
                        <button type="submit" name="action_feedback" class="px-7 py-3 btn-cyan-gradient rounded-xl text-xs font-black uppercase tracking-wider shadow-lg shadow-cyan-500/20 hover:-translate-y-0.5 transition-all">
                            <i class="fa-solid fa-paper-plane mr-1.5"></i> Submit Event Feedback
                        </button>
                    </div>
                </form>
            <?php endif; ?>

        <?php elseif ($lifecycle['status_key'] === 'not_attended'): ?>
            <div class="p-5 rounded-2xl bg-black/40 border border-rose-500/20 flex items-center gap-4 text-xs text-slate-400">
                <div class="w-10 h-10 rounded-xl bg-rose-500/10 text-rose-400 flex items-center justify-center text-lg shrink-0 border border-rose-500/20">
                    <i class="fa-solid fa-ban"></i>
                </div>
                <div>
                    <h5 class="font-bold text-white mb-0.5">Feedback Restricted</h5>
                    <p class="text-slate-400 leading-relaxed">Official event feedback is strictly reserved for verified attendees who checked in at the venue.</p>
                </div>
            </div>

        <?php else: ?>
            <div class="p-5 rounded-2xl bg-black/40 border border-white/10 flex items-center gap-4 text-xs text-slate-400">
                <div class="w-10 h-10 rounded-xl bg-slate-800 text-slate-400 flex items-center justify-center text-lg shrink-0 border border-white/5">
                    <i class="fa-solid fa-lock"></i>
                </div>
                <div>
                    <h5 class="font-bold text-slate-300 mb-0.5">Feedback Locked</h5>
                    <p class="text-slate-400 leading-relaxed">Attendee reviews open automatically once this activity finishes and your attendance or tournament participation is concluded.</p>
                </div>
            </div>
        <?php endif; ?>
    </div>

</div>

<!-- ==========================================
     MODAL: 📍 FIND EVENT VENUE LOCATOR
     ========================================== -->
<div id="venueFinderModal" class="hidden fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="glass-card max-w-lg w-full p-6 sm:p-7 space-y-4 border border-cyan-500/40">
        <div class="flex items-center justify-between pb-3 border-b border-white/10">
            <h3 class="text-base font-black text-white flex items-center gap-2">
                <i class="fa-solid fa-map-location-dot text-cyan-400"></i>
                <span>Venue Locator: <?= htmlspecialchars($event['venue_name']) ?></span>
            </h3>
            <button onclick="document.getElementById('venueFinderModal').classList.add('hidden')" class="text-slate-400 hover:text-white text-lg">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="space-y-3.5 text-xs text-slate-300">
            <div class="bg-black/50 p-4 rounded-2xl border border-white/10 space-y-2">
                <p><strong class="text-slate-400">Building Block:</strong> <span class="text-white font-bold"><?= htmlspecialchars($event['building_block']) ?></span></p>
                <p><strong class="text-slate-400">Floor Level:</strong> <span class="text-cyan-300 font-bold"><?= htmlspecialchars($event['floor_level']) ?></span></p>
                <p><strong class="text-slate-400">Landmark:</strong> <span class="text-slate-200"><?= htmlspecialchars($event['landmark']) ?></span></p>
                <p><strong class="text-slate-400">Capacity:</strong> <span class="text-white font-mono"><?= $event['seating_capacity'] ?> Seats</span></p>
            </div>

            <!-- Facilities Badges -->
            <div>
                <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider block mb-2">Available Venue Facilities:</span>
                <div class="flex flex-wrap gap-2">
                    <?php foreach ($facilityList as $f): ?>
                        <span class="px-2.5 py-1 bg-emerald-950/80 text-emerald-300 rounded-lg text-xs font-bold border border-emerald-500/30 flex items-center gap-1.5">
                            <i class="fa-solid fa-check text-[10px] text-emerald-400"></i>
                            <span><?= htmlspecialchars($f) ?></span>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Directions Guide -->
            <div class="bg-indigo-950/20 border border-indigo-500/30 p-3.5 rounded-xl space-y-1">
                <span class="font-bold text-indigo-300 flex items-center gap-1.5">
                    <i class="fa-solid fa-diamond-turn-right"></i> Campus Walking Directions:
                </span>
                <p class="text-slate-300 text-[11px] leading-relaxed">
                    From the Main Campus Entrance / Quadrangle, proceed straight into <?= htmlspecialchars($event['building_block']) ?>. Take the main staircase or elevator to the <?= htmlspecialchars($event['floor_level']) ?>. Look for <?= htmlspecialchars($event['landmark']) ?>.
                </p>
            </div>
        </div>

        <button onclick="document.getElementById('venueFinderModal').classList.add('hidden')" 
                class="w-full py-2.5 btn-cyan-gradient rounded-xl text-xs font-black uppercase tracking-wider">
            Close Venue Guide
        </button>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Smooth scroll and pulse highlight for Track Progress deep link
    if (window.location.hash === '#competition-tracker') {
        const tracker = document.getElementById('competition-tracker');
        if (tracker) {
            setTimeout(() => {
                tracker.scrollIntoView({ behavior: 'smooth', block: 'center' });
                tracker.classList.add('ring-2', 'ring-cyan-400', 'ring-offset-4', 'ring-offset-[#070b16]');
                setTimeout(() => {
                    tracker.classList.remove('ring-2', 'ring-cyan-400', 'ring-offset-4', 'ring-offset-[#070b16]');
                }, 3000);
            }, 250);
        }
    }
});
</script>

<script>
function escapeEligHtml(str) {
    return String(str || '').replace(/[&<>"']/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s]));
}
function triggerEligibilityPopup() {
    const title = <?= json_encode($eventEligibility['title'] ?? 'Registration Not Available') ?>;
    const reason = <?= json_encode($eventEligibility['reason'] ?? '') ?>;
    const reqSummary = <?= json_encode($eventEligibility['requirement_summary'] ?? '') ?>;
    const stuProfile = <?= json_encode(trim(($eventEligibility['student_course'] ?? '') . ' - ' . ($eventEligibility['student_semester'] ?? ''))) ?>;

    if (typeof Swal !== 'undefined') {
        Swal.fire({
            icon: 'warning',
            title: title,
            html: `<div style="text-align:left;font-size:13px;line-height:1.6;color:#cbd5e1;">
                    <p style="margin-bottom:10px;color:#fecdd3;font-weight:600;">${escapeEligHtml(reason)}</p>
                    <div style="background:rgba(15,23,42,0.9);border:1px solid rgba(255,255,255,0.12);border-radius:12px;padding:12px;font-size:12px;">
                        <div><strong style="color:#67e8f9;">Event Eligibility:</strong> ${escapeEligHtml(reqSummary)}</div>
                        <div style="margin-top:4px;"><strong style="color:#c4b5fd;">Your Course &amp; Semester:</strong> ${escapeEligHtml(stuProfile)}</div>
                    </div>
                   </div>`,
            background: '#0c1224',
            color: '#f8fafc',
            confirmButtonColor: '#6366f1',
            confirmButtonText: 'OK'
        });
    } else {
        alert(title + '\n\n' + reason);
    }
}
<?php if (!empty($regEligibilityError)): ?>
document.addEventListener('DOMContentLoaded', triggerEligibilityPopup);
<?php endif; ?>
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
