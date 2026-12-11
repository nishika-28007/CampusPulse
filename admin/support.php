<?php
// admin/support.php - Support Ticket Queue & Coordinator Response Module (Purple/Indigo Admin Theme)
require_once __DIR__ . '/../config/db.php';
checkAdminAuth();

$pageTitle = 'Helpdesk Support Queue & Ticket Management';

// Handle Actions: Create Ticket / Reply Ticket / Update Ticket / Delete Ticket / Restore Ticket
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'create_ticket') {
        $userId     = intval($_POST['user_id'] ?? 0);
        $eventId    = intval($_POST['event_id'] ?? 0);
        $category   = sanitize($_POST['category'] ?? 'general_query');
        $subject    = sanitize($_POST['subject'] ?? '');
        $message    = sanitize($_POST['message'] ?? '');
        $adminReply = sanitize($_POST['admin_reply'] ?? '');
        $status     = !empty($adminReply) ? 'resolved' : 'open';

        if ($userId > 0 && !empty($subject) && !empty($message)) {
            $stmt = $pdo->prepare("
                INSERT INTO support_tickets (user_id, event_id, category, subject, message, admin_reply, status, is_deleted)
                VALUES (?, ?, ?, ?, ?, ?, ?, 0)
            ");
            $stmt->execute([$userId, $eventId > 0 ? $eventId : null, $category, $subject, $message, $adminReply, $status]);
            setFlash('success', "New support ticket #{$pdo->lastInsertId()} created successfully.");
        } else {
            setFlash('error', 'Student selection, subject, and message are required.');
        }
        redirect(BASE_URL . '/admin/support.php');
    } elseif ($action === 'reply_ticket') {
        $ticketId   = intval($_POST['ticket_id'] ?? 0);
        $adminReply = sanitize($_POST['admin_reply'] ?? '');
        $newStatus  = sanitize($_POST['status'] ?? 'resolved');

        if ($ticketId > 0) {
            $stmt = $pdo->prepare("UPDATE support_tickets SET admin_reply = ?, status = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$adminReply, $newStatus, $ticketId]);
            setFlash('success', 'Support ticket updated with official coordinator response.');
        }
        redirect(BASE_URL . '/admin/support.php');
    } elseif ($action === 'update_ticket') {
        $ticketId   = intval($_POST['ticket_id'] ?? 0);
        $category   = sanitize($_POST['category'] ?? 'general_query');
        $subject    = sanitize($_POST['subject'] ?? '');
        $message    = sanitize($_POST['message'] ?? '');
        $adminReply = sanitize($_POST['admin_reply'] ?? '');
        $status     = sanitize($_POST['status'] ?? 'in_progress');

        if ($ticketId > 0 && !empty($subject)) {
            $stmt = $pdo->prepare("
                UPDATE support_tickets 
                SET category = ?, subject = ?, message = ?, admin_reply = ?, status = ?, updated_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$category, $subject, $message, $adminReply, $status, $ticketId]);
            setFlash('success', "Ticket #$ticketId details updated successfully.");
        } else {
            setFlash('error', 'Subject is required.');
        }
        redirect(BASE_URL . '/admin/support.php');
    } elseif ($action === 'delete_ticket') {
        $ticketId = intval($_POST['ticket_id'] ?? 0);
        if ($ticketId > 0) {
            $pdo->prepare("UPDATE support_tickets SET is_deleted = 1, deleted_at = NOW() WHERE id = ?")->execute([$ticketId]);
            $undoUrl = BASE_URL . '/admin/support.php?action=restore_ticket&id=' . $ticketId;
            setFlash('success', "Ticket #$ticketId moved to trash. <a href='$undoUrl' class='underline font-bold text-amber-300 ml-2'><i class='fa-solid fa-rotate-left mr-1'></i>Undo</a>");
        }
        redirect(BASE_URL . '/admin/support.php');
    }
}

// Handle GET Actions (Restore / Undo)
if (isset($_GET['action']) && $_GET['action'] === 'restore_ticket') {
    $ticketId = intval($_GET['id'] ?? 0);
    if ($ticketId > 0) {
        $pdo->prepare("UPDATE support_tickets SET is_deleted = 0, deleted_at = NULL WHERE id = ?")->execute([$ticketId]);
        setFlash('success', "Support ticket #$ticketId restored successfully!");
    }
    redirect(BASE_URL . '/admin/support.php');
}

// Fetch Filters & View mode (Active vs Trash)
$viewMode     = sanitize($_GET['view'] ?? 'active'); // 'active' or 'trash'
$search       = sanitize($_GET['search'] ?? '');
$statusFilter = sanitize($_GET['status'] ?? '');
$catFilter    = sanitize($_GET['cat'] ?? '');
$targetId     = intval($_GET['id'] ?? 0);

$isDeletedValue = ($viewMode === 'trash') ? 1 : 0;

$sql = "
    SELECT st.*, u.full_name, u.email, u.roll_number, u.department, u.semester, 
           e.title as event_title 
    FROM support_tickets st 
    JOIN users u ON st.user_id = u.id 
    LEFT JOIN events e ON st.event_id = e.id 
    WHERE st.is_deleted = ?
";
$params = [$isDeletedValue];

if ($targetId > 0) {
    $sql .= " AND st.id = ?";
    $params[] = $targetId;
}

if (!empty($search)) {
    $sql .= " AND (u.full_name LIKE ? OR u.roll_number LIKE ? OR st.subject LIKE ? OR st.message LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($statusFilter)) {
    $sql .= " AND st.status = ?";
    $params[] = $statusFilter;
}

if (!empty($catFilter)) {
    $sql .= " AND st.category = ?";
    $params[] = $catFilter;
}

$sql .= " ORDER BY st.id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$tickets = $stmt->fetchAll();

// Counts
$activeCount = (int)$pdo->query("SELECT COUNT(*) FROM support_tickets WHERE is_deleted = 0")->fetchColumn();
$trashCount  = (int)$pdo->query("SELECT COUNT(*) FROM support_tickets WHERE is_deleted = 1")->fetchColumn();

// Students list for ticket creation modal
$studentsList = $pdo->query("SELECT id, full_name, roll_number, department FROM users WHERE role = 'student' ORDER BY full_name ASC LIMIT 100")->fetchAll();
$eventsList   = $pdo->query("SELECT id, title FROM events WHERE is_deleted = 0 ORDER BY title ASC")->fetchAll();

include_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="space-y-8">
    
    <!-- Top Hero Banner (Purple/Indigo Admin Theme) -->
    <div class="bg-gradient-to-r from-purple-950/60 via-[#101229] to-[#0a0c1b] p-8 rounded-3xl border border-purple-500/25 flex flex-col md:flex-row md:items-center justify-between gap-6 shadow-2xl relative overflow-hidden">
        <div class="absolute -right-20 -top-20 w-64 h-64 bg-purple-600/10 rounded-full blur-3xl pointer-events-none"></div>
        <div class="relative z-10 space-y-2">
            <div class="flex items-center gap-2">
                <span class="px-3 py-1 rounded-full text-xs font-mono font-bold bg-purple-500/15 text-purple-300 border border-purple-500/30 uppercase tracking-wider">
                    <i class="fa-solid fa-headset mr-1.5 text-purple-400"></i> Coordinator Helpdesk
                </span>
                <span class="text-xs text-purple-300/80 font-bold">&bull; Incident Resolution Hub</span>
            </div>
            <h1 class="text-3xl sm:text-4xl font-black text-white font-heading tracking-tight">
                Help & Support <span class="text-transparent bg-clip-text bg-gradient-to-r from-purple-400 via-indigo-300 to-violet-300">Ticket Queue</span>
            </h1>
            <p class="text-xs sm:text-sm text-slate-300 max-w-2xl leading-relaxed">
                Respond to student inquiries regarding event registrations, PIN checks, OD verification, seat waitlist updates, and safely resolve campus queries.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3 shrink-0 relative z-10">
            <button onclick="document.getElementById('create-ticket-modal').classList.remove('hidden')" class="px-5 py-3 rounded-xl bg-gradient-to-r from-purple-600 via-indigo-600 to-violet-600 hover:from-purple-500 hover:to-indigo-500 text-white font-black text-xs shadow-lg shadow-purple-600/30 flex items-center gap-2 transition-all cursor-pointer">
                <i class="fa-solid fa-plus-circle text-sm"></i>
                <span>Open New Ticket</span>
            </button>
        </div>
    </div>

    <!-- Active vs Trash Tabs & Search Filter Controls -->
    <div class="bg-[#0e1124] p-4 sm:p-5 rounded-2xl border border-white/10 flex flex-col md:flex-row items-center justify-between gap-4 shadow-xl">
        <div class="flex flex-wrap items-center gap-2 w-full md:w-auto">
            <a href="<?= BASE_URL ?>/admin/support.php?view=active" 
               class="px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 <?= $viewMode === 'active' ? 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-lg shadow-purple-600/25' : 'bg-[#070914] text-slate-400 hover:text-white border border-white/5' ?>">
                <i class="fa-solid fa-inbox"></i>
                <span>Active Queue</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] bg-black/30 font-mono"><?= $activeCount ?></span>
            </a>
            <a href="<?= BASE_URL ?>/admin/support.php?view=trash" 
               class="px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 <?= $viewMode === 'trash' ? 'bg-amber-600 text-white shadow-lg shadow-amber-600/30' : 'bg-[#070914] text-slate-400 hover:text-white border border-white/5' ?>">
                <i class="fa-solid fa-trash-can"></i>
                <span>Trash / Archived</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] bg-black/30 font-mono"><?= $trashCount ?></span>
            </a>
        </div>

        <form action="<?= BASE_URL ?>/admin/support.php" method="GET" class="flex flex-col sm:flex-row items-center gap-3 w-full md:w-auto">
            <input type="hidden" name="view" value="<?= htmlspecialchars($viewMode) ?>">
            
            <div class="relative w-full sm:w-60">
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search student, roll, query..."
                       class="w-full pl-9 pr-4 py-2 rounded-xl bg-[#070914] border border-white/10 text-white text-xs placeholder-slate-500 focus:outline-none focus:border-purple-500 focus:ring-1 focus:ring-purple-500/30">
                <i class="fa-solid fa-magnifying-glass text-slate-500 absolute left-3 top-3 text-xs"></i>
            </div>

            <select name="status" onchange="this.form.submit()" class="w-full sm:w-36 px-3 py-2 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-500">
                <option value="">All Statuses</option>
                <option value="open" <?= $statusFilter === 'open' ? 'selected' : '' ?>>🟡 Open</option>
                <option value="in_progress" <?= $statusFilter === 'in_progress' ? 'selected' : '' ?>>🔵 In Progress</option>
                <option value="resolved" <?= $statusFilter === 'resolved' ? 'selected' : '' ?>>🟢 Resolved</option>
            </select>
        </form>
    </div>

    <!-- Ticket Cards List -->
    <div class="space-y-6">
        <?php if (empty($tickets)): ?>
            <div class="p-12 rounded-3xl bg-[#0e1124] border border-white/10 text-center text-slate-400 space-y-3 shadow-xl">
                <div class="w-14 h-14 rounded-2xl bg-purple-500/10 text-purple-400 flex items-center justify-center text-2xl mx-auto border border-purple-500/20">
                    <i class="fa-solid fa-headset"></i>
                </div>
                <h3 class="text-base font-bold text-white"><?= $viewMode === 'trash' ? 'Trash is Empty' : 'No Tickets in Queue' ?></h3>
                <p class="text-xs text-slate-400"><?= $viewMode === 'trash' ? 'No tickets have been archived.' : 'No support inquiries match your current search or status filter.' ?></p>
            </div>
        <?php else: ?>
            <?php foreach ($tickets as $tk): ?>
                <div class="bg-[#0e1124] p-6 sm:p-7 rounded-3xl border border-white/10 space-y-4 hover:border-purple-500/40 transition-all shadow-xl relative group">
                    
                    <!-- Header -->
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-white/10 pb-4">
                        <div class="space-y-1">
                            <div class="flex items-center gap-2">
                                <span class="px-2.5 py-0.5 rounded text-[10px] font-mono font-bold bg-purple-500/15 text-purple-300 border border-purple-500/30 uppercase">
                                    <?= htmlspecialchars(str_replace('_', ' ', $tk['category'])) ?>
                                </span>
                                <span class="text-xs font-mono text-slate-400">#<?= $tk['id'] ?> &bull; Logged <?= date('d M Y, h:i A', strtotime($tk['created_at'])) ?></span>
                            </div>
                            <h3 class="text-lg font-bold text-white font-heading mt-1"><?= htmlspecialchars($tk['subject']) ?></h3>
                        </div>

                        <div class="flex items-center gap-3">
                            <span class="px-3 py-1 rounded-full text-xs font-mono font-bold <?= $tk['status'] === 'resolved' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : ($tk['status'] === 'in_progress' ? 'bg-blue-500/20 text-blue-300 border border-blue-500/30' : 'bg-amber-500/20 text-amber-300 border border-amber-500/30') ?>">
                                <?= ucfirst(str_replace('_', ' ', $tk['status'])) ?>
                            </span>

                            <?php if ($viewMode === 'trash'): ?>
                                <a href="<?= BASE_URL ?>/admin/support.php?action=restore_ticket&id=<?= $tk['id'] ?>" class="px-3 py-1 rounded-xl bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 text-xs font-bold transition-all flex items-center gap-1.5">
                                    <i class="fa-solid fa-rotate-left"></i>
                                    <span>Restore</span>
                                </a>
                            <?php else: ?>
                                <button onclick='openEditTicketModal(<?= json_encode($tk) ?>)' class="p-2 rounded-xl bg-indigo-500/10 hover:bg-indigo-500/20 text-indigo-300 border border-indigo-500/30 text-xs font-bold transition-all" title="Edit Ticket Details">
                                    <i class="fa-solid fa-pen-to-square"></i>
                                </button>
                                <form action="<?= BASE_URL ?>/admin/support.php" method="POST" onsubmit="return confirm('Move ticket #<?= $tk['id'] ?> to trash?');" class="inline">
                                    <input type="hidden" name="action" value="delete_ticket">
                                    <input type="hidden" name="ticket_id" value="<?= $tk['id'] ?>">
                                    <button type="submit" class="p-2 rounded-xl bg-rose-500/10 hover:bg-rose-500/20 text-rose-400 border border-rose-500/30 text-xs font-bold transition-all cursor-pointer" title="Move to Trash">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Student Context Box -->
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs font-mono bg-[#070914] p-4 rounded-2xl border border-white/5">
                        <div>
                            <span class="text-slate-500 block text-[10px]">Student Inquirer</span>
                            <strong class="text-white"><?= htmlspecialchars($tk['full_name']) ?></strong> (<?= htmlspecialchars($tk['roll_number']) ?>)
                        </div>
                        <div>
                            <span class="text-slate-500 block text-[10px]">Department & Semester</span>
                            <strong class="text-purple-300"><?= htmlspecialchars($tk['department']) ?> (<?= htmlspecialchars($tk['semester']) ?>)</strong>
                        </div>
                        <div>
                            <span class="text-slate-500 block text-[10px]">Associated Event</span>
                            <strong class="text-slate-200"><?= htmlspecialchars($tk['event_title'] ?? 'General Campus Query') ?></strong>
                        </div>
                    </div>

                    <!-- Student Message -->
                    <div class="space-y-1 text-xs">
                        <span class="text-slate-400 font-bold uppercase font-mono text-[10px]">Student Inquiry:</span>
                        <p class="text-slate-200 leading-relaxed bg-[#070914]/60 p-4 rounded-xl border border-white/5"><?= nl2br(htmlspecialchars($tk['message'])) ?></p>
                    </div>

                    <!-- Response Form -->
                    <?php if ($viewMode !== 'trash'): ?>
                        <form action="<?= BASE_URL ?>/admin/support.php" method="POST" class="space-y-3 pt-2">
                            <input type="hidden" name="action" value="reply_ticket">
                            <input type="hidden" name="ticket_id" value="<?= $tk['id'] ?>">

                            <div>
                                <label class="block text-[10px] font-bold text-purple-400 uppercase tracking-wider mb-1 font-mono">Official Coordinator Resolution / Reply *</label>
                                <textarea name="admin_reply" required rows="3" placeholder="Enter resolution guidance or direct answer for the student..." class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none"><?= htmlspecialchars($tk['admin_reply'] ?? '') ?></textarea>
                            </div>

                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <label class="text-xs text-slate-400 font-mono">Status:</label>
                                    <select name="status" class="px-3 py-1.5 rounded-lg bg-[#070914] border border-white/10 text-white font-mono text-xs focus:outline-none focus:border-purple-500">
                                        <option value="in_progress" <?= $tk['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                                        <option value="resolved" <?= $tk['status'] === 'resolved' ? 'selected' : '' ?>>Resolved</option>
                                        <option value="open" <?= $tk['status'] === 'open' ? 'selected' : '' ?>>Open</option>
                                    </select>
                                </div>

                                <button type="submit" class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-purple-600 to-indigo-600 text-white font-black text-xs shadow-lg shadow-purple-600/30 hover:from-purple-500 hover:to-indigo-500 transition-all cursor-pointer">
                                    Send Coordinator Response
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>

                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

</div>

<!-- 1. CREATE TICKET MODAL -->
<div id="create-ticket-modal" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-md hidden flex items-center justify-center p-4">
    <div class="max-w-lg w-full bg-[#0e1124] p-8 rounded-3xl border border-purple-500/40 relative space-y-5 shadow-2xl">
        <button onclick="document.getElementById('create-ticket-modal').classList.add('hidden')" class="absolute top-5 right-5 text-slate-400 hover:text-white text-lg">✕</button>
        <div class="space-y-1">
            <h3 class="text-xl font-bold text-white font-heading flex items-center gap-2">
                <i class="fa-solid fa-plus-circle text-purple-400"></i> Open Support / Incident Ticket
            </h3>
            <p class="text-xs text-slate-400">Log an inquiry on behalf of a student or create a tracked incident.</p>
        </div>
        <form action="<?= BASE_URL ?>/admin/support.php" method="POST" class="space-y-4">
            <input type="hidden" name="action" value="create_ticket">
            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Target Student *</label>
                <select name="user_id" required class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none">
                    <option value="">Select Student...</option>
                    <?php foreach ($studentsList as $s): ?>
                        <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['full_name']) ?> (<?= htmlspecialchars($s['roll_number']) ?> - <?= htmlspecialchars($s['department']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Category *</label>
                    <select name="category" required class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none">
                        <option value="registration_issue">Registration Issue</option>
                        <option value="checkin_pin_issue">Check-in PIN Issue</option>
                        <option value="venue_query">Venue Query</option>
                        <option value="general_query">General Query</option>
                        <option value="volunteer_od">Volunteer OD</option>
                        <option value="certificate">Certificate</option>
                        <option value="lost_found">Lost & Found</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Related Event</label>
                    <select name="event_id" class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none">
                        <option value="0">General / None</option>
                        <?php foreach ($eventsList as $ev): ?>
                            <option value="<?= $ev['id'] ?>"><?= htmlspecialchars($ev['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Subject *</label>
                <input type="text" name="subject" required placeholder="e.g. Query regarding Round 2 schedule" class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Inquiry / Issue Description *</label>
                <textarea name="message" required rows="3" placeholder="Details of the issue or question..." class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none"></textarea>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Immediate Coordinator Resolution (Optional)</label>
                <textarea name="admin_reply" rows="2" placeholder="If already answered, provide the resolution here..." class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none"></textarea>
            </div>
            <button type="submit" class="w-full py-3 rounded-xl bg-gradient-to-r from-purple-600 to-indigo-600 text-white font-black text-xs shadow-lg shadow-purple-600/30 hover:from-purple-500 hover:to-indigo-500 transition-all cursor-pointer">
                Create Support Ticket
            </button>
        </form>
    </div>
</div>

<!-- 2. EDIT TICKET MODAL -->
<div id="edit-ticket-modal" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-md hidden flex items-center justify-center p-4">
    <div class="max-w-lg w-full bg-[#0e1124] p-8 rounded-3xl border border-indigo-500/40 relative space-y-5 shadow-2xl">
        <button onclick="document.getElementById('edit-ticket-modal').classList.add('hidden')" class="absolute top-5 right-5 text-slate-400 hover:text-white text-lg">✕</button>
        <div class="space-y-1">
            <h3 class="text-xl font-bold text-white font-heading flex items-center gap-2">
                <i class="fa-solid fa-pen-to-square text-indigo-400"></i> Edit Ticket #<span id="edit_ticket_id_label"></span>
            </h3>
            <p class="text-xs text-slate-400">Update ticket category, inquiry subject, message content, and coordinator notes.</p>
        </div>
        <form action="<?= BASE_URL ?>/admin/support.php" method="POST" class="space-y-4">
            <input type="hidden" name="action" value="update_ticket">
            <input type="hidden" name="ticket_id" id="edit_ticket_id" value="0">
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Category</label>
                    <select name="category" id="edit_category" class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none">
                        <option value="registration_issue">Registration Issue</option>
                        <option value="checkin_pin_issue">Check-in PIN Issue</option>
                        <option value="venue_query">Venue Query</option>
                        <option value="general_query">General Query</option>
                        <option value="volunteer_od">Volunteer OD</option>
                        <option value="certificate">Certificate</option>
                        <option value="lost_found">Lost & Found</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Status</label>
                    <select name="status" id="edit_status" class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none">
                        <option value="open">Open</option>
                        <option value="in_progress">In Progress</option>
                        <option value="resolved">Resolved</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Subject *</label>
                <input type="text" name="subject" id="edit_subject" required class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Message Description</label>
                <textarea name="message" id="edit_message" rows="3" class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none"></textarea>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1">Admin Response</label>
                <textarea name="admin_reply" id="edit_admin_reply" rows="3" class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:border-purple-500 focus:outline-none"></textarea>
            </div>
            <button type="submit" class="w-full py-3 rounded-xl bg-gradient-to-r from-indigo-600 to-purple-600 text-white font-black text-xs shadow-lg shadow-indigo-600/30 hover:from-indigo-500 hover:to-purple-500 transition-all cursor-pointer">
                Save Ticket Updates
            </button>
        </form>
    </div>
</div>

<script>
function openEditTicketModal(tk) {
    document.getElementById('edit_ticket_id').value = tk.id;
    document.getElementById('edit_ticket_id_label').innerText = tk.id;
    document.getElementById('edit_category').value = tk.category || 'general_query';
    document.getElementById('edit_status').value = tk.status || 'open';
    document.getElementById('edit_subject').value = tk.subject || '';
    document.getElementById('edit_message').value = tk.message || '';
    document.getElementById('edit_admin_reply').value = tk.admin_reply || '';
    document.getElementById('edit-ticket-modal').classList.remove('hidden');
}
</script>

<?php include_once __DIR__ . '/../includes/admin_footer.php'; ?>
