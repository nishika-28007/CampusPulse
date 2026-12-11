<?php
// admin/clubs.php - Campus Clubs & Societies Management (Admin Panel Theme)
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/notification_helper.php';
checkAdminAuth();

$pageTitle = 'Campus Clubs & Societies Management';

// Helper: Category badge styling & icon matching Admin Theme
function getClubCategoryBadge($cat) {
    $c = strtolower(trim($cat ?? ''));
    if (strpos($c, 'technical') !== false || strpos($c, 'coding') !== false || strpos($c, 'tech') !== false) {
        return [
            'bg'     => 'bg-purple-950/80',
            'text'   => 'text-purple-300',
            'border' => 'border-purple-500/40',
            'icon'   => 'fa-solid fa-code'
        ];
    } elseif (strpos($c, 'cultural') !== false || strpos($c, 'arts') !== false || strpos($c, 'music') !== false || strpos($c, 'dance') !== false) {
        return [
            'bg'     => 'bg-pink-950/80',
            'text'   => 'text-pink-300',
            'border' => 'border-pink-500/40',
            'icon'   => 'fa-solid fa-masks-theater'
        ];
    } elseif (strpos($c, 'social') !== false || strpos($c, 'leadership') !== false) {
        return [
            'bg'     => 'bg-indigo-950/80',
            'text'   => 'text-indigo-300',
            'border' => 'border-indigo-500/40',
            'icon'   => 'fa-solid fa-hand-holding-heart'
        ];
    } else {
        return [
            'bg'     => 'bg-[#141538]',
            'text'   => 'text-purple-200',
            'border' => 'border-purple-500/30',
            'icon'   => 'fa-solid fa-people-group'
        ];
    }
}

// ----------------------------------------------------
// 1. POST ACTION HANDLERS (Create, Edit, Delete, Restore, Notices)
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // Action A: Create New Club
    if ($action === 'save_club') {
        $clubName       = sanitize($_POST['club_name'] ?? '');
        $category       = sanitize($_POST['category'] ?? 'Technical');
        $description    = sanitize($_POST['description'] ?? '');
        $facultyAdvisor = sanitize($_POST['faculty_advisor'] ?? '');
        $contactEmail   = sanitize($_POST['contact_email'] ?? '');
        $isRecruiting   = isset($_POST['is_recruiting']) ? 1 : 0;

        if (!empty($clubName) && !empty($category) && !empty($facultyAdvisor)) {
            $stmt = $pdo->prepare("
                INSERT INTO clubs (club_name, category, description, faculty_advisor, contact_email, is_recruiting, is_deleted)
                VALUES (?, ?, ?, ?, ?, ?, 0)
            ");
            $stmt->execute([$clubName, $category, $description, $facultyAdvisor, $contactEmail, $isRecruiting]);
            $newClubId = (int)$pdo->lastInsertId();

            notifyAllStudents(
                $pdo,
                'club_created',
                "New Club Chapter: {$clubName}",
                "'{$clubName}' ({$category}) has joined CampusPulse Clubs & Chapters. Explore activities and apply or follow for live notices!",
                BASE_URL . '/student/clubs.php',
                $newClubId
            );

            setFlash('success', "New Club '$clubName' registered successfully!");
        } else {
            setFlash('error', 'Please fill in all required fields (Club Name, Category, Faculty Advisor).');
        }
        redirect(BASE_URL . '/admin/clubs.php');
    }

    // Action B: Edit / Update Existing Club
    if ($action === 'update_club') {
        $clubId         = intval($_POST['club_id'] ?? 0);
        $clubName       = sanitize($_POST['club_name'] ?? '');
        $category       = sanitize($_POST['category'] ?? 'Technical');
        $description    = sanitize($_POST['description'] ?? '');
        $facultyAdvisor = sanitize($_POST['faculty_advisor'] ?? '');
        $contactEmail   = sanitize($_POST['contact_email'] ?? '');
        $isRecruiting   = isset($_POST['is_recruiting']) ? 1 : 0;

        if ($clubId > 0 && !empty($clubName) && !empty($category)) {
            $stmt = $pdo->prepare("
                UPDATE clubs 
                SET club_name = ?, category = ?, description = ?, faculty_advisor = ?, contact_email = ?, is_recruiting = ?
                WHERE id = ?
            ");
            $stmt->execute([$clubName, $category, $description, $facultyAdvisor, $contactEmail, $isRecruiting, $clubId]);

            setFlash('success', "Club '$clubName' updated successfully!");
        } else {
            setFlash('error', 'Failed to update club. Missing required details.');
        }
        redirect(BASE_URL . '/admin/clubs.php');
    }

    // Action C: Post Club Announcement / Notice
    if ($action === 'post_announcement') {
        $clubId  = intval($_POST['club_id'] ?? 0);
        $title   = sanitize($_POST['title'] ?? '');
        $content = sanitize($_POST['content'] ?? '');

        if ($clubId > 0 && !empty($title) && !empty($content)) {
            $stmt = $pdo->prepare("INSERT INTO club_announcements (club_id, title, content) VALUES (?, ?, ?)");
            $stmt->execute([$clubId, $title, $content]);
            $newAnnId = (int)$pdo->lastInsertId();

            $cNameStmt = $pdo->prepare("SELECT club_name FROM clubs WHERE id = ?");
            $cNameStmt->execute([$clubId]);
            $cName = (string)$cNameStmt->fetchColumn();

            notifyAllStudents(
                $pdo,
                'club_announcement',
                ($cName !== '' ? $cName : 'Club Chapter') . " Update: {$title}",
                $content,
                BASE_URL . '/student/clubs.php',
                $newAnnId
            );

            setFlash('success', "Announcement '$title' published successfully for " . ($cName ?: 'Club') . "! Visible on student portals.");
        } else {
            setFlash('error', 'Please provide both announcement title and details.');
        }
        redirect(BASE_URL . '/admin/clubs.php');
    }

    // Action D: Soft Delete Club (Move to Trash)
    if ($action === 'delete_club') {
        $clubId = intval($_POST['club_id'] ?? 0);

        if ($clubId > 0) {
            $cName = $pdo->query("SELECT club_name FROM clubs WHERE id = $clubId")->fetchColumn();
            $pdo->prepare("UPDATE clubs SET is_deleted = 1, deleted_at = NOW() WHERE id = ?")->execute([$clubId]);
            setFlash('success', "Club '" . ($cName ?: 'Selected Club') . "' moved to trash successfully.");
        }
        redirect(BASE_URL . '/admin/clubs.php');
    }

    // Action E: Restore Club from Trash
    if ($action === 'restore_club') {
        $clubId = intval($_POST['club_id'] ?? 0);

        if ($clubId > 0) {
            $cName = $pdo->query("SELECT club_name FROM clubs WHERE id = $clubId")->fetchColumn();
            $pdo->prepare("UPDATE clubs SET is_deleted = 0, deleted_at = NULL WHERE id = ?")->execute([$clubId]);
            setFlash('success', "Club '" . ($cName ?: 'Selected Club') . "' restored successfully to active directory.");
        }
        redirect(BASE_URL . '/admin/clubs.php?view=trash');
    }

    // Action F: Permanent Delete from Trash
    if ($action === 'force_delete_club') {
        $clubId = intval($_POST['club_id'] ?? 0);

        if ($clubId > 0) {
            $chkEvents = $pdo->prepare("SELECT COUNT(*) FROM events WHERE club_id = ?");
            $chkEvents->execute([$clubId]);
            $linkedEvents = (int)$chkEvents->fetchColumn();

            if ($linkedEvents > 0) {
                setFlash('error', "Cannot permanently delete this club because it has $linkedEvents existing campus event(s) associated with it. Please reassign or remove linked events first.");
            } else {
                $pdo->prepare("DELETE FROM club_announcements WHERE club_id = ?")->execute([$clubId]);
                $pdo->prepare("DELETE FROM club_memberships WHERE club_id = ?")->execute([$clubId]);
                $pdo->prepare("DELETE FROM club_follows WHERE club_id = ?")->execute([$clubId]);
                $pdo->prepare("DELETE FROM clubs WHERE id = ?")->execute([$clubId]);

                setFlash('success', 'Club permanently removed from database.');
            }
        }
        redirect(BASE_URL . '/admin/clubs.php?view=trash');
    }
}

// ----------------------------------------------------
// 2. QUERY CLUBS WITH REAL MEMBER & NOTICE COUNTS
// ----------------------------------------------------
$viewMode         = (isset($_GET['view']) && $_GET['view'] === 'trash') ? 'trash' : 'active';
$search           = sanitize($_GET['search'] ?? '');
$categoryFilter   = sanitize($_GET['category'] ?? '');
$recruitingFilter = isset($_GET['recruiting']) && $_GET['recruiting'] !== '' ? sanitize($_GET['recruiting']) : '';

// Tab counts
$activeClubsCount = (int)$pdo->query("SELECT COUNT(*) FROM clubs WHERE is_deleted = 0")->fetchColumn();
$trashClubsCount  = (int)$pdo->query("SELECT COUNT(*) FROM clubs WHERE is_deleted = 1")->fetchColumn();

$sql = "
    SELECT c.*, 
           COUNT(DISTINCT cm.user_id) AS total_members,
           COUNT(DISTINCT ca.id) AS total_announcements
    FROM clubs c
    LEFT JOIN club_memberships cm ON cm.club_id = c.id
    LEFT JOIN club_announcements ca ON ca.club_id = c.id
    WHERE c.is_deleted = " . ($viewMode === 'trash' ? "1" : "0") . "
";
$params = [];

if (!empty($search)) {
    $sql .= " AND (c.club_name LIKE ? OR c.faculty_advisor LIKE ? OR c.contact_email LIKE ? OR c.category LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($categoryFilter)) {
    $sql .= " AND c.category = ?";
    $params[] = $categoryFilter;
}

if ($recruitingFilter !== '') {
    $sql .= " AND c.is_recruiting = ?";
    $params[] = intval($recruitingFilter);
}

$sql .= " GROUP BY c.id ORDER BY c.id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$clubs = $stmt->fetchAll();

// Metrics calculations (for active clubs)
$totalMembersSum = 0;
$totalNoticesSum = 0;
$recruitingCount = 0;
$allActiveClubs = $pdo->query("
    SELECT c.is_recruiting,
           COUNT(DISTINCT cm.user_id) AS total_members,
           COUNT(DISTINCT ca.id) AS total_announcements
    FROM clubs c
    LEFT JOIN club_memberships cm ON cm.club_id = c.id
    LEFT JOIN club_announcements ca ON ca.club_id = c.id
    WHERE c.is_deleted = 0
    GROUP BY c.id
")->fetchAll();

foreach ($allActiveClubs as $cl) {
    $totalMembersSum += intval($cl['total_members']);
    $totalNoticesSum += intval($cl['total_announcements']);
    if (!empty($cl['is_recruiting'])) $recruitingCount++;
}

// Fetch all distinct categories for filter dropdown
$allCategories = $pdo->query("SELECT DISTINCT category FROM clubs WHERE category IS NOT NULL AND category != '' ORDER BY category ASC")->fetchAll(PDO::FETCH_COLUMN);

include_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="space-y-6">
    
    <!-- 1. HEADER HERO BANNER (Admin Theme System) -->
    <div class="bg-[#0c1224] p-6 sm:p-8 rounded-3xl border border-white/10 flex flex-col md:flex-row md:items-center justify-between gap-6 shadow-xl relative overflow-hidden">
        <div class="space-y-1.5 relative z-10">
            <div class="flex items-center gap-2 mb-1">
                <span class="px-2.5 py-0.5 rounded-lg text-[10px] font-mono font-black uppercase tracking-wider bg-purple-500/20 text-purple-300 border border-purple-500/35 shadow-sm">
                    <i class="fa-solid fa-people-roof text-purple-400"></i> Campus Communities
                </span>
                <span class="text-xs text-purple-200/70 font-semibold">&bull; Student Life & Organizations</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-black text-white font-heading tracking-tight flex items-center gap-3">
                <span>Campus Clubs &amp; Societies Management</span>
            </h1>
            <p class="text-xs sm:text-sm text-slate-300 max-w-2xl leading-relaxed">
                Manage university-recognized student societies, faculty coordinators, recruitment cycles, and broadcast official campus notices.
            </p>
        </div>

        <!-- Primary Action Button -->
        <div class="shrink-0 relative z-10">
            <button type="button" 
                    onclick="openAddClubModal()" 
                    class="cursor-pointer px-5 py-3 rounded-2xl bg-gradient-to-r from-purple-600 via-indigo-600 to-purple-600 hover:from-purple-500 hover:to-indigo-500 text-white font-black text-xs shadow-lg shadow-purple-500/30 flex items-center gap-2.5 transition-all duration-200 hover:scale-[1.02] active:scale-95 shrink-0" 
                    title="Register a new student club">
                <i class="fa-solid fa-plus-circle text-sm"></i>
                <span>Register New Club</span>
            </button>
        </div>
    </div>

    <!-- 2. METRICS CARDS ROW (Matching Admin Operations Theme) -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <div class="p-4 rounded-2xl bg-[#0c1224] border border-purple-500/25 flex items-center gap-3.5 shadow-xl">
            <div class="w-11 h-11 rounded-xl bg-purple-500/15 border border-purple-500/40 flex items-center justify-center text-purple-300 text-lg shrink-0">
                <i class="fa-solid fa-shield-halved"></i>
            </div>
            <div>
                <div class="text-xl font-black text-white font-mono"><?= $activeClubsCount ?></div>
                <div class="text-[11px] text-slate-400 font-mono uppercase font-semibold">Active Societies</div>
            </div>
        </div>

        <div class="p-4 rounded-2xl bg-[#0c1224] border border-purple-500/25 flex items-center gap-3.5 shadow-xl">
            <div class="w-11 h-11 rounded-xl bg-emerald-500/15 border border-emerald-500/40 flex items-center justify-center text-emerald-300 text-lg shrink-0">
                <i class="fa-solid fa-user-check"></i>
            </div>
            <div>
                <div class="text-xl font-black text-emerald-400 font-mono"><?= $recruitingCount ?></div>
                <div class="text-[11px] text-slate-400 font-mono uppercase font-semibold">Recruiting Now</div>
            </div>
        </div>

        <div class="p-4 rounded-2xl bg-[#0c1224] border border-purple-500/25 flex items-center gap-3.5 shadow-xl">
            <div class="w-11 h-11 rounded-xl bg-indigo-500/15 border border-indigo-500/40 flex items-center justify-center text-indigo-300 text-lg shrink-0">
                <i class="fa-solid fa-users"></i>
            </div>
            <div>
                <div class="text-xl font-black text-purple-200 font-mono"><?= $totalMembersSum ?></div>
                <div class="text-[11px] text-slate-400 font-mono uppercase font-semibold">Enrolled Members</div>
            </div>
        </div>

        <div class="p-4 rounded-2xl bg-[#0c1224] border border-purple-500/25 flex items-center gap-3.5 shadow-xl">
            <div class="w-11 h-11 rounded-xl bg-amber-500/15 border border-amber-500/40 flex items-center justify-center text-amber-300 text-lg shrink-0">
                <i class="fa-solid fa-bullhorn"></i>
            </div>
            <div>
                <div class="text-xl font-black text-amber-300 font-mono"><?= $totalNoticesSum ?></div>
                <div class="text-[11px] text-slate-400 font-mono uppercase font-semibold">Broadcast Notices</div>
            </div>
        </div>
    </div>

    <!-- 3. SEARCH & FILTER TOOLBAR (Admin Panel Theme) -->
    <div class="bg-[#0c1224] p-4 rounded-2xl border border-white/10 flex flex-col md:flex-row items-center justify-between gap-4 shadow-xl">
        <div class="flex items-center gap-2 w-full md:w-auto">
            <a href="<?= BASE_URL ?>/admin/clubs.php?view=active" 
               class="px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 <?= $viewMode === 'active' ? 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-lg shadow-purple-600/25' : 'bg-[#070b16] text-slate-400 hover:text-white border border-white/5' ?>">
                <i class="fa-solid fa-people-roof"></i>
                <span>Active Directory</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] bg-black/30 font-mono"><?= $activeClubsCount ?></span>
            </a>
            <a href="<?= BASE_URL ?>/admin/clubs.php?view=trash" 
               class="px-4 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 <?= $viewMode === 'trash' ? 'bg-amber-600 text-white shadow-lg shadow-amber-600/30' : 'bg-[#070b16] text-slate-400 hover:text-white border border-white/5' ?>">
                <i class="fa-solid fa-trash-can"></i>
                <span>Trash</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] bg-black/30 font-mono"><?= $trashClubsCount ?></span>
            </a>
        </div>

        <form action="<?= BASE_URL ?>/admin/clubs.php" method="GET" class="flex flex-col sm:flex-row items-center gap-3 w-full md:w-auto">
            <input type="hidden" name="view" value="<?= htmlspecialchars($viewMode) ?>">

            <!-- Search Club Name / Advisor Input -->
            <div class="relative w-full sm:w-64">
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search club name, advisor..."
                       class="w-full pl-9 pr-4 py-2.5 rounded-xl bg-[#070b16] border border-purple-500/25 hover:border-purple-400 text-white text-xs placeholder-slate-400 focus:outline-none focus:border-purple-500 focus:ring-1 focus:ring-purple-500/30 transition-all font-medium">
                <i class="fa-solid fa-magnifying-glass text-purple-400 absolute left-3 top-3.5 text-xs"></i>
            </div>

            <!-- Category Filter Dropdown -->
            <select name="category" onchange="this.form.submit()" class="w-full sm:w-44 px-3.5 py-2.5 rounded-xl bg-[#070b16] border border-purple-500/25 text-white text-xs font-semibold focus:outline-none focus:border-purple-500 focus:ring-1 focus:ring-purple-500/30 cursor-pointer">
                <option value="">🏛️ All Categories</option>
                <?php foreach ($allCategories as $catOption): ?>
                    <option value="<?= htmlspecialchars($catOption) ?>" <?= $categoryFilter === $catOption ? 'selected' : '' ?>>
                        <?= htmlspecialchars($catOption) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <!-- Recruitment Filter Dropdown -->
            <select name="recruiting" onchange="this.form.submit()" class="w-full sm:w-40 px-3.5 py-2.5 rounded-xl bg-[#070b16] border border-purple-500/25 text-white text-xs font-semibold focus:outline-none focus:border-purple-500 focus:ring-1 focus:ring-purple-500/30 cursor-pointer">
                <option value="">All Recruitment</option>
                <option value="1" <?= $recruitingFilter === '1' ? 'selected' : '' ?>>🟢 Recruiting</option>
                <option value="0" <?= $recruitingFilter === '0' ? 'selected' : '' ?>>🔒 Closed</option>
            </select>

            <?php if (!empty($search) || !empty($categoryFilter) || $recruitingFilter !== ''): ?>
                <a href="<?= BASE_URL ?>/admin/clubs.php?view=<?= $viewMode ?>" class="px-2.5 py-1.5 rounded-xl bg-slate-800 text-slate-300 hover:text-white text-xs font-bold transition-all flex items-center gap-1">
                    <i class="fa-solid fa-xmark"></i> Clear
                </a>
            <?php endif; ?>
        </form>
    </div>

    <!-- 4. MAIN CLUBS TABLE CARD (Reference Violet Grid Table System) -->
    <div class="admin-table-card" data-page-size="8">
        <div class="admin-table-header-bar">
            <div class="flex items-center gap-2.5">
                <i class="fa-solid fa-people-roof text-purple-400 text-sm"></i>
                <h3 class="text-xs sm:text-sm font-extrabold text-white uppercase tracking-wider">
                    <?= $viewMode === 'trash' ? 'Archived Societies / Trash' : 'Campus Societies & Clubs Registry' ?>
                </h3>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-purple-950/80 text-purple-300 border border-purple-500/40">
                    <?= count($clubs) ?> Clubs Listed
                </span>
            </div>
            <span class="text-[11px] text-purple-300/80 font-mono hidden sm:inline">Official Societies Registry</span>
        </div>

        <!-- Horizontal Scrolling Table Wrapper with Purple Scrollbar -->
        <div class="admin-table-wrapper">
            <table class="admin-table min-w-[1100px]">
                <thead>
                    <tr>
                        <th class="w-12 text-center">#</th>
                        <th class="w-[24%] min-w-[210px]">Club Name &amp; Society</th>
                        <th class="w-[14%] min-w-[125px] text-center">Category</th>
                        <th class="w-[18%] min-w-[160px]">Faculty Advisor</th>
                        <th class="w-[16%] min-w-[140px]">Contact Email</th>
                        <th class="w-[10%] min-w-[90px] text-center">Members</th>
                        <th class="w-[12%] min-w-[115px] text-center">Status</th>
                        <th class="w-[14%] min-w-[130px] text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($clubs)): ?>
                        <tr>
                            <td colspan="8" class="p-10 text-center text-slate-400">
                                <div class="w-12 h-12 rounded-2xl bg-purple-500/10 border border-purple-500/20 flex items-center justify-center mx-auto text-purple-400 text-xl mb-2">
                                    <i class="fa-solid fa-people-roof"></i>
                                </div>
                                <div class="text-sm font-bold text-white"><?= $viewMode === 'trash' ? 'Trash is Empty' : 'No Clubs Found' ?></div>
                                <p class="text-xs text-slate-500 mt-0.5"><?= $viewMode === 'trash' ? 'No club records have been archived.' : 'Try adjusting search keywords or clearing filters.' ?></p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($clubs as $idx => $c): 
                            $badge = getClubCategoryBadge($c['category']);
                            $memCount = intval($c['total_members']);
                            $annCount = intval($c['total_announcements']);
                            $isRec = !empty($c['is_recruiting']);
                        ?>
                            <tr>
                                <td class="text-center font-mono font-bold text-white text-xs"><?= $idx + 1 ?></td>
                                <td>
                                    <div class="flex items-center gap-2.5">
                                        <div class="w-8 h-8 rounded-lg bg-[#141538] border border-purple-500/40 flex items-center justify-center shrink-0">
                                            <i class="<?= $badge['icon'] ?> text-xs text-purple-300"></i>
                                        </div>
                                        <div class="space-y-0.5 min-w-0">
                                            <strong class="text-white block text-xs truncate hover:text-purple-300 transition-colors"><?= htmlspecialchars($c['club_name']) ?></strong>
                                            <span class="text-[11px] text-slate-400 line-clamp-1"><?= htmlspecialchars($c['description'] ?: 'Active campus student society.') ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold border <?= $badge['bg'] ?> <?= $badge['text'] ?> <?= $badge['border'] ?>">
                                        <i class="<?= $badge['icon'] ?> text-[9px]"></i>
                                        <span><?= htmlspecialchars($c['category'] ?: 'Club') ?></span>
                                    </span>
                                </td>
                                <td>
                                    <div class="flex items-center gap-1.5 text-xs text-slate-200">
                                        <i class="fa-solid fa-chalkboard-user text-purple-400 text-xs shrink-0"></i>
                                        <strong class="truncate text-white"><?= htmlspecialchars($c['faculty_advisor'] ?: 'Assigned Faculty') ?></strong>
                                    </div>
                                </td>
                                <td>
                                    <?php if (!empty($c['contact_email'])): ?>
                                        <a href="mailto:<?= htmlspecialchars($c['contact_email']) ?>" class="text-purple-300 hover:text-purple-200 hover:underline font-mono text-xs flex items-center gap-1.5 truncate">
                                            <i class="fa-solid fa-envelope text-[11px] text-purple-400"></i>
                                            <span class="truncate"><?= htmlspecialchars($c['contact_email']) ?></span>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-slate-500 font-mono text-xs">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center font-mono">
                                    <span class="pass-pin-badge bg-purple-950/80 border-purple-500/40 text-purple-200" title="<?= $memCount ?> members & <?= $annCount ?> notices">
                                        <?= $memCount ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <?php if ($isRec): ?>
                                        <span class="status-badge-approved">
                                            <i class="fa-solid fa-circle-check text-[9px] mr-1"></i> Recruiting
                                        </span>
                                    <?php else: ?>
                                        <span class="status-badge-lost">
                                            <i class="fa-solid fa-lock text-[9px] mr-1"></i> Closed
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center whitespace-nowrap">
                                    <div class="admin-table-actions flex items-center justify-center gap-1.5">
                                        <!-- View Details Button -->
                                        <button type="button" 
                                                onclick='openViewClubModal(<?= json_encode($c) ?>)' 
                                                class="admin-btn-workspace" 
                                                title="View Club Details">
                                            <i class="fa-solid fa-circle-info text-xs"></i>
                                        </button>

                                        <?php if ($viewMode === 'trash'): ?>
                                            <!-- Restore Button -->
                                            <form action="<?= BASE_URL ?>/admin/clubs.php" method="POST" class="inline m-0" onsubmit="return confirm('Restore \'<?= addslashes(htmlspecialchars($c['club_name'])) ?>\' to active directory?');">
                                                <input type="hidden" name="action" value="restore_club">
                                                <input type="hidden" name="club_id" value="<?= $c['id'] ?>">
                                                <button type="submit" class="admin-btn-restore" title="Restore Club">
                                                    <i class="fa-solid fa-rotate-left text-xs"></i>
                                                </button>
                                            </form>

                                            <!-- Force Permanent Delete Button -->
                                            <form action="<?= BASE_URL ?>/admin/clubs.php" method="POST" class="inline m-0" onsubmit="return confirm('Permanently delete \'<?= addslashes(htmlspecialchars($c['club_name'])) ?>\'? This action cannot be undone.');">
                                                <input type="hidden" name="action" value="force_delete_club">
                                                <input type="hidden" name="club_id" value="<?= $c['id'] ?>">
                                                <button type="submit" class="admin-btn-delete" title="Permanently Delete">
                                                    <i class="fa-solid fa-trash-can text-xs"></i>
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <!-- Post Notice Button -->
                                            <button type="button" 
                                                    onclick="openAnnouncementModal(<?= $c['id'] ?>, '<?= addslashes(htmlspecialchars($c['club_name'])) ?>')" 
                                                    class="admin-btn-workspace bg-purple-950/80 border-purple-500/40 text-purple-200 hover:text-white" 
                                                    title="Post Notice / Announcement">
                                                <i class="fa-solid fa-bullhorn text-xs"></i>
                                            </button>

                                            <!-- Edit Club Button -->
                                            <button type="button" 
                                                    onclick='openEditClubModal(<?= json_encode($c) ?>)' 
                                                    class="admin-btn-edit" 
                                                    title="Edit Club Details">
                                                <i class="fa-solid fa-pen-to-square text-xs"></i>
                                            </button>

                                            <!-- Soft Delete Button -->
                                            <form action="<?= BASE_URL ?>/admin/clubs.php" method="POST" class="inline m-0" onsubmit="return confirm('Move \'<?= addslashes(htmlspecialchars($c['club_name'])) ?>\' to trash?');">
                                                <input type="hidden" name="action" value="delete_club">
                                                <input type="hidden" name="club_id" value="<?= $c['id'] ?>">
                                                <button type="submit" class="admin-btn-delete" title="Move to Trash">
                                                    <i class="fa-solid fa-trash-can text-xs"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- 5. BOTTOM TABLE CONTROLS & PAGINATION BAR -->
        <div class="admin-table-footer-bar">
            <div>
                Showing <strong class="text-white font-bold"><?= count($clubs) === 0 ? 0 : 1 ?></strong> to <strong class="text-white font-bold"><?= min(count($clubs), 8) ?></strong> of <strong class="text-purple-300 font-bold"><?= count($clubs) ?></strong> clubs
            </div>
            <div class="flex items-center gap-1.5 admin-pagination-container">
                <button type="button" class="admin-pagination-btn disabled" title="Previous Page" disabled>&lsaquo;</button>
                <button type="button" class="admin-pagination-btn active">1</button>
                <button type="button" class="admin-pagination-btn <?= count($clubs) > 8 ? '' : 'disabled' ?>" title="Page 2" <?= count($clubs) > 8 ? '' : 'disabled' ?>>2</button>
                <button type="button" class="admin-pagination-btn <?= count($clubs) > 8 ? '' : 'disabled' ?>" title="Next Page" <?= count($clubs) > 8 ? '' : 'disabled' ?>>&rsaquo;</button>
            </div>
        </div>
    </div>

</div>

<!-- ==========================================
     MODAL 1: REGISTER NEW CAMPUS CLUB (Purple Theme)
     ========================================== -->
<div id="club-modal" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-md hidden flex items-center justify-center p-4">
    <div class="max-w-lg w-full bg-[#0e1124] border border-purple-500/30 rounded-3xl p-6 sm:p-8 space-y-5 relative shadow-2xl">
        <button type="button" onclick="closeAddClubModal()" class="absolute top-5 right-5 text-slate-400 hover:text-white text-lg">✕</button>
        
        <div class="flex items-center gap-3 border-b border-purple-500/20 pb-3">
            <div class="w-10 h-10 rounded-2xl bg-purple-500/20 text-purple-300 flex items-center justify-center text-lg border border-purple-500/30">
                <i class="fa-solid fa-plus"></i>
            </div>
            <div>
                <h3 class="text-xl font-black text-white font-heading">Register New Campus Club</h3>
                <p class="text-xs text-slate-400">Add an official student society to the university roster</p>
            </div>
        </div>

        <form action="<?= BASE_URL ?>/admin/clubs.php" method="POST" class="space-y-4">
            <input type="hidden" name="action" value="save_club">

            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1 font-mono">Club Name *</label>
                <input type="text" name="club_name" required placeholder="e.g. ACM Student Chapter" 
                       class="w-full px-4 py-2.5 rounded-xl bg-[#090a1c] border border-purple-500/25 text-white text-xs placeholder-slate-500 focus:outline-none focus:border-purple-400 font-semibold">
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1 font-mono">Category *</label>
                    <select name="category" required class="w-full px-3.5 py-2.5 rounded-xl bg-[#090a1c] border border-purple-500/25 text-white text-xs focus:outline-none focus:border-purple-400 font-semibold cursor-pointer">
                        <option value="Technical">Technical</option>
                        <option value="Cultural">Cultural</option>
                        <option value="Social & Leadership">Social & Leadership</option>
                        <option value="Sports & Fitness">Sports & Fitness</option>
                        <option value="Academic">Academic</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1 font-mono">Faculty Advisor *</label>
                    <input type="text" name="faculty_advisor" required placeholder="e.g. Dr. S. K. Mehta" 
                           class="w-full px-4 py-2.5 rounded-xl bg-[#090a1c] border border-purple-500/25 text-white text-xs placeholder-slate-500 focus:outline-none focus:border-purple-400 font-semibold">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1 font-mono">Contact Email *</label>
                <input type="email" name="contact_email" required placeholder="club@campus.edu" 
                       class="w-full px-4 py-2.5 rounded-xl bg-[#090a1c] border border-purple-500/25 text-white text-xs placeholder-slate-500 focus:outline-none focus:border-purple-400 font-semibold font-mono">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1 font-mono">Description *</label>
                <textarea name="description" required rows="3" placeholder="Club objectives, activities, and student mission..." 
                          class="w-full px-4 py-2.5 rounded-xl bg-[#090a1c] border border-purple-500/25 text-white text-xs placeholder-slate-500 focus:outline-none focus:border-purple-400 font-semibold"></textarea>
            </div>

            <div class="flex items-center gap-2 pt-1">
                <input type="checkbox" name="is_recruiting" id="chk_recruiting" value="1" checked class="rounded bg-slate-900 border-purple-500/30 text-purple-600 focus:ring-purple-500">
                <label for="chk_recruiting" class="text-xs text-slate-300 font-bold cursor-pointer">Open for Student Recruitment &amp; Auditions</label>
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-purple-500/20">
                <button type="button" onclick="closeAddClubModal()" class="px-4 py-2.5 rounded-xl bg-white/10 hover:bg-white/15 text-white font-bold text-xs">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-purple-600 to-indigo-600 hover:from-purple-500 hover:to-indigo-500 text-white font-black text-xs shadow-lg shadow-purple-500/30 flex items-center gap-2 transition-all">
                    <i class="fa-solid fa-check"></i>
                    <span>Save Club Record</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================
     MODAL 2: EDIT EXISTING CLUB (Purple Theme)
     ========================================== -->
<div id="edit-club-modal" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-md hidden flex items-center justify-center p-4">
    <div class="max-w-lg w-full bg-[#0e1124] border border-purple-500/30 rounded-3xl p-6 sm:p-8 space-y-5 relative shadow-2xl">
        <button type="button" onclick="closeEditClubModal()" class="absolute top-5 right-5 text-slate-400 hover:text-white text-lg">✕</button>
        
        <div class="flex items-center gap-3 border-b border-purple-500/20 pb-3">
            <div class="w-10 h-10 rounded-2xl bg-purple-500/20 text-purple-300 flex items-center justify-center text-lg border border-purple-500/30">
                <i class="fa-solid fa-pen-to-square"></i>
            </div>
            <div>
                <h3 class="text-xl font-black text-white font-heading">Edit Club Information</h3>
                <p class="text-xs text-slate-400">Update society metadata, faculty coordinator, and recruitment status</p>
            </div>
        </div>

        <form action="<?= BASE_URL ?>/admin/clubs.php" method="POST" class="space-y-4">
            <input type="hidden" name="action" value="update_club">
            <input type="hidden" name="club_id" id="edit_club_id" value="0">

            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1 font-mono">Club Name *</label>
                <input type="text" name="club_name" id="edit_club_name" required 
                       class="w-full px-4 py-2.5 rounded-xl bg-[#090a1c] border border-purple-500/25 text-white text-xs focus:outline-none focus:border-purple-400 font-semibold">
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1 font-mono">Category *</label>
                    <select name="category" id="edit_category" required class="w-full px-3.5 py-2.5 rounded-xl bg-[#090a1c] border border-purple-500/25 text-white text-xs focus:outline-none focus:border-purple-400 font-semibold cursor-pointer">
                        <option value="Technical">Technical</option>
                        <option value="Cultural">Cultural</option>
                        <option value="Social & Leadership">Social & Leadership</option>
                        <option value="Sports & Fitness">Sports & Fitness</option>
                        <option value="Academic">Academic</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1 font-mono">Faculty Advisor *</label>
                    <input type="text" name="faculty_advisor" id="edit_faculty_advisor" required 
                           class="w-full px-4 py-2.5 rounded-xl bg-[#090a1c] border border-purple-500/25 text-white text-xs focus:outline-none focus:border-purple-400 font-semibold">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1 font-mono">Contact Email *</label>
                <input type="email" name="contact_email" id="edit_contact_email" required 
                       class="w-full px-4 py-2.5 rounded-xl bg-[#090a1c] border border-purple-500/25 text-white text-xs focus:outline-none focus:border-purple-400 font-semibold font-mono">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1 font-mono">Description *</label>
                <textarea name="description" id="edit_description" required rows="3" 
                          class="w-full px-4 py-2.5 rounded-xl bg-[#090a1c] border border-purple-500/25 text-white text-xs focus:outline-none focus:border-purple-400 font-semibold"></textarea>
            </div>

            <div class="flex items-center gap-2 pt-1">
                <input type="checkbox" name="is_recruiting" id="edit_is_recruiting" value="1" class="rounded bg-slate-900 border-purple-500/30 text-purple-600 focus:ring-purple-500">
                <label for="edit_is_recruiting" class="text-xs text-slate-300 font-bold cursor-pointer">Open for Student Recruitment &amp; Auditions</label>
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-purple-500/20">
                <button type="button" onclick="closeEditClubModal()" class="px-4 py-2.5 rounded-xl bg-white/10 hover:bg-white/15 text-white font-bold text-xs">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-purple-600 to-indigo-600 hover:from-purple-500 hover:to-indigo-500 text-white font-black text-xs shadow-lg shadow-purple-500/30 flex items-center gap-2 transition-all">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span>Update Club Details</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================
     MODAL 3: POST CLUB ANNOUNCEMENT / NOTICE
     ========================================== -->
<div id="announce-modal" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-md hidden flex items-center justify-center p-4">
    <div class="max-w-lg w-full bg-[#0e1124] border border-purple-500/30 rounded-3xl p-6 sm:p-8 space-y-5 relative shadow-2xl">
        <button type="button" onclick="closeAnnouncementModal()" class="absolute top-5 right-5 text-slate-400 hover:text-white text-lg">✕</button>
        
        <div class="flex items-center gap-3 border-b border-purple-500/20 pb-3">
            <div class="w-10 h-10 rounded-2xl bg-purple-500/20 text-purple-300 flex items-center justify-center text-lg border border-purple-500/30">
                <i class="fa-solid fa-bullhorn"></i>
            </div>
            <div>
                <h3 class="text-xl font-black text-white font-heading">Post Club Announcement</h3>
                <p class="text-xs text-slate-400">Publishing notice for: <strong id="announce_club_name" class="text-purple-300"></strong></p>
            </div>
        </div>

        <form action="<?= BASE_URL ?>/admin/clubs.php" method="POST" class="space-y-4">
            <input type="hidden" name="action" value="post_announcement">
            <input type="hidden" name="club_id" id="announce_club_id" value="0">

            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1 font-mono">Announcement Title *</label>
                <input type="text" name="title" required placeholder="e.g. Annual Intra-College Hackathon 2026" 
                       class="w-full px-4 py-2.5 rounded-xl bg-[#090a1c] border border-purple-500/25 text-white text-xs placeholder-slate-500 focus:outline-none focus:border-purple-400 font-semibold">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-300 uppercase tracking-wider mb-1 font-mono">Notice Content &amp; Directives *</label>
                <textarea name="content" required rows="4" placeholder="Enter detailed notice information, eligibility, audition dates, or venue details..." 
                          class="w-full px-4 py-2.5 rounded-xl bg-[#090a1c] border border-purple-500/25 text-white text-xs placeholder-slate-500 focus:outline-none focus:border-purple-400 font-semibold"></textarea>
            </div>

            <div class="p-3 rounded-xl bg-purple-500/10 border border-purple-500/25 text-xs text-purple-200/90 flex items-center gap-2">
                <i class="fa-solid fa-circle-info text-purple-400 shrink-0"></i>
                <span>This notice will be immediately broadcast to student portal feeds and the club's public page.</span>
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-purple-500/20">
                <button type="button" onclick="closeAnnouncementModal()" class="px-4 py-2.5 rounded-xl bg-white/10 hover:bg-white/15 text-white font-bold text-xs">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-purple-600 to-indigo-600 hover:from-purple-500 hover:to-indigo-500 text-white font-black text-xs shadow-lg shadow-purple-500/30 flex items-center gap-2 transition-all">
                    <i class="fa-solid fa-paper-plane"></i>
                    <span>Publish Announcement</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================
     MODAL 4: VIEW FULL CLUB DETAILS (Purple Theme)
     ========================================== -->
<div id="view-club-modal" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-md hidden flex items-center justify-center p-4">
    <div class="max-w-xl w-full bg-[#0e1124] border border-purple-500/30 rounded-3xl p-6 sm:p-8 space-y-5 relative shadow-2xl">
        <button type="button" onclick="closeViewClubModal()" class="absolute top-5 right-5 text-slate-400 hover:text-white text-lg">✕</button>

        <div class="flex items-start gap-4 border-b border-purple-500/20 pb-4">
            <div class="w-12 h-12 rounded-2xl bg-purple-500/20 text-purple-300 flex items-center justify-center text-xl border border-purple-500/30 shrink-0">
                <i class="fa-solid fa-shield-halved"></i>
            </div>
            <div>
                <div class="flex items-center gap-2 mb-1 flex-wrap">
                    <span id="view_category_badge" class="px-2.5 py-0.5 rounded-lg text-[10px] font-mono font-black uppercase tracking-wider"></span>
                    <span id="view_recruiting_badge" class="px-2.5 py-0.5 rounded-lg text-[10px] font-mono font-bold"></span>
                </div>
                <h3 id="view_club_name" class="text-xl sm:text-2xl font-black text-white font-heading"></h3>
            </div>
        </div>

        <!-- Description Box -->
        <div class="space-y-1.5">
            <span class="text-[11px] font-mono font-black uppercase text-slate-400">About Society:</span>
            <p id="view_description" class="text-xs text-slate-200 leading-relaxed bg-[#090a1c] p-4 rounded-2xl border border-purple-500/20"></p>
        </div>

        <!-- Metadata Grid -->
        <div class="grid grid-cols-2 gap-3 text-xs">
            <div class="p-3.5 rounded-xl bg-[#090a1c] border border-purple-500/20">
                <span class="text-slate-400 block text-[10px] uppercase font-mono">Faculty Coordinator</span>
                <strong id="view_faculty_advisor" class="text-white text-xs block mt-0.5"></strong>
            </div>

            <div class="p-3.5 rounded-xl bg-[#090a1c] border border-purple-500/20">
                <span class="text-slate-400 block text-[10px] uppercase font-mono">Official Email</span>
                <a id="view_contact_email" href="#" class="text-purple-300 hover:underline font-mono text-xs block mt-0.5 truncate"></a>
            </div>

            <div class="p-3.5 rounded-xl bg-[#090a1c] border border-purple-500/20">
                <span class="text-slate-400 block text-[10px] uppercase font-mono">Enrolled Members</span>
                <strong id="view_total_members" class="text-purple-300 font-mono text-sm block mt-0.5"></strong>
            </div>

            <div class="p-3.5 rounded-xl bg-[#090a1c] border border-purple-500/20">
                <span class="text-slate-400 block text-[10px] uppercase font-mono">Published Notices</span>
                <strong id="view_total_notices" class="text-emerald-400 font-mono text-sm block mt-0.5"></strong>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3 pt-3 border-t border-purple-500/20">
            <button type="button" onclick="closeViewClubModal()" class="px-5 py-2.5 rounded-xl bg-white/10 hover:bg-white/15 text-white font-bold text-xs">
                Close
            </button>
        </div>
    </div>
</div>

<script>
function openAddClubModal() {
    document.getElementById('club-modal').classList.remove('hidden');
}
function closeAddClubModal() {
    document.getElementById('club-modal').classList.add('hidden');
}

function openEditClubModal(club) {
    document.getElementById('edit_club_id').value = club.id;
    document.getElementById('edit_club_name').value = club.club_name;
    document.getElementById('edit_category').value = club.category;
    document.getElementById('edit_faculty_advisor').value = club.faculty_advisor;
    document.getElementById('edit_contact_email').value = club.contact_email;
    document.getElementById('edit_description').value = club.description;
    document.getElementById('edit_is_recruiting').checked = (parseInt(club.is_recruiting) === 1);
    document.getElementById('edit-club-modal').classList.remove('hidden');
}
function closeEditClubModal() {
    document.getElementById('edit-club-modal').classList.add('hidden');
}

function openAnnouncementModal(clubId, clubName) {
    document.getElementById('announce_club_id').value = clubId;
    document.getElementById('announce_club_name').textContent = clubName;
    document.getElementById('announce-modal').classList.remove('hidden');
}
function closeAnnouncementModal() {
    document.getElementById('announce-modal').classList.add('hidden');
}

function openViewClubModal(club) {
    document.getElementById('view_club_name').textContent = club.club_name;
    document.getElementById('view_description').textContent = club.description || 'No description provided.';
    document.getElementById('view_faculty_advisor').textContent = club.faculty_advisor || 'Unassigned';
    
    const emailEl = document.getElementById('view_contact_email');
    if (club.contact_email) {
        emailEl.textContent = club.contact_email;
        emailEl.href = 'mailto:' + club.contact_email;
    } else {
        emailEl.textContent = 'None';
        emailEl.href = '#';
    }

    document.getElementById('view_total_members').textContent = club.total_members + ' Enrolled';
    document.getElementById('view_total_notices').textContent = club.total_announcements + ' Notices';

    const catBadge = document.getElementById('view_category_badge');
    catBadge.textContent = club.category || 'General';
    catBadge.className = 'px-2.5 py-0.5 rounded-lg text-[10px] font-mono font-black uppercase tracking-wider bg-purple-950/80 text-purple-300 border border-purple-500/40';

    const recBadge = document.getElementById('view_recruiting_badge');
    if (parseInt(club.is_recruiting) === 1) {
        recBadge.textContent = '🟢 Recruiting';
        recBadge.className = 'px-2.5 py-0.5 rounded-lg text-[10px] font-mono font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30';
    } else {
        recBadge.textContent = '🔒 Closed';
        recBadge.className = 'px-2.5 py-0.5 rounded-lg text-[10px] font-mono font-bold bg-slate-800 text-slate-400 border border-slate-700';
    }

    document.getElementById('view-club-modal').classList.remove('hidden');
}
function closeViewClubModal() {
    document.getElementById('view-club-modal').classList.add('hidden');
}

// Close modals when clicking backdrop
window.addEventListener('click', function(e) {
    ['club-modal', 'edit-club-modal', 'announce-modal', 'view-club-modal'].forEach(function(modalId) {
        const modal = document.getElementById(modalId);
        if (modal && e.target === modal) {
            modal.classList.add('hidden');
        }
    });
});
</script>

<?php include_once __DIR__ . '/../includes/admin_footer.php'; ?>
