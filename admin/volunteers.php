<?php
// admin/volunteers.php - Volunteer Duty & Official OD (On-Duty) Slip Verifier (Purple/Indigo Admin Theme)
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/notification_helper.php';
checkAdminAuth();

$pageTitle = 'Volunteer Duty & Official OD Slip Management';
$openingError = '';
$oldOpening = null;

// Handle Actions: Create Opening / Assign Volunteer / Verify Duty / Update Status / Delete / Restore
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'create_opening') {
        $eventId         = intval($_POST['event_id'] ?? 0);
        $roleTitle       = sanitize($_POST['role_title'] ?? '');
        $slotsRequired   = intval($_POST['slots_required'] ?? 5);
        $reportingTime   = sanitize($_POST['reporting_time'] ?? '');
        $endTime         = isset($_POST['end_time']) ? sanitize($_POST['end_time']) : null;
        $dutyDescription = sanitize($_POST['duty_description'] ?? '');

        $evStmt = $pdo->prepare("
            SELECT id, title, event_date, start_time, end_time, status, is_deleted, is_special_schedule
            FROM events
            WHERE id = ? AND is_deleted = 0
            LIMIT 1
        ");
        $evStmt->execute([$eventId]);
        $targetEvent = $evStmt->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($eventId <= 0 || !$targetEvent) {
            $openingError = 'Please select a valid active event.';
        } elseif (empty($roleTitle)) {
            $openingError = 'Event selection and role title are required.';
        } elseif ($slotsRequired <= 0) {
            $openingError = 'Slots required must be greater than zero.';
        } else {
            $vtCheck = validateVolunteerOpeningTime($reportingTime, $targetEvent, $endTime, isAdmin());
            if (!$vtCheck['valid']) {
                $openingError = $vtCheck['error'];
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO volunteer_openings (event_id, role_title, slots_required, reporting_time, duty_description, status, is_deleted)
                    VALUES (?, ?, ?, ?, ?, 'open', 0)
                ");
                $stmt->execute([$eventId, $roleTitle, $slotsRequired, $vtCheck['reporting_time'], $dutyDescription]);
                $newOpeningId = (int)$pdo->lastInsertId();

                $reportFormatted = date('h:i A', strtotime($vtCheck['reporting_time']));
                notifyAllStudents(
                    $pdo,
                    'volunteer_opening',
                    "Volunteer Opening: {$roleTitle}",
                    "New volunteer opportunity for '{$targetEvent['title']}' ({$slotsRequired} slot(s), reporting at {$reportFormatted}). Apply now to earn an official OD slip!",
                    BASE_URL . '/student/volunteer_od.php',
                    $newOpeningId
                );

                setFlash('success', "Volunteer opening '$roleTitle' created successfully.");
                redirect(BASE_URL . '/admin/volunteers.php?tab=openings');
            }
        }

        if (!empty($openingError)) {
            $oldOpening = [
                'event_id'         => $eventId,
                'role_title'       => $_POST['role_title'] ?? '',
                'slots_required'   => $slotsRequired,
                'reporting_time'   => $_POST['reporting_time'] ?? '09:00',
                'duty_description' => $_POST['duty_description'] ?? '',
            ];
        }
    } elseif ($action === 'assign_volunteer') {
        $openingId = intval($_POST['opening_id'] ?? 0);
        $userId    = intval($_POST['user_id'] ?? 0);

        if ($openingId > 0 && $userId > 0) {
            $opStmt = $pdo->prepare("SELECT event_id FROM volunteer_openings WHERE id = ?");
            $opStmt->execute([$openingId]);
            $eventId = (int)$opStmt->fetchColumn();

            // Check if already applied
            $exists = (int)$pdo->query("SELECT COUNT(*) FROM volunteer_applications WHERE opening_id = $openingId AND user_id = $userId AND is_deleted = 0")->fetchColumn();
            if ($exists > 0) {
                setFlash('error', 'Student is already assigned/applied to this role.');
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO volunteer_applications (opening_id, event_id, user_id, status, is_deleted)
                    VALUES (?, ?, ?, 'approved', 0)
                ");
                $stmt->execute([$openingId, $eventId, $userId]);

                $roleName = (string)$pdo->query("SELECT role_title FROM volunteer_openings WHERE id = " . (int)$openingId)->fetchColumn();
                notifySingleStudent(
                    $pdo,
                    (int)$userId,
                    'volunteer_update',
                    "Volunteer Duty Assigned: " . ($roleName ?: 'Event Volunteer'),
                    "You have been assigned as a volunteer for '" . ($roleName ?: 'Event Duty') . "'. Check your Volunteer & OD Hub for reporting details.",
                    BASE_URL . '/student/volunteer_od.php',
                    (int)$openingId
                );

                setFlash('success', 'Student successfully assigned to volunteer duty.');
            }
        } else {
            setFlash('error', 'Opening and student selection are required.');
        }
        redirect(BASE_URL . '/admin/volunteers.php');
    } elseif ($action === 'verify_duty') {
        $appId  = intval($_POST['application_id'] ?? 0);
        $userId = intval($_POST['user_id'] ?? 0);
        $odCode = generateOdRefCode($userId);

        $stmt = $pdo->prepare("
            UPDATE volunteer_applications 
            SET status = 'duty_completed', duty_status = 'verified', od_issued = 1, od_reference_code = ?, duty_verified_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$odCode, $appId]);

        notifySingleStudent(
            $pdo,
            (int)$userId,
            'volunteer_update',
            "Official OD Slip Issued! ({$odCode})",
            "Your volunteer duty has been verified and your official On-Duty (OD) exemption slip ({$odCode}) is ready to print.",
            BASE_URL . '/student/volunteer_od.php',
            (int)$appId
        );

        setFlash('success', "Duty verified! Official OD slip issued (Ref: $odCode).");
        redirect(BASE_URL . '/admin/volunteers.php');
    } elseif ($action === 'update_status') {
        $appId     = intval($_POST['application_id'] ?? 0);
        $newStatus = sanitize($_POST['status'] ?? 'pending');

        $stmt = $pdo->prepare("UPDATE volunteer_applications SET status = ? WHERE id = ?");
        $stmt->execute([$newStatus, $appId]);

        $appInfoStmt = $pdo->prepare("SELECT va.user_id, vo.role_title FROM volunteer_applications va JOIN volunteer_openings vo ON va.opening_id = vo.id WHERE va.id = ? LIMIT 1");
        $appInfoStmt->execute([$appId]);
        $appInfo = $appInfoStmt->fetch(PDO::FETCH_ASSOC);
        if ($appInfo) {
            $statusLabel = ucfirst(str_replace('_', ' ', $newStatus));
            notifySingleStudent(
                $pdo,
                (int)$appInfo['user_id'],
                'volunteer_update',
                "Volunteer Status Updated: {$statusLabel}",
                "Your volunteer application for '{$appInfo['role_title']}' is now marked as {$statusLabel}.",
                BASE_URL . '/student/volunteer_od.php',
                (int)$appId
            );
        }

        setFlash('success', "Application status updated to '$newStatus'.");
        redirect(BASE_URL . '/admin/volunteers.php');
    } elseif ($action === 'delete_application') {
        $appId = intval($_POST['application_id'] ?? 0);
        if ($appId > 0) {
            $pdo->prepare("UPDATE volunteer_applications SET is_deleted = 1, deleted_at = NOW() WHERE id = ?")->execute([$appId]);
            $undoUrl = BASE_URL . '/admin/volunteers.php?action=restore_application&id=' . $appId;
            setFlash('success', "Volunteer application moved to trash. <a href='$undoUrl' class='underline font-bold text-amber-300 ml-2'><i class='fa-solid fa-rotate-left mr-1'></i>Undo</a>");
        }
        redirect(BASE_URL . '/admin/volunteers.php');
    } elseif ($action === 'delete_opening') {
        $opId = intval($_POST['opening_id'] ?? 0);
        if ($opId > 0) {
            $hasApps = (int)$pdo->query("SELECT COUNT(*) FROM volunteer_applications WHERE opening_id = $opId AND is_deleted = 0")->fetchColumn();
            if ($hasApps > 0) {
                setFlash('error', "Cannot delete opening! $hasApps active student applications are linked to it.");
            } else {
                $pdo->prepare("UPDATE volunteer_openings SET is_deleted = 1, deleted_at = NOW() WHERE id = ?")->execute([$opId]);
                $undoUrl = BASE_URL . '/admin/volunteers.php?tab=openings&action=restore_opening&id=' . $opId;
                setFlash('success', "Opening deleted. <a href='$undoUrl' class='underline font-bold text-amber-300 ml-2'><i class='fa-solid fa-rotate-left mr-1'></i>Undo</a>");
            }
        }
        redirect(BASE_URL . '/admin/volunteers.php?tab=openings');
    }
}

// Handle GET Actions (Restore / Undo)
if (isset($_GET['action'])) {
    if ($_GET['action'] === 'restore_application') {
        $appId = intval($_GET['id'] ?? 0);
        if ($appId > 0) {
            $pdo->prepare("UPDATE volunteer_applications SET is_deleted = 0, deleted_at = NULL WHERE id = ?")->execute([$appId]);
            setFlash('success', 'Volunteer application restored successfully!');
        }
        redirect(BASE_URL . '/admin/volunteers.php');
    } elseif ($_GET['action'] === 'restore_opening') {
        $opId = intval($_GET['id'] ?? 0);
        if ($opId > 0) {
            $pdo->prepare("UPDATE volunteer_openings SET is_deleted = 0, deleted_at = NULL WHERE id = ?")->execute([$opId]);
            setFlash('success', 'Volunteer opening restored successfully!');
        }
        redirect(BASE_URL . '/admin/volunteers.php?tab=openings');
    }
}

// Fetch Filters & View mode
$tab          = !empty($openingError) ? 'openings' : sanitize($_GET['tab'] ?? 'applications'); // 'applications' or 'openings'
$viewMode     = sanitize($_GET['view'] ?? 'active'); // 'active' or 'trash'
$search       = sanitize($_GET['search'] ?? '');
$statusFilter = sanitize($_GET['status'] ?? '');

$isDeletedValue = ($viewMode === 'trash') ? 1 : 0;

// Applications Query
$sql = "
    SELECT va.*, vo.role_title, vo.duty_description, vo.reporting_time, 
           e.title as event_title, e.event_date, u.full_name, u.roll_number, u.department, u.semester 
    FROM volunteer_applications va 
    JOIN volunteer_openings vo ON va.opening_id = vo.id 
    JOIN events e ON va.event_id = e.id 
    JOIN users u ON va.user_id = u.id 
    WHERE va.is_deleted = ?
";
$params = [$isDeletedValue];

if (!empty($search)) {
    $sql .= " AND (u.full_name LIKE ? OR u.roll_number LIKE ? OR e.title LIKE ? OR vo.role_title LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($statusFilter)) {
    $sql .= " AND va.status = ?";
    $params[] = $statusFilter;
}

$sql .= " ORDER BY va.id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$applications = $stmt->fetchAll();

// Openings Query
$openings = $pdo->query("
    SELECT vo.*, e.title as event_title, e.event_date,
           COUNT(DISTINCT va.id) as total_applicants,
           COUNT(DISTINCT CASE WHEN va.status = 'duty_completed' THEN va.id END) as verified_count
    FROM volunteer_openings vo
    JOIN events e ON vo.event_id = e.id
    LEFT JOIN volunteer_applications va ON va.opening_id = vo.id AND va.is_deleted = 0
    WHERE vo.is_deleted = 0
    GROUP BY vo.id
    ORDER BY vo.id DESC
")->fetchAll();

// Counts
$activeAppCount = (int)$pdo->query("SELECT COUNT(*) FROM volunteer_applications WHERE is_deleted = 0")->fetchColumn();
$trashAppCount  = (int)$pdo->query("SELECT COUNT(*) FROM volunteer_applications WHERE is_deleted = 1")->fetchColumn();

// Form dependencies
$eventsList   = $pdo->query("SELECT id, title, event_date, start_time, end_time, is_special_schedule FROM events WHERE is_deleted = 0 AND status != 'cancelled' ORDER BY event_date DESC")->fetchAll();
$studentsList = $pdo->query("SELECT id, full_name, roll_number, department FROM users WHERE role = 'student' ORDER BY full_name ASC LIMIT 100")->fetchAll();

include_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="space-y-8">
    <?php if (!empty($openingError)): ?>
        <div class="p-4 rounded-2xl text-xs font-bold flex items-center gap-3 border shadow-lg bg-rose-950/90 text-rose-300 border-rose-500/30">
            <i class="fa-solid fa-circle-exclamation text-rose-400 text-base"></i>
            <span><?= htmlspecialchars($openingError) ?></span>
        </div>
    <?php endif; ?>
    
    <!-- Top Hero Banner (Purple/Indigo Admin Theme) -->
    <div class="bg-gradient-to-r from-purple-950/60 via-[#101229] to-[#0a0c1b] p-8 rounded-3xl border border-purple-500/25 flex flex-col md:flex-row md:items-center justify-between gap-6 shadow-2xl relative overflow-hidden">
        <div class="absolute -right-20 -top-20 w-64 h-64 bg-purple-600/10 rounded-full blur-3xl pointer-events-none"></div>
        <div class="relative z-10 space-y-2">
            <div class="flex items-center gap-2">
                <span class="px-3 py-1 rounded-full text-xs font-mono font-bold bg-purple-500/15 text-purple-300 border border-purple-500/30 uppercase tracking-wider">
                    <i class="fa-solid fa-user-gear mr-1.5 text-purple-400"></i> Campus Engagement
                </span>
                <span class="text-xs text-purple-300/80 font-bold">&bull; Official OD Verification</span>
            </div>
            <h1 class="text-3xl sm:text-4xl font-black text-white font-heading tracking-tight">
                Volunteer Duty & Official <span class="text-transparent bg-clip-text bg-gradient-to-r from-purple-400 via-indigo-300 to-violet-300">OD Slip Management</span>
            </h1>
            <p class="text-xs sm:text-sm text-slate-300 max-w-2xl leading-relaxed">
                Publish volunteer duty openings, review student shifts, verify duty completion, generate authentic institutional OD reference slips, and safely manage engagement records.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3 shrink-0 relative z-10">
            <button onclick="document.getElementById('assign-volunteer-modal').classList.remove('hidden')" class="px-4 py-3 rounded-xl bg-purple-500/10 hover:bg-purple-500/20 text-purple-300 border border-purple-500/30 text-xs font-bold transition-all flex items-center gap-2">
                <i class="fa-solid fa-user-plus text-purple-400"></i>
                <span>Assign Student</span>
            </button>
            <button onclick="openCreateOpeningModal()" class="px-5 py-3 rounded-xl bg-gradient-to-r from-purple-600 via-indigo-600 to-violet-600 hover:from-purple-500 hover:to-indigo-500 text-white font-black text-xs shadow-lg shadow-purple-600/30 flex items-center gap-2 transition-all">
                <i class="fa-solid fa-plus-circle text-sm"></i>
                <span>Create Duty Opening</span>
            </button>
        </div>
    </div>

    <!-- Navigation Tabs & View Control -->
    <div class="flex flex-col sm:flex-row items-center justify-between gap-4 border-b border-white/10 pb-4">
        <div class="flex items-center gap-2">
            <a href="<?= BASE_URL ?>/admin/volunteers.php?tab=applications" class="px-4 py-2.5 rounded-xl text-xs font-bold transition-all flex items-center gap-2 <?= $tab === 'applications' ? 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-lg shadow-purple-600/25' : 'bg-[#0e1124] text-slate-400 hover:text-white border border-white/5' ?>">
                <i class="fa-solid fa-users-viewfinder"></i>
                <span>Applications & Roster</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] bg-black/30 font-mono"><?= $activeAppCount ?></span>
            </a>
            <a href="<?= BASE_URL ?>/admin/volunteers.php?tab=openings" class="px-4 py-2.5 rounded-xl text-xs font-bold transition-all flex items-center gap-2 <?= $tab === 'openings' ? 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-lg shadow-purple-600/25' : 'bg-[#0e1124] text-slate-400 hover:text-white border border-white/5' ?>">
                <i class="fa-solid fa-briefcase"></i>
                <span>Duty Openings</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] bg-black/30 font-mono"><?= count($openings) ?></span>
            </a>
        </div>

        <?php if ($tab === 'applications'): ?>
            <div class="flex items-center gap-2">
                <a href="<?= BASE_URL ?>/admin/volunteers.php?tab=applications&view=active" class="px-3 py-1.5 rounded-lg text-xs font-bold <?= $viewMode === 'active' ? 'bg-purple-500/20 text-purple-300 border border-purple-500/40' : 'text-slate-400 hover:text-white' ?>">Active Roster</a>
                <a href="<?= BASE_URL ?>/admin/volunteers.php?tab=applications&view=trash" class="px-3 py-1.5 rounded-lg text-xs font-bold <?= $viewMode === 'trash' ? 'bg-amber-600 text-white' : 'text-slate-400 hover:text-white' ?>">Trash (<?= $trashAppCount ?>)</a>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($tab === 'applications'): ?>
        <!-- Search & Filter Bar -->
        <div class="bg-[#0e1124] p-4 sm:p-5 rounded-2xl border border-white/10 flex flex-col md:flex-row items-center justify-between gap-4 shadow-xl">
            <form action="<?= BASE_URL ?>/admin/volunteers.php" method="GET" class="flex flex-col sm:flex-row items-center gap-3 w-full md:w-auto">
                <input type="hidden" name="tab" value="applications">
                <input type="hidden" name="view" value="<?= htmlspecialchars($viewMode) ?>">

                <div class="relative w-full sm:w-64">
                    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search student, roll, event, role..."
                           class="w-full pl-9 pr-4 py-2 rounded-xl bg-[#070914] border border-white/10 text-white text-xs placeholder-slate-500 focus:outline-none focus:border-purple-500 focus:ring-1 focus:ring-purple-500/30">
                    <i class="fa-solid fa-magnifying-glass text-slate-500 absolute left-3 top-3 text-xs"></i>
                </div>

                <select name="status" onchange="this.form.submit()" class="w-full sm:w-44 px-3 py-2 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-500">
                    <option value="">All Duty Statuses</option>
                    <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>🟡 Pending</option>
                    <option value="approved" <?= $statusFilter === 'approved' ? 'selected' : '' ?>>🔵 Shift Approved</option>
                    <option value="rejected" <?= $statusFilter === 'rejected' ? 'selected' : '' ?>>🔴 Rejected</option>
                    <option value="duty_completed" <?= $statusFilter === 'duty_completed' ? 'selected' : '' ?>>✅ Duty Verified (OD Slip)</option>
                </select>
            </form>

            <div class="text-xs text-slate-400 font-medium font-mono">
                Applications: <strong class="text-purple-300"><?= count($applications) ?></strong>
            </div>
        </div>

        <!-- Applications Table (Reference Grid Design) -->
        <div class="admin-table-card" data-page-size="8">
            <div class="admin-table-header-bar">
                <div class="flex items-center gap-2.5">
                    <i class="fa-solid fa-user-gear text-purple-400 text-sm"></i>
                    <h3 class="text-xs sm:text-sm font-extrabold text-white uppercase tracking-wider">
                        <?= $viewMode === 'trash' ? 'Archived Volunteer Applications' : 'Student Volunteer Duty Roster' ?>
                    </h3>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-purple-950/80 text-purple-300 border border-purple-500/40">
                        <?= count($applications) ?> Records
                    </span>
                </div>
                <span class="text-[11px] text-purple-300/80 font-mono hidden sm:inline">Institutional OD Verification</span>
            </div>

            <div class="admin-table-wrapper">
                <table class="admin-table min-w-[1050px]">
                    <thead>
                        <tr>
                            <th class="w-12 text-center">#</th>
                            <th class="w-[20%] min-w-[180px]">Student Volunteer</th>
                            <th class="w-[14%] min-w-[120px]">Roll No & Dept</th>
                            <th class="w-[20%] min-w-[170px]">Assigned Event & Role</th>
                            <th class="w-[15%] min-w-[130px] text-center">Duty Status</th>
                            <th class="w-[17%] min-w-[140px] text-center">Official OD Code</th>
                            <th class="w-[10%] min-w-[100px] text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($applications)): ?>
                            <tr><td colspan="7" class="p-8 text-center text-slate-400 text-xs">No volunteer records in this view.</td></tr>
                        <?php else: ?>
                            <?php foreach ($applications as $idx => $app): ?>
                                <tr>
                                    <td class="text-center font-mono font-bold text-white text-xs"><?= $idx + 1 ?></td>
                                    <td>
                                        <div class="flex items-center gap-2.5">
                                            <div class="w-8 h-8 rounded-lg bg-[#141538] border border-purple-500/40 flex items-center justify-center shrink-0">
                                                <i class="fa-solid fa-user-gear text-xs text-purple-300"></i>
                                            </div>
                                            <strong class="text-white text-xs block truncate hover:text-purple-300 transition-colors"><?= htmlspecialchars($app['full_name']) ?></strong>
                                        </div>
                                    </td>
                                    <td class="font-mono text-xs">
                                        <span class="text-purple-300 font-bold block"><?= htmlspecialchars($app['roll_number']) ?></span>
                                        <span class="text-[11px] text-slate-400 font-normal"><?= htmlspecialchars($app['department']) ?> (Sem <?= htmlspecialchars($app['semester']) ?>)</span>
                                    </td>
                                    <td>
                                        <strong class="text-white block text-xs line-clamp-1"><?= htmlspecialchars($app['event_title']) ?></strong>
                                        <span class="text-[11px] text-purple-300 font-mono flex items-center gap-1 mt-0.5"><i class="fa-solid fa-briefcase text-[10px]"></i> <?= htmlspecialchars($app['role_title']) ?></span>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($viewMode === 'trash' || $app['status'] === 'duty_completed'): ?>
                                            <span class="status-badge-approved">✓ Verified</span>
                                        <?php else: ?>
                                            <form action="<?= BASE_URL ?>/admin/volunteers.php" method="POST" class="inline-block m-0">
                                                <input type="hidden" name="action" value="update_status">
                                                <input type="hidden" name="application_id" value="<?= $app['id'] ?>">
                                                <select name="status" onchange="this.form.submit()" class="admin-status-dropdown" title="Update Duty Status">
                                                    <option value="pending" <?= $app['status'] === 'pending' ? 'selected' : '' ?>>⏳ Pending</option>
                                                    <option value="approved" <?= $app['status'] === 'approved' ? 'selected' : '' ?>>✓ Shift Approved</option>
                                                    <option value="rejected" <?= $app['status'] === 'rejected' ? 'selected' : '' ?>>✕ Rejected</option>
                                                </select>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center font-mono">
                                        <?php if (!empty($app['od_reference_code'])): ?>
                                            <span class="pass-pin-badge bg-emerald-950/60 border-emerald-500/40 text-emerald-300"><?= htmlspecialchars($app['od_reference_code']) ?></span>
                                        <?php else: ?>
                                            <span class="text-slate-400 text-xs italic">Pending Issue</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center whitespace-nowrap">
                                        <?php if ($viewMode === 'trash'): ?>
                                            <a href="<?= BASE_URL ?>/admin/volunteers.php?action=restore_application&id=<?= $app['id'] ?>" class="admin-btn-restore" title="Restore Record">
                                                <i class="fa-solid fa-rotate-left text-xs"></i>
                                            </a>
                                        <?php else: ?>
                                            <div class="flex items-center justify-center gap-1.5">
                                                <?php if ($app['status'] !== 'duty_completed'): ?>
                                                    <form action="<?= BASE_URL ?>/admin/volunteers.php" method="POST" class="inline m-0">
                                                        <input type="hidden" name="action" value="verify_duty">
                                                        <input type="hidden" name="application_id" value="<?= $app['id'] ?>">
                                                        <input type="hidden" name="user_id" value="<?= $app['user_id'] ?>">
                                                        <button type="submit" class="admin-btn-restore" title="Verify Duty & Issue OD Slip">
                                                            <i class="fa-solid fa-certificate text-xs"></i>
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <!-- View Official Academic OD Slip -->
                                                    <a href="<?= BASE_URL ?>/admin/view_od.php?id=<?= $app['id'] ?>" target="_blank" 
                                                       class="admin-btn-workspace" title="View & Print Official OD Slip">
                                                        <i class="fa-solid fa-file-invoice text-xs"></i>
                                                    </a>
                                                <?php endif; ?>

                                                <!-- Delete Button (Icon Only - Red Square) -->
                                                <form action="<?= BASE_URL ?>/admin/volunteers.php" method="POST" class="inline m-0" onsubmit="return confirm('Move this volunteer application to trash?');">
                                                    <input type="hidden" name="action" value="delete_application">
                                                    <input type="hidden" name="application_id" value="<?= $app['id'] ?>">
                                                    <button type="submit" class="admin-btn-delete" title="Move to Trash">
                                                        <i class="fa-solid fa-trash-can text-xs"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Footer Pagination -->
            <div class="admin-table-footer-bar">
                <div>
                    Showing <strong class="text-white font-bold"><?= count($applications) === 0 ? 0 : 1 ?></strong> to <strong class="text-white font-bold"><?= min(count($applications), 8) ?></strong> of <strong class="text-purple-300 font-bold"><?= count($applications) ?></strong> duty entries
                </div>
                <div class="flex items-center gap-1.5 admin-pagination-container">
                    <button type="button" class="admin-pagination-btn disabled" title="Previous Page" disabled>&lsaquo;</button>
                    <button type="button" class="admin-pagination-btn active">1</button>
                    <button type="button" class="admin-pagination-btn <?= count($applications) > 8 ? '' : 'disabled' ?>" title="Page 2" <?= count($applications) > 8 ? '' : 'disabled' ?>>2</button>
                    <button type="button" class="admin-pagination-btn <?= count($applications) > 8 ? '' : 'disabled' ?>" title="Next Page" <?= count($applications) > 8 ? '' : 'disabled' ?>>&rsaquo;</button>
                </div>
            </div>
        </div>

    <?php else: ?>
        <!-- Openings Tab -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            <?php if (empty($openings)): ?>
                <div class="col-span-full p-12 rounded-3xl bg-[#0e1124] border border-white/10 text-center text-slate-400">
                    No active volunteer duty openings created yet.
                </div>
            <?php else: ?>
                <?php foreach ($openings as $op): ?>
                    <div class="bg-[#0e1124] rounded-3xl p-6 border border-white/10 flex flex-col justify-between space-y-4 hover:border-purple-500/40 transition-all shadow-xl">
                        <div class="space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-[#070914] text-purple-300 border border-purple-500/30 uppercase">
                                    <?= htmlspecialchars($op['role_title']) ?>
                                </span>
                                <span class="text-xs text-slate-400 font-mono"><?= $op['slots_required'] ?> Slots</span>
                            </div>

                            <h3 class="text-lg font-bold text-white font-heading"><?= htmlspecialchars($op['event_title']) ?></h3>
                            <p class="text-xs text-slate-400 line-clamp-3"><?= htmlspecialchars($op['duty_description']) ?></p>

                            <div class="text-xs font-mono text-slate-300 pt-1 space-y-1">
                                <div>Reporting: <strong class="text-white"><?= date('h:i A', strtotime($op['reporting_time'])) ?></strong></div>
                                <div>Applicants: <strong class="text-purple-300"><?= $op['total_applicants'] ?></strong> &bull; Verified OD: <strong class="text-emerald-400"><?= $op['verified_count'] ?></strong></div>
                            </div>
                        </div>

                        <div class="pt-4 border-t border-white/5 flex items-center justify-between">
                            <a href="<?= BASE_URL ?>/admin/volunteers.php?tab=applications&search=<?= urlencode($op['role_title']) ?>" class="text-xs font-bold text-purple-400 hover:text-purple-300 flex items-center gap-1">
                                <span>View Applicants</span>
                                <i class="fa-solid fa-arrow-right text-[10px]"></i>
                            </a>
                            <form action="<?= BASE_URL ?>/admin/volunteers.php" method="POST" onsubmit="return confirm('Delete this opening?');">
                                <input type="hidden" name="action" value="delete_opening">
                                <input type="hidden" name="opening_id" value="<?= $op['id'] ?>">
                                <button type="submit" class="p-1.5 rounded-lg bg-rose-500/10 hover:bg-rose-500/20 text-rose-400 border border-rose-500/30 text-xs font-bold transition-all" title="Delete Opening">
                                    <i class="fa-solid fa-trash-can"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

</div>

<!-- 1. CREATE OPENING MODAL -->
<div id="create-opening-modal" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-md hidden flex items-center justify-center p-4">
    <div class="max-w-lg w-full bg-[#0e1124] p-8 rounded-3xl border border-purple-500/40 relative space-y-5 shadow-2xl">
        <button type="button" onclick="document.getElementById('create-opening-modal').classList.add('hidden')" class="absolute top-5 right-5 text-slate-400 hover:text-white text-lg">✕</button>
        <div class="space-y-1">
            <h3 class="text-xl font-bold text-white font-heading flex items-center gap-2">
                <i class="fa-solid fa-plus-circle text-purple-400"></i> Create Volunteer Duty Opening
            </h3>
            <p class="text-xs text-slate-400">Define a student volunteer role for an upcoming campus event.</p>
        </div>
        <form id="create-opening-form" action="<?= BASE_URL ?>/admin/volunteers.php" method="POST" class="space-y-4" novalidate>
            <input type="hidden" name="action" value="create_opening">

            <div id="opening-validation-error" class="<?= !empty($openingError) ? '' : 'hidden' ?> p-3.5 rounded-xl bg-rose-950/90 border border-rose-500/40 text-rose-200 text-xs font-bold flex items-center gap-2.5">
                <i class="fa-solid fa-triangle-exclamation text-rose-400 shrink-0"></i>
                <span id="opening-validation-error-text"><?= htmlspecialchars($openingError) ?></span>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Event *</label>
                <select name="event_id" id="vol_event_id" required class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none">
                    <?php foreach ($eventsList as $ev): ?>
                        <option value="<?= $ev['id'] ?>"
                                data-date="<?= htmlspecialchars($ev['event_date']) ?>"
                                data-start="<?= htmlspecialchars(substr($ev['start_time'], 0, 5)) ?>"
                                data-special="<?= !empty($ev['is_special_schedule']) ? '1' : '0' ?>"
                                <?= ($oldOpening && (int)$oldOpening['event_id'] === (int)$ev['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($ev['title']) ?> (<?= date('d M Y', strtotime($ev['event_date'])) ?> &bull; <?= date('h:i A', strtotime($ev['start_time'])) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <p id="vol_event_schedule_hint" class="text-[11px] text-slate-400 mt-1"></p>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Role Title *</label>
                <input type="text" name="role_title" id="vol_role_title" required value="<?= htmlspecialchars($oldOpening['role_title'] ?? '') ?>" placeholder="e.g. Stage Coordinator, Registration Desk lead" class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Slots Required *</label>
                    <input type="number" name="slots_required" id="vol_slots_required" value="<?= htmlspecialchars((string)($oldOpening['slots_required'] ?? '5')) ?>" min="1" max="100" class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none">
                </div>
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider">Reporting Time (AM / PM) *</label>
                        <span id="vol_reporting_ampm" class="text-[10px] font-mono font-bold text-purple-300 bg-purple-500/10 px-2 py-0.5 rounded border border-purple-500/30">09:00 AM</span>
                    </div>
                    <?= render12HourTimePicker('reporting_time', 'vol_reporting_time', $oldOpening['reporting_time'] ?? '09:00', 'dark') ?>
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Duty Description</label>
                <textarea name="duty_description" id="vol_duty_description" rows="3" placeholder="Key responsibilities and shift guidelines..." class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none"><?= htmlspecialchars($oldOpening['duty_description'] ?? '') ?></textarea>
            </div>
            <button type="submit" class="w-full py-3 rounded-xl bg-gradient-to-r from-purple-600 to-indigo-600 text-white font-black text-xs shadow-lg shadow-purple-600/30 hover:from-purple-500 hover:to-indigo-500 transition-all cursor-pointer">
                Publish Volunteer Opening
            </button>
        </form>
    </div>
</div>

<!-- 2. ASSIGN VOLUNTEER MODAL -->
<div id="assign-volunteer-modal" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-md hidden flex items-center justify-center p-4">
    <div class="max-w-lg w-full bg-[#0e1124] p-8 rounded-3xl border border-indigo-500/40 relative space-y-5 shadow-2xl">
        <button onclick="document.getElementById('assign-volunteer-modal').classList.add('hidden')" class="absolute top-5 right-5 text-slate-400 hover:text-white text-lg">✕</button>
        <div class="space-y-1">
            <h3 class="text-xl font-bold text-white font-heading flex items-center gap-2">
                <i class="fa-solid fa-user-plus text-indigo-400"></i> Assign Student to Volunteer Duty
            </h3>
            <p class="text-xs text-slate-400">Directly assign a student to a duty opening without manual student application.</p>
        </div>
        <form action="<?= BASE_URL ?>/admin/volunteers.php" method="POST" class="space-y-4">
            <input type="hidden" name="action" value="assign_volunteer">
            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Select Volunteer Opening *</label>
                <select name="opening_id" required class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none">
                    <?php foreach ($openings as $op): ?>
                        <option value="<?= $op['id'] ?>"><?= htmlspecialchars($op['role_title']) ?> &mdash; <?= htmlspecialchars($op['event_title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Select Student *</label>
                <select name="user_id" required class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none">
                    <?php foreach ($studentsList as $s): ?>
                        <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['full_name']) ?> (<?= htmlspecialchars($s['roll_number']) ?> - <?= htmlspecialchars($s['department']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="w-full py-3 rounded-xl bg-gradient-to-r from-indigo-600 to-purple-600 text-white font-black text-xs shadow-lg shadow-indigo-600/30 hover:from-indigo-500 hover:to-purple-500 transition-all">
                Confirm Duty Assignment
            </button>
        </form>
    </div>
</div>

<script>
function formatTime12Hr(hhmm) {
    if (!/^\d{2}:\d{2}/.test(hhmm)) return '--:--';
    const [hStr, mStr] = hhmm.split(':');
    let h = parseInt(hStr, 10);
    const ampm = h >= 12 ? 'PM' : 'AM';
    h = h % 12 || 12;
    return String(h).padStart(2, '0') + ':' + mStr + ' ' + ampm;
}

function getKolkataNowParts() {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Kolkata',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false
    }).formatToParts(new Date());
    const map = {};
    parts.forEach(p => { if (p.type !== 'literal') map[p.type] = p.value; });
    const hour = map.hour === '24' ? '00' : map.hour;
    return { date: `${map.year}-${map.month}-${map.day}`, hhmm: `${hour}:${map.minute}` };
}

function updateVolunteerReportingPreview() {
    const inp = document.getElementById('vol_reporting_time');
    const badge = document.getElementById('vol_reporting_ampm');
    if (inp && badge) {
        badge.textContent = formatTime12Hr(inp.value.trim());
    }
    const sel = document.getElementById('vol_event_id');
    const hint = document.getElementById('vol_event_schedule_hint');
    if (sel && hint && sel.selectedOptions.length > 0) {
        const opt = sel.selectedOptions[0];
        const evDate = opt.dataset.date || '';
        const evStart = opt.dataset.start || '';
        const isSpecial = opt.dataset.special === '1';
        if (evDate && evStart) {
            hint.textContent = `Event starts at ${formatTime12Hr(evStart)} on ${evDate}.` + (isSpecial ? ' (Special-Event Schedule approved)' : ' Reporting time must be 07:00 AM – 09:00 PM and not later than event start.');
        } else {
            hint.textContent = '';
        }
    }
}

function showOpeningError(msg) {
    const box = document.getElementById('opening-validation-error');
    const txt = document.getElementById('opening-validation-error-text');
    if (box && txt) {
        txt.textContent = msg;
        box.classList.remove('hidden');
    }
}

function openCreateOpeningModal() {
    const box = document.getElementById('opening-validation-error');
    if (box) box.classList.add('hidden');
    document.getElementById('create-opening-modal').classList.remove('hidden');
    updateVolunteerReportingPreview();
}

document.addEventListener('DOMContentLoaded', function() {
    const repInput = document.getElementById('vol_reporting_time');
    const evSelect = document.getElementById('vol_event_id');
    const form = document.getElementById('create-opening-form');

    document.querySelectorAll('.cp-time12-wrap').forEach(function(wrap) {
        const tid = wrap.dataset.target;
        const hidden = document.getElementById(tid);
        const hSel = document.getElementById(tid + '_h');
        const mSel = document.getElementById(tid + '_m');
        const apSel = document.getElementById(tid + '_ap');
        const sync = () => {
            if (!hidden || !hSel || !mSel || !apSel) return;
            let h24 = parseInt(hSel.value, 10) % 12;
            if (apSel.value === 'PM') h24 += 12;
            hidden.value = String(h24).padStart(2, '0') + ':' + mSel.value;
            updateVolunteerReportingPreview();
        };
        [hSel, mSel, apSel].forEach(el => el && el.addEventListener('change', sync));
    });

    if (repInput) repInput.addEventListener('input', updateVolunteerReportingPreview);
    if (evSelect) evSelect.addEventListener('change', updateVolunteerReportingPreview);
    updateVolunteerReportingPreview();

    if (form) {
        form.addEventListener('submit', function(e) {
            const errBox = document.getElementById('opening-validation-error');
            if (errBox) errBox.classList.add('hidden');

            const role = document.getElementById('vol_role_title').value.trim();
            const slots = parseInt(document.getElementById('vol_slots_required').value, 10);
            const repTime = (repInput ? repInput.value.trim() : '').substring(0, 5);
            const opt = evSelect && evSelect.selectedOptions.length ? evSelect.selectedOptions[0] : null;

            if (!opt || !opt.value) {
                e.preventDefault();
                showOpeningError('Please select a valid active event.');
                return;
            }
            if (!role) {
                e.preventDefault();
                showOpeningError('Event selection and role title are required.');
                return;
            }
            if (!slots || slots <= 0) {
                e.preventDefault();
                showOpeningError('Slots required must be greater than zero.');
                return;
            }
            if (!/^\d{2}:\d{2}$/.test(repTime)) {
                e.preventDefault();
                showOpeningError('Please enter a valid volunteer reporting time.');
                return;
            }

            const evDate = opt.dataset.date || '';
            const evStart = (opt.dataset.start || '').substring(0, 5);
            const isSpecial = opt.dataset.special === '1';
            const nowIst = getKolkataNowParts();

            if (evDate && evDate < nowIst.date) {
                e.preventDefault();
                showOpeningError('Cannot create a volunteer opening for a past event date.');
                return;
            }
            if (evDate === nowIst.date && repTime <= nowIst.hhmm) {
                e.preventDefault();
                showOpeningError('Reporting time has already passed. Please select a future time.');
                return;
            }
            if (!isSpecial && (repTime < '07:00' || repTime > '21:00')) {
                e.preventDefault();
                showOpeningError('Please select a valid reporting time between 07:00 AM and 09:00 PM.');
                return;
            }
            if (evStart && repTime > evStart) {
                e.preventDefault();
                showOpeningError(`Reporting time (${formatTime12Hr(repTime)}) cannot be later than the event start time (${formatTime12Hr(evStart)}).`);
                return;
            }
        });
    }

    <?php if (!empty($openingError)): ?>
    document.getElementById('create-opening-modal').classList.remove('hidden');
    <?php endif; ?>
});
</script>

<?php include_once __DIR__ . '/../includes/admin_footer.php'; ?>
