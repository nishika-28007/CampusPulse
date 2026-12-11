<?php
// admin/events.php - Event Catalog & Workspace Management (Reference Visual Redesign)
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/notification_helper.php';
checkAdminAuth();

$pageTitle = 'Events & Workspace';
$error = '';
$message = '';
$formOld = null;

// Handle Create / Edit / Delete / Status Change Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'save_event') {
        $eventId             = intval($_POST['event_id'] ?? 0);
        $title               = sanitize($_POST['title'] ?? '');
        $eventType           = sanitize($_POST['event_type'] ?? 'workshop');
        $clubId              = intval($_POST['club_id'] ?? 1);
        $venueSelect         = sanitize($_POST['venue_id'] ?? '1');
        $customVenue         = sanitize($_POST['custom_venue'] ?? '');
        $description         = sanitize($_POST['description'] ?? '');
        $eventDate           = sanitize($_POST['event_date'] ?? '');
        $startTime           = sanitize($_POST['start_time'] ?? '');
        $endTime             = sanitize($_POST['end_time'] ?? '');
        $regDeadlineRaw      = sanitize($_POST['registration_deadline'] ?? '');
        $maxSeats            = intval($_POST['max_seats'] ?? 100);
        $trainerName         = sanitize($_POST['trainer_name'] ?? '');
        $trainerDesignation  = sanitize($_POST['trainer_designation'] ?? '');
        $workshopTopics      = sanitize($_POST['workshop_topics'] ?? '');
        $competitionRules    = sanitize($_POST['competition_rules'] ?? '');
        $bannerImage         = sanitize($_POST['banner_image'] ?? '');
        $isSpecialSchedule   = (!empty($_POST['is_special_schedule']) && $_POST['is_special_schedule'] == '1');

        $dtCheck = validateAdminEventDateTime(
            $eventDate,
            $startTime,
            $endTime,
            $isSpecialSchedule,
            isAdmin(),
            $regDeadlineRaw
        );

        $eligCheck = normalizeEligibilityPayload($pdo, $_POST);

        if (empty($title) || empty($description)) {
            $error = 'Event title and description are required.';
        } elseif ($maxSeats <= 0) {
            $error = 'Max capacity must be greater than zero.';
        } elseif (!$dtCheck['valid']) {
            $error = $dtCheck['error'];
        } elseif (!$eligCheck['valid']) {
            $error = $eligCheck['error'];
        } else {
            // Handle Custom "Other" Venue Selection only after validation passes
            if ($venueSelect === 'other' && !empty($customVenue)) {
                $vStmt = $pdo->prepare("SELECT id FROM venues WHERE venue_name = ?");
                $vStmt->execute([$customVenue]);
                $existingVid = $vStmt->fetchColumn();
                if ($existingVid) {
                    $venueId = intval($existingVid);
                } else {
                    $insV = $pdo->prepare("INSERT INTO venues (venue_name, building_block, seating_capacity, status) VALUES (?, 'Campus Block', ?, 'available')");
                    $insV->execute([$customVenue, $maxSeats]);
                    $venueId = intval($pdo->lastInsertId());
                }
            } else {
                $venueId = intval($venueSelect);
            }

            $validDate            = $dtCheck['event_date'];
            $validStart           = $dtCheck['start_time'];
            $validEnd             = $dtCheck['end_time'];
            $validDeadline        = $dtCheck['registration_deadline'];
            $validSpecialSchedule = $dtCheck['is_special_schedule'];

            if ($eventId > 0) {
                // Capture previous schedule & optional metadata before updating
                $oldStmt = $pdo->prepare("SELECT id, title, event_date, start_time, end_time, trainer_name, trainer_designation, workshop_topics, competition_rules FROM events WHERE id = ? LIMIT 1");
                $oldStmt->execute([$eventId]);
                $oldEvent = $oldStmt->fetch(PDO::FETCH_ASSOC);

                if ($oldEvent) {
                    if (!isset($_POST['trainer_name']))        $trainerName        = (string)($oldEvent['trainer_name'] ?? '');
                    if (!isset($_POST['trainer_designation'])) $trainerDesignation = (string)($oldEvent['trainer_designation'] ?? '');
                    if (!isset($_POST['workshop_topics']))     $workshopTopics     = (string)($oldEvent['workshop_topics'] ?? '');
                    if (!isset($_POST['competition_rules']))   $competitionRules   = (string)($oldEvent['competition_rules'] ?? '');
                }

                // Update Existing Event
                $stmt = $pdo->prepare("
                    UPDATE events SET 
                        title = ?, event_type = ?, club_id = ?, venue_id = ?, 
                        description = ?, event_date = ?, start_time = ?, end_time = ?, 
                        registration_deadline = ?, max_seats = ?, trainer_name = ?, 
                        trainer_designation = ?, workshop_topics = ?, competition_rules = ?, banner_image = ?,
                        is_special_schedule = ?,
                        eligibility_course_mode = ?, eligibility_courses = ?,
                        eligibility_semester_mode = ?, eligibility_semesters = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    $title, $eventType, $clubId, $venueId,
                    $description, $validDate, $validStart, $validEnd,
                    $validDeadline, $maxSeats, $trainerName,
                    $trainerDesignation, $workshopTopics, $competitionRules, $bannerImage,
                    $validSpecialSchedule,
                    $eligCheck['course_mode'], $eligCheck['courses_json'],
                    $eligCheck['semester_mode'], $eligCheck['semesters_json'],
                    $eventId
                ]);

                $notifiedCount = 0;
                if ($oldEvent) {
                    $notifiedCount = notifyRegisteredStudentsScheduleChange($pdo, $oldEvent, [
                        'id'         => $eventId,
                        'title'      => $title,
                        'event_date' => $validDate,
                        'start_time' => $validStart,
                        'end_time'   => $validEnd,
                    ]);
                }

                $flashMsg = "Event '$title' updated successfully!";
                if ($notifiedCount > 0) {
                    $flashMsg .= " ($notifiedCount registered student(s) notified of schedule change.)";
                }
                setFlash('success', $flashMsg);
            } else {
                // Insert New Event
                $stmt = $pdo->prepare("
                    INSERT INTO events (
                        title, event_type, club_id, venue_id, description, event_date, start_time, end_time,
                        registration_deadline, max_seats, trainer_name, trainer_designation, workshop_topics,
                        competition_rules, banner_image, is_special_schedule,
                        eligibility_course_mode, eligibility_courses, eligibility_semester_mode, eligibility_semesters, status
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'upcoming')
                ");
                $stmt->execute([
                    $title, $eventType, $clubId, $venueId, $description, $validDate, $validStart, $validEnd,
                    $validDeadline, $maxSeats, $trainerName, $trainerDesignation, $workshopTopics,
                    $competitionRules, $bannerImage, $validSpecialSchedule,
                    $eligCheck['course_mode'], $eligCheck['courses_json'],
                    $eligCheck['semester_mode'], $eligCheck['semesters_json']
                ]);
                $newEventId = (int)$pdo->lastInsertId();

                $schedLabel = formatCampusScheduleSummary($validDate, $validStart, $validEnd);
                $typeLabel  = ucfirst(str_replace('_', ' ', $eventType));
                notifyAllStudents(
                    $pdo,
                    'new_event',
                    "New {$typeLabel}: {$title}",
                    "A new {$typeLabel} '{$title}' is scheduled for {$schedLabel}. Check details and reserve your pass!",
                    BASE_URL . '/student/event_detail.php?id=' . $newEventId,
                    $newEventId
                );

                setFlash('success', "New Event '$title' created successfully!");
                redirect(BASE_URL . '/admin/event_workspace.php?id=' . $newEventId);
            }
            redirect(BASE_URL . '/admin/events.php');
        }

        if (!empty($error)) {
            $formOld = [
                'id'                  => $eventId,
                'title'               => $_POST['title'] ?? '',
                'event_type'          => $_POST['event_type'] ?? 'workshop',
                'club_id'             => $clubId,
                'venue_id'            => $venueSelect,
                'custom_venue'        => $_POST['custom_venue'] ?? '',
                'description'         => $_POST['description'] ?? '',
                'event_date'          => $_POST['event_date'] ?? '',
                'start_time'          => $_POST['start_time'] ?? '',
                'end_time'            => $_POST['end_time'] ?? '',
                'max_seats'           => $maxSeats,
                'banner_image'              => $_POST['banner_image'] ?? '',
                'is_special_schedule'       => $isSpecialSchedule ? 1 : 0,
                'eligibility_course_mode'   => $eligCheck['valid'] ? $eligCheck['course_mode'] : (($_POST['eligibility_mode'] ?? '') === 'selected_all' || ($_POST['eligibility_mode'] ?? '') === 'selected_selected' ? 'selected' : 'all'),
                'eligibility_courses'       => $eligCheck['valid'] ? $eligCheck['courses_json'] : json_encode($_POST['eligibility_courses'] ?? []),
                'eligibility_semester_mode' => $eligCheck['valid'] ? $eligCheck['semester_mode'] : (($_POST['eligibility_mode'] ?? '') === 'all_selected' || ($_POST['eligibility_mode'] ?? '') === 'selected_selected' ? 'selected' : 'all'),
                'eligibility_semesters'     => $eligCheck['valid'] ? $eligCheck['semesters_json'] : json_encode($_POST['eligibility_semesters'] ?? []),
            ];
        }
    } elseif ($action === 'change_status') {
        $eventId   = intval($_POST['event_id'] ?? 0);
        $newStatus = sanitize($_POST['status'] ?? 'upcoming');
        
        $stmt = $pdo->prepare("UPDATE events SET status = ? WHERE id = ?");
        $stmt->execute([$newStatus, $eventId]);
        setFlash('success', "Event status updated to '$newStatus'.");
        redirect(BASE_URL . '/admin/events.php');
    } elseif ($action === 'delete_event') {
        $eventId = intval($_POST['event_id'] ?? 0);
        if ($eventId > 0) {
            $evTitle = $pdo->query("SELECT title FROM events WHERE id = $eventId")->fetchColumn();
            // Reversible Soft-Delete preserving registrations, certificates, and results
            $pdo->prepare("UPDATE events SET is_deleted = 1, deleted_at = NOW() WHERE id = ?")->execute([$eventId]);
            $undoUrl = BASE_URL . '/admin/events.php?action=restore_event&id=' . $eventId;
            setFlash('success', "Event '$evTitle' moved to trash safely. <a href='$undoUrl' class='underline font-bold text-amber-300 ml-2'><i class='fa-solid fa-rotate-left mr-1'></i>Undo</a>");
        }
        redirect(BASE_URL . '/admin/events.php');
    }
}

// Handle GET Actions (Restore / Undo)
if (isset($_GET['action']) && $_GET['action'] === 'restore_event') {
    $eventId = intval($_GET['id'] ?? 0);
    if ($eventId > 0) {
        $pdo->prepare("UPDATE events SET is_deleted = 0, deleted_at = NULL WHERE id = ?")->execute([$eventId]);
        setFlash('success', 'Event restored successfully!');
    }
    redirect(BASE_URL . '/admin/events.php');
}

// Fetch Search, Category & Sorting Filters
$viewMode     = sanitize($_GET['view'] ?? 'active'); // 'active' or 'trash'
$search       = sanitize($_GET['search'] ?? '');
$typeFilter   = sanitize($_GET['type'] ?? '');
$statusFilter = sanitize($_GET['status'] ?? '');
$sortFilter   = sanitize($_GET['sort'] ?? 'id_desc');

$isDeletedValue = ($viewMode === 'trash') ? 1 : 0;

$sql = "
    SELECT e.*, c.club_name, v.venue_name, 
           COUNT(DISTINCT CASE WHEN er.id IS NOT NULL AND er.is_deleted = 0 AND er.status NOT IN ('cancelled', 'expired') THEN er.user_id END) as registered_count 
    FROM events e 
    JOIN clubs c ON e.club_id = c.id 
    JOIN venues v ON e.venue_id = v.id 
    LEFT JOIN event_registrations er ON er.event_id = e.id 
    WHERE e.is_deleted = ?
";
$params = [$isDeletedValue];

if (!empty($search)) {
    $sql .= " AND (e.title LIKE ? OR c.club_name LIKE ? OR v.venue_name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($typeFilter)) {
    $sql .= " AND e.event_type = ?";
    $params[] = $typeFilter;
}

if (!empty($statusFilter)) {
    $sql .= " AND e.status = ?";
    $params[] = $statusFilter;
}

$sql .= " GROUP BY e.id";

if ($sortFilter === 'date_asc') {
    $sql .= " ORDER BY e.event_date ASC";
} elseif ($sortFilter === 'date_desc') {
    $sql .= " ORDER BY e.event_date DESC";
} elseif ($sortFilter === 'title_asc') {
    $sql .= " ORDER BY e.title ASC";
} else {
    $sql .= " ORDER BY e.id DESC";
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$eventsList = $stmt->fetchAll();

// Counts for active vs trash
$activeEventsCount = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE is_deleted = 0")->fetchColumn();
$trashEventsCount  = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE is_deleted = 1")->fetchColumn();

// Fetch Clubs, Venues & Supported Eligibility Values for Dropdowns/Checkboxes
$clubsList          = $pdo->query("SELECT id, club_name FROM clubs ORDER BY club_name ASC")->fetchAll();
$venuesList         = $pdo->query("SELECT id, venue_name, building_block, floor_level, landmark, seating_capacity FROM venues ORDER BY venue_name ASC")->fetchAll();
$supportedCourses   = getSupportedCampusCourses($pdo);
$supportedSemesters = getSupportedCampusSemesters($pdo);

include_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="space-y-8">
    <?php if (!empty($error)): ?>
        <div class="p-4 rounded-2xl text-xs font-bold flex items-center gap-3 border shadow-lg bg-rose-950/90 text-rose-300 border-rose-500/30">
            <i class="fa-solid fa-circle-exclamation text-rose-400 text-base"></i>
            <span><?= htmlspecialchars($error) ?></span>
        </div>
    <?php endif; ?>
    
    <!-- TOP HEADER BANNER (Matching Reference Image Header) -->
    <div class="bg-gradient-to-r from-purple-950/70 via-[#0e1124] to-[#070914] p-7 sm:p-8 rounded-3xl border border-purple-500/25 shadow-2xl flex flex-col md:flex-row md:items-center justify-between gap-6 relative overflow-hidden">
        <div class="flex items-center gap-5 relative z-10">
            <div class="w-14 h-14 rounded-2xl bg-gradient-to-tr from-purple-600 via-indigo-600 to-violet-400 text-white flex items-center justify-center text-2xl font-black shadow-lg shadow-purple-500/30 shrink-0">
                <i class="fa-solid fa-calendar-days"></i>
            </div>
            <div class="space-y-1">
                <h1 class="text-2xl sm:text-3xl font-black text-white font-heading tracking-tight flex items-center gap-3">
                    <span>Events & Workspace</span>
                </h1>
                <p class="text-xs sm:text-sm text-slate-300 max-w-xl">
                    Create, manage and organize campus events, competitions and activities. Everything you need — all in one place.
                </p>
            </div>
        </div>

        <button onclick="openCreateModal()" class="cursor-pointer px-5 py-3 rounded-2xl bg-gradient-to-r from-blue-600 via-indigo-600 to-purple-600 hover:from-blue-500 hover:to-purple-500 text-white font-black text-xs shadow-lg shadow-indigo-500/30 flex items-center gap-2.5 transition-all duration-200 hover:scale-[1.02] active:scale-95 shrink-0">
            <i class="fa-solid fa-plus text-sm"></i>
            <span>Create New Event</span>
        </button>
    </div>

    <!-- SEARCH & FILTER BAR (Matching Reference Image Controls) -->
    <div class="bg-[#0c1224] p-4 rounded-2xl border border-white/10 flex flex-col md:flex-row items-center justify-between gap-4 shadow-xl">
        <div class="flex items-center gap-2 w-full md:w-auto">
            <a href="<?= BASE_URL ?>/admin/events.php?view=active" class="px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 <?= $viewMode === 'active' ? 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-lg shadow-purple-600/25' : 'bg-[#070b16] text-slate-400 hover:text-white border border-white/5' ?>">
                <i class="fa-solid fa-calendar-check"></i>
                <span>Active Catalog</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] bg-black/30 font-mono"><?= $activeEventsCount ?></span>
            </a>
            <a href="<?= BASE_URL ?>/admin/events.php?view=trash" class="px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 <?= $viewMode === 'trash' ? 'bg-amber-600 text-white shadow-lg shadow-amber-600/30' : 'bg-[#070b16] text-slate-400 hover:text-white border border-white/5' ?>">
                <i class="fa-solid fa-trash-can"></i>
                <span>Trash</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] bg-black/30 font-mono"><?= $trashEventsCount ?></span>
            </a>
        </div>

        <form action="<?= BASE_URL ?>/admin/events.php" method="GET" class="flex flex-col sm:flex-row items-center gap-3 w-full md:w-auto">
            <input type="hidden" name="view" value="<?= htmlspecialchars($viewMode) ?>">
            
            <!-- Search Input -->
            <div class="relative w-full sm:w-64">
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search events..."
                       class="w-full pl-9 pr-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs placeholder-slate-400 focus:outline-none focus:border-purple-500 focus:ring-1 focus:ring-purple-500/30  transition-all">
                <i class="fa-solid fa-magnifying-glass text-slate-400 absolute left-3 top-3.5 text-xs"></i>
            </div>

            <!-- Category Filter -->
            <select name="type" onchange="this.form.submit()" class="w-full sm:w-44 px-3.5 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs font-semibold focus:outline-none focus:border-purple-500 focus:ring-1 focus:ring-purple-500/30 cursor-pointer">
                <option value="">📁 All Categories</option>
                <option value="workshop" <?= $typeFilter === 'workshop' ? 'selected' : '' ?>>Workshop</option>
                <option value="competition" <?= $typeFilter === 'competition' ? 'selected' : '' ?>>Competition</option>
                <option value="seminar" <?= $typeFilter === 'seminar' ? 'selected' : '' ?>>Seminar</option>
                <option value="cultural" <?= $typeFilter === 'cultural' ? 'selected' : '' ?>>Cultural</option>
                <option value="club_activity" <?= $typeFilter === 'club_activity' ? 'selected' : '' ?>>Club Activity</option>
            </select>

            <!-- Status Filter -->
            <select name="status" onchange="this.form.submit()" class="w-full sm:w-40 px-3.5 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs font-semibold focus:outline-none focus:border-purple-500 focus:ring-1 focus:ring-purple-500/30 cursor-pointer">
                <option value="">📊 All Statuses</option>
                <option value="upcoming" <?= $statusFilter === 'upcoming' ? 'selected' : '' ?>>⏳ Upcoming</option>
                <option value="ongoing" <?= $statusFilter === 'ongoing' ? 'selected' : '' ?>>🟢 Ongoing</option>
                <option value="completed" <?= $statusFilter === 'completed' ? 'selected' : '' ?>>✅ Completed</option>
                <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>🟡 Pending</option>
                <option value="cancelled" <?= $statusFilter === 'cancelled' ? 'selected' : '' ?>>❌ Cancelled</option>
            </select>

            <!-- Sort Order -->
            <select name="sort" onchange="this.form.submit()" class="w-full sm:w-44 px-3.5 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs font-semibold focus:outline-none focus:border-purple-500 focus:ring-1 focus:ring-purple-500/30 cursor-pointer">
                <option value="id_desc" <?= $sortFilter === 'id_desc' ? 'selected' : '' ?>>↕ Sort: Newest First</option>
                <option value="date_asc" <?= $sortFilter === 'date_asc' ? 'selected' : '' ?>>↕ Sort: Date (Earliest)</option>
                <option value="date_desc" <?= $sortFilter === 'date_desc' ? 'selected' : '' ?>>↕ Sort: Date (Latest)</option>
                <option value="title_asc" <?= $sortFilter === 'title_asc' ? 'selected' : '' ?>>↕ Sort: Title (A-Z)</option>
            </select>
        </form>

        <div class="text-xs text-slate-300 font-bold font-mono">
            Total Events: <strong class="text-purple-300 font-extrabold text-sm"><?= count($eventsList) ?></strong>
        </div>
    </div>

    <!-- EVENTS CATALOG GRID (3 Columns Layout matching reference image) -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        <?php if (empty($eventsList)): ?>
            <div class="col-span-full p-12 rounded-3xl bg-[#0c1224] border border-white/10 text-center text-slate-400 space-y-3">
                <i class="fa-solid fa-calendar-xmark text-4xl text-slate-600 block mb-2"></i>
                <div class="text-base font-bold text-white">No matching campus events found in catalog.</div>
                <p class="text-xs text-slate-400">Try adjusting your search query or click "Create New Event" to publish an event.</p>
            </div>
        <?php else: ?>
            <?php foreach ($eventsList as $ev): 
                $imgUrl = getEventImage($ev);
                
                // Event Type Badge Colors
                $typeBadges = [
                    'workshop'    => 'bg-purple-600/90 text-white border-purple-400/40',
                    'competition' => 'bg-amber-500/90 text-slate-950 font-black border-amber-300/40',
                    'cultural'    => 'bg-pink-600/90 text-white border-pink-400/40',
                    'seminar'     => 'bg-purple-600/90 text-slate-950 font-black border-purple-300/40',
                    'club_activity'=> 'bg-teal-600/90 text-white border-teal-400/40'
                ];
                $typeClass = $typeBadges[strtolower($ev['event_type'])] ?? 'bg-blue-600/90 text-white';

                // Status Badge Colors & Icons
                $statusBadges = [
                    'upcoming'  => ['class' => 'bg-indigo-600/90 text-white border-indigo-400/40', 'icon' => '🔵', 'label' => 'Upcoming'],
                    'ongoing'   => ['class' => 'bg-purple-600/90 text-white font-black border-purple-300/50', 'icon' => '🟢', 'label' => 'Ongoing'],
                    'completed' => ['class' => 'bg-emerald-600/90 text-white border-emerald-400/40', 'icon' => '✅', 'label' => 'Completed'],
                    'pending'   => ['class' => 'bg-amber-500/90 text-slate-950 font-black border-amber-300/40', 'icon' => '🟡', 'label' => 'Pending'],
                    'cancelled' => ['class' => 'bg-rose-600/90 text-white border-rose-400/40', 'icon' => '🔴', 'label' => 'Cancelled']
                ];
                $stMeta = $statusBadges[strtolower($ev['status'])] ?? ['class' => 'bg-slate-700 text-white', 'icon' => '•', 'label' => ucfirst($ev['status'])];
            ?>
                <!-- EVENT CARD CONTAINER -->
                <div class="bg-[#0b1329] rounded-3xl overflow-hidden border border-white/10 flex flex-col justify-between group hover:border-purple-500/60 hover:shadow-[0_12px_40px_rgba(168,85,247,0.2)] hover:-translate-y-1.5 transition-all duration-300 shadow-xl h-full">
                    
                    <div>
                        <!-- Top Banner Image with Overlay Badges -->
                        <div class="h-44 relative overflow-hidden bg-slate-900">
                            <img src="<?= htmlspecialchars($imgUrl) ?>" alt="<?= htmlspecialchars($ev['title']) ?>" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500">
                            <div class="absolute inset-0 bg-gradient-to-t from-[#0b1329] via-black/20 to-black/60 p-4 flex flex-col justify-between">
                                
                                <!-- Top Status Badge Floating -->
                                <div class="flex items-center justify-end z-10">
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-black uppercase border shadow-md <?= $stMeta['class'] ?>">
                                        <?= $stMeta['label'] ?>
                                    </span>
                                </div>

                                <!-- Bottom Category Badge Floating -->
                                <div class="flex items-center justify-start z-10">
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-black uppercase border shadow-md <?= $typeClass ?>">
                                        <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $ev['event_type']))) ?>
                                    </span>
                                </div>

                            </div>
                        </div>

                        <!-- Event Info Body -->
                        <div class="p-6 space-y-3">
                            <div>
                                <h3 class="text-base sm:text-lg font-black text-white font-heading group-hover:text-purple-300 transition-colors line-clamp-1">
                                    <?= htmlspecialchars($ev['title']) ?>
                                </h3>
                                <p class="text-xs text-slate-300 line-clamp-2 leading-relaxed font-normal mt-1">
                                    <?= htmlspecialchars($ev['description']) ?>
                                </p>
                            </div>

                            <!-- Schedule & Venue Details -->
                            <div class="space-y-1.5 pt-1 text-xs text-slate-300 font-mono">
                                <div class="flex items-center gap-2 text-slate-300">
                                    <i class="fa-solid fa-calendar text-purple-300 text-xs"></i>
                                    <span><?= date('d M Y', strtotime($ev['event_date'])) ?></span>
                                    <span class="text-slate-500">&bull;</span>
                                    <span><?= date('h:i A', strtotime($ev['start_time'])) ?> - <?= date('h:i A', strtotime($ev['end_time'])) ?></span>
                                </div>
                                <div class="flex items-center gap-2 text-slate-300 truncate">
                                    <i class="fa-solid fa-location-dot text-rose-400 text-xs"></i>
                                    <span class="truncate"><?= htmlspecialchars($ev['venue_name']) ?></span>
                                </div>
                                <div class="flex items-center gap-2 text-purple-200 truncate">
                                    <i class="fa-solid fa-user-shield text-cyan-400 text-xs"></i>
                                    <span class="truncate" title="<?= htmlspecialchars(formatEventEligibilitySummary($ev)) ?>"><?= htmlspecialchars(formatEventEligibilitySummary($ev)) ?></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- FIXED ALIGNED ACTION FOOTER ROW -->
                    <div class="p-5 pt-0 border-t border-white/5 flex items-center justify-between gap-2 mt-2">
                        
                        <!-- Registered / Capacity Left Badge -->
                        <div class="flex items-center gap-1.5 text-xs text-slate-300 font-mono font-bold shrink-0">
                            <i class="fa-solid fa-users text-purple-300 text-xs"></i>
                            <span><?= $ev['registered_count'] ?>/<?= $ev['max_seats'] ?></span>
                        </div>
                        
                        <!-- Right Action Buttons Array -->
                        <div class="flex items-center gap-1.5 shrink-0">
                            <?php if ($viewMode === 'trash'): ?>
                                <a href="<?= BASE_URL ?>/admin/events.php?action=restore_event&id=<?= $ev['id'] ?>" class="px-3 py-1.5 rounded-xl bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 text-xs font-bold transition-all flex items-center gap-1">
                                    <i class="fa-solid fa-rotate-left"></i>
                                    <span>Restore Event</span>
                                </a>
                            <?php else: ?>
                                <!-- Preview Button -->
                                <button type="button" onclick='openSavedEventPreview(<?= json_encode($ev, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' title="Preview Event (Student View)" class="cursor-pointer p-2 rounded-xl bg-cyan-500/10 hover:bg-cyan-500/20 text-cyan-300 hover:text-cyan-200 border border-cyan-500/30 transition-colors">
                                    <i class="fa-solid fa-eye text-xs"></i>
                                </button>

                                <!-- Edit Button -->
                                <button type="button" onclick='openEditModal(<?= json_encode($ev, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' title="Edit Event" class="cursor-pointer p-2 rounded-xl bg-white/5 hover:bg-purple-500/20 text-slate-300 hover:text-purple-300 border border-white/10 transition-colors">
                                    <i class="fa-solid fa-pen-to-square text-xs"></i>
                                </button>

                                <!-- Safe Delete Form with Confirmation & Undo -->
                                <form action="<?= BASE_URL ?>/admin/events.php" method="POST" onsubmit="return confirm('Move \'<?= addslashes(htmlspecialchars($ev['title'])) ?>\' to trash? You can restore it anytime.');" class="inline">
                                    <input type="hidden" name="action" value="delete_event">
                                    <input type="hidden" name="event_id" value="<?= $ev['id'] ?>">
                                    <button type="submit" title="Move to Trash" class="cursor-pointer p-2 rounded-xl bg-white/5 hover:bg-rose-500/20 text-slate-300 hover:text-rose-400 border border-white/10 transition-colors">
                                        <i class="fa-solid fa-trash text-xs"></i>
                                    </button>
                                </form>

                                <!-- Open Workspace Glowing Button (Arrow stays inside, no wrapping) -->
                                <a href="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $ev['id'] ?>" class="cursor-pointer px-3.5 py-2 rounded-xl bg-gradient-to-r from-purple-600 via-indigo-600 to-violet-600 hover:from-purple-500 hover:to-indigo-500 text-white font-black text-xs shadow-md hover:shadow-purple-500/30 hover:scale-[1.03] active:scale-95 transition-all duration-200 whitespace-nowrap inline-flex items-center gap-1.5 shrink-0">
                                    <span>Open Workspace</span>
                                    <i class="fa-solid fa-arrow-right text-[10px]"></i>
                                </a>
                            <?php endif; ?>
                        </div>

                    </div>

                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

</div>

<!-- CREATE / EDIT EVENT MODAL (Enhanced Popup Form) -->
<div id="event-modal" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-md hidden items-center justify-center p-4">
    <div class="max-w-2xl w-full bg-[#0c1224] p-8 rounded-3xl border border-purple-500/40 relative space-y-6 max-h-[90vh] overflow-y-auto shadow-2xl">
        <div class="flex items-center justify-between border-b border-white/10 pb-4">
            <h2 id="modal-heading" class="text-xl font-black text-white font-heading">Create New Campus Event</h2>
            <button type="button" onclick="closeModal()" class="text-slate-400 hover:text-white text-lg cursor-pointer"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="event-modal-form" action="<?= BASE_URL ?>/admin/events.php" method="POST" class="space-y-4" novalidate>
            <input type="hidden" name="action" value="save_event">
            <input type="hidden" name="event_id" id="form_event_id" value="0">

            <div id="modal-validation-error" class="<?= !empty($error) ? '' : 'hidden' ?> p-3.5 rounded-xl bg-rose-950/90 border border-rose-500/40 text-rose-200 text-xs font-bold flex items-center gap-2.5">
                <i class="fa-solid fa-triangle-exclamation text-rose-400 shrink-0"></i>
                <span id="modal-validation-error-text"><?= htmlspecialchars($error) ?></span>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Event Title <span class="text-rose-400">*</span></label>
                <input type="text" name="title" id="form_title" required placeholder="e.g. AI & Machine Learning Bootcamp 2026" class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-500 focus:ring-1 focus:ring-purple-500/30 font-medium">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Event Type <span class="text-rose-400">*</span></label>
                    <select name="event_type" id="form_event_type" required class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-500 focus:ring-1 focus:ring-purple-500/30 font-semibold cursor-pointer">
                        <option value="workshop">💻 Workshop</option>
                        <option value="competition">🏆 Competition</option>
                        <option value="seminar">📢 Seminar</option>
                        <option value="cultural">🎭 Cultural</option>
                        <option value="club_activity">👥 Club Activity</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Organizing Club <span class="text-rose-400">*</span></label>
                    <select name="club_id" id="form_club_id" required class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-500 focus:ring-1 focus:ring-purple-500/30 font-semibold cursor-pointer">
                        <?php foreach ($clubsList as $c): ?>
                            <option value="<?= $c['id'] ?>">🏛️ <?= htmlspecialchars($c['club_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Venue <span class="text-rose-400">*</span></label>
                    <select name="venue_id" id="form_venue_id" required class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-500 focus:ring-1 focus:ring-purple-500/30 font-semibold cursor-pointer">
                        <?php foreach ($venuesList as $v): ?>
                            <option value="<?= $v['id'] ?>">📍 <?= htmlspecialchars($v['venue_name']) ?> (Cap: <?= $v['seating_capacity'] ?>)</option>
                        <?php endforeach; ?>
                        <option value="other">➕ Custom / Other Venue...</option>
                    </select>
                </div>
            </div>

            <!-- Custom Venue Input (Triggered when "Other" is selected) -->
            <div id="custom_venue_container" class="hidden">
                <label class="block text-xs font-bold text-purple-300 uppercase tracking-wider mb-1">Enter Custom Venue Name <span class="text-rose-400">*</span></label>
                <input type="text" name="custom_venue" id="form_custom_venue" placeholder="e.g. Open Air Theatre / Block B Hall 4" class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-purple-500/40 text-white text-xs focus:outline-none focus:border-purple-400">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Description <span class="text-rose-400">*</span></label>
                <textarea name="description" id="form_description" rows="3" required placeholder="Explore objectives, hands-on sessions, and agenda..." class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-500 focus:ring-1 focus:ring-purple-500/30"></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Event Date <span class="text-rose-400">*</span></label>
                    <input type="date" name="event_date" id="form_event_date" required min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime('+3 days')) ?>" class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-500 focus:ring-1 focus:ring-purple-500/30 font-mono">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Max Capacity <span class="text-rose-400">*</span></label>
                    <input type="number" name="max_seats" id="form_max_seats" required min="1" value="60" class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-500 focus:ring-1 focus:ring-purple-500/30 font-mono">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Start Time (AM / PM) <span class="text-rose-400">*</span></label>
                    <?= render12HourTimePicker('start_time', 'form_start_time', '10:00', 'dark') ?>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">End Time (AM / PM) <span class="text-rose-400">*</span></label>
                    <?= render12HourTimePicker('end_time', 'form_end_time', '12:00', 'dark') ?>
                </div>
            </div>

            <div class="p-3 rounded-xl bg-[#070b16] border border-purple-500/25 flex items-start gap-3">
                <input type="checkbox" name="is_special_schedule" id="form_is_special_schedule" value="1" class="mt-0.5 rounded border-white/20 bg-slate-900 text-purple-500 focus:ring-purple-500 cursor-pointer">
                <label for="form_is_special_schedule" class="text-xs text-slate-300 cursor-pointer leading-snug">
                    <span class="font-bold text-purple-300 block">Approved Special-Event Schedule (Admin Override)</span>
                    <span class="text-[11px] text-slate-400">Regular campus events must run between 07:00 AM and 09:00 PM (Asia/Kolkata). Enable only for authorized special events.</span>
                </label>
            </div>

            <!-- Event Eligibility Configuration -->
            <div class="p-4 rounded-2xl bg-[#070b16] border border-cyan-500/25 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <span class="block text-xs font-black text-cyan-300 uppercase tracking-wider">Event Eligibility</span>
                        <span class="text-[11px] text-slate-400">Control which student courses and semesters can register for this event.</span>
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-300 mb-1.5">Eligibility Mode</label>
                    <select name="eligibility_mode" id="form_eligibility_mode" class="cp-eligibility-select w-full px-3.5 py-2.5 rounded-xl bg-[#0c1224] border border-cyan-400/35 text-white text-xs font-semibold cursor-pointer">
                        <option value="all_all" class="bg-slate-50 text-slate-900 font-semibold">1. All Courses – All Semesters</option>
                        <option value="selected_all" class="bg-slate-50 text-slate-900 font-semibold">2. Selected Courses – All Semesters</option>
                        <option value="all_selected" class="bg-slate-50 text-slate-900 font-semibold">3. All Courses – Selected Semesters</option>
                        <option value="selected_selected" class="bg-slate-50 text-slate-900 font-semibold">4. Selected Courses – Selected Semesters</option>
                    </select>
                </div>

                <div id="form_eligibility_courses_wrap" class="hidden space-y-2 pt-1">
                    <span class="block text-[11px] font-bold text-purple-300 uppercase tracking-wider">Allowed Courses / Departments (Multi-select)</span>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                        <?php foreach ($supportedCourses as $courseOpt): ?>
                            <label class="flex items-center gap-2 px-3 py-2 rounded-xl bg-[#0c1224] border border-white/10 hover:border-purple-400/50 text-xs text-slate-200 cursor-pointer">
                                <input type="checkbox" name="eligibility_courses[]" value="<?= htmlspecialchars($courseOpt) ?>" class="elig-course-cb rounded border-white/20 bg-slate-900 text-purple-500">
                                <span class="truncate"><?= htmlspecialchars($courseOpt) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div id="form_eligibility_semesters_wrap" class="hidden space-y-2 pt-1">
                    <span class="block text-[11px] font-bold text-cyan-300 uppercase tracking-wider">Allowed Semesters (Multi-select)</span>
                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                        <?php foreach ($supportedSemesters as $semOpt): ?>
                            <label class="flex items-center gap-2 px-3 py-2 rounded-xl bg-[#0c1224] border border-white/10 hover:border-cyan-400/50 text-xs text-slate-200 cursor-pointer">
                                <input type="checkbox" name="eligibility_semesters[]" value="<?= htmlspecialchars($semOpt) ?>" class="elig-sem-cb rounded border-white/20 bg-slate-900 text-cyan-500">
                                <span class="truncate"><?= htmlspecialchars($semOpt) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Banner Image URL or Filename</label>
                <input type="text" name="banner_image" id="form_banner_image" placeholder="Leave blank for automatic category banner image" class="w-full px-4 py-2.5 rounded-xl bg-[#070b16] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-500 focus:ring-1 focus:ring-purple-500/30 font-mono">
            </div>

            <div class="pt-4 flex flex-wrap items-center justify-between gap-3 border-t border-white/10">
                <button type="button" onclick="openFormEventPreview()" class="cursor-pointer px-4 py-2.5 rounded-xl bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-300 border border-cyan-400/40 font-extrabold text-xs flex items-center gap-2 transition-all">
                    <i class="fa-solid fa-eye"></i>
                    <span>Preview Student View</span>
                </button>
                <div class="flex items-center gap-3 ml-auto">
                    <button type="button" onclick="closeModal()" class="cursor-pointer px-5 py-2.5 rounded-xl bg-white/10 hover:bg-white/20 text-slate-300 font-bold text-xs transition-colors">Cancel</button>
                    <button type="submit" class="cursor-pointer px-6 py-2.5 rounded-xl bg-gradient-to-r from-purple-600 via-indigo-600 to-violet-600 hover:from-purple-500 hover:to-indigo-500 text-white font-black text-xs shadow-lg shadow-purple-600/25 transition-all">Save Event</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ADMIN EVENT PREVIEW MODAL (Matches Student Portal Event Details Design) -->
<div id="event-preview-modal" class="fixed inset-0 z-[60] bg-black/85 backdrop-blur-md hidden items-center justify-center p-3 sm:p-6">
    <div class="max-w-4xl w-full bg-[#070b16] rounded-3xl border border-cyan-400/35 shadow-[0_25px_70px_rgba(0,0,0,0.85),0_0_40px_rgba(0,210,255,0.16)] max-h-[92vh] overflow-y-auto">
        <!-- Preview Top Bar -->
        <div class="sticky top-0 z-20 bg-[#0b1120]/95 backdrop-blur-xl border-b border-white/10 px-5 sm:px-7 py-3.5 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2.5">
                <span class="px-2.5 py-1 rounded-full text-[11px] font-black uppercase tracking-wider bg-cyan-500/15 text-cyan-300 border border-cyan-400/35">
                    <i class="fa-solid fa-eye mr-1"></i> Student Portal Preview
                </span>
                <span id="preview_mode_note" class="text-xs text-slate-300 font-medium">Read-only preview — no database changes are made</span>
            </div>
            <button type="button" onclick="closeEventPreview()" class="cursor-pointer px-4 py-1.5 rounded-xl bg-white/10 hover:bg-white/20 text-white text-xs font-bold flex items-center gap-1.5 transition-colors">
                <i class="fa-solid fa-arrow-left text-cyan-400"></i>
                <span id="preview_close_label">Back to Editor</span>
            </button>
        </div>

        <!-- Student-Style Event Content -->
        <div class="p-5 sm:p-8 space-y-6">
            <!-- Banner Image -->
            <div class="relative w-full h-52 sm:h-72 rounded-2xl overflow-hidden border border-white/10 bg-[#0b1120] shadow-xl">
                <img id="preview_banner_img" src="" alt="Event Preview Banner" class="w-full h-full object-cover">
                <div class="absolute inset-0 bg-gradient-to-t from-[#070b16] via-black/20 to-black/50"></div>
                <div class="absolute top-4 left-4 flex flex-wrap items-center gap-2">
                    <span id="preview_type_badge" class="px-3.5 py-1.5 rounded-xl text-xs font-black uppercase tracking-wider bg-cyan-500/90 text-slate-950 border border-cyan-300/40 shadow-lg">Workshop</span>
                    <span id="preview_status_badge" class="px-3 py-1.5 rounded-xl text-xs font-bold uppercase tracking-wider bg-black/70 text-cyan-300 border border-cyan-400/40 backdrop-blur-md">Upcoming</span>
                </div>
            </div>

            <!-- Title & Key Meta -->
            <div class="border-b border-white/10 pb-5 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <span id="preview_club_name" class="inline-flex items-center gap-1.5 text-sm font-bold text-indigo-300">
                        <i class="fa-solid fa-people-roof text-indigo-400"></i>
                        <span>Club</span>
                    </span>
                    <div class="inline-flex items-center gap-2 text-xs sm:text-sm font-bold text-slate-200 bg-white/[0.04] px-3.5 py-1.5 rounded-xl border border-white/10">
                        <i class="fa-regular fa-clock text-cyan-400"></i>
                        <span id="preview_time_range">10:00 AM - 12:00 PM</span>
                    </div>
                </div>

                <h2 id="preview_title" class="text-2xl sm:text-3xl font-black text-white leading-tight break-words">Untitled Event</h2>

                <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs sm:text-sm text-slate-300 font-medium">
                    <span class="flex items-center gap-1.5">
                        <i class="fa-regular fa-calendar-check text-cyan-400"></i>
                        <span id="preview_date_text">-</span>
                    </span>
                    <span class="flex items-center gap-1.5">
                        <i class="fa-solid fa-chair text-purple-300"></i>
                        <span id="preview_capacity_text">0 / 60 Seats</span>
                    </span>
                    <span class="flex items-center gap-1.5">
                        <i class="fa-solid fa-hourglass-half text-amber-400"></i>
                        <span>Deadline: <strong id="preview_deadline_text" class="text-amber-200">-</strong></span>
                    </span>
                </div>
            </div>

            <!-- Description -->
            <div class="space-y-2">
                <h3 class="text-xs font-black text-cyan-300 uppercase tracking-widest">About This Activity</h3>
                <p id="preview_description" class="text-sm sm:text-base text-slate-200 leading-relaxed whitespace-pre-line break-words">No description provided yet.</p>
            </div>

            <!-- Extra Event Details (Trainer / Topics / Rules if available) -->
            <div id="preview_extra_section" class="hidden grid-cols-1 md:grid-cols-2 gap-4">
                <div id="preview_trainer_box" class="hidden p-4 rounded-2xl bg-amber-950/20 border border-amber-500/30 space-y-2">
                    <div class="text-xs font-black text-amber-300 uppercase tracking-wider flex items-center gap-2">
                        <i class="fa-solid fa-chalkboard-user"></i> Workshop Trainer &amp; Topics
                    </div>
                    <p id="preview_trainer_name" class="text-sm font-bold text-white"></p>
                    <p id="preview_workshop_topics" class="text-xs text-slate-200 whitespace-pre-line"></p>
                </div>
                <div id="preview_rules_box" class="hidden p-4 rounded-2xl bg-rose-950/20 border border-rose-500/30 space-y-2">
                    <div class="text-xs font-black text-rose-300 uppercase tracking-wider flex items-center gap-2">
                        <i class="fa-solid fa-trophy"></i> Competition Rules
                    </div>
                    <p id="preview_competition_rules" class="text-xs text-slate-200 whitespace-pre-line"></p>
                </div>
            </div>

            <!-- Venue Card -->
            <div class="p-5 rounded-2xl bg-[#0b1120] border border-white/10 space-y-4">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-rose-500/20 text-rose-400 flex items-center justify-center border border-rose-500/30 shrink-0">
                        <i class="fa-solid fa-map-location-dot"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-black text-white">Event Venue &amp; Details</h3>
                        <p id="preview_venue_name" class="text-xs sm:text-sm text-cyan-300 font-semibold">Campus Venue</p>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                    <div class="p-3 rounded-xl bg-black/40 border border-white/10">
                        <span class="text-slate-400 font-bold block mb-0.5">Building &amp; Floor</span>
                        <span id="preview_venue_block" class="font-bold text-white">Campus Block</span>
                    </div>
                    <div class="p-3 rounded-xl bg-black/40 border border-white/10">
                        <span class="text-slate-400 font-bold block mb-0.5">Landmark</span>
                        <span id="preview_venue_landmark" class="font-bold text-slate-200">-</span>
                    </div>
                    <div class="p-3 rounded-xl bg-black/40 border border-white/10">
                        <span class="text-slate-400 font-bold block mb-0.5">Event Capacity</span>
                        <span id="preview_venue_capacity" class="font-bold text-cyan-300 font-mono">60 Seats</span>
                    </div>
                </div>
            </div>

            <!-- Eligibility Card -->
            <div class="p-4 rounded-2xl bg-cyan-950/25 border border-cyan-500/30 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="space-y-1">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-black uppercase tracking-wider bg-cyan-500/20 text-cyan-300 border border-cyan-400/35">
                            <i class="fa-solid fa-user-shield mr-1"></i> Eligibility
                        </span>
                        <span id="preview_eligibility_summary" class="text-xs sm:text-sm font-bold text-white">All Courses &bull; All Semesters</span>
                    </div>
                    <p id="preview_special_schedule_note" class="hidden text-xs text-purple-300 font-semibold">
                        <i class="fa-solid fa-clock mr-1"></i> Approved Special-Event Schedule Enabled
                    </p>
                </div>
            </div>

            <!-- Simulated Student Registration Footer -->
            <div class="p-5 rounded-2xl bg-[#0b1120] border border-cyan-500/25 text-center space-y-2">
                <p class="text-xs text-slate-300">Student Portal Registration Action (Disabled in Preview Mode)</p>
                <button type="button" disabled class="px-6 py-3 rounded-xl bg-gradient-to-r from-cyan-400 to-sky-600 text-slate-950 font-black text-xs uppercase tracking-wider opacity-75 cursor-not-allowed">
                    <i class="fa-solid fa-ticket mr-1.5"></i> Confirm Registration &amp; Generate Pass
                </button>
            </div>
        </div>
    </div>
</div>

<script>
const CAMPUS_VENUES_MAP = <?= json_encode(array_column($venuesList, null, 'id'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const CAMPUS_CLUBS_MAP  = <?= json_encode(array_column($clubsList, 'club_name', 'id'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const CAMPUS_BASE_URL   = <?= json_encode(BASE_URL) ?>;
let currentModalEventMeta = null;

function formatTime12Label(hhmm) {
    const m = String(hhmm || '').match(/^(\d{2}):(\d{2})/);
    if (!m) return hhmm || '-';
    let h = parseInt(m[1], 10);
    const min = m[2];
    const ap = h >= 12 ? 'PM' : 'AM';
    let h12 = h % 12;
    if (h12 === 0) h12 = 12;
    return `${String(h12).padStart(2, '0')}:${min} ${ap}`;
}

function formatDateNice(ymd) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(String(ymd || ''))) return ymd || 'Date not set';
    const d = new Date(ymd + 'T00:00:00');
    return d.toLocaleDateString('en-IN', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' });
}

function resolvePreviewImage(bannerInput, title, desc, eventType) {
    const raw = String(bannerInput || '').trim();
    if (/^https?:\/\//i.test(raw)) return raw;
    if (raw !== '') return `${CAMPUS_BASE_URL}/assets/images/events/${raw}`;

    const text = (String(title || '') + ' ' + String(desc || '')).toLowerCase();
    if (/\bai\b|artificial intelligence|cyber|cybersecurity|ethical hacking/.test(text)) {
        return 'https://images.unsplash.com/photo-1677442136019-21780efad99a?auto=format&fit=crop&w=800&q=80';
    }
    if (/\bjava\b|quiz|programming quiz/.test(text)) {
        return 'https://images.unsplash.com/photo-1517694712202-14dd9538aa97?auto=format&fit=crop&w=800&q=80';
    }
    if (/kalanjali|cultural|dance|folk|sangeet|stage performance/.test(text)) {
        return 'https://images.unsplash.com/photo-1514525253161-7a46d19cd819?auto=format&fit=crop&w=800&q=80';
    }
    if (/dhwani|acoustic|singing|solo singing|music|concert|band/.test(text)) {
        return 'https://images.unsplash.com/photo-1511671782779-c97d3d27a1d4?auto=format&fit=crop&w=800&q=80';
    }
    if (/php|full-stack|web|webdev|frontend|backend|bootcamp/.test(text)) {
        return 'https://images.unsplash.com/photo-1555066931-4365d14bab8c?auto=format&fit=crop&w=800&q=80';
    }
    if (/codeclash|coding battle|speed programming|hackathon|code clash/.test(text)) {
        return 'https://images.unsplash.com/photo-1504384308090-c894fdcc538d?auto=format&fit=crop&w=800&q=80';
    }
    if (/career|guidance|seminar|keynote|leadership|placement/.test(text)) {
        return 'https://images.unsplash.com/photo-1475721027785-f74eccf877e2?auto=format&fit=crop&w=800&q=80';
    }
    const defaults = {
        workshop: 'https://images.unsplash.com/photo-1531482615713-2afd69097998?auto=format&fit=crop&w=800&q=80',
        competition: 'https://images.unsplash.com/photo-1517245386807-bb43f82c33c4?auto=format&fit=crop&w=800&q=80',
        seminar: 'https://images.unsplash.com/photo-1475721027785-f74eccf877e2?auto=format&fit=crop&w=800&q=80',
        cultural: 'https://images.unsplash.com/photo-1514525253161-7a46d19cd819?auto=format&fit=crop&w=800&q=80',
        club_activity: 'https://images.unsplash.com/photo-1522071820081-009f0129c71c?auto=format&fit=crop&w=800&q=80'
    };
    return defaults[String(eventType || '').toLowerCase()] || 'https://images.unsplash.com/photo-1523580494863-6f3031224c94?auto=format&fit=crop&w=800&q=80';
}

function renderEventPreviewModal(data, closeLabelText) {
    const typeRaw = String(data.event_type || 'workshop');
    const typeLabel = typeRaw.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());

    document.getElementById('preview_title').textContent = data.title || 'Untitled Event';
    document.getElementById('preview_description').textContent = data.description || 'No description provided yet.';
    document.getElementById('preview_type_badge').textContent = typeLabel;
    document.getElementById('preview_status_badge').textContent = (data.status || 'upcoming').replace(/_/g, ' ');
    document.getElementById('preview_club_name').querySelector('span').textContent = data.club_name || 'Campus Club';
    document.getElementById('preview_date_text').textContent = formatDateNice(data.event_date);
    document.getElementById('preview_time_range').textContent = `${formatTime12Label(data.start_time)} - ${formatTime12Label(data.end_time)}`;

    const booked = Number(data.registered_count || 0);
    const maxSeats = Number(data.max_seats || 60);
    document.getElementById('preview_capacity_text').textContent = `${booked} / ${maxSeats} Seats Booked`;
    document.getElementById('preview_venue_capacity').textContent = `${maxSeats} Event Capacity`;

    let deadlineText = 'Closes at event start';
    if (data.registration_deadline) {
        deadlineText = String(data.registration_deadline).replace('T', ' ');
    } else if (data.event_date && data.start_time) {
        deadlineText = `${formatDateNice(data.event_date)} • ${formatTime12Label(data.start_time)}`;
    }
    document.getElementById('preview_deadline_text').textContent = deadlineText;

    document.getElementById('preview_venue_name').textContent = data.venue_name || 'Campus Venue';
    document.getElementById('preview_venue_block').textContent = data.venue_block || 'Campus Block';
    document.getElementById('preview_venue_landmark').textContent = data.venue_landmark || 'Check Campus Guide';
    document.getElementById('preview_eligibility_summary').textContent = data.eligibility_summary || 'All Courses • All Semesters';

    const specNote = document.getElementById('preview_special_schedule_note');
    if (specNote) specNote.classList.toggle('hidden', !data.is_special_schedule);

    const imgEl = document.getElementById('preview_banner_img');
    imgEl.onerror = function() { this.onerror = null; this.src = `${CAMPUS_BASE_URL}/assets/images/events/default.svg`; };
    imgEl.src = resolvePreviewImage(data.banner_image, data.title, data.description, typeRaw);

    const trainerBox = document.getElementById('preview_trainer_box');
    const rulesBox = document.getElementById('preview_rules_box');
    const extraSec = document.getElementById('preview_extra_section');
    const hasTrainer = Boolean((data.trainer_name || '').trim() || (data.workshop_topics || '').trim());
    const hasRules = Boolean((data.competition_rules || '').trim());
    trainerBox.classList.toggle('hidden', !hasTrainer);
    rulesBox.classList.toggle('hidden', !hasRules);
    extraSec.classList.toggle('hidden', !(hasTrainer || hasRules));
    extraSec.classList.toggle('grid', hasTrainer || hasRules);
    if (hasTrainer) {
        document.getElementById('preview_trainer_name').textContent = [data.trainer_name, data.trainer_designation].filter(Boolean).join(' — ');
        document.getElementById('preview_workshop_topics').textContent = data.workshop_topics || '';
    }
    if (hasRules) {
        document.getElementById('preview_competition_rules').textContent = data.competition_rules || '';
    }

    document.getElementById('preview_close_label').textContent = closeLabelText || 'Back to Editor';
    const modal = document.getElementById('event-preview-modal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function openFormEventPreview() {
    const venueSel = document.getElementById('form_venue_id');
    const venueId = venueSel.value;
    const customVenue = document.getElementById('form_custom_venue').value.trim();
    const venueObj = CAMPUS_VENUES_MAP[venueId] || null;
    const clubId = document.getElementById('form_club_id').value;

    const eligMode = document.getElementById('form_eligibility_mode').value;
    const selCourses = Array.from(document.querySelectorAll('.elig-course-cb:checked')).map(cb => cb.value);
    const selSems = Array.from(document.querySelectorAll('.elig-sem-cb:checked')).map(cb => cb.value);
    const coursePart = (eligMode === 'selected_all' || eligMode === 'selected_selected')
        ? (selCourses.length ? selCourses.join(', ') : 'Selected Courses (none chosen yet)')
        : 'All Courses';
    const semPart = (eligMode === 'all_selected' || eligMode === 'selected_selected')
        ? (selSems.length ? selSems.join(', ') : 'Selected Semesters (none chosen yet)')
        : 'All Semesters';

    renderEventPreviewModal({
        title: document.getElementById('form_title').value.trim(),
        description: document.getElementById('form_description').value.trim(),
        event_type: document.getElementById('form_event_type').value,
        club_name: CAMPUS_CLUBS_MAP[clubId] || 'Campus Club',
        venue_name: venueId === 'other' ? (customVenue || 'Custom Venue') : (venueObj ? venueObj.venue_name : 'Campus Venue'),
        venue_block: venueObj ? `${venueObj.building_block || ''}${venueObj.floor_level ? ', ' + venueObj.floor_level : ''}` : 'Custom Campus Venue',
        venue_landmark: venueObj ? (venueObj.landmark || 'Campus Campus Guide') : 'Custom Location',
        event_date: document.getElementById('form_event_date').value,
        start_time: document.getElementById('form_start_time').value,
        end_time: document.getElementById('form_end_time').value,
        max_seats: document.getElementById('form_max_seats').value,
        banner_image: document.getElementById('form_banner_image').value,
        is_special_schedule: document.getElementById('form_is_special_schedule').checked,
        eligibility_summary: `${coursePart} • ${semPart}`,
        registered_count: currentModalEventMeta ? currentModalEventMeta.registered_count : 0,
        status: currentModalEventMeta ? currentModalEventMeta.status : 'upcoming',
        registration_deadline: currentModalEventMeta ? currentModalEventMeta.registration_deadline : '',
        trainer_name: currentModalEventMeta ? currentModalEventMeta.trainer_name : '',
        trainer_designation: currentModalEventMeta ? currentModalEventMeta.trainer_designation : '',
        workshop_topics: currentModalEventMeta ? currentModalEventMeta.workshop_topics : '',
        competition_rules: currentModalEventMeta ? currentModalEventMeta.competition_rules : ''
    }, 'Back to Editor');
}

function openSavedEventPreview(ev) {
    if (!ev) return;
    const venueObj = CAMPUS_VENUES_MAP[ev.venue_id] || null;
    let cList = [];
    let sList = [];
    try { cList = ev.eligibility_courses ? (Array.isArray(ev.eligibility_courses) ? ev.eligibility_courses : JSON.parse(ev.eligibility_courses)) : []; } catch (_) {}
    try { sList = ev.eligibility_semesters ? (Array.isArray(ev.eligibility_semesters) ? ev.eligibility_semesters : JSON.parse(ev.eligibility_semesters)) : []; } catch (_) {}
    const cPart = ev.eligibility_course_mode === 'selected' && cList.length ? cList.join(', ') : 'All Courses';
    const sPart = ev.eligibility_semester_mode === 'selected' && sList.length ? sList.join(', ') : 'All Semesters';

    renderEventPreviewModal({
        title: ev.title,
        description: ev.description,
        event_type: ev.event_type,
        club_name: ev.club_name || CAMPUS_CLUBS_MAP[ev.club_id] || 'Campus Club',
        venue_name: ev.venue_name || (venueObj ? venueObj.venue_name : 'Campus Venue'),
        venue_block: venueObj ? `${venueObj.building_block || ''}${venueObj.floor_level ? ', ' + venueObj.floor_level : ''}` : 'Campus Block',
        venue_landmark: venueObj ? (venueObj.landmark || 'See Campus Guide') : 'See Campus Guide',
        event_date: ev.event_date,
        start_time: ev.start_time,
        end_time: ev.end_time,
        max_seats: ev.max_seats,
        banner_image: ev.banner_image,
        is_special_schedule: Number(ev.is_special_schedule) === 1,
        eligibility_summary: `${cPart} • ${sPart}`,
        registered_count: ev.registered_count || 0,
        status: ev.status || 'upcoming',
        registration_deadline: ev.registration_deadline || '',
        trainer_name: ev.trainer_name || '',
        trainer_designation: ev.trainer_designation || '',
        workshop_topics: ev.workshop_topics || '',
        competition_rules: ev.competition_rules || ''
    }, 'Close Preview');
}

function closeEventPreview() {
    const modal = document.getElementById('event-preview-modal');
    if (modal) {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
}

function getKolkataNow() {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Kolkata',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false
    }).formatToParts(new Date());
    const map = {};
    parts.forEach(p => { if (p.type !== 'literal') map[p.type] = p.value; });
    const hour = map.hour === '24' ? '00' : map.hour;
    return {
        date: `${map.year}-${map.month}-${map.day}`,
        hhmm: `${hour}:${map.minute}`
    };
}

function showModalError(msg) {
    const box = document.getElementById('modal-validation-error');
    const txt = document.getElementById('modal-validation-error-text');
    if (box && txt) {
        txt.textContent = msg;
        box.classList.remove('hidden');
        box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
}

function clearModalError() {
    const box = document.getElementById('modal-validation-error');
    if (box) box.classList.add('hidden');
}

// Toggle Custom Venue Input when "Other" is selected
document.getElementById('form_venue_id').addEventListener('change', function() {
    const customContainer = document.getElementById('custom_venue_container');
    if (this.value === 'other') {
        customContainer.classList.remove('hidden');
    } else {
        customContainer.classList.add('hidden');
    }
});

// Client-side Asia/Kolkata Event Date & Time Validation
document.getElementById('event-modal-form').addEventListener('submit', function(e) {
    clearModalError();
    const title = document.getElementById('form_title').value.trim();
    const desc = document.getElementById('form_description').value.trim();
    const venueVal = document.getElementById('form_venue_id').value;
    const customVenue = document.getElementById('form_custom_venue').value.trim();
    const eventDate = document.getElementById('form_event_date').value.trim();
    const startTime = document.getElementById('form_start_time').value.trim();
    const endTime = document.getElementById('form_end_time').value.trim();
    const maxSeats = parseInt(document.getElementById('form_max_seats').value, 10);
    const isSpecial = document.getElementById('form_is_special_schedule').checked;

    if (!title || !desc) {
        e.preventDefault();
        showModalError('Event title and description are required.');
        return;
    }
    if (venueVal === 'other' && !customVenue) {
        e.preventDefault();
        showModalError('Please enter a custom venue name.');
        return;
    }
    if (!maxSeats || maxSeats <= 0) {
        e.preventDefault();
        showModalError('Max capacity must be greater than zero.');
        return;
    }
    if (!/^\d{4}-\d{2}-\d{2}$/.test(eventDate)) {
        e.preventDefault();
        showModalError('Please select a valid event date.');
        return;
    }
    if (!/^\d{2}:\d{2}(:\d{2})?$/.test(startTime) || !/^\d{2}:\d{2}(:\d{2})?$/.test(endTime)) {
        e.preventDefault();
        showModalError('Please enter valid start and end times for the event.');
        return;
    }

    const nowIst = getKolkataNow();
    const startHm = startTime.substring(0, 5);
    const endHm = endTime.substring(0, 5);

    if (eventDate < nowIst.date) {
        e.preventDefault();
        showModalError("Event date cannot be in the past. Please select today's date or a future date.");
        return;
    }
    if (endHm <= startHm) {
        e.preventDefault();
        showModalError('Event end time must be later than its start time.');
        return;
    }
    if (eventDate === nowIst.date && startHm <= nowIst.hhmm) {
        e.preventDefault();
        showModalError('This event time has already passed. Please select a future time.');
        return;
    }
    if (!isSpecial && (startHm < '07:00' || startHm > '21:00' || endHm < '07:00' || endHm > '21:00')) {
        e.preventDefault();
        showModalError('Please select a valid event time between 07:00 AM and 09:00 PM.');
        return;
    }

    const eligMode = document.getElementById('form_eligibility_mode').value;
    const checkedCourses = document.querySelectorAll('.elig-course-cb:checked').length;
    const checkedSems = document.querySelectorAll('.elig-sem-cb:checked').length;
    if ((eligMode === 'selected_all' || eligMode === 'selected_selected') && checkedCourses === 0) {
        e.preventDefault();
        showModalError('Please select at least one allowed course for event eligibility.');
        return;
    }
    if ((eligMode === 'all_selected' || eligMode === 'selected_selected') && checkedSems === 0) {
        e.preventDefault();
        showModalError('Please select at least one allowed semester for event eligibility.');
        return;
    }
});

function toggleEligibilityModalSections() {
    const mode = document.getElementById('form_eligibility_mode')?.value || 'all_all';
    const cWrap = document.getElementById('form_eligibility_courses_wrap');
    const sWrap = document.getElementById('form_eligibility_semesters_wrap');
    if (cWrap) cWrap.classList.toggle('hidden', !(mode === 'selected_all' || mode === 'selected_selected'));
    if (sWrap) sWrap.classList.toggle('hidden', !(mode === 'all_selected' || mode === 'selected_selected'));
}

function applyEligibilityToModal(ev) {
    const cMode = (ev && ev.eligibility_course_mode === 'selected') ? 'selected' : 'all';
    const sMode = (ev && ev.eligibility_semester_mode === 'selected') ? 'selected' : 'all';
    const modeEl = document.getElementById('form_eligibility_mode');
    if (modeEl) modeEl.value = `${cMode}_${sMode}`;

    let courses = [];
    let sems = [];
    try { courses = ev && ev.eligibility_courses ? (Array.isArray(ev.eligibility_courses) ? ev.eligibility_courses : JSON.parse(ev.eligibility_courses)) : []; } catch (_) { courses = []; }
    try { sems = ev && ev.eligibility_semesters ? (Array.isArray(ev.eligibility_semesters) ? ev.eligibility_semesters : JSON.parse(ev.eligibility_semesters)) : []; } catch (_) { sems = []; }

    const cLower = new Set((courses || []).map(x => String(x).trim().toLowerCase()));
    const sLower = new Set((sems || []).map(x => String(x).trim().toLowerCase()));
    document.querySelectorAll('.elig-course-cb').forEach(cb => { cb.checked = cLower.has(cb.value.trim().toLowerCase()); });
    document.querySelectorAll('.elig-sem-cb').forEach(cb => { cb.checked = sLower.has(cb.value.trim().toLowerCase()); });
    toggleEligibilityModalSections();
}

document.getElementById('form_eligibility_mode')?.addEventListener('change', toggleEligibilityModalSections);

function setTimePicker12(targetId, hhmm24) {
    const hidden = document.getElementById(targetId);
    const hSel = document.getElementById(targetId + '_h');
    const mSel = document.getElementById(targetId + '_m');
    const apSel = document.getElementById(targetId + '_ap');
    if (!hidden || !hSel || !mSel || !apSel) return;
    const match = String(hhmm24 || '').match(/^(\d{2}):(\d{2})/);
    if (!match) return;
    let h24 = parseInt(match[1], 10);
    const m24 = match[2];
    const ap = h24 >= 12 ? 'PM' : 'AM';
    let h12 = h24 % 12;
    if (h12 === 0) h12 = 12;
    hSel.value = String(h12).padStart(2, '0');
    mSel.value = m24;
    apSel.value = ap;
    hidden.value = String(h24).padStart(2, '0') + ':' + m24;
}

function syncTimePickerFromDropdowns(targetId) {
    const hidden = document.getElementById(targetId);
    const hSel = document.getElementById(targetId + '_h');
    const mSel = document.getElementById(targetId + '_m');
    const apSel = document.getElementById(targetId + '_ap');
    if (!hidden || !hSel || !mSel || !apSel) return;
    if (!hSel.value || !mSel.value) {
        hidden.value = '';
        return;
    }
    let h12 = parseInt(hSel.value, 10);
    const ap = apSel.value;
    let h24 = h12 % 12;
    if (ap === 'PM') h24 += 12;
    hidden.value = String(h24).padStart(2, '0') + ':' + mSel.value;
    hidden.dispatchEvent(new Event('input', { bubbles: true }));
}

document.querySelectorAll('.cp-time12-wrap').forEach(function(wrap) {
    const tid = wrap.dataset.target;
    ['_h', '_m', '_ap'].forEach(function(suf) {
        const el = document.getElementById(tid + suf);
        if (el) el.addEventListener('change', function() { syncTimePickerFromDropdowns(tid); });
    });
});

function openCreateModal() {
    clearModalError();
    currentModalEventMeta = null;
    const nowIst = getKolkataNow();
    document.getElementById('modal-heading').innerText = 'Create New Campus Event';
    document.getElementById('form_event_id').value = '0';
    document.getElementById('form_title').value = '';
    document.getElementById('form_description').value = '';
    document.getElementById('form_event_date').min = nowIst.date;
    setTimePicker12('form_start_time', '10:00');
    setTimePicker12('form_end_time', '12:00');
    document.getElementById('form_max_seats').value = '60';
    document.getElementById('form_banner_image').value = '';
    document.getElementById('form_venue_id').value = '1';
    document.getElementById('form_is_special_schedule').checked = false;
    applyEligibilityToModal(null);
    document.getElementById('custom_venue_container').classList.add('hidden');
    document.getElementById('event-modal').classList.remove('hidden');
    document.getElementById('event-modal').classList.add('flex');
}

function openEditModal(ev, preserveError = false) {
    if (!preserveError) clearModalError();
    currentModalEventMeta = ev || null;
    const nowIst = getKolkataNow();
    document.getElementById('modal-heading').innerText = (Number(ev.id) > 0 ? 'Edit Event: ' + ev.title : 'Create New Campus Event');
    document.getElementById('form_event_id').value = ev.id || '0';
    document.getElementById('form_title').value = ev.title || '';
    document.getElementById('form_event_type').value = ev.event_type || 'workshop';
    document.getElementById('form_club_id').value = ev.club_id || '1';
    document.getElementById('form_venue_id').value = ev.venue_id || '1';
    document.getElementById('form_custom_venue').value = ev.custom_venue || '';
    document.getElementById('form_description').value = ev.description || '';
    document.getElementById('form_event_date').min = nowIst.date;
    document.getElementById('form_event_date').value = ev.event_date || '';
    setTimePicker12('form_start_time', ev.start_time ? ev.start_time.substring(0, 5) : '10:00');
    setTimePicker12('form_end_time', ev.end_time ? ev.end_time.substring(0, 5) : '12:00');
    document.getElementById('form_max_seats').value = ev.max_seats || 60;
    document.getElementById('form_banner_image').value = ev.banner_image || '';
    document.getElementById('form_is_special_schedule').checked = Number(ev.is_special_schedule) === 1;
    applyEligibilityToModal(ev);
    if (String(ev.venue_id) === 'other') {
        document.getElementById('custom_venue_container').classList.remove('hidden');
    } else {
        document.getElementById('custom_venue_container').classList.add('hidden');
    }
    document.getElementById('event-modal').classList.remove('hidden');
    document.getElementById('event-modal').classList.add('flex');
}

function closeModal() {
    document.getElementById('event-modal').classList.add('hidden');
    document.getElementById('event-modal').classList.remove('flex');
}

const urlParams = new URLSearchParams(window.location.search);
if (urlParams.get('action') === 'new') { openCreateModal(); }
<?php if (!empty($error) && $formOld !== null): ?>
openEditModal(<?= json_encode($formOld) ?>, true);
<?php endif; ?>
</script>

<?php include_once __DIR__ . '/../includes/admin_footer.php'; ?>
