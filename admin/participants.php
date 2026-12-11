<?php
// admin/participants.php - Global Participant Directory & Lifecycle (Purple/Indigo Admin Theme)
require_once __DIR__ . '/../config/db.php';
checkAdminAuth();

$pageTitle = 'Participant Directory & Lifecycle';

// Handle Actions: Spot Registration / Fast Check-in / Update Status / Delete / Restore
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'create_registration') {
        $userId  = intval($_POST['user_id'] ?? 0);
        $eventId = intval($_POST['event_id'] ?? 0);
        $status  = sanitize($_POST['status'] ?? 'registered');
        $passPin = str_pad(rand(1000, 9999), 4, '0', STR_PAD_LEFT);

        if ($userId > 0 && $eventId > 0) {
            // Check if already registered
            $existing = (int)$pdo->query("SELECT COUNT(*) FROM event_registrations WHERE user_id = $userId AND event_id = $eventId AND is_deleted = 0")->fetchColumn();
            if ($existing > 0) {
                setFlash('error', 'Student is already actively registered for this event.');
            } else {
                $checkinTime = ($status === 'checked_in') ? date('Y-m-d H:i:s') : null;
                $stmt = $pdo->prepare("
                    INSERT INTO event_registrations (event_id, user_id, pass_pin, status, checkin_time, registered_at, is_deleted)
                    VALUES (?, ?, ?, ?, ?, NOW(), 0)
                ");
                $stmt->execute([$eventId, $userId, $passPin, $status, $checkinTime]);
                setFlash('success', "Student successfully registered! Pass PIN: #$passPin");
            }
        } else {
            setFlash('error', 'Student and event selection are required.');
        }
        redirect(BASE_URL . '/admin/participants.php');
    } elseif ($action === 'checkin_student') {
        $regId = intval($_POST['registration_id'] ?? 0);
        if ($regId > 0) {
            $pdo->prepare("UPDATE event_registrations SET status = 'checked_in', checkin_time = NOW() WHERE id = ?")->execute([$regId]);
            setFlash('success', 'Participant checked in successfully!');
        }
        redirect(BASE_URL . '/admin/participants.php');
    } elseif ($action === 'update_status') {
        $regId     = intval($_POST['registration_id'] ?? 0);
        $newStatus = sanitize($_POST['status'] ?? 'registered');
        if ($regId > 0) {
            $checkinTime = ($newStatus === 'checked_in') ? date('Y-m-d H:i:s') : null;
            if ($checkinTime) {
                $pdo->prepare("UPDATE event_registrations SET status = ?, checkin_time = ? WHERE id = ?")->execute([$newStatus, $checkinTime, $regId]);
            } else {
                $pdo->prepare("UPDATE event_registrations SET status = ? WHERE id = ?")->execute([$newStatus, $regId]);
            }
            setFlash('success', "Registration status updated to '$newStatus'.");
        }
        redirect(BASE_URL . '/admin/participants.php');
    } elseif ($action === 'delete_registration') {
        $regId = intval($_POST['registration_id'] ?? 0);
        if ($regId > 0) {
            // Safety check: protect certificates & round results
            $hasCert = (int)$pdo->query("SELECT COUNT(*) FROM certificates WHERE registration_id = $regId")->fetchColumn();
            $hasQual = (int)$pdo->query("SELECT COUNT(*) FROM competition_qualifications WHERE registration_id = $regId")->fetchColumn();

            if ($hasCert > 0 || $hasQual > 0) {
                setFlash('error', "Cannot delete registration #$regId! An official academic certificate or multi-round evaluation score is permanently tied to this registration. You may update its status instead.");
            } else {
                $pdo->prepare("UPDATE event_registrations SET is_deleted = 1, deleted_at = NOW() WHERE id = ?")->execute([$regId]);
                $undoUrl = BASE_URL . '/admin/participants.php?action=restore_registration&id=' . $regId;
                setFlash('success', "Registration #$regId moved to trash. <a href='$undoUrl' class='underline font-bold text-amber-300 ml-2'><i class='fa-solid fa-rotate-left mr-1'></i>Undo</a>");
            }
        }
        redirect(BASE_URL . '/admin/participants.php');
    }
}

// Handle GET Actions (Restore / Undo)
if (isset($_GET['action']) && $_GET['action'] === 'restore_registration') {
    $regId = intval($_GET['id'] ?? 0);
    if ($regId > 0) {
        $pdo->prepare("UPDATE event_registrations SET is_deleted = 0, deleted_at = NULL WHERE id = ?")->execute([$regId]);
        setFlash('success', "Registration #$regId restored successfully!");
    }
    redirect(BASE_URL . '/admin/participants.php');
}

// Fetch Filters & View mode
$viewMode     = sanitize($_GET['view'] ?? 'active'); // 'active' or 'trash'
$search       = sanitize($_GET['search'] ?? '');
$eventFilter  = intval($_GET['event_id'] ?? 0);
$statusFilter = sanitize($_GET['status'] ?? '');

$isDeletedValue = ($viewMode === 'trash') ? 1 : 0;

$sql = "
    SELECT er.*, u.full_name, u.email, u.roll_number, u.department, u.semester, 
           e.title as event_title, e.event_type, e.event_date 
    FROM event_registrations er 
    JOIN users u ON er.user_id = u.id 
    JOIN events e ON er.event_id = e.id 
    WHERE er.is_deleted = ?
";
$params = [$isDeletedValue];

if (!empty($search)) {
    $sql .= " AND (u.full_name LIKE ? OR u.roll_number LIKE ? OR u.email LIKE ? OR er.pass_pin LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($eventFilter > 0) {
    $sql .= " AND er.event_id = ?";
    $params[] = $eventFilter;
}

if (!empty($statusFilter)) {
    $sql .= " AND er.status = ?";
    $params[] = $statusFilter;
}

$sql .= " ORDER BY er.id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$participants = $stmt->fetchAll();

// Counts
$activeCount = (int)$pdo->query("SELECT COUNT(*) FROM event_registrations WHERE is_deleted = 0")->fetchColumn();
$trashCount  = (int)$pdo->query("SELECT COUNT(*) FROM event_registrations WHERE is_deleted = 1")->fetchColumn();

$allEvents    = $pdo->query("SELECT id, title FROM events WHERE is_deleted = 0 ORDER BY title ASC")->fetchAll();
$studentsList = $pdo->query("SELECT id, full_name, roll_number, department FROM users WHERE role = 'student' ORDER BY full_name ASC LIMIT 100")->fetchAll();

include_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="space-y-8">
    
    <!-- Top Hero Banner (Purple/Indigo Admin Theme) -->
    <div class="bg-gradient-to-r from-purple-950/60 via-[#101229] to-[#0a0c1b] p-8 rounded-3xl border border-purple-500/25 flex flex-col md:flex-row md:items-center justify-between gap-6 shadow-2xl relative overflow-hidden">
        <div class="absolute -right-20 -top-20 w-64 h-64 bg-purple-600/10 rounded-full blur-3xl pointer-events-none"></div>
        <div class="relative z-10 space-y-2">
            <div class="flex items-center gap-2">
                <span class="px-3 py-1 rounded-full text-xs font-mono font-bold bg-purple-500/15 text-purple-300 border border-purple-500/30 uppercase tracking-wider">
                    <i class="fa-solid fa-users mr-1.5 text-purple-400"></i> Student Lifecycle
                </span>
                <span class="text-xs text-purple-300/80 font-bold">&bull; Gate Admission & Passes</span>
            </div>
            <h1 class="text-3xl sm:text-4xl font-black text-white font-heading tracking-tight">
                Participant Directory & <span class="text-transparent bg-clip-text bg-gradient-to-r from-purple-400 via-indigo-300 to-violet-300">Admission Lifecycle</span>
            </h1>
            <p class="text-xs sm:text-sm text-slate-300 max-w-2xl leading-relaxed">
                Review registrations across all campus events, issue spot registrations, manage attendee check-ins, verify pass PINs, and safely oversee participant records.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3 shrink-0 relative z-10">
            <button onclick="document.getElementById('spot-reg-modal').classList.remove('hidden')" class="px-5 py-3 rounded-xl bg-gradient-to-r from-purple-600 via-indigo-600 to-violet-600 hover:from-purple-500 hover:to-indigo-500 text-white font-black text-xs shadow-lg shadow-purple-600/30 flex items-center gap-2 transition-all">
                <i class="fa-solid fa-user-plus text-sm"></i>
                <span>Manual Spot Registration</span>
            </button>
        </div>
    </div>

    <!-- Active vs Trash Tabs & Search Filter Controls -->
    <div class="bg-[#0e1124] p-4 sm:p-5 rounded-2xl border border-white/10 flex flex-col md:flex-row items-center justify-between gap-4 shadow-xl">
        <div class="flex flex-wrap items-center gap-2 w-full md:w-auto">
            <a href="<?= BASE_URL ?>/admin/participants.php?view=active" 
               class="px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 <?= $viewMode === 'active' ? 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-lg shadow-purple-600/25' : 'bg-[#070914] text-slate-400 hover:text-white border border-white/5' ?>">
                <i class="fa-solid fa-users"></i>
                <span>Active Registrations</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] bg-black/30 font-mono"><?= $activeCount ?></span>
            </a>
            <a href="<?= BASE_URL ?>/admin/participants.php?view=trash" 
               class="px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 <?= $viewMode === 'trash' ? 'bg-amber-600 text-white shadow-lg shadow-amber-600/30' : 'bg-[#070914] text-slate-400 hover:text-white border border-white/5' ?>">
                <i class="fa-solid fa-trash-can"></i>
                <span>Trash / Cancelled</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] bg-black/30 font-mono"><?= $trashCount ?></span>
            </a>
        </div>

        <form action="<?= BASE_URL ?>/admin/participants.php" method="GET" class="flex flex-col sm:flex-row items-center gap-3 w-full md:w-auto">
            <input type="hidden" name="view" value="<?= htmlspecialchars($viewMode) ?>">

            <div class="relative w-full sm:w-60">
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search student, roll, PIN..."
                       class="w-full pl-9 pr-4 py-2 rounded-xl bg-[#070914] border border-white/10 text-white text-xs placeholder-slate-500 focus:outline-none focus:border-purple-500 focus:ring-1 focus:ring-purple-500/30">
                <i class="fa-solid fa-magnifying-glass text-slate-500 absolute left-3 top-3 text-xs"></i>
            </div>

            <select name="event_id" onchange="this.form.submit()" class="w-full sm:w-56 px-3 py-2 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-500">
                <option value="0">All Events</option>
                <?php foreach ($allEvents as $evItem): ?>
                    <option value="<?= $evItem['id'] ?>" <?= $eventFilter === $evItem['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($evItem['title']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="status" onchange="this.form.submit()" class="w-full sm:w-36 px-3 py-2 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-500">
                <option value="">All Statuses</option>
                <option value="registered" <?= $statusFilter === 'registered' ? 'selected' : '' ?>>Registered</option>
                <option value="checked_in" <?= $statusFilter === 'checked_in' ? 'selected' : '' ?>>Checked-In</option>
                <option value="approved" <?= $statusFilter === 'approved' ? 'selected' : '' ?>>Approved</option>
                <option value="waitlisted" <?= $statusFilter === 'waitlisted' ? 'selected' : '' ?>>Waitlisted</option>
                <option value="cancelled" <?= $statusFilter === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
            </select>
        </form>
    </div>

    <!-- Participant Table (Exact Match with Reference Grid Mockup) -->
    <?php
$pageSize = 8;
$totalParticipants = count($participants);
$totalPages = max(1, (int)ceil($totalParticipants / $pageSize));
$reqPage = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
if ($reqPage > $totalPages && $totalPages > 0) {
    $reqPage = $totalPages;
}
$initialStart = $totalParticipants === 0 ? 0 : (($reqPage - 1) * $pageSize + 1);
$initialEnd = min($totalParticipants, $reqPage * $pageSize);
?>
    <div class="admin-table-card" data-page-size="8">
        <div class="admin-table-header-bar">
            <div class="flex items-center gap-2.5">
                <i class="fa-solid fa-users text-purple-400 text-sm"></i>
                <h3 class="text-xs sm:text-sm font-extrabold text-white uppercase tracking-wider">
                    <?= $viewMode === 'trash' ? 'Archived / Cancelled Entries' : 'Current Event Participants Registry' ?>
                </h3>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-purple-950/80 text-purple-300 border border-purple-500/40">
                    <?= count($participants) ?> Registrations
                </span>
            </div>
            <span class="text-[11px] text-purple-300/80 font-mono hidden sm:inline">Live Gate Admission & Passes</span>
        </div>

        <div class="admin-table-wrapper">
            <table class="admin-table min-w-[1080px]">
                <thead>
                    <tr>
                        <th class="w-12 text-center">#</th>
                        <th class="w-[20%] min-w-[180px]">Student Details</th>
                        <th class="w-[12%] min-w-[110px]">Roll Number</th>
                        <th class="w-[20%] min-w-[170px]">Event Title & Date</th>
                        <th class="w-[12%] min-w-[110px]">Dept / Sem</th>
                        <th class="w-[10%] min-w-[95px] text-center">Pass PIN</th>
                        <th class="w-[14%] min-w-[130px] text-center">Status</th>
                        <th class="w-[12%] min-w-[120px] text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($participants)): ?>
                        <tr><td colspan="8" class="p-8 text-center text-slate-400 text-xs">No participant records found in this view.</td></tr>
                    <?php else: ?>
                        <?php foreach ($participants as $idx => $pt): ?>
                            <tr>
                                <td class="text-center font-mono font-bold text-white text-xs"><?= $idx + 1 ?></td>
                                <td>
                                    <div class="flex items-center gap-2.5">
                                        <div class="w-8 h-8 rounded-lg bg-[#141538] border border-purple-500/40 flex items-center justify-center shrink-0">
                                            <i class="fa-solid fa-user-graduate text-xs text-purple-300"></i>
                                        </div>
                                        <div class="space-y-0.5 min-w-0">
                                            <strong class="text-white block text-xs truncate hover:text-purple-300 transition-colors"><?= htmlspecialchars($pt['full_name']) ?></strong>
                                            <span class="text-[11px] text-slate-400 font-mono block truncate"><?= htmlspecialchars($pt['email']) ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td class="font-mono text-purple-300 font-bold text-xs"><?= htmlspecialchars($pt['roll_number']) ?></td>
                                <td>
                                    <strong class="text-slate-100 block text-xs line-clamp-1"><?= htmlspecialchars($pt['event_title']) ?></strong>
                                    <div class="text-[11px] text-slate-400 font-normal flex items-center gap-1 mt-0.5 font-mono">
                                        <i class="fa-solid fa-calendar text-[10px] text-purple-400"></i> <?= date('d M Y', strtotime($pt['event_date'])) ?>
                                    </div>
                                </td>
                                <td class="text-slate-300 font-mono text-xs"><?= htmlspecialchars($pt['department']) ?> <span class="text-slate-400 text-[11px]">(Sem <?= htmlspecialchars($pt['semester']) ?>)</span></td>
                                <td class="text-center">
                                    <span class="pass-pin-badge">#<?= htmlspecialchars($pt['pass_pin']) ?></span>
                                </td>
                                <td class="text-center">
                                    <?php if ($viewMode === 'trash'): ?>
                                        <span class="status-badge-cancelled">Cancelled</span>
                                    <?php else: ?>
                                        <form action="<?= BASE_URL ?>/admin/participants.php" method="POST" class="inline-block m-0">
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="registration_id" value="<?= $pt['id'] ?>">
                                            <select name="status" onchange="this.form.submit()" class="admin-status-dropdown" title="Update Registration Status">
                                                <option value="registered" <?= $pt['status'] === 'registered' ? 'selected' : '' ?>>Registered</option>
                                                <option value="checked_in" <?= $pt['status'] === 'checked_in' ? 'selected' : '' ?>>✓ Checked-In</option>
                                                <option value="approved" <?= $pt['status'] === 'approved' ? 'selected' : '' ?>>✓ Approved</option>
                                                <option value="waitlisted" <?= $pt['status'] === 'waitlisted' ? 'selected' : '' ?>>⏳ Waitlisted</option>
                                                <option value="cancelled" <?= $pt['status'] === 'cancelled' ? 'selected' : '' ?>>✕ Cancelled</option>
                                            </select>
                                        </form>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center whitespace-nowrap">
                                    <?php if ($viewMode === 'trash'): ?>
                                        <a href="<?= BASE_URL ?>/admin/participants.php?action=restore_registration&id=<?= $pt['id'] ?>" class="admin-btn-restore" title="Restore Registration">
                                            <i class="fa-solid fa-rotate-left text-xs"></i>
                                        </a>
                                    <?php else: ?>
                                        <div class="flex items-center justify-center gap-1.5">
                                            <?php if ($pt['status'] !== 'checked_in'): ?>
                                                <form action="<?= BASE_URL ?>/admin/participants.php" method="POST" class="inline m-0">
                                                    <input type="hidden" name="action" value="checkin_student">
                                                    <input type="hidden" name="registration_id" value="<?= $pt['id'] ?>">
                                                    <button type="submit" class="admin-btn-restore" title="Quick Check-In">
                                                        <i class="fa-solid fa-check text-xs"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <a href="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $pt['event_id'] ?>&tab=registrations" class="admin-btn-workspace" title="Open Event Workspace">
                                                <i class="fa-solid fa-arrow-up-right-from-square text-xs"></i>
                                            </a>

                                            <!-- Delete Button (Icon Only - Red Square) -->
                                            <form action="<?= BASE_URL ?>/admin/participants.php" method="POST" class="inline m-0" onsubmit="return confirm('Move registration #<?= $pt['id'] ?> to trash?');">
                                                <input type="hidden" name="action" value="delete_registration">
                                                <input type="hidden" name="registration_id" value="<?= $pt['id'] ?>">
                                                <button type="submit" class="admin-btn-delete" title="Delete Registration">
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

        <!-- Pagination Footer Bar -->
        <div class="admin-table-footer-bar">
            <div>
                Showing <strong class="text-white font-bold"><?= $initialStart ?></strong> to <strong class="text-white font-bold"><?= $initialEnd ?></strong> of <strong class="text-purple-300 font-bold"><?= $totalParticipants ?></strong> entries
            </div>
            <div class="flex items-center gap-1.5 admin-pagination-container">
                <button type="button" class="admin-pagination-btn <?= $reqPage > 1 ? '' : 'disabled' ?>" title="Previous Page" aria-label="Previous" <?= $reqPage > 1 ? '' : 'disabled' ?>>&lsaquo;</button>
                <button type="button" class="admin-pagination-btn <?= $reqPage === 1 ? 'active' : '' ?>" title="Page 1" aria-label="Page 1">1</button>
                <?php if ($totalPages <= 1): ?>
                    <button type="button" class="admin-pagination-btn disabled" title="Page 2" aria-label="Page 2" disabled>2</button>
                <?php else: ?>
                    <?php for ($p = 2; $p <= $totalPages; $p++): ?>
                        <button type="button" class="admin-pagination-btn <?= $p === $reqPage ? 'active' : '' ?>" title="Page <?= $p ?>" aria-label="Page <?= $p ?>"><?= $p ?></button>
                    <?php endfor; ?>
                <?php endif; ?>
                <button type="button" class="admin-pagination-btn <?= $reqPage < $totalPages ? '' : 'disabled' ?>" title="Next Page" aria-label="Next" <?= $reqPage < $totalPages ? '' : 'disabled' ?>>&rsaquo;</button>
            </div>
        </div>
    </div></div>

<!-- SPOT REGISTRATION MODAL -->
<div id="spot-reg-modal" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-md hidden flex items-center justify-center p-4">
    <div class="max-w-lg w-full bg-[#0e1124] p-8 rounded-3xl border border-purple-500/40 relative space-y-5 shadow-2xl">
        <button onclick="document.getElementById('spot-reg-modal').classList.add('hidden')" class="absolute top-5 right-5 text-slate-400 hover:text-white text-lg">✕</button>
        <div class="space-y-1">
            <h3 class="text-xl font-bold text-white font-heading flex items-center gap-2">
                <i class="fa-solid fa-user-plus text-purple-400"></i> Manual Spot Registration
            </h3>
            <p class="text-xs text-slate-400">Register a walk-in student directly and generate their 4-digit entry pass PIN.</p>
        </div>
        <form action="<?= BASE_URL ?>/admin/participants.php" method="POST" class="space-y-4">
            <input type="hidden" name="action" value="create_registration">
            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Select Event *</label>
                <select name="event_id" required class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none">
                    <?php foreach ($allEvents as $ev): ?>
                        <option value="<?= $ev['id'] ?>"><?= htmlspecialchars($ev['title']) ?></option>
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
            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Admission Status</label>
                <select name="status" class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none">
                    <option value="registered">Registered (Pass Generated)</option>
                    <option value="checked_in">Checked In Immediately (Admitted at Gate)</option>
                </select>
            </div>
            <button type="submit" class="w-full py-3 rounded-xl bg-gradient-to-r from-purple-600 to-indigo-600 text-white font-black text-xs shadow-lg shadow-purple-600/30 hover:from-purple-500 hover:to-indigo-500 transition-all">
                Confirm Spot Registration
            </button>
        </form>
    </div>
</div>

<?php include_once __DIR__ . '/../includes/admin_footer.php'; ?>
