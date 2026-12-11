<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/notification_helper.php';
checkAdminAuth();

$action = sanitize($_GET['action'] ?? 'list');
$editId = (int)($_GET['id'] ?? 0);
$editEvent = null;
$error  = '';
$clubs  = $pdo->query("SELECT id, club_name FROM clubs ORDER BY club_name ASC")->fetchAll();
$venues = $pdo->query("SELECT id, venue_name, building_block FROM venues WHERE status = 'available' ORDER BY venue_name ASC")->fetchAll();
$supportedCourses   = getSupportedCampusCourses($pdo);
$supportedSemesters = getSupportedCampusSemesters($pdo);

if ($action === 'edit' && $editId > 0) {
    $evStmt = $pdo->prepare("SELECT * FROM events WHERE id = ? LIMIT 1");
    $evStmt->execute([$editId]);
    $editEvent = $evStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Handle Create / Edit Event
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_save_event'])) {
    $eventId           = (int)($_POST['event_id'] ?? 0);
    $title             = sanitize($_POST['title'] ?? '');
    $type              = sanitize($_POST['event_type'] ?? 'event');
    $clubId            = (int)($_POST['club_id'] ?? 0);
    $venueId           = (int)($_POST['venue_id'] ?? 0);
    $desc              = sanitize($_POST['description'] ?? '');
    $date              = sanitize($_POST['event_date'] ?? '');
    $startTime         = sanitize($_POST['start_time'] ?? '');
    $endTime           = sanitize($_POST['end_time'] ?? '');
    $maxSeats          = (int)($_POST['max_seats'] ?? 100);
    $trainer           = sanitize($_POST['trainer_name'] ?? '');
    $topics            = sanitize($_POST['workshop_topics'] ?? '');
    $rules             = sanitize($_POST['competition_rules'] ?? '');
    $isSpecialSchedule = (!empty($_POST['is_special_schedule']) && $_POST['is_special_schedule'] == '1');

    $dtCheck = validateAdminEventDateTime($date, $startTime, $endTime, $isSpecialSchedule, isAdmin());
    $eligCheck = normalizeEligibilityPayload($pdo, $_POST);

    if (empty($title) || empty($desc)) {
        $error = 'Event title and description are required.';
    } elseif ($maxSeats <= 0) {
        $error = 'Max seat capacity must be greater than zero.';
    } elseif (!$dtCheck['valid']) {
        $error = $dtCheck['error'];
    } elseif (!$eligCheck['valid']) {
        $error = $eligCheck['error'];
    } else {
        if ($eventId > 0) {
            $oldStmt = $pdo->prepare("SELECT id, title, event_date, start_time, end_time FROM events WHERE id = ? LIMIT 1");
            $oldStmt->execute([$eventId]);
            $oldEvent = $oldStmt->fetch(PDO::FETCH_ASSOC);

            $upd = $pdo->prepare("
                UPDATE events
                SET title = ?, event_type = ?, club_id = ?, venue_id = ?, description = ?,
                    event_date = ?, start_time = ?, end_time = ?, registration_deadline = ?,
                    max_seats = ?, trainer_name = ?, workshop_topics = ?, competition_rules = ?,
                    is_special_schedule = ?,
                    eligibility_course_mode = ?, eligibility_courses = ?,
                    eligibility_semester_mode = ?, eligibility_semesters = ?
                WHERE id = ?
            ");
            $upd->execute([
                $title,
                $type,
                $clubId,
                $venueId,
                $desc,
                $dtCheck['event_date'],
                $dtCheck['start_time'],
                $dtCheck['end_time'],
                $dtCheck['registration_deadline'],
                $maxSeats,
                $trainer,
                $topics,
                $rules,
                $dtCheck['is_special_schedule'],
                $eligCheck['course_mode'],
                $eligCheck['courses_json'],
                $eligCheck['semester_mode'],
                $eligCheck['semesters_json'],
                $eventId
            ]);

            $notifiedCount = 0;
            if ($oldEvent) {
                $notifiedCount = notifyRegisteredStudentsScheduleChange($pdo, $oldEvent, [
                    'id'         => $eventId,
                    'title'      => $title,
                    'event_date' => $dtCheck['event_date'],
                    'start_time' => $dtCheck['start_time'],
                    'end_time'   => $dtCheck['end_time'],
                ]);
            }

            $flashMsg = 'Activity updated successfully!';
            if ($notifiedCount > 0) {
                $flashMsg .= " ($notifiedCount registered student(s) notified of schedule change.)";
            }
            setFlash('success', $flashMsg);
        } else {
            $ins = $pdo->prepare("
                INSERT INTO events (
                    title, event_type, club_id, venue_id, description, event_date, start_time, end_time,
                    registration_deadline, max_seats, trainer_name, workshop_topics, competition_rules,
                    is_special_schedule, eligibility_course_mode, eligibility_courses,
                    eligibility_semester_mode, eligibility_semesters, status
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'upcoming')
            ");
            $ins->execute([
                $title,
                $type,
                $clubId,
                $venueId,
                $desc,
                $dtCheck['event_date'],
                $dtCheck['start_time'],
                $dtCheck['end_time'],
                $dtCheck['registration_deadline'],
                $maxSeats,
                $trainer,
                $topics,
                $rules,
                $dtCheck['is_special_schedule'],
                $eligCheck['course_mode'],
                $eligCheck['courses_json'],
                $eligCheck['semester_mode'],
                $eligCheck['semesters_json']
            ]);
            $newEventId = (int)$pdo->lastInsertId();
            $schedLabel = formatCampusScheduleSummary($dtCheck['event_date'], $dtCheck['start_time'], $dtCheck['end_time']);
            $typeLabel  = ucfirst(str_replace('_', ' ', $type));
            notifyAllStudents(
                $pdo,
                'new_event',
                "New {$typeLabel}: {$title}",
                "A new {$typeLabel} '{$title}' is scheduled for {$schedLabel}. Check details and reserve your pass!",
                BASE_URL . '/student/event_detail.php?id=' . $newEventId,
                $newEventId
            );

            setFlash('success', 'New activity published successfully!');
        }
        redirect(BASE_URL . '/admin/manage_events.php');
    }
}

// Handle Delete Event
if (isset($_GET['delete_id'])) {
    $delId = (int)$_GET['delete_id'];
    $del = $pdo->prepare("DELETE FROM events WHERE id = ?");
    $del->execute([$delId]);
    setFlash('info', 'Event deleted.');
    redirect(BASE_URL . '/admin/manage_events.php');
}

// Fetch All Events
$events = $pdo->query("
    SELECT e.*, c.club_name, v.venue_name,
           (SELECT COUNT(*) FROM event_registrations WHERE event_id = e.id) AS reg_count,
           (SELECT COUNT(*) FROM event_registrations WHERE event_id = e.id AND status = 'checked_in') AS checkin_count
    FROM events e
    JOIN clubs c ON e.club_id = c.id
    JOIN venues v ON e.venue_id = v.id
    ORDER BY e.event_date DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Events | Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>body { font-family: 'Plus Jakarta Sans', sans-serif; }</style>
</head>
<body class="bg-slate-100 text-slate-800 antialiased min-h-screen">

    <header class="bg-slate-900 text-white sticky top-0 z-40">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex justify-between h-16 items-center">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 bg-indigo-600 rounded-xl flex items-center justify-center text-white text-lg font-bold">
                    <i class="fa-solid fa-calendar-plus"></i>
                </div>
                <span class="text-base font-bold">Manage Events & Activities</span>
            </div>
            <a href="dashboard.php" class="text-xs font-bold text-slate-300 hover:text-white">&larr; Back to Dashboard</a>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        <?php $flash = getFlash(); if ($flash): ?>
            <div class="p-4 rounded-2xl text-xs font-bold border <?= $flash['type'] === 'success' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200' ?>">
                <?= htmlspecialchars($flash['message']) ?>
            </div>
        <?php endif; ?>
        <?php if (!empty($error)): ?>
            <div class="p-4 rounded-2xl text-xs font-bold border bg-rose-50 text-rose-700 border-rose-200">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- Header Actions -->
        <div class="flex items-center justify-between">
            <h1 class="text-xl font-extrabold text-slate-900">Campus Activities (<?= count($events) ?>)</h1>
            <a href="manage_events.php?action=create" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold shadow-md">
                + Create New Activity
            </a>
        </div>

        <?php if ($action === 'create' || ($action === 'edit' && $editEvent)):
            $formEventId = (int)($_POST['event_id'] ?? ($editEvent['id'] ?? 0));
            $formTitle = $_POST['title'] ?? ($editEvent['title'] ?? '');
            $formType = $_POST['event_type'] ?? ($editEvent['event_type'] ?? 'workshop');
            $formClubId = (int)($_POST['club_id'] ?? ($editEvent['club_id'] ?? 0));
            $formVenueId = (int)($_POST['venue_id'] ?? ($editEvent['venue_id'] ?? 0));
            $formMaxSeats = (string)($_POST['max_seats'] ?? ($editEvent['max_seats'] ?? '60'));
            $formDate = $_POST['event_date'] ?? ($editEvent['event_date'] ?? date('Y-m-d', strtotime('+1 day')));
            $formStart = isset($_POST['start_time']) ? $_POST['start_time'] : (!empty($editEvent['start_time']) ? substr($editEvent['start_time'], 0, 5) : '10:00');
            $formEnd = isset($_POST['end_time']) ? $_POST['end_time'] : (!empty($editEvent['end_time']) ? substr($editEvent['end_time'], 0, 5) : '13:00');
            $formSpecial = isset($_POST['action_save_event']) ? !empty($_POST['is_special_schedule']) : !empty($editEvent['is_special_schedule']);
            $formDesc = $_POST['description'] ?? ($editEvent['description'] ?? '');
            $formTrainer = $_POST['trainer_name'] ?? ($editEvent['trainer_name'] ?? '');
            $formTopics = $_POST['workshop_topics'] ?? ($editEvent['workshop_topics'] ?? '');
            $editElig = $editEvent ? parseEventEligibility($editEvent) : ['mode_key' => 'all_all', 'courses' => [], 'semesters' => []];
            $formEligMode = $_POST['eligibility_mode'] ?? $editElig['mode_key'];
            $formEligCourses = isset($_POST['action_save_event']) ? (array)($_POST['eligibility_courses'] ?? []) : $editElig['courses'];
            $formEligSemesters = isset($_POST['action_save_event']) ? (array)($_POST['eligibility_semesters'] ?? []) : $editElig['semesters'];
            $formEligCoursesLower = array_map('strtolower', array_map('trim', $formEligCourses));
            $formEligSemsLower = array_map('strtolower', array_map('trim', $formEligSemesters));
        ?>
            <!-- Create / Edit Event Form -->
            <div class="bg-white rounded-3xl p-8 border border-slate-200 shadow-md max-w-2xl mx-auto space-y-4">
                <div class="flex items-center justify-between border-b pb-3">
                    <h2 class="text-base font-bold text-slate-900"><?= $formEventId > 0 ? 'Edit Campus Activity' : 'Publish New Campus Activity' ?></h2>
                    <a href="manage_events.php" class="text-xs text-slate-400 hover:text-slate-600">Cancel</a>
                </div>

                <form id="manage-event-form" method="POST" action="" class="space-y-4 text-xs" novalidate>
                    <input type="hidden" name="event_id" value="<?= $formEventId ?>">
                    <div id="manage-event-error" class="<?= !empty($error) ? '' : 'hidden' ?> p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 font-bold">
                        <?= htmlspecialchars($error) ?>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Activity Title</label>
                        <input type="text" name="title" id="me_title" required value="<?= htmlspecialchars($formTitle) ?>" placeholder="e.g. Modern Web Development Workshop" class="w-full px-3 py-2 bg-slate-50 border rounded-xl">
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Activity Type</label>
                            <select name="event_type" class="w-full px-3 py-2 bg-slate-50 border rounded-xl font-semibold">
                                <option value="workshop" <?= $formType === 'workshop' ? 'selected' : '' ?>>🛠️ Workshop</option>
                                <option value="competition" <?= $formType === 'competition' ? 'selected' : '' ?>>🏆 Competition</option>
                                <option value="seminar" <?= $formType === 'seminar' ? 'selected' : '' ?>>🎙️ Seminar</option>
                                <option value="club_activity" <?= $formType === 'club_activity' ? 'selected' : '' ?>>🎪 Club Activity</option>
                                <option value="event" <?= $formType === 'event' ? 'selected' : '' ?>>General Event</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Max Seat Capacity</label>
                            <input type="number" name="max_seats" id="me_max_seats" min="1" value="<?= htmlspecialchars($formMaxSeats) ?>" class="w-full px-3 py-2 bg-slate-50 border rounded-xl">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Organizing Club</label>
                            <select name="club_id" required class="w-full px-3 py-2 bg-slate-50 border rounded-xl font-semibold">
                                <?php foreach ($clubs as $c): ?>
                                    <option value="<?= $c['id'] ?>" <?= (int)$c['id'] === $formClubId ? 'selected' : '' ?>><?= htmlspecialchars($c['club_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Assigned Venue (Campus Guide)</label>
                            <select name="venue_id" required class="w-full px-3 py-2 bg-slate-50 border rounded-xl font-semibold">
                                <?php foreach ($venues as $v): ?>
                                    <option value="<?= $v['id'] ?>" <?= (int)$v['id'] === $formVenueId ? 'selected' : '' ?>><?= htmlspecialchars($v['venue_name']) ?> (<?= htmlspecialchars($v['building_block']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Date</label>
                            <input type="date" name="event_date" id="me_date" min="<?= date('Y-m-d') ?>" value="<?= htmlspecialchars($formDate) ?>" required class="w-full px-3 py-2 bg-slate-50 border rounded-xl">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Start Time (AM / PM)</label>
                            <?= render12HourTimePicker('start_time', 'me_start', $formStart, 'light') ?>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">End Time (AM / PM)</label>
                            <?= render12HourTimePicker('end_time', 'me_end', $formEnd, 'light') ?>
                        </div>
                    </div>

                    <label class="flex items-start gap-2.5 p-3 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer">
                        <input type="checkbox" name="is_special_schedule" id="me_special" value="1" <?= $formSpecial ? 'checked' : '' ?> class="mt-0.5 rounded">
                        <span>
                            <strong class="block text-slate-800">Approved Special-Event Schedule (Admin Override)</strong>
                            <span class="text-slate-500">Allow timing outside regular college hours (07:00 AM – 09:00 PM).</span>
                        </span>
                    </label>

                    <!-- Event Eligibility Configuration -->
                    <div class="p-4 rounded-2xl bg-indigo-50/70 border border-indigo-200 space-y-3">
                        <div>
                            <strong class="block text-indigo-950 font-extrabold uppercase tracking-wider text-[11px]">Event Eligibility</strong>
                            <span class="text-slate-600 text-[11px]">Specify which student courses and semesters are eligible to register.</span>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 mb-1">Eligibility Mode</label>
                            <select name="eligibility_mode" id="me_eligibility_mode" class="w-full px-3 py-2 bg-white text-slate-900 border border-slate-300 rounded-xl font-semibold focus:outline-none focus:border-indigo-500">
                                <option value="all_all" class="bg-white text-slate-900" <?= $formEligMode === 'all_all' ? 'selected' : '' ?>>1. All Courses – All Semesters</option>
                                <option value="selected_all" class="bg-white text-slate-900" <?= $formEligMode === 'selected_all' ? 'selected' : '' ?>>2. Selected Courses – All Semesters</option>
                                <option value="all_selected" class="bg-white text-slate-900" <?= $formEligMode === 'all_selected' ? 'selected' : '' ?>>3. All Courses – Selected Semesters</option>
                                <option value="selected_selected" class="bg-white text-slate-900" <?= $formEligMode === 'selected_selected' ? 'selected' : '' ?>>4. Selected Courses – Selected Semesters</option>
                            </select>
                        </div>

                        <div id="me_elig_courses_wrap" class="<?= in_array($formEligMode, ['selected_all', 'selected_selected'], true) ? '' : 'hidden' ?> space-y-1.5">
                            <span class="block font-bold text-slate-700 text-[11px]">Allowed Courses / Departments</span>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                <?php foreach ($supportedCourses as $courseOpt): ?>
                                    <label class="flex items-center gap-2 px-2.5 py-1.5 rounded-lg bg-white border border-slate-200 cursor-pointer">
                                        <input type="checkbox" name="eligibility_courses[]" value="<?= htmlspecialchars($courseOpt) ?>" <?= in_array(strtolower($courseOpt), $formEligCoursesLower, true) ? 'checked' : '' ?> class="me-elig-course-cb rounded">
                                        <span class="truncate"><?= htmlspecialchars($courseOpt) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div id="me_elig_sems_wrap" class="<?= in_array($formEligMode, ['all_selected', 'selected_selected'], true) ? '' : 'hidden' ?> space-y-1.5">
                            <span class="block font-bold text-slate-700 text-[11px]">Allowed Semesters</span>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                <?php foreach ($supportedSemesters as $semOpt): ?>
                                    <label class="flex items-center gap-2 px-2.5 py-1.5 rounded-lg bg-white border border-slate-200 cursor-pointer">
                                        <input type="checkbox" name="eligibility_semesters[]" value="<?= htmlspecialchars($semOpt) ?>" <?= in_array(strtolower($semOpt), $formEligSemsLower, true) ? 'checked' : '' ?> class="me-elig-sem-cb rounded">
                                        <span class="truncate"><?= htmlspecialchars($semOpt) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Description</label>
                        <textarea name="description" id="me_desc" rows="3" required placeholder="About the activity..." class="w-full px-3 py-2 bg-slate-50 border rounded-xl"><?= htmlspecialchars($formDesc) ?></textarea>
                    </div>

                    <div class="p-3 bg-amber-50 rounded-xl border border-amber-200">
                        <label class="block font-bold text-amber-900 mb-1">Workshop Trainer & Topics (If Workshop)</label>
                        <input type="text" name="trainer_name" value="<?= htmlspecialchars($formTrainer) ?>" placeholder="Trainer Name & Title" class="w-full px-3 py-1.5 bg-white border rounded-lg mb-2">
                        <textarea name="workshop_topics" rows="2" placeholder="Key topics..." class="w-full px-3 py-1.5 bg-white border rounded-lg"><?= htmlspecialchars($formTopics) ?></textarea>
                    </div>

                    <button type="submit" name="action_save_event" class="w-full py-3 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl font-bold shadow-md text-xs">
                        <?= $formEventId > 0 ? 'Save Activity Updates' : 'Publish Activity Now' ?>
                    </button>
                </form>
                <script>
                (function() {
                    document.querySelectorAll('.cp-time12-wrap').forEach(function(wrap) {
                        const tid = wrap.dataset.target;
                        const hidden = document.getElementById(tid);
                        const hSel = document.getElementById(tid + '_h');
                        const mSel = document.getElementById(tid + '_m');
                        const apSel = document.getElementById(tid + '_ap');
                        const sync = () => {
                            if (!hSel.value || !mSel.value) { hidden.value = ''; return; }
                            let h24 = parseInt(hSel.value, 10) % 12;
                            if (apSel.value === 'PM') h24 += 12;
                            hidden.value = String(h24).padStart(2, '0') + ':' + mSel.value;
                        };
                        [hSel, mSel, apSel].forEach(el => el && el.addEventListener('change', sync));
                    });

                    const form = document.getElementById('manage-event-form');
                    if (!form) return;
                    form.addEventListener('submit', function(e) {
                        const errBox = document.getElementById('manage-event-error');
                        errBox.classList.add('hidden');
                        const showErr = (m) => { e.preventDefault(); errBox.textContent = m; errBox.classList.remove('hidden'); };
                        const title = document.getElementById('me_title').value.trim();
                        const desc = document.getElementById('me_desc').value.trim();
                        const date = document.getElementById('me_date').value.trim();
                        const start = document.getElementById('me_start').value.trim().substring(0, 5);
                        const end = document.getElementById('me_end').value.trim().substring(0, 5);
                        const seats = parseInt(document.getElementById('me_max_seats').value, 10);
                        const special = document.getElementById('me_special').checked;

                        if (!title || !desc) return showErr('Event title and description are required.');
                        if (!seats || seats <= 0) return showErr('Max seat capacity must be greater than zero.');
                        if (!/^\d{4}-\d{2}-\d{2}$/.test(date)) return showErr('Please select a valid event date.');
                        if (!/^\d{2}:\d{2}$/.test(start) || !/^\d{2}:\d{2}$/.test(end)) return showErr('Please enter valid start and end times for the event.');

                        const parts = new Intl.DateTimeFormat('en-CA', {
                            timeZone: 'Asia/Kolkata', year: 'numeric', month: '2-digit', day: '2-digit',
                            hour: '2-digit', minute: '2-digit', hour12: false
                        }).formatToParts(new Date());
                        const map = {}; parts.forEach(p => { if (p.type !== 'literal') map[p.type] = p.value; });
                        const today = `${map.year}-${map.month}-${map.day}`;
                        const nowHm = `${map.hour === '24' ? '00' : map.hour}:${map.minute}`;

                        if (date < today) return showErr("Event date cannot be in the past. Please select today's date or a future date.");
                        if (end <= start) return showErr('Event end time must be later than its start time.');
                        if (date === today && start <= nowHm) return showErr('This event time has already passed. Please select a future time.');
                        if (!special && (start < '07:00' || start > '21:00' || end < '07:00' || end > '21:00')) {
                            return showErr('Please select a valid event time between 07:00 AM and 09:00 PM.');
                        }
                        const emode = document.getElementById('me_eligibility_mode')?.value || 'all_all';
                        if ((emode === 'selected_all' || emode === 'selected_selected') && document.querySelectorAll('.me-elig-course-cb:checked').length === 0) {
                            return showErr('Please select at least one course for event eligibility.');
                        }
                        if ((emode === 'all_selected' || emode === 'selected_selected') && document.querySelectorAll('.me-elig-sem-cb:checked').length === 0) {
                            return showErr('Please select at least one semester for event eligibility.');
                        }
                    });

                    const modeSel = document.getElementById('me_eligibility_mode');
                    const toggleMeElig = () => {
                        const v = modeSel?.value || 'all_all';
                        document.getElementById('me_elig_courses_wrap')?.classList.toggle('hidden', !(v === 'selected_all' || v === 'selected_selected'));
                        document.getElementById('me_elig_sems_wrap')?.classList.toggle('hidden', !(v === 'all_selected' || v === 'selected_selected'));
                    };
                    modeSel?.addEventListener('change', toggleMeElig);
                    toggleMeElig();
                })();
                </script>
            </div>
        <?php endif; ?>

        <!-- Events List Table -->
        <div class="bg-white rounded-3xl p-6 border border-slate-200 shadow-sm overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 text-slate-400 font-bold uppercase tracking-wider border-b">
                    <tr>
                        <th class="p-3">Title & Type</th>
                        <th class="p-3">Club</th>
                        <th class="p-3">Venue</th>
                        <th class="p-3">Date & Time</th>
                        <th class="p-3">Registrations / Checked-In</th>
                        <th class="p-3">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                    <?php foreach ($events as $e): ?>
                        <tr>
                            <td class="p-3">
                                <span class="font-bold text-slate-900 block"><?= htmlspecialchars($e['title']) ?></span>
                                <span class="text-[10px] uppercase font-extrabold text-indigo-600"><?= htmlspecialchars($e['event_type']) ?></span>
                                <span class="block text-[10px] text-slate-500 mt-0.5"><?= htmlspecialchars(formatEventEligibilitySummary($e)) ?></span>
                            </td>
                            <td class="p-3"><?= htmlspecialchars($e['club_name']) ?></td>
                            <td class="p-3"><?= htmlspecialchars($e['venue_name']) ?></td>
                            <td class="p-3"><?= date('d M, Y', strtotime($e['event_date'])) ?> &bull; <?= date('h:i A', strtotime($e['start_time'])) ?> - <?= date('h:i A', strtotime($e['end_time'])) ?></td>
                            <td class="p-3">
                                <strong class="text-slate-900"><?= $e['reg_count'] ?></strong> / <?= $e['max_seats'] ?>
                                (<span class="text-emerald-600 font-bold"><?= $e['checkin_count'] ?></span> checked-in)
                            </td>
                            <td class="p-3 space-x-3">
                                <a href="manage_events.php?action=edit&id=<?= $e['id'] ?>" class="text-indigo-600 hover:text-indigo-800 font-bold">
                                    Edit
                                </a>
                                <a href="manage_events.php?delete_id=<?= $e['id'] ?>" onclick="return confirm('Delete this event?')" class="text-rose-600 hover:text-rose-800 font-bold">
                                    Delete
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    </main>

</body>
</html>
