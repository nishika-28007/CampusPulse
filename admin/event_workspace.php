<?php
// admin/event_workspace.php - Central Event Operations View
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/notification_helper.php';
checkAdminAuth();

$eventId = intval($_GET['id'] ?? 0);
$tab     = sanitize($_GET['tab'] ?? 'overview');
$error   = '';
$message = '';
$volOpeningError = '';
$message = '';

// Fetch Target Event Record from campus_events_db
$eventStmt = $pdo->prepare("
    SELECT e.*, c.club_name, v.venue_name, v.building_block, v.seating_capacity 
    FROM events e 
    JOIN clubs c ON e.club_id = c.id 
    JOIN venues v ON e.venue_id = v.id 
    WHERE e.id = ?
");
$eventStmt->execute([$eventId]);
$event = $eventStmt->fetch();

if (!$event) {
    setFlash('error', 'Event not found.');
    redirect(BASE_URL . '/admin/events.php');
}

$pageTitle = 'Workspace: ' . $event['title'];

// -------------------------------------------------------------
// POST HANDLERS FOR WORKSPACE ACTIONS
// -------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // 1. POST HANDLER: CRISIS BROADCAST & SINGLE SOURCE OF TRUTH VENUE/TIME UPDATE
    if ($action === 'create_broadcast') {
        $broadcastType = sanitize($_POST['broadcast_type'] ?? 'urgent_instruction');
        $title         = sanitize($_POST['title'] ?? '');
        $msgContent    = sanitize($_POST['message'] ?? '');
        $newVenueId    = intval($_POST['new_venue_id'] ?? 0);
        $newTime       = sanitize($_POST['new_time'] ?? '');

        $prevVal = '';
        $newVal  = '';

        if ($broadcastType === 'venue_change' && $newVenueId > 0) {
            $prevVal = $event['venue_name'];
            $vStmt = $pdo->prepare("SELECT venue_name FROM venues WHERE id = ?");
            $vStmt->execute([$newVenueId]);
            $newVal = $vStmt->fetchColumn();

            // SINGLE SOURCE OF TRUTH UPDATE: Update venue_id in events table
            $pdo->prepare("UPDATE events SET venue_id = ? WHERE id = ?")->execute([$newVenueId, $eventId]);
        } elseif ($broadcastType === 'time_change' && !empty($newTime)) {
            $dtCheck = validateAdminEventDateTime(
                (string)$event['event_date'],
                (string)$newTime,
                (string)$event['end_time'],
                !empty($event['is_special_schedule']),
                isAdmin()
            );
            if (!$dtCheck['valid']) {
                setFlash('error', $dtCheck['error']);
                redirect(BASE_URL . '/admin/event_workspace.php?id=' . $eventId . '&tab=broadcasts');
            }
            $newTime = $dtCheck['start_time'];
            $prevVal = $event['start_time'];
            $newVal  = $newTime;

            // SINGLE SOURCE OF TRUTH UPDATE: Update start_time in events table
            $pdo->prepare("UPDATE events SET start_time = ? WHERE id = ?")->execute([$newTime, $eventId]);
            notifyRegisteredStudentsScheduleChange($pdo, $event, [
                'id'         => $eventId,
                'title'      => $event['title'],
                'event_date' => $event['event_date'],
                'start_time' => $newTime,
                'end_time'   => $event['end_time'],
            ]);
        }

        // Insert Broadcast Log
        try {
            $insB = $pdo->prepare("
                INSERT INTO event_broadcasts (event_id, admin_id, broadcast_type, title, message, previous_value, new_value)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $insB->execute([$eventId, $_SESSION['user_id'], $broadcastType, $title, $msgContent, $prevVal, $newVal]);
        } catch (Exception $e) {}

        // Notify active registered students of the broadcast (time_change already calls notifyRegisteredStudentsScheduleChange)
        if ($broadcastType !== 'time_change') {
            $regUserStmt = $pdo->prepare("SELECT DISTINCT user_id FROM event_registrations WHERE event_id = ? AND is_deleted = 0 AND status NOT IN ('cancelled', 'expired')");
            $regUserStmt->execute([$eventId]);
            $bcTitle = ($title !== '' ? $title : "Event Update: {$event['title']}");
            $bcMsg   = ($msgContent !== '' ? $msgContent : "Important announcement for '{$event['title']}'.");
            foreach ($regUserStmt->fetchAll(PDO::FETCH_COLUMN) as $ruid) {
                notifySingleStudent(
                    $pdo,
                    (int)$ruid,
                    'event_broadcast',
                    $bcTitle,
                    $bcMsg,
                    BASE_URL . '/student/event_detail.php?id=' . $eventId,
                    $eventId
                );
            }
        }

        setFlash('success', 'Crisis broadcast published! Event record updated as single source of truth.');
        redirect(BASE_URL . '/admin/event_workspace.php?id=' . $eventId . '&tab=broadcasts');
    }

    // 2. POST HANDLER: SEAT PROMOTION / 15-MIN RECLAIM TRIGGER
    if ($action === 'trigger_seat_reclaim') {
        $regId = intval($_POST['registration_id'] ?? 0);
        $deadline = date('Y-m-d H:i:s', strtotime('+15 minutes'));

        $pdo->prepare("
            UPDATE event_registrations 
            SET confirmation_status = 'pending_confirmation', confirmation_deadline = ? 
            WHERE id = ?
        ")->execute([$deadline, $regId]);

        setFlash('success', '15-minute seat confirmation opportunity assigned to waitlisted student!');
        redirect(BASE_URL . '/admin/event_workspace.php?id=' . $eventId . '&tab=registrations');
    }

    // 2b. POST HANDLER: ACCEPT WAITLIST STUDENT (ONLY WHEN SEAT IS AVAILABLE)
    if ($action === 'accept_waitlist') {
        $regId = intval($_POST['registration_id'] ?? 0);
        if ($regId > 0) {
            $pdo->beginTransaction();
            try {
                $evLock = $pdo->prepare("SELECT id, title, max_seats FROM events WHERE id = ? FOR UPDATE");
                $evLock->execute([$eventId]);
                $lockedEv = $evLock->fetch(PDO::FETCH_ASSOC);

                $wlStmt = $pdo->prepare("
                    SELECT id, user_id, status, is_waitlist
                    FROM event_registrations
                    WHERE id = ? AND event_id = ? AND is_deleted = 0
                    LIMIT 1 FOR UPDATE
                ");
                $wlStmt->execute([$regId, $eventId]);
                $wlRow = $wlStmt->fetch(PDO::FETCH_ASSOC);

                $occStmt = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM event_registrations
                    WHERE event_id = ? AND is_deleted = 0 AND is_waitlist = 0 AND status IN ('registered', 'approved', 'checked_in')
                ");
                $occStmt->execute([$eventId]);
                $confirmedNow = (int)$occStmt->fetchColumn();
                $maxCap = (int)($lockedEv['max_seats'] ?? 0);

                if (!$wlRow || ($wlRow['status'] !== 'waitlisted' && empty($wlRow['is_waitlist']))) {
                    $pdo->rollBack();
                    setFlash('error', 'This waitlist entry is no longer pending.');
                } elseif ($confirmedNow >= $maxCap) {
                    $pdo->rollBack();
                    setFlash('error', "Cannot accept waitlist request: event is at full capacity ({$confirmedNow}/{$maxCap} seats). A confirmed seat must become available first.");
                } else {
                    $newPin = generatePassPin();
                    $upd = $pdo->prepare("
                        UPDATE event_registrations
                        SET status = 'registered',
                            is_waitlist = 0,
                            waitlist_position = 0,
                            confirmation_status = 'confirmed',
                            confirmation_deadline = NULL,
                            pass_pin = ?
                        WHERE id = ? AND event_id = ?
                    ");
                    $upd->execute([$newPin, $regId, $eventId]);
                    $pdo->commit();

                    notifySingleStudent(
                        $pdo,
                        (int)$wlRow['user_id'],
                        'waitlist_accepted',
                        "Waitlist Accepted: {$event['title']}",
                        "A seat opened up for '{$event['title']}' and your waitlist request was accepted! Your Digital Pass & Gate PIN (#{$newPin}) are now active.",
                        BASE_URL . '/student/event_detail.php?id=' . $eventId,
                        $eventId
                    );
                    setFlash('success', "Waitlist request accepted! Digital Pass & Gate PIN (#{$newPin}) activated and student notified.");
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Accept waitlist error: ' . $e->getMessage());
                setFlash('error', 'Failed to accept waitlist request.');
            }
        }
        redirect(BASE_URL . '/admin/event_workspace.php?id=' . $eventId . '&tab=waitlist');
    }

    // 2c. POST HANDLER: REJECT WAITLIST STUDENT
    if ($action === 'reject_waitlist') {
        $regId = intval($_POST['registration_id'] ?? 0);
        if ($regId > 0) {
            $wlStmt = $pdo->prepare("SELECT id, user_id, status, is_waitlist FROM event_registrations WHERE id = ? AND event_id = ? AND is_deleted = 0 LIMIT 1");
            $wlStmt->execute([$regId, $eventId]);
            $wlRow = $wlStmt->fetch(PDO::FETCH_ASSOC);

            if ($wlRow && ($wlRow['status'] === 'waitlisted' || !empty($wlRow['is_waitlist']))) {
                $pdo->prepare("
                    UPDATE event_registrations
                    SET status = 'cancelled',
                        is_waitlist = 0,
                        confirmation_status = 'expired',
                        confirmation_deadline = NULL
                    WHERE id = ? AND event_id = ?
                ")->execute([$regId, $eventId]);

                notifySingleStudent(
                    $pdo,
                    (int)$wlRow['user_id'],
                    'waitlist_rejected',
                    "Waitlist Update: {$event['title']}",
                    "Your waitlist request for '{$event['title']}' could not be accommodated as seats remain full.",
                    BASE_URL . '/student/events.php',
                    $eventId
                );
                setFlash('info', 'Waitlist request rejected and student notified.');
            }
        }
        redirect(BASE_URL . '/admin/event_workspace.php?id=' . $eventId . '&tab=waitlist');
    }

    // 2d. POST HANDLER: CANCEL CONFIRMED REGISTRATION (RELEASES SEAT)
    if ($action === 'cancel_registration') {
        $regId = intval($_POST['registration_id'] ?? 0);
        if ($regId > 0) {
            $pdo->prepare("
                UPDATE event_registrations
                SET status = 'cancelled', is_waitlist = 0, confirmation_status = 'none'
                WHERE id = ? AND event_id = ? AND status != 'checked_in'
            ")->execute([$regId, $eventId]);
            setFlash('success', 'Confirmed registration cancelled. Seat released and available for waitlist.');
        }
        redirect(BASE_URL . '/admin/event_workspace.php?id=' . $eventId . '&tab=registrations');
    }

    // 3. POST HANDLER: ADD MULTI-ROUND STAGE
    if ($action === 'add_round') {
        $roundName     = sanitize($_POST['round_name'] ?? '');
        $stageType     = sanitize($_POST['stage_type'] ?? 'round_1');
        $eventDatetime = sanitize($_POST['event_datetime'] ?? '');
        $venue         = sanitize($_POST['venue'] ?? '');
        $instructions  = sanitize($_POST['instructions'] ?? ($_POST['description'] ?? ''));
        $rules         = sanitize($_POST['rules'] ?? '');
        $passingScore  = intval($_POST['passing_score'] ?? 60);
        $maxScore      = intval($_POST['max_score'] ?? 100);

        // Calculate next round number
        $rStmt = $pdo->prepare("SELECT COUNT(*) FROM event_rounds WHERE event_id = ?");
        $rStmt->execute([$eventId]);
        $nextRNum = (int)$rStmt->fetchColumn() + 1;

        $insR = $pdo->prepare("
            INSERT INTO event_rounds (event_id, round_number, round_name, stage_type, event_datetime, venue, instructions, rules, passing_score, max_score)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insR->execute([$eventId, $nextRNum, $roundName, $stageType, $eventDatetime, $venue, $instructions, $rules, $passingScore, $maxScore]);
        $newRoundId = $pdo->lastInsertId();

        setFlash('success', "Stage #$nextRNum ($roundName) created successfully!");
        redirect(BASE_URL . '/admin/event_workspace.php?id=' . $eventId . '&tab=rounds&round_id=' . $newRoundId);
    }

    // 3b. POST HANDLER: EDIT MULTI-ROUND STAGE
    if ($action === 'edit_round') {
        $roundId       = intval($_POST['round_id'] ?? 0);
        $roundName     = sanitize($_POST['round_name'] ?? '');
        $stageType     = sanitize($_POST['stage_type'] ?? 'round_1');
        $eventDatetime = sanitize($_POST['event_datetime'] ?? '');
        $venue         = sanitize($_POST['venue'] ?? '');
        $instructions  = sanitize($_POST['instructions'] ?? ($_POST['description'] ?? ''));
        $rules         = sanitize($_POST['rules'] ?? '');
        $passingScore  = intval($_POST['passing_score'] ?? 60);
        $maxScore      = intval($_POST['max_score'] ?? 100);

        if ($roundId > 0 && !empty($roundName)) {
            $pdo->prepare("
                UPDATE event_rounds 
                SET round_name = ?, stage_type = ?, event_datetime = ?, venue = ?, instructions = ?, rules = ?, passing_score = ?, max_score = ?
                WHERE id = ? AND event_id = ?
            ")->execute([$roundName, $stageType, $eventDatetime, $venue, $instructions, $rules, $passingScore, $maxScore, $roundId, $eventId]);
            setFlash('success', "Stage details updated successfully.");
        }
        redirect(BASE_URL . '/admin/event_workspace.php?id=' . $eventId . '&tab=rounds&round_id=' . $roundId);
    }

    // 3c. POST HANDLER: DELETE MULTI-ROUND STAGE
    if ($action === 'delete_round') {
        $roundId = intval($_POST['round_id'] ?? 0);
        if ($roundId > 0) {
            $scoreCount = (int)$pdo->query("SELECT COUNT(*) FROM competition_qualifications WHERE round_id = $roundId")->fetchColumn();
            if ($scoreCount > 0) {
                setFlash('error', "Cannot delete round! It already contains $scoreCount evaluated participant score(s). Please clear scores first.");
            } else {
                $pdo->prepare("DELETE FROM event_rounds WHERE id = ? AND event_id = ?")->execute([$roundId, $eventId]);
                setFlash('success', 'Competition round removed successfully.');
            }
        }
        redirect(BASE_URL . '/admin/event_workspace.php?id=' . $eventId . '&tab=rounds');
    }

    // 4. POST HANDLER: SAVE ROUND SCORE
    if ($action === 'save_score') {
        $regId   = intval($_POST['registration_id'] ?? 0);
        $roundId = intval($_POST['round_id'] ?? 0);
        $score   = intval($_POST['score'] ?? 0);
        $feedback= sanitize($_POST['feedback'] ?? '');

        // Fetch round passing score
        $rStmt = $pdo->prepare("SELECT passing_score FROM event_rounds WHERE id = ?");
        $rStmt->execute([$roundId]);
        $passScore = (int)$rStmt->fetchColumn();

        $status = ($score >= $passScore) ? 'qualified' : 'eliminated';

        // Upsert competition_qualifications
        $chk = $pdo->prepare("SELECT id FROM competition_qualifications WHERE registration_id = ? AND round_id = ?");
        $chk->execute([$regId, $roundId]);
        $qId = $chk->fetchColumn();

        if ($qId) {
            $pdo->prepare("UPDATE competition_qualifications SET score = ?, feedback = ?, status = ? WHERE id = ?")->execute([$score, $feedback, $status, $qId]);
        } else {
            $pdo->prepare("INSERT INTO competition_qualifications (registration_id, round_id, score, feedback, status) VALUES (?, ?, ?, ?, ?)")->execute([$regId, $roundId, $score, $feedback, $status]);
        }

        setFlash('success', 'Participant score and qualification saved.');
        redirect(BASE_URL . '/admin/event_workspace.php?id=' . $eventId . '&tab=rounds&round_id=' . $roundId);
    }

    // 5. POST HANDLER: PUBLISH / UNPUBLISH ROUND PROGRESSION
    if ($action === 'publish_round') {
        $roundId = intval($_POST['round_id'] ?? 0);
        $pdo->prepare("UPDATE event_rounds SET is_published = 1 WHERE id = ? AND event_id = ?")->execute([$roundId, $eventId]);

        setFlash('success', 'Round results published! Qualified students can view updated journey.');
        redirect(BASE_URL . '/admin/event_workspace.php?id=' . $eventId . '&tab=rounds&round_id=' . $roundId);
    }

    if ($action === 'unpublish_round') {
        $roundId = intval($_POST['round_id'] ?? 0);
        $pdo->prepare("UPDATE event_rounds SET is_published = 0 WHERE id = ? AND event_id = ?")->execute([$roundId, $eventId]);

        setFlash('success', 'Round results unpublished to draft mode.');
        redirect(BASE_URL . '/admin/event_workspace.php?id=' . $eventId . '&tab=rounds&round_id=' . $roundId);
    }

    // 6. POST HANDLER: CREATE VOLUNTEER OPENING
    // 6. POST HANDLER: CREATE VOLUNTEER OPENING
    if ($action === 'create_volunteer_opening') {
        $roleTitle     = sanitize($_POST['role_title'] ?? '');
        $slots         = intval($_POST['slots_required'] ?? 5);
        $dutyDesc      = sanitize($_POST['duty_description'] ?? '');
        $reportingTime = sanitize($_POST['reporting_time'] ?? '');
        $endTime       = isset($_POST['end_time']) ? sanitize($_POST['end_time']) : null;

        if (empty($roleTitle)) {
            $volOpeningError = 'Role title is required.';
        } elseif ($slots <= 0) {
            $volOpeningError = 'Slots required must be greater than zero.';
        } else {
            $vtCheck = validateVolunteerOpeningTime($reportingTime, $event, $endTime, isAdmin());
            if (!$vtCheck['valid']) {
                $volOpeningError = $vtCheck['error'];
            } else {
                $pdo->prepare("
                    INSERT INTO volunteer_openings (event_id, role_title, slots_required, duty_description, reporting_time, status)
                    VALUES (?, ?, ?, ?, ?, 'open')
                ")->execute([$eventId, $roleTitle, $slots, $dutyDesc, $vtCheck['reporting_time']]);
                $newOpeningId = (int)$pdo->lastInsertId();

                $reportFormatted = date('h:i A', strtotime($vtCheck['reporting_time']));
                notifyAllStudents(
                    $pdo,
                    'volunteer_opening',
                    "Volunteer Opening: {$roleTitle}",
                    "New volunteer role for '{$event['title']}' ({$slots} slot(s), reporting at {$reportFormatted}). Apply now for duty & OD slip!",
                    BASE_URL . '/student/volunteer_od.php',
                    $newOpeningId
                );

                setFlash('success', 'Volunteer opening created!');
                redirect(BASE_URL . '/admin/event_workspace.php?id=' . $eventId . '&tab=volunteers');
            }
        }
        $tab = 'volunteers';
    }
    if (false) {
        $roleTitle    = sanitize($_POST['role_title'] ?? '');
        $slots        = intval($_POST['slots_required'] ?? 5);
        $dutyDesc     = sanitize($_POST['duty_description'] ?? '');
        $reportingTime= sanitize($_POST['reporting_time'] ?? '09:00:00');

        $pdo->prepare("
            INSERT INTO volunteer_openings (event_id, role_title, slots_required, duty_description, reporting_time, status)
            VALUES (?, ?, ?, ?, ?, 'open')
        ")->execute([$eventId, $roleTitle, $slots, $dutyDesc, $reportingTime]);

        // disabled legacy block
        redirect(BASE_URL . '/admin/event_workspace.php?id=' . $eventId . '&tab=volunteers');
    }

    // 7. POST HANDLER: VERIFY VOLUNTEER DUTY (OD SLIP GENERATION)
    if ($action === 'verify_volunteer_duty') {
        $appId  = intval($_POST['application_id'] ?? 0);
        $user_id = intval($_POST['user_id'] ?? 0);
        $odCode = generateOdRefCode($user_id);

        $pdo->prepare("
            UPDATE volunteer_applications 
            SET status = 'duty_completed', od_issued = 1, od_reference_code = ? 
            WHERE id = ?
        ")->execute([$odCode, $appId]);

        notifySingleStudent(
            $pdo,
            (int)$user_id,
            'volunteer_update',
            "Official OD Slip Issued! ({$odCode})",
            "Your volunteer duty for '{$event['title']}' is verified. Your OD slip ({$odCode}) is ready to print!",
            BASE_URL . '/student/volunteer_od.php',
            (int)$appId
        );

        setFlash('success', 'Volunteer duty verified! Official OD slip issued to student.');
        redirect(BASE_URL . '/admin/event_workspace.php?id=' . $eventId . '&tab=volunteers');
    }

    // 8. POST HANDLER: EVENT STATUS CHANGE
    if ($action === 'change_event_status') {
        $newStatus = sanitize($_POST['status'] ?? 'upcoming');
        $pdo->prepare("UPDATE events SET status = ? WHERE id = ?")->execute([$newStatus, $eventId]);
        setFlash('success', "Event status updated to '$newStatus'.");
        redirect(BASE_URL . '/admin/event_workspace.php?id=' . $eventId . '&tab=settings');
    }
}

// -------------------------------------------------------------
// FETCH DATA FOR WORKSPACE TABS
// -------------------------------------------------------------

// Registrations & Waitlist Data
$regStmt = $pdo->prepare("
    SELECT er.*, u.full_name, u.email, u.roll_number, u.department, u.semester 
    FROM event_registrations er 
    JOIN users u ON er.user_id = u.id 
    WHERE er.event_id = ? AND er.is_deleted = 0
    ORDER BY er.id DESC
");
$regStmt->execute([$eventId]);
$allEventRegistrations = $regStmt->fetchAll();

$registrations = [];
$waitlistedRegistrations = [];
$confirmedSeatsCount = 0;
foreach ($allEventRegistrations as $erRow) {
    $isWait = (($erRow['status'] ?? '') === 'waitlisted' || (!empty($erRow['is_waitlist']) && !in_array($erRow['status'] ?? '', ['cancelled', 'expired', 'registered', 'approved', 'checked_in'], true)));
    if ($isWait) {
        $waitlistedRegistrations[] = $erRow;
    } else {
        $registrations[] = $erRow;
        if (in_array($erRow['status'] ?? '', ['registered', 'approved', 'checked_in'], true) && empty($erRow['is_waitlist'])) {
            $confirmedSeatsCount++;
        }
    }
}
usort($waitlistedRegistrations, function ($a, $b) {
    $pa = (int)($a['waitlist_position'] ?? 0);
    $pb = (int)($b['waitlist_position'] ?? 0);
    if ($pa !== $pb) return $pa <=> $pb;
    return (int)$a['id'] <=> (int)$b['id'];
});
$availableSeatsCount = max(0, (int)$event['max_seats'] - $confirmedSeatsCount);

// Multi-Round Data
$roundsStmt = $pdo->prepare("SELECT * FROM event_rounds WHERE event_id = ? ORDER BY round_number ASC");
$roundsStmt->execute([$eventId]);
$rounds = $roundsStmt->fetchAll();

// Volunteer Data
$volOpenings = $pdo->prepare("SELECT * FROM volunteer_openings WHERE event_id = ? ORDER BY id DESC");
$volOpenings->execute([$eventId]);
$openings = $volOpenings->fetchAll();

$volApps = $pdo->prepare("
    SELECT va.*, vo.role_title, u.full_name, u.roll_number, u.department 
    FROM volunteer_applications va 
    JOIN volunteer_openings vo ON va.opening_id = vo.id 
    JOIN users u ON va.user_id = u.id 
    WHERE va.event_id = ? 
    ORDER BY va.id DESC
");
$volApps->execute([$eventId]);
$applications = $volApps->fetchAll();

// Crisis Broadcast Data
try {
    $broadcastsStmt = $pdo->prepare("SELECT b.*, u.full_name as admin_name FROM event_broadcasts b JOIN users u ON b.admin_id = u.id WHERE b.event_id = ? ORDER BY b.id DESC");
    $broadcastsStmt->execute([$eventId]);
    $broadcasts = $broadcastsStmt->fetchAll();
} catch (Exception $e) { $broadcasts = []; }

// Support Queries Data
$ticketsStmt = $pdo->prepare("SELECT st.*, u.full_name, u.roll_number FROM support_tickets st JOIN users u ON st.user_id = u.id WHERE st.event_id = ? ORDER BY st.id DESC");
$ticketsStmt->execute([$eventId]);
$tickets = $ticketsStmt->fetchAll();

// Venues for broadcast change dropdown
$allVenues = $pdo->query("SELECT id, venue_name FROM venues ORDER BY venue_name ASC")->fetchAll();

include_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="space-y-8">
    <?php if (!empty($volOpeningError)): ?>
        <div class="p-4 rounded-2xl text-xs font-bold flex items-center gap-3 border shadow-lg bg-rose-950/90 text-rose-300 border-rose-500/30">
            <i class="fa-solid fa-circle-exclamation text-rose-400 text-base"></i>
            <span><?= htmlspecialchars($volOpeningError) ?></span>
        </div>
    <?php endif; ?>
    
    <!-- WORKSPACE BANNER HEADER -->
    <div class="bg-[#0c1224] rounded-3xl overflow-hidden border border-white/10 p-6 sm:p-8 relative">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
            <div class="space-y-2 max-w-3xl">
                <div class="flex items-center gap-3">
                    <span class="px-3 py-1 rounded-full text-xs font-mono font-bold bg-cyan-500/10 text-cyan-300 border border-cyan-500/30 uppercase">
                        WORKSPACE #<?= $event['id'] ?> &bull; <?= htmlspecialchars($event['event_type']) ?>
                    </span>
                    <span class="px-3 py-1 rounded-full text-xs font-mono font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                        Status: <?= ucfirst($event['status']) ?>
                    </span>
                </div>

                <h1 class="text-3xl font-black text-white font-heading tracking-tight"><?= htmlspecialchars($event['title']) ?></h1>
                <p class="text-xs sm:text-sm text-slate-400 leading-relaxed"><?= htmlspecialchars($event['description']) ?></p>

                <div class="flex flex-wrap items-center gap-4 text-xs font-mono text-slate-300 pt-1">
                    <span>📍 Venue: <strong><?= htmlspecialchars($event['venue_name']) ?></strong></span>
                    <span>🏛️ Organised by: <strong><?= htmlspecialchars($event['club_name']) ?></strong></span>
                    <span>📅 Date: <strong><?= date('d M Y', strtotime($event['event_date'])) ?></strong></span>
                </div>
            </div>

            <!-- Quick Stats -->
            <div class="flex items-center gap-3 shrink-0">
                <div class="p-4 rounded-2xl bg-[#070b16] border border-white/10 text-center min-w-[100px]">
                    <div class="text-2xl font-black text-cyan-400 font-mono"><?= count($registrations) ?></div>
                    <div class="text-[10px] text-slate-400 font-mono uppercase">Registrations</div>
                </div>
                <div class="p-4 rounded-2xl bg-[#070b16] border border-white/10 text-center min-w-[100px]">
                    <div class="text-2xl font-black text-amber-400 font-mono"><?= count($rounds) ?></div>
                    <div class="text-[10px] text-slate-400 font-mono uppercase">Stages/Rounds</div>
                </div>
            </div>
        </div>
    </div>

    <!-- WORKSPACE NAVIGATION TABS (7 Operational Modules) -->
    <div class="flex items-center gap-2 border-b border-white/10 pb-3 overflow-x-auto">
        <a href="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=overview" 
           class="px-4 py-2.5 rounded-xl text-xs font-bold whitespace-nowrap transition-all flex items-center gap-2 <?= $tab === 'overview' ? 'bg-gradient-to-r from-cyan-500 to-blue-600 text-slate-950 font-black shadow-lg shadow-cyan-500/20' : 'bg-white/5 text-slate-400 hover:text-white' ?>">
            <i class="fa-solid fa-chart-pie"></i> Overview & Metrics
        </a>

        <a href="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=registrations" 
           class="px-4 py-2.5 rounded-xl text-xs font-bold whitespace-nowrap transition-all flex items-center gap-2 <?= $tab === 'registrations' ? 'bg-gradient-to-r from-cyan-500 to-blue-600 text-slate-950 font-black shadow-lg shadow-cyan-500/20' : 'bg-white/5 text-slate-400 hover:text-white' ?>">
            <i class="fa-solid fa-ticket"></i> Registrations (<?= $confirmedSeatsCount ?>)
        </a>

        <a href="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=waitlist" 
           class="px-4 py-2.5 rounded-xl text-xs font-bold whitespace-nowrap transition-all flex items-center gap-2 <?= $tab === 'waitlist' ? 'bg-gradient-to-r from-amber-400 to-orange-500 text-slate-950 font-black shadow-lg shadow-amber-500/25' : 'bg-white/5 text-amber-300 hover:text-white border border-amber-500/25' ?>">
            <i class="fa-solid fa-user-clock"></i> Waitlist (<?= count($waitlistedRegistrations) ?>)
        </a>

        <a href="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=rounds" 
           class="px-4 py-2.5 rounded-xl text-xs font-bold whitespace-nowrap transition-all flex items-center gap-2 <?= $tab === 'rounds' ? 'bg-gradient-to-r from-cyan-500 to-blue-600 text-slate-950 font-black shadow-lg shadow-cyan-500/20' : 'bg-white/5 text-slate-400 hover:text-white' ?>">
            <i class="fa-solid fa-trophy"></i> Multi-Rounds (<?= count($rounds) ?>)
        </a>

        <a href="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=volunteers" 
           class="px-4 py-2.5 rounded-xl text-xs font-bold whitespace-nowrap transition-all flex items-center gap-2 <?= $tab === 'volunteers' ? 'bg-gradient-to-r from-cyan-500 to-blue-600 text-slate-950 font-black shadow-lg shadow-cyan-500/20' : 'bg-white/5 text-slate-400 hover:text-white' ?>">
            <i class="fa-solid fa-user-gear"></i> Volunteers & OD (<?= count($applications) ?>)
        </a>

        <a href="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=broadcasts" 
           class="px-4 py-2.5 rounded-xl text-xs font-bold whitespace-nowrap transition-all flex items-center gap-2 <?= $tab === 'broadcasts' ? 'bg-gradient-to-r from-cyan-500 to-blue-600 text-slate-950 font-black shadow-lg shadow-cyan-500/20' : 'bg-white/5 text-slate-400 hover:text-white' ?>">
            <i class="fa-solid fa-triangle-exclamation text-amber-400"></i> Crisis Broadcasts (<?= count($broadcasts) ?>)
        </a>

        <a href="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=support" 
           class="px-4 py-2.5 rounded-xl text-xs font-bold whitespace-nowrap transition-all flex items-center gap-2 <?= $tab === 'support' ? 'bg-gradient-to-r from-cyan-500 to-blue-600 text-slate-950 font-black shadow-lg shadow-cyan-500/20' : 'bg-white/5 text-slate-400 hover:text-white' ?>">
            <i class="fa-solid fa-headset"></i> Support Queries (<?= count($tickets) ?>)
        </a>

        <a href="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=settings" 
           class="px-4 py-2.5 rounded-xl text-xs font-bold whitespace-nowrap transition-all flex items-center gap-2 <?= $tab === 'settings' ? 'bg-gradient-to-r from-cyan-500 to-blue-600 text-slate-950 font-black shadow-lg shadow-cyan-500/20' : 'bg-white/5 text-slate-400 hover:text-white' ?>">
            <i class="fa-solid fa-sliders"></i> Event Settings
        </a>
    </div>

    <!-- TAB CONTENT DISPLAY -->

    <!-- TAB 1: OVERVIEW & FUNNEL -->
    <?php if ($tab === 'overview'): ?>
        <div class="space-y-6">
            <div class="bg-[#0c1224] p-8 rounded-3xl border border-white/10 space-y-6">
                <h3 class="text-lg font-black text-white font-heading flex items-center gap-2">
                    <i class="fa-solid fa-chart-line text-cyan-400"></i> Operational Analytics & Progression Funnel
                </h3>

                <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                    <div class="p-5 rounded-2xl bg-[#070b16] border border-white/10 space-y-1">
                        <div class="text-[10px] text-slate-400 font-mono uppercase">1. Total Registered</div>
                        <div class="text-2xl font-black text-white font-mono"><?= count($registrations) ?></div>
                        <div class="text-[11px] text-slate-500">Passes Issued</div>
                    </div>
                    <div class="p-5 rounded-2xl bg-[#070b16] border border-white/10 space-y-1">
                        <div class="text-[10px] text-slate-400 font-mono uppercase">2. Capacity Limit</div>
                        <div class="text-2xl font-black text-cyan-300 font-mono"><?= $event['max_seats'] ?></div>
                        <div class="text-[11px] text-cyan-400">Max Seating Capacity</div>
                    </div>
                    <div class="p-5 rounded-2xl bg-[#070b16] border border-white/10 space-y-1">
                        <div class="text-[10px] text-slate-400 font-mono uppercase">3. Configured Stages</div>
                        <div class="text-2xl font-black text-amber-400 font-mono"><?= count($rounds) ?></div>
                        <div class="text-[11px] text-amber-300/80">Multi-Round Pipeline</div>
                    </div>
                    <div class="p-5 rounded-2xl bg-[#070b16] border border-white/10 space-y-1">
                        <div class="text-[10px] text-slate-400 font-mono uppercase">4. Volunteers On Duty</div>
                        <div class="text-2xl font-black text-emerald-400 font-mono"><?= count($applications) ?></div>
                        <div class="text-[11px] text-emerald-300/80">Duty Roster</div>
                    </div>
                </div>
            </div>
        </div>

    <!-- TAB 2: REGISTRATIONS ROSTER -->
    <?php elseif ($tab === 'registrations'): ?>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h3 class="text-lg font-black text-white font-heading">Confirmed Participant Roster</h3>
                <div class="flex items-center gap-3 text-xs font-mono">
                    <span class="px-3 py-1 rounded-xl bg-white/5 border border-white/10 text-slate-200">
                        Confirmed: <strong class="text-white"><?= $confirmedSeatsCount ?> / <?= (int)$event['max_seats'] ?></strong>
                    </span>
                    <span class="px-3 py-1 rounded-xl <?= $availableSeatsCount > 0 ? 'bg-emerald-500/15 text-emerald-300 border border-emerald-500/35' : 'bg-rose-500/15 text-rose-300 border border-rose-500/35' ?>">
                        Available: <strong><?= $availableSeatsCount ?></strong>
                    </span>
                </div>
            </div>

            <?php if ($availableSeatsCount > 0 && count($waitlistedRegistrations) > 0): ?>
                <div class="p-4 rounded-2xl bg-emerald-950/40 border border-emerald-400/40 flex flex-wrap items-center justify-between gap-3">
                    <div class="text-xs text-emerald-100">
                        <strong class="text-emerald-300 font-black"><i class="fa-solid fa-circle-check mr-1"></i> <?= $availableSeatsCount ?> seat<?= $availableSeatsCount === 1 ? '' : 's' ?> available</strong>
                        &bull; <?= count($waitlistedRegistrations) ?> student<?= count($waitlistedRegistrations) === 1 ? '' : 's' ?> currently waiting in the Pending Waitlist.
                    </div>
                    <a href="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=waitlist" class="px-4 py-2 rounded-xl bg-amber-400 hover:bg-amber-300 text-slate-950 font-black text-xs transition-all">
                        Review Waitlist (<?= count($waitlistedRegistrations) ?>) &rarr;
                    </a>
                </div>
            <?php endif; ?>

            <div class="admin-table-card" data-page-size="8">
                <div class="admin-table-wrapper">
                    <table class="admin-table min-w-[950px]">
                        <thead class="bg-[#070b16] text-slate-400 font-mono text-[10px] uppercase border-b border-white/10">
                            <tr>
                                <th class="p-4">Student</th>
                                <th class="p-4">Roll Number</th>
                                <th class="p-4">Department</th>
                                <th class="p-4">Pass PIN</th>
                                <th class="p-4">Status</th>
                                <th class="p-4">Registered At</th>
                                <th class="p-4 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/5">
                            <?php if (empty($registrations)): ?>
                                <tr><td colspan="7" class="p-8 text-center text-slate-400 text-xs">No confirmed participant registrations yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($registrations as $r): ?>
                                    <tr class="hover:bg-white/[0.02]">
                                        <td class="p-4 font-bold text-white"><?= htmlspecialchars($r['full_name']) ?><br><span class="text-[11px] text-slate-400 font-normal"><?= htmlspecialchars($r['email']) ?></span></td>
                                        <td class="p-4 font-mono text-cyan-300"><?= htmlspecialchars($r['roll_number']) ?></td>
                                        <td class="p-4 text-slate-300"><?= htmlspecialchars($r['department']) ?> (Sem <?= htmlspecialchars($r['semester']) ?>)</td>
                                        <td class="p-4 font-mono font-bold text-emerald-400">#<?= htmlspecialchars($r['pass_pin']) ?></td>
                                        <td class="p-4">
                                            <span class="px-2.5 py-1 rounded-full text-[10px] font-mono font-bold <?= $r['status'] === 'checked_in' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : ($r['status'] === 'cancelled' ? 'bg-rose-500/20 text-rose-300 border border-rose-500/30' : 'bg-cyan-500/20 text-cyan-300 border border-cyan-500/30') ?>">
                                                <?= ucfirst($r['status']) ?>
                                            </span>
                                        </td>
                                        <td class="p-4 font-mono text-[11px] text-slate-300">
                                            <?= !empty($r['registered_at']) ? date('d M Y, h:i A', strtotime($r['registered_at'])) : '-' ?>
                                        </td>
                                        <td class="p-4 text-right">
                                            <?php if ($r['status'] !== 'checked_in' && $r['status'] !== 'cancelled'): ?>
                                                <form action="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=registrations" method="POST" class="inline" onsubmit="return confirm('Cancel this confirmed seat and release it?');">
                                                    <input type="hidden" name="action" value="cancel_registration">
                                                    <input type="hidden" name="registration_id" value="<?= $r['id'] ?>">
                                                    <button type="submit" class="px-3 py-1.5 rounded-lg bg-rose-500/15 hover:bg-rose-500/25 text-rose-300 border border-rose-500/30 text-[11px] font-bold transition-all cursor-pointer">
                                                        Cancel Seat
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-xs text-slate-500 font-mono">-</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="admin-table-footer-bar">
                    <div>
                        Showing <strong class="text-white font-bold"><?= count($registrations) === 0 ? 0 : 1 ?></strong> to <strong class="text-white font-bold"><?= min(count($registrations), 8) ?></strong> of <strong class="text-purple-300 font-bold"><?= count($registrations) ?></strong> registrations
                    </div>
                    <div class="flex items-center gap-1.5 admin-pagination-container">
                        <button type="button" class="admin-pagination-btn disabled" title="Previous Page" disabled>&lsaquo;</button>
                        <button type="button" class="admin-pagination-btn active">1</button>
                        <button type="button" class="admin-pagination-btn <?= count($registrations) > 8 ? '' : 'disabled' ?>" title="Page 2" <?= count($registrations) > 8 ? '' : 'disabled' ?>>2</button>
                        <button type="button" class="admin-pagination-btn <?= count($registrations) > 8 ? '' : 'disabled' ?>" title="Next Page" <?= count($registrations) > 8 ? '' : 'disabled' ?>>&rsaquo;</button>
                    </div>
                </div>
            </div>
        </div>

    <!-- TAB 2B: WAITLIST MANAGEMENT SECTION -->
    <?php elseif ($tab === 'waitlist'): ?>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="text-lg font-black text-white font-heading">Event Waitlist Management</h3>
                    <p class="text-xs text-slate-400">Accept waiting students only when confirmed seats are available, or reject pending requests.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-xs font-mono">
                    <span class="px-3 py-1.5 rounded-xl bg-white/5 border border-white/10 text-slate-200">
                        Capacity: <strong class="text-white"><?= (int)$event['max_seats'] ?></strong>
                    </span>
                    <span class="px-3 py-1.5 rounded-xl bg-indigo-500/15 border border-indigo-500/35 text-indigo-200">
                        Confirmed: <strong><?= $confirmedSeatsCount ?></strong>
                    </span>
                    <span class="px-3 py-1.5 rounded-xl <?= $availableSeatsCount > 0 ? 'bg-emerald-500/15 border border-emerald-500/40 text-emerald-300' : 'bg-rose-500/15 border border-rose-500/40 text-rose-300' ?>">
                        Available Seats: <strong><?= $availableSeatsCount ?></strong>
                    </span>
                    <span class="px-3 py-1.5 rounded-xl bg-amber-500/15 border border-amber-500/40 text-amber-300">
                        Pending Waitlist: <strong><?= count($waitlistedRegistrations) ?></strong>
                    </span>
                </div>
            </div>

            <?php if ($availableSeatsCount > 0 && count($waitlistedRegistrations) > 0): ?>
                <div class="p-4 rounded-2xl bg-emerald-950/45 border border-emerald-400/45 flex items-center gap-3 text-xs text-emerald-100">
                    <i class="fa-solid fa-circle-check text-emerald-400 text-base shrink-0"></i>
                    <span><strong class="text-emerald-300"><?= $availableSeatsCount ?> available seat<?= $availableSeatsCount === 1 ? '' : 's' ?></strong> detected! You can now accept waiting student(s) below to activate their Digital Pass and Gate PIN.</span>
                </div>
            <?php elseif ($availableSeatsCount === 0 && count($waitlistedRegistrations) > 0): ?>
                <div class="p-4 rounded-2xl bg-amber-950/40 border border-amber-500/40 flex items-center gap-3 text-xs text-amber-100">
                    <i class="fa-solid fa-triangle-exclamation text-amber-400 text-base shrink-0"></i>
                    <span>Event is currently at full capacity (<strong><?= $confirmedSeatsCount ?> / <?= (int)$event['max_seats'] ?></strong>). Accept buttons remain disabled until a confirmed student cancels or event capacity is increased.</span>
                </div>
            <?php endif; ?>

            <div class="admin-table-card" data-page-size="8">
                <div class="admin-table-header-bar">
                    <div class="flex items-center gap-2">
                        <i class="fa-solid fa-user-clock text-amber-400"></i>
                        <span class="font-extrabold text-white text-xs uppercase tracking-wider">Pending Waitlist Queue</span>
                    </div>
                    <span class="text-[11px] font-mono text-amber-300"><?= count($waitlistedRegistrations) ?> Waiting</span>
                </div>
                <div class="admin-table-wrapper">
                    <table class="admin-table min-w-[900px]">
                        <thead>
                            <tr>
                                <th class="w-12 text-center">#</th>
                                <th>Student Name &amp; Email</th>
                                <th>Course</th>
                                <th>Semester</th>
                                <th>Request Date</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($waitlistedRegistrations)): ?>
                                <tr>
                                    <td colspan="6" class="p-8 text-center text-slate-400 text-xs">
                                        No students are currently waiting on the waitlist for this event.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($waitlistedRegistrations as $wIdx => $wr): ?>
                                    <tr>
                                        <td class="text-center font-mono font-bold text-amber-300 text-xs">#<?= $wIdx + 1 ?></td>
                                        <td>
                                            <strong class="text-white block text-xs"><?= htmlspecialchars($wr['full_name']) ?></strong>
                                            <span class="text-[11px] text-slate-300 font-mono block"><?= htmlspecialchars($wr['email']) ?></span>
                                        </td>
                                        <td class="text-xs text-slate-200 font-semibold"><?= htmlspecialchars($wr['department'] ?? 'N/A') ?></td>
                                        <td class="text-xs text-slate-200 font-mono"><?= htmlspecialchars($wr['semester'] ?? 'N/A') ?></td>
                                        <td class="text-xs text-slate-300 font-mono">
                                            <?= !empty($wr['registered_at']) ? date('d M Y, h:i A', strtotime($wr['registered_at'])) : '-' ?>
                                        </td>
                                        <td class="text-center whitespace-nowrap">
                                            <div class="inline-flex items-center gap-2">
                                                <form action="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=waitlist" method="POST" class="inline m-0">
                                                    <input type="hidden" name="action" value="accept_waitlist">
                                                    <input type="hidden" name="registration_id" value="<?= (int)$wr['id'] ?>">
                                                    <button type="submit"
                                                            <?= $availableSeatsCount > 0 ? '' : 'disabled' ?>
                                                            title="<?= $availableSeatsCount > 0 ? 'Accept and activate Digital Pass' : 'No available seat' ?>"
                                                            class="px-3.5 py-1.5 rounded-lg text-xs font-black transition-all <?= $availableSeatsCount > 0 ? 'bg-emerald-500 hover:bg-emerald-400 text-slate-950 cursor-pointer shadow-md shadow-emerald-500/20' : 'bg-slate-800 text-slate-500 border border-white/10 cursor-not-allowed opacity-60' ?>">
                                                        <i class="fa-solid fa-check mr-1"></i> Accept
                                                    </button>
                                                </form>
                                                <form action="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=waitlist" method="POST" class="inline m-0" onsubmit="return confirm('Reject waitlist request for <?= addslashes(htmlspecialchars($wr['full_name'])) ?>?');">
                                                    <input type="hidden" name="action" value="reject_waitlist">
                                                    <input type="hidden" name="registration_id" value="<?= (int)$wr['id'] ?>">
                                                    <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-rose-500/20 hover:bg-rose-500 text-rose-200 hover:text-white border border-rose-500/40 text-xs font-bold transition-all cursor-pointer">
                                                        <i class="fa-solid fa-xmark mr-1"></i> Reject
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="admin-table-footer-bar">
                    <div>
                        Showing <strong class="text-white font-bold"><?= count($waitlistedRegistrations) === 0 ? 0 : 1 ?></strong> to <strong class="text-white font-bold"><?= min(count($waitlistedRegistrations), 8) ?></strong> of <strong class="text-purple-300 font-bold"><?= count($waitlistedRegistrations) ?></strong> waitlisted entries
                    </div>
                    <div class="flex items-center gap-1.5 admin-pagination-container">
                        <button type="button" class="admin-pagination-btn disabled" disabled>&lsaquo;</button>
                        <button type="button" class="admin-pagination-btn active">1</button>
                        <button type="button" class="admin-pagination-btn disabled" disabled>&rsaquo;</button>
                    </div>
                </div>
            </div>
        </div>

    <!-- TAB 3: MULTI-ROUND COMPETITION MANAGER -->
    <?php elseif ($tab === 'rounds'): 
        // Calculate round metrics for overview ribbon
        $totalRoundsCount     = count($rounds);
        $publishedRoundsCount = 0;
        $draftRoundsCount     = 0;
        foreach ($rounds as $r) {
            if (!empty($r['is_published'])) {
                $publishedRoundsCount++;
            } else {
                $draftRoundsCount++;
            }
        }
        $totalParticipantsCount = count($registrations);
        $validRoundIds = array_map('intval', array_column($rounds, 'id'));
        $requestedRoundId = intval($_GET['round_id'] ?? 0);
        $selectedRoundId = in_array($requestedRoundId, $validRoundIds) ? $requestedRoundId : ($validRoundIds[0] ?? 0);
    ?>
        <div class="space-y-6">

            <!-- 1. COMPACT EVENT OVERVIEW SECTION -->
            <div class="bg-[#0c1224] p-5 sm:p-6 rounded-3xl border border-purple-500/30 shadow-2xl relative overflow-hidden space-y-4">
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                    <div class="space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-purple-500/15 text-purple-300 border border-purple-500/30 uppercase tracking-wider">
                                <i class="fa-solid fa-trophy mr-1 text-purple-400"></i> <?= htmlspecialchars($event['event_type']) ?>
                            </span>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold <?= $event['status'] === 'completed' ? 'bg-slate-500/20 text-slate-300 border border-slate-500/30' : ($event['status'] === 'ongoing' ? 'bg-amber-500/20 text-amber-300 border border-amber-500/30' : 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30') ?>">
                                Status: <?= ucfirst($event['status']) ?>
                            </span>
                            <span class="text-slate-400 text-xs font-mono">Workspace #<?= $event['id'] ?></span>
                        </div>
                        <h2 class="text-2xl sm:text-3xl font-black text-white font-heading tracking-tight"><?= htmlspecialchars($event['title']) ?></h2>
                        <div class="text-xs text-slate-300 font-mono flex flex-wrap items-center gap-3">
                            <span><i class="fa-solid fa-location-dot text-purple-400 mr-1.5"></i>Venue: <strong><?= htmlspecialchars($event['venue_name']) ?></strong></span>
                            <span><i class="fa-solid fa-people-group text-purple-400 mr-1.5"></i>Organised by: <strong><?= htmlspecialchars($event['club_name']) ?></strong></span>
                            <span><i class="fa-solid fa-calendar-day text-purple-400 mr-1.5"></i>Date: <strong><?= date('d M Y', strtotime($event['event_date'])) ?></strong></span>
                        </div>
                    </div>

                    <div class="flex items-center gap-3 shrink-0">
                        <button type="button" onclick="document.getElementById('create-round-modal').classList.remove('hidden')" class="px-5 py-3 rounded-xl bg-gradient-to-r from-purple-600 via-indigo-600 to-violet-600 hover:from-purple-500 hover:to-indigo-500 text-white font-black text-xs shadow-lg shadow-purple-600/30 flex items-center gap-2 transition-all cursor-pointer">
                            <i class="fa-solid fa-circle-plus text-sm"></i>
                            <span>+ Create New Round</span>
                        </button>
                    </div>
                </div>

                <!-- Metrics Ribbon -->
                <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 pt-3 border-t border-white/10">
                    <div class="p-3.5 rounded-xl bg-[#070b16] border border-white/5 space-y-0.5">
                        <div class="text-[10px] text-slate-400 font-mono uppercase font-bold">Total Registered</div>
                        <div class="text-2xl font-black text-cyan-400 font-mono"><?= $totalParticipantsCount ?></div>
                        <div class="text-[11px] text-slate-500">Participants</div>
                    </div>
                    <div class="p-3.5 rounded-xl bg-[#070b16] border border-white/5 space-y-0.5">
                        <div class="text-[10px] text-slate-400 font-mono uppercase font-bold">Total Rounds</div>
                        <div class="text-2xl font-black text-purple-300 font-mono"><?= $totalRoundsCount ?></div>
                        <div class="text-[11px] text-slate-500">Configured Stages</div>
                    </div>
                    <div class="p-3.5 rounded-xl bg-[#070b16] border border-white/5 space-y-0.5">
                        <div class="text-[10px] text-slate-400 font-mono uppercase font-bold">Published Rounds</div>
                        <div class="text-2xl font-black text-emerald-400 font-mono"><?= $publishedRoundsCount ?></div>
                        <div class="text-[11px] text-emerald-400/70">Results Live</div>
                    </div>
                    <div class="p-3.5 rounded-xl bg-[#070b16] border border-white/5 space-y-0.5">
                        <div class="text-[10px] text-slate-400 font-mono uppercase font-bold">Draft / Unpublished</div>
                        <div class="text-2xl font-black text-amber-400 font-mono"><?= $draftRoundsCount ?></div>
                        <div class="text-[11px] text-amber-400/70">In Evaluation</div>
                    </div>
                    <div class="p-3.5 rounded-xl bg-[#070b16] border border-white/5 space-y-0.5 col-span-2 sm:col-span-1">
                        <div class="text-[10px] text-slate-400 font-mono uppercase font-bold">Event Status</div>
                        <div class="text-2xl font-black text-white font-mono"><?= ucfirst($event['status']) ?></div>
                        <div class="text-[11px] text-slate-500">Lifecycle State</div>
                    </div>
                </div>
            </div>

            <!-- 2. HORIZONTAL ROUND-SELECTION TABS -->
            <div class="space-y-3">
                <div class="flex items-center justify-between gap-4">
                    <div class="flex items-center gap-2">
                        <h3 class="text-xs sm:text-sm font-black text-white uppercase tracking-wider font-heading flex items-center gap-2">
                            <i class="fa-solid fa-layer-group text-purple-400"></i> Competition Stages &amp; Score Sheets
                        </h3>
                        <span class="text-xs text-purple-300/80 font-mono">(<?= $totalRoundsCount ?> <?= $totalRoundsCount === 1 ? 'Stage' : 'Stages' ?>)</span>
                    </div>
                    <span class="text-[11px] text-slate-400 font-mono hidden md:inline">Select a round tab to view only its score sheet</span>
                </div>

                <!-- Horizontal Scrolling Tab Bar -->
                <div class="p-2 rounded-2xl bg-[#0a0c1b] border border-purple-500/20 shadow-lg">
                    <div class="flex items-center gap-2 overflow-x-auto pb-1 pt-1 px-1 scrollbar-thin" id="roundTabsScrollContainer">
                        <?php if (empty($rounds)): ?>
                            <span class="text-xs text-slate-500 py-2 px-3 italic">No rounds configured yet. Create Round 1 to start.</span>
                        <?php else: ?>
                            <?php foreach ($rounds as $rnd): 
                                $isActive = ($rnd['id'] == $selectedRoundId);
                                $isPub = ((int)$rnd['is_published'] === 1);
                                $rTime = strtotime($rnd['event_datetime'] ?? '');
                                $isUpcoming = (!$isPub && $rTime && $rTime > time());
                            ?>
                                <button type="button" 
                                        onclick="switchRoundTab(<?= $rnd['id'] ?>)"
                                        id="round-tab-btn-<?= $rnd['id'] ?>"
                                        data-round-id="<?= $rnd['id'] ?>"
                                        class="round-tab-btn px-4 py-2.5 rounded-xl text-xs font-bold whitespace-nowrap transition-all duration-200 flex items-center gap-2.5 border shrink-0 <?= $isActive ? 'active bg-gradient-to-r from-purple-600 via-indigo-600 to-violet-600 text-white border-purple-400/80 shadow-lg shadow-purple-600/35 font-black ring-2 ring-purple-400/30' : 'bg-[#0f1128] text-slate-300 hover:text-white hover:bg-purple-950/50 border-white/10 hover:border-purple-500/40' ?>">
                                    <span class="font-mono text-xs">Round <?= $rnd['round_number'] ?></span>
                                    <span class="text-slate-200 font-medium max-w-[150px] truncate hidden sm:inline"><?= htmlspecialchars($rnd['round_name']) ?></span>
                                    <?php if ($isPub): ?>
                                        <span class="px-2 py-0.5 rounded-full text-[9px] font-mono font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                                            <i class="fa-solid fa-circle-check text-[8px] mr-0.5"></i>Published
                                        </span>
                                    <?php elseif ($isUpcoming): ?>
                                        <span class="px-2 py-0.5 rounded-full text-[9px] font-mono font-bold bg-cyan-500/20 text-cyan-300 border border-cyan-500/30">
                                            <i class="fa-solid fa-clock text-[8px] mr-0.5"></i>Upcoming
                                        </span>
                                    <?php else: ?>
                                        <span class="px-2 py-0.5 rounded-full text-[9px] font-mono font-bold bg-amber-500/20 text-amber-300 border border-amber-500/30">
                                            <i class="fa-regular fa-clock text-[8px] mr-0.5"></i>Draft
                                        </span>
                                    <?php endif; ?>
                                </button>
                            <?php endforeach; ?>
                        <?php endif; ?>

                        <!-- Accessible + Create Round Tab Button -->
                        <button type="button" 
                                onclick="document.getElementById('create-round-modal').classList.remove('hidden')" 
                                class="px-4 py-2.5 rounded-xl text-xs font-bold whitespace-nowrap transition-all duration-200 flex items-center gap-1.5 bg-purple-950/40 hover:bg-purple-900/50 text-purple-300 hover:text-white border border-dashed border-purple-500/40 hover:border-purple-400 shrink-0 cursor-pointer">
                            <i class="fa-solid fa-plus text-xs"></i>
                            <span>+ Create Round</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- 3. INDIVIDUAL ROUND DETAILS & SCORE SHEET PANELS (Only ONE visible at a time) -->
            <?php if (empty($rounds)): ?>
                <div class="p-12 rounded-3xl bg-[#0c1224] border border-white/10 text-center space-y-3">
                    <div class="w-16 h-16 rounded-2xl bg-purple-950/60 border border-purple-500/30 text-purple-400 flex items-center justify-center mx-auto text-2xl">
                        <i class="fa-solid fa-trophy"></i>
                    </div>
                    <h4 class="text-lg font-bold text-white font-heading">No Competition Rounds Configured</h4>
                    <p class="text-xs text-slate-400 max-w-md mx-auto">Create Round 1 to start evaluating participant submissions, entering jury scores, and publishing round qualifications.</p>
                    <button type="button" onclick="document.getElementById('create-round-modal').classList.remove('hidden')" class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-purple-600 to-indigo-600 text-white font-black text-xs shadow-lg shadow-purple-600/30 inline-flex items-center gap-2 cursor-pointer">
                        <i class="fa-solid fa-plus-circle"></i>
                        <span>Create Round 1</span>
                    </button>
                </div>
            <?php else: ?>
                <?php foreach ($rounds as $rnd): 
                    $isActive = ($rnd['id'] == $selectedRoundId);
                    $isPub = ((int)$rnd['is_published'] === 1);
                    $rTime = strtotime($rnd['event_datetime'] ?? '');
                    $isUpcoming = (!$isPub && $rTime && $rTime > time());
                ?>
                    <div id="round-panel-<?= $rnd['id'] ?>" class="round-panel <?= $isActive ? '' : 'hidden' ?> space-y-6">

                        <!-- Round Header Card -->
                        <div class="bg-[#0c1224] p-6 rounded-3xl border border-purple-500/25 shadow-xl space-y-4">
                            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 border-b border-white/10 pb-4">
                                <div class="space-y-1.5">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-purple-500/15 text-purple-300 border border-purple-500/30">
                                            STAGE #<?= $rnd['round_number'] ?>
                                        </span>
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-white/5 text-slate-300 border border-white/10 uppercase">
                                            <?= htmlspecialchars(ucwords(str_replace('_', ' ', $rnd['stage_type'] ?? 'round_1'))) ?>
                                        </span>
                                        <?php if ($isPub): ?>
                                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 flex items-center gap-1">
                                                <i class="fa-solid fa-circle-check text-[9px]"></i> Published Live
                                            </span>
                                        <?php elseif ($isUpcoming): ?>
                                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-cyan-500/20 text-cyan-300 border border-cyan-500/30 flex items-center gap-1">
                                                <i class="fa-solid fa-clock text-[9px]"></i> Upcoming
                                            </span>
                                        <?php else: ?>
                                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-amber-500/20 text-amber-300 border border-amber-500/30 flex items-center gap-1">
                                                <i class="fa-regular fa-clock text-[9px]"></i> Draft Mode
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <h3 class="text-xl font-black text-white font-heading"><?= htmlspecialchars($rnd['round_name']) ?></h3>

                                    <div class="flex flex-wrap items-center gap-4 text-xs font-mono text-slate-300 pt-0.5">
                                        <span><i class="fa-solid fa-calendar-day text-purple-400 mr-1.5"></i><strong><?= htmlspecialchars($rnd['event_datetime']) ?></strong></span>
                                        <span><i class="fa-solid fa-location-dot text-purple-400 mr-1.5"></i><strong><?= htmlspecialchars($rnd['venue']) ?></strong></span>
                                        <span><i class="fa-solid fa-bullseye text-purple-400 mr-1.5"></i>Passing Marks: <strong class="text-cyan-300 font-bold"><?= $rnd['passing_score'] ?></strong> / Max: <strong class="text-purple-300 font-bold"><?= $rnd['max_score'] ?> pts</strong></span>
                                    </div>
                                </div>

                                <!-- Action Buttons: Publish/Unpublish, Edit, Delete -->
                                <div class="flex flex-wrap items-center gap-2 shrink-0">
                                    <?php if (!$isPub): ?>
                                        <form action="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=rounds&round_id=<?= $rnd['id'] ?>" method="POST" class="inline m-0">
                                            <input type="hidden" name="action" value="publish_round">
                                            <input type="hidden" name="round_id" value="<?= $rnd['id'] ?>">
                                            <button type="submit" onclick="return confirm('Publish Stage #<?= $rnd['round_number'] ?> results? Qualified students will automatically see updated status.')" class="px-4 py-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-400 hover:to-teal-500 text-slate-950 font-black text-xs shadow-lg shadow-emerald-500/20 flex items-center gap-1.5 transition-all cursor-pointer">
                                                <i class="fa-solid fa-check-double text-xs"></i>
                                                <span>Publish Results</span>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <form action="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=rounds&round_id=<?= $rnd['id'] ?>" method="POST" class="inline m-0">
                                            <input type="hidden" name="action" value="unpublish_round">
                                            <input type="hidden" name="round_id" value="<?= $rnd['id'] ?>">
                                            <button type="submit" onclick="return confirm('Revert Stage #<?= $rnd['round_number'] ?> to draft? Live student access to results will be paused.')" class="px-4 py-2 rounded-xl bg-amber-500/20 hover:bg-amber-500/30 text-amber-300 border border-amber-500/30 font-bold text-xs flex items-center gap-1.5 transition-all cursor-pointer">
                                                <i class="fa-solid fa-eye-slash text-xs"></i>
                                                <span>Unpublish to Draft</span>
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <!-- Edit Round Button -->
                                    <button type="button" onclick='openEditRoundModal(<?= json_encode($rnd, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' class="px-3.5 py-2 rounded-xl bg-white/5 hover:bg-white/10 text-slate-200 border border-white/10 font-bold text-xs flex items-center gap-1.5 transition-all cursor-pointer" title="Edit Round Configuration">
                                        <i class="fa-solid fa-pen text-xs text-purple-400"></i>
                                        <span>Edit Stage</span>
                                    </button>

                                    <!-- Delete Round Button -->
                                    <form action="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=rounds" method="POST" class="inline m-0" onsubmit="return confirm('Delete Stage #<?= $rnd['round_number'] ?> (<?= htmlspecialchars($rnd['round_name'], ENT_QUOTES) ?>)? Note: Rounds with evaluated scores cannot be deleted.');">
                                        <input type="hidden" name="action" value="delete_round">
                                        <input type="hidden" name="round_id" value="<?= $rnd['id'] ?>">
                                        <button type="submit" class="p-2 rounded-xl bg-rose-500/10 hover:bg-rose-500/20 text-rose-300 border border-rose-500/30 text-xs transition-all cursor-pointer" title="Delete Round">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>

                            <!-- Evaluation Instructions & Rules Display -->
                            <?php if (!empty($rnd['instructions']) || !empty($rnd['rules'])): ?>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-1 text-xs">
                                    <?php if (!empty($rnd['instructions'])): ?>
                                        <div class="p-3.5 rounded-2xl bg-[#070b16] border border-white/5 space-y-1">
                                            <div class="text-[10px] font-mono uppercase font-bold text-purple-300 flex items-center gap-1.5">
                                                <i class="fa-solid fa-clipboard-list text-purple-400"></i> Evaluation Instructions
                                            </div>
                                            <p class="text-slate-300 leading-relaxed font-sans text-[11px] whitespace-pre-line"><?= htmlspecialchars($rnd['instructions']) ?></p>
                                        </div>
                                    <?php endif; ?>

                                    <?php if (!empty($rnd['rules'])): ?>
                                        <div class="p-3.5 rounded-2xl bg-[#070b16] border border-white/5 space-y-1">
                                            <div class="text-[10px] font-mono uppercase font-bold text-cyan-300 flex items-center gap-1.5">
                                                <i class="fa-solid fa-scale-balanced text-cyan-400"></i> Scoring Rules
                                            </div>
                                            <p class="text-slate-300 leading-relaxed font-sans text-[11px] whitespace-pre-line"><?= htmlspecialchars($rnd['rules']) ?></p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Participant Score Sheet Table Card -->
                        <div class="admin-table-card">
                            <div class="admin-table-header-bar">
                                <div class="flex items-center gap-2">
                                    <i class="fa-solid fa-table-list text-purple-400"></i>
                                    <span class="font-extrabold text-white text-xs uppercase tracking-wider">
                                        Stage #<?= $rnd['round_number'] ?> Participant Score Sheet
                                    </span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-purple-950/80 text-purple-300 border border-purple-500/40">
                                        <?= count($registrations) ?> Registered Candidates
                                    </span>
                                </div>
                                <span class="text-[11px] text-purple-300/80 font-mono hidden sm:inline">Pass Score: <strong><?= $rnd['passing_score'] ?></strong> / Max: <strong><?= $rnd['max_score'] ?></strong></span>
                            </div>

                            <div class="admin-table-wrapper">
                                <table class="admin-table min-w-[950px]">
                                    <thead>
                                        <tr>
                                            <th class="w-12 text-center">#</th>
                                            <th class="w-[24%] min-w-[190px]">Student Details</th>
                                            <th class="w-[12%] min-w-[110px]">Roll Number</th>
                                            <th class="w-[14%] min-w-[120px]">Dept / Sem</th>
                                            <th class="w-[12%] min-w-[110px] text-center">Marks (0-<?= $rnd['max_score'] ?>)</th>
                                            <th class="w-[20%] min-w-[170px]">Jury Feedback</th>
                                            <th class="w-[12%] min-w-[115px] text-center">Evaluation Status</th>
                                            <th class="w-[10%] min-w-[95px] text-center">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($registrations)): ?>
                                            <tr>
                                                <td colspan="8" class="p-8 text-center text-slate-400 text-xs">
                                                    No participant registrations found for this event.
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php 
                                            foreach ($registrations as $rIdx => $rg): 
                                                // Fetch score entry if existing
                                                $qStmt = $pdo->prepare("SELECT * FROM competition_qualifications WHERE registration_id = ? AND round_id = ?");
                                                $qStmt->execute([$rg['id'], $rnd['id']]);
                                                $qScore = $qStmt->fetch();
                                                $hasScore = ($qScore !== false && $qScore['score'] !== null);
                                                $scoreVal = $hasScore ? (int)$qScore['score'] : $rnd['passing_score'];
                                                $status = $hasScore ? ($qScore['status'] ?? 'pending') : 'not_evaluated';
                                                $formId = "score-form-{$rnd['id']}-{$rg['id']}";
                                            ?>
                                                <tr>
                                                    <td class="text-center font-mono font-bold text-white text-xs"><?= $rIdx + 1 ?></td>
                                                    <td>
                                                        <div class="flex items-center gap-2.5">
                                                            <div class="w-8 h-8 rounded-lg bg-[#141538] border border-purple-500/40 flex items-center justify-center shrink-0">
                                                                <i class="fa-solid fa-user-graduate text-xs text-purple-300"></i>
                                                            </div>
                                                            <div class="space-y-0.5 min-w-0">
                                                                <strong class="text-white block text-xs truncate"><?= htmlspecialchars($rg['full_name']) ?></strong>
                                                                <span class="text-[11px] text-slate-400 font-mono block truncate"><?= htmlspecialchars($rg['email']) ?></span>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td class="font-mono text-purple-300 font-bold text-xs"><?= htmlspecialchars($rg['roll_number']) ?></td>
                                                    <td class="text-slate-300 font-mono text-xs"><?= htmlspecialchars($rg['department']) ?> <span class="text-slate-400 text-[11px]">(Sem <?= htmlspecialchars($rg['semester']) ?>)</span></td>
                                                    <td class="text-center">
                                                        <form id="<?= $formId ?>" action="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=rounds&round_id=<?= $rnd['id'] ?>" method="POST" class="inline m-0">
                                                            <input type="hidden" name="action" value="save_score">
                                                            <input type="hidden" name="registration_id" value="<?= $rg['id'] ?>">
                                                            <input type="hidden" name="round_id" value="<?= $rnd['id'] ?>">
                                                        </form>
                                                        <input form="<?= $formId ?>" type="number" name="score" min="0" max="<?= $rnd['max_score'] ?>" value="<?= $scoreVal ?>" class="w-20 px-2.5 py-1.5 rounded-lg bg-[#070b16] border border-purple-500/30 text-white font-mono font-bold text-xs text-center focus:border-purple-400 focus:outline-none">
                                                    </td>
                                                    <td>
                                                        <input form="<?= $formId ?>" type="text" name="feedback" placeholder="Jury feedback..." value="<?= htmlspecialchars($qScore['feedback'] ?? '') ?>" class="w-full px-3 py-1.5 rounded-lg bg-[#070b16] border border-white/10 text-white text-xs placeholder-slate-500 focus:border-purple-400 focus:outline-none">
                                                    </td>
                                                    <td class="text-center">
                                                        <?php if (!$hasScore || $status === 'pending' || $status === 'not_evaluated'): ?>
                                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-mono font-bold bg-amber-500/15 text-amber-300 border border-amber-500/30">
                                                                <i class="fa-regular fa-clock text-[9px]"></i> Not Evaluated
                                                            </span>
                                                        <?php elseif ($status === 'qualified' || $status === 'winner' || $status === 'runner_up'): ?>
                                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-mono font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                                                                <i class="fa-solid fa-circle-check text-[9px]"></i> Qualified
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-mono font-bold bg-rose-500/20 text-rose-300 border border-rose-500/30">
                                                                <i class="fa-solid fa-circle-xmark text-[9px]"></i> Eliminated
                                                            </span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-center">
                                                        <button form="<?= $formId ?>" type="submit" class="px-3 py-1.5 rounded-lg bg-gradient-to-r from-purple-600 to-indigo-600 hover:from-purple-500 hover:to-indigo-500 text-white font-bold text-[11px] shadow-md shadow-purple-600/25 transition-all cursor-pointer">
                                                            <i class="fa-solid fa-floppy-disk mr-1"></i> Save
                                                        </button>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            <div class="admin-table-footer-bar">
                                <div>
                                    Showing <strong class="text-white font-bold"><?= count($registrations) === 0 ? 0 : 1 ?></strong> to <strong class="text-white font-bold"><?= min(count($registrations), 8) ?></strong> of <strong class="text-purple-300 font-bold"><?= count($registrations) ?></strong> candidates
                                </div>
                                <div class="flex items-center gap-1.5 admin-pagination-container">
                                    <button type="button" class="admin-pagination-btn disabled" title="Previous Page" disabled>&lsaquo;</button>
                                    <button type="button" class="admin-pagination-btn active">1</button>
                                    <button type="button" class="admin-pagination-btn <?= count($registrations) > 8 ? '' : 'disabled' ?>" title="Page 2" <?= count($registrations) > 8 ? '' : 'disabled' ?>>2</button>
                                    <button type="button" class="admin-pagination-btn <?= count($registrations) > 8 ? '' : 'disabled' ?>" title="Next Page" <?= count($registrations) > 8 ? '' : 'disabled' ?>>&rsaquo;</button>
                                </div>
                            </div>
                        </div>

                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

        </div>

        <!-- CREATE NEW ROUND MODAL -->
        <div id="create-round-modal" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-md hidden flex items-center justify-center p-4">
            <div class="max-w-xl w-full bg-[#0c1224] p-7 sm:p-8 rounded-3xl border border-purple-500/50 shadow-2xl relative space-y-4 max-h-[90vh] overflow-y-auto">
                <button type="button" onclick="document.getElementById('create-round-modal').classList.add('hidden')" class="absolute top-5 right-5 text-slate-400 hover:text-white text-lg">✕</button>
                <div class="space-y-1">
                    <h3 class="text-xl font-bold text-white font-heading flex items-center gap-2">
                        <i class="fa-solid fa-trophy text-purple-400"></i> Create Competition Stage / Round
                    </h3>
                    <p class="text-xs text-slate-400">Configure round title, evaluation instructions, pass threshold, and scheduling.</p>
                </div>

                <form action="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=rounds" method="POST" class="space-y-4">
                    <input type="hidden" name="action" value="add_round">
                    
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Round Name *</label>
                            <input type="text" name="round_name" required placeholder="e.g. Stage 1: Preliminary Aptitude Screening" class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:border-purple-400 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Round Type *</label>
                            <select name="stage_type" required class="w-full px-3 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:border-purple-400 focus:outline-none">
                                <option value="round_1">Preliminary Screening</option>
                                <option value="round_2">Quarter-Final</option>
                                <option value="semi_final">Semi-Final</option>
                                <option value="grand_finale">Grand Finale</option>
                                <option value="custom">Custom Evaluation</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Date &amp; Time *</label>
                            <input type="text" name="event_datetime" required placeholder="e.g. 15 Aug 2026, 11:00 AM" class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:border-purple-400 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Venue *</label>
                            <input type="text" name="venue" required placeholder="e.g. CS Lab 304 / Main Stage" class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:border-purple-400 focus:outline-none">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Passing Marks *</label>
                            <input type="number" name="passing_score" required value="60" min="0" class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:border-purple-400 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Maximum Marks *</label>
                            <input type="number" name="max_score" required value="100" min="1" class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:border-purple-400 focus:outline-none">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Evaluation Instructions &amp; Description</label>
                        <textarea name="instructions" rows="2" placeholder="Brief round description and guidelines for jury evaluation..." class="w-full px-4 py-2 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:border-purple-400 focus:outline-none"></textarea>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Scoring Rules &amp; Rubric</label>
                        <textarea name="rules" rows="2" placeholder="Evaluation criteria: Logic (40 pts), Execution (40 pts), Presentation (20 pts)..." class="w-full px-4 py-2 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:border-purple-400 focus:outline-none"></textarea>
                    </div>

                    <button type="submit" class="w-full py-3 rounded-xl bg-gradient-to-r from-purple-600 via-indigo-600 to-violet-600 hover:from-purple-500 hover:to-indigo-500 text-white font-black text-xs shadow-lg shadow-purple-600/30 transition-all cursor-pointer">
                        Create Stage &amp; Add to Tabs
                    </button>
                </form>
            </div>
        </div>

        <!-- EDIT ROUND MODAL -->
        <div id="edit-round-modal" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-md hidden flex items-center justify-center p-4">
            <div class="max-w-xl w-full bg-[#0c1224] p-7 sm:p-8 rounded-3xl border border-purple-500/50 shadow-2xl relative space-y-4 max-h-[90vh] overflow-y-auto">
                <button type="button" onclick="document.getElementById('edit-round-modal').classList.add('hidden')" class="absolute top-5 right-5 text-slate-400 hover:text-white text-lg">✕</button>
                <div class="space-y-1">
                    <h3 class="text-xl font-bold text-white font-heading flex items-center gap-2">
                        <i class="fa-solid fa-pen-to-square text-purple-400"></i> Edit Competition Stage
                    </h3>
                    <p class="text-xs text-slate-400">Update stage details, timing, venue, and score evaluation thresholds.</p>
                </div>

                <form action="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=rounds" method="POST" class="space-y-4">
                    <input type="hidden" name="action" value="edit_round">
                    <input type="hidden" name="round_id" id="edit_round_id" value="">
                    
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Round Name *</label>
                            <input type="text" name="round_name" id="edit_round_name" required class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:border-purple-400 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Round Type *</label>
                            <select name="stage_type" id="edit_stage_type" required class="w-full px-3 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:border-purple-400 focus:outline-none">
                                <option value="round_1">Preliminary Screening</option>
                                <option value="round_2">Quarter-Final</option>
                                <option value="semi_final">Semi-Final</option>
                                <option value="grand_finale">Grand Finale</option>
                                <option value="custom">Custom Evaluation</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Date &amp; Time *</label>
                            <input type="text" name="event_datetime" id="edit_event_datetime" required class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:border-purple-400 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Venue *</label>
                            <input type="text" name="venue" id="edit_venue" required class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:border-purple-400 focus:outline-none">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Passing Marks *</label>
                            <input type="number" name="passing_score" id="edit_passing_score" required min="0" class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:border-purple-400 focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Maximum Marks *</label>
                            <input type="number" name="max_score" id="edit_max_score" required min="1" class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:border-purple-400 focus:outline-none">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Evaluation Instructions &amp; Description</label>
                        <textarea name="instructions" id="edit_instructions" rows="2" class="w-full px-4 py-2 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:border-purple-400 focus:outline-none"></textarea>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Scoring Rules &amp; Rubric</label>
                        <textarea name="rules" id="edit_rules" rows="2" class="w-full px-4 py-2 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:border-purple-400 focus:outline-none"></textarea>
                    </div>

                    <button type="submit" class="w-full py-3 rounded-xl bg-gradient-to-r from-purple-600 via-indigo-600 to-violet-600 hover:from-purple-500 hover:to-indigo-500 text-white font-black text-xs shadow-lg shadow-purple-600/30 transition-all cursor-pointer">
                        Save Stage Changes
                    </button>
                </form>
            </div>
        </div>

        <!-- ROUND TAB SWITCHING & MODAL SCRIPTS -->
        <script>
        function switchRoundTab(roundId) {
            // 1. Hide all round panels
            document.querySelectorAll('.round-panel').forEach(function(panel) {
                panel.classList.add('hidden');
            });

            // 2. Show target round panel
            const targetPanel = document.getElementById('round-panel-' + roundId);
            if (targetPanel) {
                targetPanel.classList.remove('hidden');
            }

            // 3. Update tab button styles
            document.querySelectorAll('.round-tab-btn').forEach(function(btn) {
                btn.classList.remove('active', 'bg-gradient-to-r', 'from-purple-600', 'via-indigo-600', 'to-violet-600', 'text-white', 'border-purple-400/80', 'shadow-lg', 'shadow-purple-600/35', 'font-black', 'ring-2', 'ring-purple-400/30');
                btn.classList.add('bg-[#0f1128]', 'text-slate-300', 'border-white/10');
            });

            const activeBtn = document.getElementById('round-tab-btn-' + roundId);
            if (activeBtn) {
                activeBtn.classList.remove('bg-[#0f1128]', 'text-slate-300', 'border-white/10');
                activeBtn.classList.add('active', 'bg-gradient-to-r', 'from-purple-600', 'via-indigo-600', 'to-violet-600', 'text-white', 'border-purple-400/80', 'shadow-lg', 'shadow-purple-600/35', 'font-black', 'ring-2', 'ring-purple-400/30');
                activeBtn.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
            }

            // 4. Update browser URL without page reload
            try {
                const url = new URL(window.location);
                url.searchParams.set('tab', 'rounds');
                url.searchParams.set('round_id', roundId);
                window.history.replaceState({}, '', url);
            } catch(e) {}
        }

        function openEditRoundModal(rnd) {
            if (!rnd) return;
            document.getElementById('edit_round_id').value = rnd.id || '';
            document.getElementById('edit_round_name').value = rnd.round_name || '';
            document.getElementById('edit_stage_type').value = rnd.stage_type || 'round_1';
            document.getElementById('edit_event_datetime').value = rnd.event_datetime || '';
            document.getElementById('edit_venue').value = rnd.venue || '';
            document.getElementById('edit_passing_score').value = (rnd.passing_score !== undefined && rnd.passing_score !== null) ? rnd.passing_score : 60;
            document.getElementById('edit_max_score').value = (rnd.max_score !== undefined && rnd.max_score !== null) ? rnd.max_score : 100;
            document.getElementById('edit_instructions').value = rnd.instructions || '';
            document.getElementById('edit_rules').value = rnd.rules || '';
            document.getElementById('edit-round-modal').classList.remove('hidden');
        }
        </script>
    <!-- TAB 4: VOLUNTEERS & OD -->
    <?php elseif ($tab === 'volunteers'): ?>
        <div class="space-y-6">
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-black text-white font-heading">Volunteer Opportunities & Duty OD Verifier</h3>
                <button onclick="document.getElementById('vol-modal').classList.remove('hidden')" class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-cyan-500 to-blue-600 text-slate-950 font-black text-xs shadow-lg shadow-cyan-500/20">
                    <i class="fa-solid fa-plus me-1"></i> Create Volunteer Opening
                </button>
            </div>

            <!-- Openings List -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <?php foreach ($openings as $op): ?>
                    <div class="bg-[#0c1224] p-5 rounded-2xl border border-white/10 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="px-2.5 py-0.5 rounded text-[10px] font-mono font-bold bg-cyan-500/10 text-cyan-300 border border-cyan-500/30 uppercase">Open Opening</span>
                            <span class="text-xs text-slate-400 font-mono"><?= $op['slots_required'] ?> Slots Needed</span>
                        </div>
                        <h4 class="text-base font-bold text-white font-heading"><?= htmlspecialchars($op['role_title']) ?></h4>
                        <p class="text-xs text-slate-400 leading-relaxed"><?= htmlspecialchars($op['duty_description']) ?></p>
                        <div class="text-[11px] font-mono text-cyan-300 pt-1">
                            Reporting: <strong><?= date('h:i A', strtotime($op['reporting_time'])) ?></strong>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Roster Table -->
            <div class="admin-table-card" data-page-size="8">
                <div class="admin-table-header-bar">
                    <span class="font-extrabold text-white text-xs uppercase tracking-wider">Student Volunteer Duty Roster</span>
                </div>
                <div class="admin-table-wrapper">
                    <table class="admin-table min-w-[850px]">
                        <thead class="bg-[#070b16] text-slate-400 font-mono text-[10px] uppercase">
                            <tr>
                                <th class="p-3">Student</th>
                                <th class="p-3">Roll No</th>
                                <th class="p-3">Assigned Role</th>
                                <th class="p-3">Status</th>
                                <th class="p-3">OD Ref Code</th>
                                <th class="p-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/5">
                            <?php foreach ($applications as $va): ?>
                                <tr>
                                    <td class="p-3 font-bold text-white"><?= htmlspecialchars($va['full_name']) ?></td>
                                    <td class="p-3 font-mono text-cyan-300"><?= htmlspecialchars($va['roll_number']) ?></td>
                                    <td class="p-3 text-slate-300"><?= htmlspecialchars($va['role_title']) ?></td>
                                    <td class="p-3">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold <?= $va['status'] === 'duty_completed' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : 'bg-amber-500/20 text-amber-300 border border-amber-500/30' ?>">
                                            <?= htmlspecialchars($va['status']) ?>
                                        </span>
                                    </td>
                                    <td class="p-3 font-mono font-bold text-cyan-400"><?= htmlspecialchars($va['od_reference_code'] ?? 'Pending') ?></td>
                                    <td class="p-3 text-right">
                                        <?php if ($va['status'] !== 'duty_completed'): ?>
                                            <form action="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=volunteers" method="POST" class="inline">
                                                <input type="hidden" name="action" value="verify_volunteer_duty">
                                                <input type="hidden" name="application_id" value="<?= $va['id'] ?>">
                                                <input type="hidden" name="user_id" value="<?= $va['user_id'] ?>">
                                                <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-500/20 hover:bg-emerald-500 text-emerald-300 hover:text-slate-950 font-bold text-[11px] transition-colors">
                                                    Verify Duty & Issue OD
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="admin-table-footer-bar">
                    <div>
                        Showing <strong class="text-white font-bold"><?= count($applications) === 0 ? 0 : 1 ?></strong> to <strong class="text-white font-bold"><?= min(count($applications), 8) ?></strong> of <strong class="text-purple-300 font-bold"><?= count($applications) ?></strong> volunteers
                    </div>
                    <div class="flex items-center gap-1.5 admin-pagination-container">
                        <button type="button" class="admin-pagination-btn disabled" title="Previous Page" disabled>&lsaquo;</button>
                        <button type="button" class="admin-pagination-btn active">1</button>
                        <button type="button" class="admin-pagination-btn <?= count($applications) > 8 ? '' : 'disabled' ?>" title="Page 2" <?= count($applications) > 8 ? '' : 'disabled' ?>>2</button>
                        <button type="button" class="admin-pagination-btn <?= count($applications) > 8 ? '' : 'disabled' ?>" title="Next Page" <?= count($applications) > 8 ? '' : 'disabled' ?>>&rsaquo;</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- CREATE VOLUNTEER OPENING MODAL -->
        <div id="vol-modal" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-md hidden flex items-center justify-center p-4">
            <div class="max-w-lg w-full bg-[#0c1224] p-8 rounded-3xl border border-cyan-500/50 relative space-y-4">
                <button onclick="document.getElementById('vol-modal').classList.add('hidden')" class="absolute top-4 right-4 text-slate-400 hover:text-white">✕</button>
                <h3 class="text-xl font-bold text-white font-heading">Create Volunteer Opening</h3>
                <form id="ws-vol-form" action="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=volunteers" method="POST" class="space-y-4" novalidate>
                    <div id="ws-vol-error" class="<?= !empty($volOpeningError) ? '' : 'hidden' ?> p-3 rounded-xl bg-rose-950/90 border border-rose-500/40 text-rose-200 text-xs font-bold flex items-center gap-2">
                        <i class="fa-solid fa-triangle-exclamation text-rose-400 shrink-0"></i>
                        <span id="ws-vol-error-text"><?= htmlspecialchars($volOpeningError) ?></span>
                    </div>
                    <input type="hidden" name="action" value="create_volunteer_opening">
                    <div>
                        <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Role Title *</label>
                        <input type="text" name="role_title" required placeholder="e.g. Lab Tech & Registration Desk" class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs">
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Slots Required *</label>
                            <input type="number" name="slots_required" required value="5" class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs">
                        </div>
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider">Reporting Time *</label>
                                <span id="ws_reporting_ampm" class="text-[10px] font-mono font-bold text-cyan-300 bg-cyan-500/10 px-2 py-0.5 rounded border border-cyan-500/30">09:00 AM</span>
                            </div>
                            <?= render12HourTimePicker('reporting_time', 'ws_reporting_time', $_POST['reporting_time'] ?? '09:00', 'dark') ?>
                            <span class="text-[10px] text-slate-400 block mt-1">Event starts <?= date('h:i A', strtotime($event['start_time'])) ?> on <?= date('d M Y', strtotime($event['event_date'])) ?></span>

                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Duty Description *</label>
                        <textarea name="duty_description" required rows="3" placeholder="Duties..." class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs"></textarea>
                    </div>
                    <button type="submit" class="w-full py-3 rounded-xl bg-gradient-to-r from-cyan-500 to-blue-600 text-slate-950 font-black text-xs shadow-lg shadow-cyan-500/20">
                        Create Opening
                    </button>
                </form>
            </div>
        </div>

    <!-- TAB 5: CRISIS BROADCAST CONTROL CENTER -->
    <?php elseif ($tab === 'broadcasts'): ?>
        <div class="space-y-6 max-w-3xl">
            <div class="bg-[#0c1224] p-8 rounded-3xl border border-amber-500/30 space-y-6">
                <div>
                    <h3 class="text-xl font-black text-white font-heading flex items-center gap-2">
                        <i class="fa-solid fa-triangle-exclamation text-amber-400"></i> Crisis Broadcast Control Center
                    </h3>
                    <p class="text-xs text-slate-400 mt-1">
                        Publish urgent event updates. Updating venue or start time will automatically update the primary event record in `campus_events_db` as single source of truth.
                    </p>
                </div>

                <form action="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=broadcasts" method="POST" class="space-y-4">
                    <input type="hidden" name="action" value="create_broadcast">

                    <div>
                        <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Broadcast Type *</label>
                        <select name="broadcast_type" required class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:border-cyan-500">
                            <option value="venue_change">Venue Relocated / Changed</option>
                            <option value="time_change">Schedule / Time Changed</option>
                            <option value="delay">Event Delayed</option>
                            <option value="urgent_instruction">Urgent Student Instruction</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Advisory Title *</label>
                        <input type="text" name="title" required placeholder="e.g. URGENT: Venue Moved to APJ Auditorium" class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">New Venue (If Relocated)</label>
                            <select name="new_venue_id" class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs">
                                <option value="0">Keep Current Venue (<?= htmlspecialchars($event['venue_name']) ?>)</option>
                                <?php foreach ($allVenues as $v): ?>
                                    <option value="<?= $v['id'] ?>"><?= htmlspecialchars($v['venue_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">New Start Time (If Rescheduled)</label>
                            <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">New Start Time (AM / PM, If Rescheduled)</label>
                            <?= render12HourTimePicker('new_time', 'ws_new_time', '', 'dark', true) ?>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Advisory Message *</label>
                        <textarea name="message" required rows="3" placeholder="Explain relocation reason or entry instructions..." class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs"></textarea>
                    </div>

                    <button type="submit" class="w-full py-3 rounded-xl bg-gradient-to-r from-amber-500 to-orange-600 text-slate-950 font-black text-xs shadow-lg shadow-amber-500/20">
                        Publish Crisis Broadcast Alert
                    </button>
                </form>
            </div>

            <!-- Broadcast History -->
            <div class="bg-[#0c1224] p-6 rounded-3xl border border-white/10 space-y-4">
                <h4 class="text-sm font-bold text-white font-heading">Broadcast Advisory History</h4>
                <div class="space-y-3">
                    <?php if (empty($broadcasts)): ?>
                        <p class="text-xs text-slate-500 py-3 text-center">No broadcast advisories published for this event.</p>
                    <?php else: ?>
                        <?php foreach ($broadcasts as $bc): ?>
                            <div class="p-4 rounded-xl bg-white/[0.02] border border-white/5 space-y-1 text-xs">
                                <div class="flex items-center justify-between font-mono text-[10px]">
                                    <span class="text-amber-400 font-bold uppercase"><?= htmlspecialchars($bc['broadcast_type']) ?></span>
                                    <span class="text-slate-500"><?= htmlspecialchars($bc['created_at']) ?></span>
                                </div>
                                <div class="font-bold text-white"><?= htmlspecialchars($bc['title']) ?></div>
                                <div class="text-slate-300 leading-relaxed"><?= htmlspecialchars($bc['message']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    <!-- TAB 6: SUPPORT QUERIES -->
    <?php elseif ($tab === 'support'): ?>
        <div class="space-y-6">
            <h3 class="text-lg font-black text-white font-heading">Event Helpdesk & Support Context</h3>
            <div class="space-y-4">
                <?php if (empty($tickets)): ?>
                    <div class="p-8 rounded-3xl bg-[#0c1224] border border-white/10 text-center text-slate-500 text-xs">
                        No support tickets logged for this event.
                    </div>
                <?php else: ?>
                    <?php foreach ($tickets as $tk): ?>
                        <div class="bg-[#0c1224] p-6 rounded-3xl border border-white/10 space-y-3">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-bold text-white"><?= htmlspecialchars($tk['full_name']) ?> (<?= htmlspecialchars($tk['roll_number']) ?>)</span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-cyan-500/10 text-cyan-300 border border-cyan-500/30"><?= ucfirst($tk['status']) ?></span>
                            </div>
                            <div class="text-sm font-bold text-cyan-300"><?= htmlspecialchars($tk['subject']) ?></div>
                            <p class="text-xs text-slate-300 leading-relaxed"><?= htmlspecialchars($tk['message']) ?></p>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

    <!-- TAB 7: SETTINGS -->
    <?php elseif ($tab === 'settings'): ?>
        <div class="space-y-6 max-w-xl">
            <div class="bg-[#0c1224] p-8 rounded-3xl border border-white/10 space-y-6">
                <h3 class="text-lg font-black text-white font-heading">Event Status & Lifecycle Controls</h3>
                
                <form action="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $eventId ?>&tab=settings" method="POST" class="space-y-4">
                    <input type="hidden" name="action" value="change_event_status">
                    
                    <div>
                        <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-2">Change Event Lifecycle Status</label>
                        <select name="status" class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs">
                            <option value="upcoming" <?= $event['status'] === 'upcoming' ? 'selected' : '' ?>>Upcoming</option>
                            <option value="ongoing" <?= $event['status'] === 'ongoing' ? 'selected' : '' ?>>Ongoing (Active Gate Check-in)</option>
                            <option value="completed" <?= $event['status'] === 'completed' ? 'selected' : '' ?>>Completed</option>
                            <option value="cancelled" <?= $event['status'] === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                        </select>
                    </div>

                    <button type="submit" class="w-full py-3 rounded-xl bg-gradient-to-r from-cyan-500 to-blue-600 text-slate-950 font-black text-xs shadow-lg shadow-cyan-500/20">
                        Update Lifecycle Status
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>

</div>

<script>
(function() {
    const inp = document.getElementById('ws_reporting_time');
    const badge = document.getElementById('ws_reporting_ampm');
    const form = document.getElementById('ws-vol-form');
    const errBox = document.getElementById('ws-vol-error');
    const errTxt = document.getElementById('ws-vol-error-text');
    const evDate = <?= json_encode($event['event_date']) ?>;
    const evStart = <?= json_encode(substr($event['start_time'], 0, 5)) ?>;
    const isSpecial = <?= !empty($event['is_special_schedule']) ? 'true' : 'false' ?>;

    function fmt12(hm) {
        if (!/^\d{2}:\d{2}/.test(hm)) return '--:--';
        const [hS, mS] = hm.split(':');
        let h = parseInt(hS, 10);
        const ap = h >= 12 ? 'PM' : 'AM';
        h = h % 12 || 12;
        return String(h).padStart(2, '0') + ':' + mS + ' ' + ap;
    }
    document.querySelectorAll('.cp-time12-wrap').forEach(function(wrap) {
        const tid = wrap.dataset.target;
        const hidden = document.getElementById(tid);
        const hSel = document.getElementById(tid + '_h');
        const mSel = document.getElementById(tid + '_m');
        const apSel = document.getElementById(tid + '_ap');
        const sync = () => {
            if (!hidden || !hSel || !mSel || !apSel) return;
            if (!hSel.value || !mSel.value) { hidden.value = ''; return; }
            let h24 = parseInt(hSel.value, 10) % 12;
            if (apSel.value === 'PM') h24 += 12;
            hidden.value = String(h24).padStart(2, '0') + ':' + mSel.value;
            hidden.dispatchEvent(new Event('input', { bubbles: true }));
        };
        [hSel, mSel, apSel].forEach(el => el && el.addEventListener('change', sync));
    });

    if (inp && badge) {
        const sync = () => badge.textContent = fmt12(inp.value.trim());
        inp.addEventListener('input', sync);
        sync();
    }
    if (form) {
        form.addEventListener('submit', function(e) {
            errBox.classList.add('hidden');
            const showErr = (m) => { e.preventDefault(); errTxt.textContent = m; errBox.classList.remove('hidden'); };
            const rep = (inp ? inp.value.trim() : '').substring(0, 5);
            if (!/^\d{2}:\d{2}$/.test(rep)) return showErr('Please enter a valid volunteer reporting time.');

            const parts = new Intl.DateTimeFormat('en-CA', {
                timeZone: 'Asia/Kolkata', year: 'numeric', month: '2-digit', day: '2-digit',
                hour: '2-digit', minute: '2-digit', hour12: false
            }).formatToParts(new Date());
            const map = {}; parts.forEach(p => { if (p.type !== 'literal') map[p.type] = p.value; });
            const today = `${map.year}-${map.month}-${map.day}`;
            const nowHm = `${map.hour === '24' ? '00' : map.hour}:${map.minute}`;

            if (evDate < today) return showErr('Cannot create a volunteer opening for a past event date.');
            if (evDate === today && rep <= nowHm) return showErr('Reporting time has already passed. Please select a future time.');
            if (!isSpecial && (rep < '07:00' || rep > '21:00')) return showErr('Please select a valid reporting time between 07:00 AM and 09:00 PM.');
            if (evStart && rep > evStart) return showErr(`Reporting time (${fmt12(rep)}) cannot be later than the event start time (${fmt12(evStart)}).`);
        });
    }
    <?php if (!empty($volOpeningError)): ?>
    const volModal = document.getElementById('vol-modal');
    if (volModal) volModal.classList.remove('hidden');
    <?php endif; ?>
})();
</script>

<?php include_once __DIR__ . '/../includes/admin_footer.php'; ?>
