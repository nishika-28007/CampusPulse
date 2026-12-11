<?php
// admin/lost_found.php - Campus Lost & Found Resolution Center
require_once __DIR__ . '/../config/db.php';
checkAdminAuth();

$pageTitle = 'Campus Lost & Found Resolution Center';

// ----------------------------------------------------
// 1. POST ACTION HANDLERS (Review Claims, Handovers, Status, Deletion)
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // Action A: Review Claim (Approve or Reject with Reason)
    if ($action === 'review_claim') {
        $itemId     = intval($_POST['item_id'] ?? 0);
        $decision   = sanitize($_POST['decision'] ?? '');
        $adminNotes = sanitize($_POST['admin_notes'] ?? '');
        $adminId    = $_SESSION['user_id'] ?? null;

        $chkStmt = $pdo->prepare("SELECT lfi.*, u.full_name AS reporter_name, cu.full_name AS claimant_name, cu.email AS claimant_email FROM lost_found_items lfi JOIN users u ON lfi.user_id = u.id LEFT JOIN users cu ON lfi.claimed_by_user_id = cu.id WHERE lfi.id = ?");
        $chkStmt->execute([$itemId]);
        $item = $chkStmt->fetch();

        if (!$item) {
            setFlash('error', 'Item record not found.');
        } elseif (!$item['claimed_by_user_id']) {
            setFlash('error', 'No active claim found for this item.');
        } else {
            if ($decision === 'approve') {
                $upd = $pdo->prepare("
                    UPDATE lost_found_items 
                    SET status = 'approved', admin_notes = ?, reviewed_by = ?, reviewed_at = NOW() 
                    WHERE id = ?
                ");
                $upd->execute([$adminNotes, $adminId, $itemId]);

                // Notify claimant student
                $notifTitle = "Claim Approved! 📦 Return Ready: " . $item['item_name'];
                $notifMsg   = "Your ownership claim for '" . $item['item_name'] . "' has been approved by the Administrator. Collection desk: " . ($item['deposit_location'] ?: 'Campus Security Desk') . ". Bring your College ID.";
                if ($adminNotes) {
                    $notifMsg .= " Note: " . $adminNotes;
                }

                $chkNotif = $pdo->prepare("SELECT id FROM user_notifications WHERE user_id = ? AND type = 'lost_found' AND reference_id = ? AND title = ?");
                $chkNotif->execute([$item['claimed_by_user_id'], $itemId, $notifTitle]);
                if (!$chkNotif->fetchColumn()) {
                    $ins = $pdo->prepare("INSERT INTO user_notifications (user_id, type, title, message, link, reference_id, is_read) VALUES (?, 'lost_found', ?, ?, ?, ?, 0)");
                    $ins->execute([$item['claimed_by_user_id'], $notifTitle, $notifMsg, BASE_URL . '/student/lost_found.php?tab=my_items', $itemId]);
                }

                setFlash('success', "Claim for '{$item['item_name']}' approved! Student notified for pickup.");
            } elseif ($decision === 'reject') {
                $reason = $adminNotes ?: 'Identifying details or security answer did not match.';
                $upd = $pdo->prepare("
                    UPDATE lost_found_items 
                    SET status = 'reported', admin_notes = CONCAT('Claim Rejected: ', ?), reviewed_by = ?, reviewed_at = NOW() 
                    WHERE id = ?
                ");
                $upd->execute([$reason, $adminId, $itemId]);

                // Notify claimant student
                $notifTitle = "Claim Verification Notice ❌: " . $item['item_name'];
                $notifMsg   = "Your claim for '" . $item['item_name'] . "' could not be approved. Reason: " . $reason . ". Please visit the campus helpdesk if you believe this is in error.";

                $chkNotif = $pdo->prepare("SELECT id FROM user_notifications WHERE user_id = ? AND type = 'lost_found' AND reference_id = ? AND title = ?");
                $chkNotif->execute([$item['claimed_by_user_id'], $itemId, $notifTitle]);
                if (!$chkNotif->fetchColumn()) {
                    $ins = $pdo->prepare("INSERT INTO user_notifications (user_id, type, title, message, link, reference_id, is_read) VALUES (?, 'lost_found', ?, ?, ?, ?, 0)");
                    $ins->execute([$item['claimed_by_user_id'], $notifTitle, $notifMsg, BASE_URL . '/student/lost_found.php?tab=my_items', $itemId]);
                }

                setFlash('info', "Claim for '{$item['item_name']}' rejected with reason: {$reason}. Item reopened for legitimate claims.");
            }
        }
        redirect(BASE_URL . '/admin/lost_found.php');
    }

    // Action B: Confirm Handover & Return Item
    if ($action === 'confirm_handover') {
        $itemId        = intval($_POST['item_id'] ?? 0);
        $handoverNotes = sanitize($_POST['handover_notes'] ?? '');
        $adminId       = $_SESSION['user_id'] ?? null;

        $chkStmt = $pdo->prepare("SELECT lfi.*, cu.full_name AS claimant_name FROM lost_found_items lfi LEFT JOIN users cu ON lfi.claimed_by_user_id = cu.id WHERE lfi.id = ?");
        $chkStmt->execute([$itemId]);
        $item = $chkStmt->fetch();

        if (!$item) {
            setFlash('error', 'Item record not found.');
        } else {
            $fullNotes = "Handover Confirmed: " . ($handoverNotes ?: 'Physical identity and item verified at desk.');
            $upd = $pdo->prepare("
                UPDATE lost_found_items 
                SET status = 'returned', admin_notes = CONCAT(IFNULL(admin_notes, ''), '\n', ?), reviewed_by = ?, reviewed_at = NOW() 
                WHERE id = ?
            ");
            $upd->execute([$fullNotes, $adminId, $itemId]);

            // Notify claimant or reporter
            $recipientId = $item['claimed_by_user_id'] ?: $item['user_id'];
            if ($recipientId) {
                $notifTitle = "Item Returned & Handed Over ✅: " . $item['item_name'];
                $notifMsg   = "Your item '" . $item['item_name'] . "' has been officially handed over and the case is closed. Thank you for using CampusPulse!";
                $ins = $pdo->prepare("INSERT INTO user_notifications (user_id, type, title, message, link, reference_id, is_read) VALUES (?, 'lost_found', ?, ?, ?, ?, 0)");
                $ins->execute([$recipientId, $notifTitle, $notifMsg, BASE_URL . '/student/lost_found.php?tab=my_items', $itemId]);
            }

            setFlash('success', "Handover confirmed for '{$item['item_name']}'. Item marked as Returned & Closed.");
        }
        redirect(BASE_URL . '/admin/lost_found.php');
    }

    // Action C: Quick Status Update
    if ($action === 'update_status') {
        $itemId    = intval($_POST['item_id'] ?? 0);
        $newStatus = sanitize($_POST['status'] ?? 'reported');
        $adminId   = $_SESSION['user_id'] ?? null;

        $validStatuses = ['reported', 'searching', 'claim_requested', 'under_verification', 'approved', 'returned'];
        if (in_array($newStatus, $validStatuses, true)) {
            $stmt = $pdo->prepare("UPDATE lost_found_items SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?");
            $stmt->execute([$newStatus, $adminId, $itemId]);
            setFlash('success', "Item status successfully updated to '" . ucfirst(str_replace('_', ' ', $newStatus)) . "'.");
        } else {
            setFlash('error', 'Invalid status selection.');
        }
        redirect(BASE_URL . '/admin/lost_found.php');
    }

    // Action D: Delete Report (Inappropriate / Duplicate)
    if ($action === 'delete_item') {
        $itemId = intval($_POST['item_id'] ?? 0);
        $stmt = $pdo->prepare("SELECT photo FROM lost_found_items WHERE id = ?");
        $stmt->execute([$itemId]);
        $photo = $stmt->fetchColumn();

        if ($photo && file_exists(__DIR__ . '/../' . $photo)) {
            @unlink(__DIR__ . '/../' . $photo);
        }

        $del = $pdo->prepare("DELETE FROM lost_found_items WHERE id = ?");
        $del->execute([$itemId]);
        setFlash('success', 'Report successfully removed from Lost & Found database.');
        redirect(BASE_URL . '/admin/lost_found.php');
    }

    // Action E: Edit Item Details (Admin CRUD Update)
    if ($action === 'edit_item') {
        $itemId    = intval($_POST['item_id'] ?? 0);
        $itemName  = sanitize($_POST['item_name'] ?? '');
        $category  = sanitize($_POST['category'] ?? 'Others');
        $type      = sanitize($_POST['type'] ?? 'found');
        $status    = sanitize($_POST['status'] ?? 'reported');
        $location  = sanitize($_POST['location'] ?? '');
        $itemDate  = sanitize($_POST['item_date'] ?? date('Y-m-d'));
        $desc      = sanitize($_POST['description'] ?? '');
        $secQ      = sanitize($_POST['security_question'] ?? '');
        $depLoc    = sanitize($_POST['deposit_location'] ?? '');
        $adminId   = $_SESSION['user_id'] ?? null;

        if ($itemId > 0 && !empty($itemName)) {
            $upd = $pdo->prepare("
                UPDATE lost_found_items 
                SET item_name = ?, category = ?, type = ?, status = ?, location = ?, item_date = ?, 
                    description = ?, security_question = ?, deposit_location = ?, reviewed_by = ?, reviewed_at = NOW() 
                WHERE id = ?
            ");
            $upd->execute([$itemName, $category, $type, $status, $location, $itemDate, $desc, $secQ, $depLoc, $adminId, $itemId]);
            setFlash('success', "Record for '{$itemName}' updated successfully.");
        } else {
            setFlash('error', 'Item name cannot be empty.');
        }
        redirect(BASE_URL . '/admin/lost_found.php');
    }
}

// ----------------------------------------------------
// 2. FETCH KPI METRICS
// ----------------------------------------------------
$totalCount     = (int)$pdo->query("SELECT COUNT(*) FROM lost_found_items")->fetchColumn();
$lostCount      = (int)$pdo->query("SELECT COUNT(*) FROM lost_found_items WHERE type = 'lost'")->fetchColumn();
$foundCount     = (int)$pdo->query("SELECT COUNT(*) FROM lost_found_items WHERE type = 'found'")->fetchColumn();
$pendingClaims  = (int)$pdo->query("SELECT COUNT(*) FROM lost_found_items WHERE status = 'claim_requested'")->fetchColumn();
$approvedClaims = (int)$pdo->query("SELECT COUNT(*) FROM lost_found_items WHERE status = 'approved'")->fetchColumn();
$returnedCount  = (int)$pdo->query("SELECT COUNT(*) FROM lost_found_items WHERE status = 'returned'")->fetchColumn();

// ----------------------------------------------------
// 3. QUERY ITEMS WITH SEARCH & ADVANCED FILTERS
// ----------------------------------------------------
$search       = sanitize($_GET['search'] ?? '');
$typeFilter   = sanitize($_GET['type_filter'] ?? '');
$statusFilter = sanitize($_GET['status_filter'] ?? '');
$catFilter    = sanitize($_GET['category_filter'] ?? '');
$dateFilter   = sanitize($_GET['date_filter'] ?? 'all');

$sql = "
    SELECT lf.*, 
           u.full_name AS reporter_name, u.email AS reporter_email, u.roll_number AS reporter_roll,
           cu.full_name AS claimant_name, cu.email AS claimant_email, cu.roll_number AS claimant_roll,
           adm.full_name AS reviewer_name,
           e.title AS event_title
    FROM lost_found_items lf 
    JOIN users u ON lf.user_id = u.id 
    LEFT JOIN users cu ON lf.claimed_by_user_id = cu.id 
    LEFT JOIN users adm ON lf.reviewed_by = adm.id
    LEFT JOIN events e ON lf.event_id = e.id
    WHERE 1=1
";
$params = [];

if (!empty($search)) {
    $sql .= " AND (lf.item_name LIKE ? OR lf.category LIKE ? OR lf.location LIKE ? OR lf.description LIKE ? OR u.full_name LIKE ? OR cu.full_name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($typeFilter)) {
    $sql .= " AND lf.type = ?";
    $params[] = $typeFilter;
}

if (!empty($statusFilter)) {
    $sql .= " AND lf.status = ?";
    $params[] = $statusFilter;
}

if (!empty($catFilter)) {
    $sql .= " AND lf.category = ?";
    $params[] = $catFilter;
}

if ($dateFilter === 'today') {
    $sql .= " AND DATE(lf.item_date) = CURDATE()";
} elseif ($dateFilter === 'week') {
    $sql .= " AND lf.item_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
} elseif ($dateFilter === 'month') {
    $sql .= " AND lf.item_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
}

$sql .= " ORDER BY (CASE WHEN lf.status = 'claim_requested' THEN 0 WHEN lf.status = 'approved' THEN 1 ELSE 2 END), lf.id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll();

// ----------------------------------------------------
// 4. FETCH SMART POTENTIAL MATCHES
// ----------------------------------------------------
$smartMatches = [];
$matchQuery = $pdo->query("
    SELECT lost.id AS lost_id, lost.item_name AS lost_name, lost.location AS lost_loc, lost.item_date AS lost_date,
           u_lost.full_name AS lost_reporter, u_lost.email AS lost_email,
           found.id AS found_id, found.item_name AS found_name, found.location AS found_loc, found.item_date AS found_date,
           found.deposit_location, u_found.full_name AS found_reporter, found.category
    FROM lost_found_items lost
    JOIN lost_found_items found 
      ON lost.category = found.category 
     AND found.type = 'found' 
     AND found.status IN ('reported', 'searching')
     AND (found.location LIKE CONCAT('%', lost.location, '%') 
          OR lost.location LIKE CONCAT('%', found.location, '%')
          OR lost.item_name LIKE CONCAT('%', found.item_name, '%')
          OR found.item_name LIKE CONCAT('%', lost.item_name, '%')
          OR ABS(DATEDIFF(lost.item_date, found.item_date)) <= 7)
    JOIN users u_lost ON lost.user_id = u_lost.id
    JOIN users u_found ON found.user_id = u_found.id
    WHERE lost.type = 'lost' AND lost.status IN ('reported', 'searching')
    LIMIT 6
");
$smartMatches = $matchQuery->fetchAll();

// Category Badge Helper
function getLfCategoryBadge($cat) {
    $c = strtolower(trim($cat ?? ''));
    if (strpos($c, 'elec') !== false) {
        return ['class' => 'bg-cyan-500/15 text-cyan-300 border-cyan-500/35', 'icon' => 'fa-solid fa-headphones'];
    } elseif (strpos($c, 'card') !== false || strpos($c, 'key') !== false) {
        return ['class' => 'bg-amber-500/15 text-amber-300 border-amber-500/35', 'icon' => 'fa-solid fa-id-card-clip'];
    } elseif (strpos($c, 'book') !== false || strpos($c, 'note') !== false) {
        return ['class' => 'bg-purple-500/15 text-purple-300 border-purple-500/35', 'icon' => 'fa-solid fa-book-open'];
    } elseif (strpos($c, 'bag') !== false || strpos($c, 'bottle') !== false) {
        return ['class' => 'bg-pink-500/15 text-pink-300 border-pink-500/35', 'icon' => 'fa-solid fa-bottle-water'];
    } else {
        return ['class' => 'bg-indigo-500/15 text-indigo-300 border-indigo-500/35', 'icon' => 'fa-solid fa-box'];
    }
}

// Status Badge Helper
function getLfStatusBadge($status) {
    switch ($status) {
        case 'claim_requested':
            return ['class' => 'bg-amber-500/20 text-amber-300 border-amber-500/40 shadow-sm animate-pulse', 'label' => 'Claim Pending Review', 'icon' => 'fa-solid fa-hourglass-half'];
        case 'approved':
            return ['class' => 'bg-cyan-500/20 text-cyan-300 border-cyan-500/40 shadow-sm', 'label' => 'Approved (Pickup Ready)', 'icon' => 'fa-solid fa-circle-check'];
        case 'returned':
            return ['class' => 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40', 'label' => 'Returned & Resolved', 'icon' => 'fa-solid fa-check-double'];
        case 'searching':
            return ['class' => 'bg-blue-500/15 text-blue-300 border-blue-500/30', 'label' => 'Searching', 'icon' => 'fa-solid fa-magnifying-glass'];
        case 'under_verification':
            return ['class' => 'bg-indigo-500/20 text-indigo-300 border-indigo-500/40', 'label' => 'Under Verification', 'icon' => 'fa-solid fa-shield-halved'];
        case 'reported':
        default:
            return ['class' => 'bg-slate-500/20 text-slate-300 border-slate-500/30', 'label' => 'Reported / Open', 'icon' => 'fa-regular fa-clock'];
    }
}

include_once __DIR__ . '/../includes/admin_header.php';
?>

<!-- Scoped Custom Theme CSS (Exact match with admin/clubs.php & overview.php) -->
<style>
:root {
    --cp-purple-bg: #080916;
    --cp-purple-surface: #0e1026;
    --cp-purple-card: #131432;
    --cp-purple-border: rgba(168, 85, 247, 0.22);
    --cp-purple-border-hover: rgba(216, 180, 254, 0.55);
    --cp-purple-glow: rgba(147, 51, 234, 0.18);
    --cp-accent-purple: #a855f7;
    --cp-accent-cyan: #00d2ff;
}

.lf-page {
    position: relative;
    isolation: isolate;
}

.lf-page:before {
    content: "";
    position: fixed;
    inset: 0;
    z-index: -1;
    pointer-events: none;
    background: 
        radial-gradient(circle at 10% 12%, rgba(147, 51, 234, 0.14) 0%, transparent 45%),
        radial-gradient(circle at 90% 15%, rgba(0, 210, 255, 0.10) 0%, transparent 42%),
        radial-gradient(circle at 50% 80%, rgba(168, 85, 247, 0.08) 0%, transparent 50%),
        linear-gradient(180deg, #080916 0%, #0d0f26 40%, #090b1c 70%, #060712 100%);
    background-attachment: fixed;
}

.lf-hero {
    background: linear-gradient(135deg, rgba(35, 22, 70, 0.9) 0%, rgba(18, 19, 44, 0.96) 50%, rgba(10, 11, 26, 0.99) 100%);
    border: 1px solid rgba(168, 85, 247, 0.32);
    border-radius: 1.5rem;
    box-shadow: 0 20px 50px -10px rgba(0, 0, 0, 0.65), 0 0 35px -5px rgba(147, 51, 234, 0.22);
}

.lf-toolbar {
    background: linear-gradient(145deg, rgba(20, 22, 48, 0.94) 0%, rgba(13, 15, 34, 0.98) 100%);
    border: 1px solid var(--cp-purple-border);
    border-radius: 1.5rem;
    box-shadow: 0 10px 30px -8px rgba(0, 0, 0, 0.6), 0 0 20px -3px var(--cp-purple-glow);
}

.lf-stat-card {
    background: linear-gradient(145deg, rgba(20, 22, 48, 0.9) 0%, rgba(13, 15, 34, 0.96) 100%);
    border: 1px solid var(--cp-purple-border);
    border-radius: 1.25rem;
    box-shadow: 0 8px 25px -6px rgba(0, 0, 0, 0.55), 0 0 15px -3px var(--cp-purple-glow);
    transition: transform 0.2s ease, border-color 0.2s ease;
}

.lf-stat-card:hover {
    transform: translateY(-2px);
    border-color: rgba(0, 210, 255, 0.4);
}

.btn-primary-cyan {
    background: linear-gradient(135deg, #00d2ff 0%, #3b82f6 100%);
    color: #060911;
    font-weight: 900;
    font-size: 0.75rem;
    letter-spacing: 0.025em;
    padding: 0.65rem 1.25rem;
    border-radius: 0.85rem;
    box-shadow: 0 4px 15px rgba(0, 210, 255, 0.25);
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    cursor: pointer;
    transition: all 0.22s cubic-bezier(0.16, 1, 0.3, 1);
    border: none;
}

.btn-primary-cyan:hover {
    background: linear-gradient(135deg, #38e1ff 0%, #60a5fa 100%);
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(0, 210, 255, 0.4);
}

.btn-secondary-purple {
    background: rgba(168, 85, 247, 0.12);
    border: 1px solid rgba(168, 85, 247, 0.35);
    color: #d8b4fe;
    font-weight: 700;
    font-size: 0.75rem;
    padding: 0.55rem 0.95rem;
    border-radius: 0.75rem;
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    cursor: pointer;
    transition: all 0.2s ease;
}

.btn-secondary-purple:hover {
    background: rgba(168, 85, 247, 0.24);
    border-color: rgba(216, 180, 254, 0.6);
    color: #ffffff;
    transform: translateY(-1px);
}
</style>

<div class="lf-page space-y-7 pb-12">

    <!-- 1. HERO HEADER -->
    <div class="lf-hero p-6 sm:p-8 relative overflow-hidden">
        <div class="absolute -right-8 -top-8 w-64 h-64 bg-purple-600/10 rounded-full blur-3xl pointer-events-none"></div>
        <div class="absolute right-32 -bottom-10 w-48 h-48 bg-cyan-500/10 rounded-full blur-2xl pointer-events-none"></div>

        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6 relative z-10">
            <div>
                <div class="flex items-center gap-2.5 flex-wrap">
                    <span class="px-3 py-1 rounded-full text-xs font-mono font-bold bg-purple-500/20 text-purple-300 border border-purple-500/35 uppercase tracking-wider flex items-center gap-1.5 shadow-sm">
                        <i class="fa-solid fa-shield-halved text-cyan-400"></i>
                        <span>Campus Custody & Security</span>
                    </span>
                    <span class="px-3 py-1 rounded-full text-xs font-mono font-bold bg-cyan-500/15 text-cyan-300 border border-cyan-500/30">
                        Smart Match Engine Active
                    </span>
                </div>
                <h1 class="text-2xl sm:text-3xl lg:text-4xl font-black text-white font-heading mt-2.5 tracking-tight flex items-center gap-3">
                    <i class="fa-solid fa-boxes-packing text-cyan-400"></i>
                    <span>Campus Lost & Found Resolution Center</span>
                </h1>
                <p class="text-xs sm:text-sm text-slate-300/80 mt-1.5 max-w-2xl leading-relaxed">
                    Verify reported missing belongings, cross-examine ownership claim security answers, oversee custody deposits, and authorize confirmed handovers.
                </p>
            </div>

            <div class="flex items-center gap-3 shrink-0">
                <a href="<?= BASE_URL ?>/student/lost_found.php" target="_blank" class="btn-primary-cyan text-xs">
                    <i class="fa-solid fa-arrow-up-right-from-square"></i>
                    <span>View Student Portal</span>
                </a>
            </div>
        </div>
    </div>

    <!-- 2. KPI METRICS CARDS ROW -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3.5">
        <div class="lf-stat-card p-4">
            <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block font-mono">Total Reports</span>
            <div class="text-xl sm:text-2xl font-black text-white mt-1 flex items-baseline gap-2">
                <span><?= $totalCount ?></span>
                <i class="fa-solid fa-layer-group text-xs text-purple-400 opacity-60"></i>
            </div>
        </div>
        <div class="lf-stat-card p-4">
            <span class="text-[10px] font-black uppercase tracking-wider text-rose-300 block font-mono">🔍 Lost Notices</span>
            <div class="text-xl sm:text-2xl font-black text-rose-300 mt-1 flex items-baseline gap-2">
                <span><?= $lostCount ?></span>
                <i class="fa-solid fa-magnifying-glass text-xs text-rose-400 opacity-60"></i>
            </div>
        </div>
        <div class="lf-stat-card p-4">
            <span class="text-[10px] font-black uppercase tracking-wider text-emerald-300 block font-mono">📦 Deposited Found</span>
            <div class="text-xl sm:text-2xl font-black text-emerald-300 mt-1 flex items-baseline gap-2">
                <span><?= $foundCount ?></span>
                <i class="fa-solid fa-box-open text-xs text-emerald-400 opacity-60"></i>
            </div>
        </div>
        <div class="lf-stat-card p-4 border-amber-500/40 bg-amber-950/20">
            <span class="text-[10px] font-black uppercase tracking-wider text-amber-300 block font-mono">⏳ Claims Pending</span>
            <div class="text-xl sm:text-2xl font-black text-amber-300 mt-1 flex items-baseline gap-2">
                <span><?= $pendingClaims ?></span>
                <i class="fa-solid fa-bell text-xs text-amber-400 animate-bounce"></i>
            </div>
        </div>
        <div class="lf-stat-card p-4">
            <span class="text-[10px] font-black uppercase tracking-wider text-cyan-300 block font-mono">✅ Pickup Ready</span>
            <div class="text-xl sm:text-2xl font-black text-cyan-300 mt-1 flex items-baseline gap-2">
                <span><?= $approvedClaims ?></span>
                <i class="fa-solid fa-circle-check text-xs text-cyan-400 opacity-60"></i>
            </div>
        </div>
        <div class="lf-stat-card p-4">
            <span class="text-[10px] font-black uppercase tracking-wider text-emerald-300 block font-mono">🎉 Handed Over</span>
            <div class="text-xl sm:text-2xl font-black text-emerald-400 mt-1 flex items-baseline gap-2">
                <span><?= $returnedCount ?></span>
                <i class="fa-solid fa-hand-holding-heart text-xs text-emerald-400 opacity-60"></i>
            </div>
        </div>
    </div>

    <!-- 3. SMART POTENTIAL MATCHES NOTIFIER BANNER -->
    <?php if (!empty($smartMatches)): ?>
        <div class="lf-toolbar p-5 border border-cyan-500/35 relative overflow-hidden bg-gradient-to-r from-[#0c182d] via-[#131b3d] to-[#0c182d]">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-cyan-500/20">
                <div class="flex items-center gap-2">
                    <span class="w-8 h-8 rounded-xl bg-cyan-500/20 border border-cyan-500/35 flex items-center justify-center text-cyan-300 text-sm">
                        <i class="fa-solid fa-wand-magic-sparkles animate-pulse"></i>
                    </span>
                    <div>
                        <h2 class="text-xs sm:text-sm font-black text-cyan-200 uppercase tracking-wider">
                            Smart Engine: <?= count($smartMatches) ?> Cross-Matched Item Pairs Detected
                        </h2>
                        <p class="text-[11px] text-slate-400">Correlated by Category, Keywords, Proximity, and Location. Review to connect reporter and claimant.</p>
                    </div>
                </div>
                <span class="px-2.5 py-1 rounded-full text-[10px] font-mono font-bold bg-cyan-500/20 text-cyan-300 border border-cyan-500/30 w-fit">
                    Proactive Match Radar
                </span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3.5 mt-4">
                <?php foreach ($smartMatches as $sm): ?>
                    <div class="p-3.5 rounded-2xl bg-black/50 border border-white/10 hover:border-cyan-500/40 transition-colors space-y-2">
                        <div class="flex items-center justify-between text-[11px] border-b border-white/5 pb-2">
                            <span class="text-rose-400 font-bold truncate max-w-[45%]">
                                <i class="fa-solid fa-arrow-down-left mr-1"></i> Lost: <?= htmlspecialchars($sm['lost_name']) ?>
                            </span>
                            <i class="fa-solid fa-arrows-left-right text-cyan-400 text-[10px]"></i>
                            <span class="text-emerald-400 font-bold truncate max-w-[45%]">
                                <i class="fa-solid fa-box-open mr-1"></i> Found: <?= htmlspecialchars($sm['found_name']) ?>
                            </span>
                        </div>
                        <div class="text-[10px] text-slate-300 space-y-1">
                            <p class="truncate"><strong class="text-slate-400">Lost by:</strong> <?= htmlspecialchars($sm['lost_reporter']) ?> (<?= htmlspecialchars($sm['lost_loc']) ?>)</p>
                            <p class="truncate"><strong class="text-slate-400">Found by:</strong> <?= htmlspecialchars($sm['found_reporter']) ?> at <?= htmlspecialchars($sm['found_loc']) ?></p>
                            <p class="text-cyan-300 truncate"><strong class="text-slate-400">Desk:</strong> <?= htmlspecialchars($sm['deposit_location']) ?></p>
                        </div>
                        <div class="pt-1 flex items-center justify-end">
                            <button type="button" onclick="inspectItemById(<?= (int)$sm['found_id'] ?>)" class="text-[10px] font-bold text-cyan-300 hover:text-cyan-200 flex items-center gap-1">
                                <span>Inspect Found Record</span>
                                <i class="fa-solid fa-chevron-right text-[8px]"></i>
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- 4. SEARCH & MULTI-FILTER TOOLBAR (Exact Reference Image Design) -->
    <div class="mb-5">
        <form action="<?= BASE_URL ?>/admin/lost_found.php" method="GET" class="flex flex-col md:flex-row items-stretch md:items-center justify-between gap-3.5 bg-[#0b0824]/90 p-3 rounded-2xl border border-purple-500/35 shadow-xl shadow-purple-950/40">
            <!-- Search Box (Pill Input Matching Reference Screenshot) -->
            <div class="relative flex-1 max-w-md">
                <i class="fa-solid fa-magnifying-glass absolute left-4 top-3 text-xs text-purple-400"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search items... (e.g. watch, phone)"
                       class="w-full pl-10 pr-4 py-2 rounded-full bg-[#0d0928] border border-purple-500/40 text-white text-xs placeholder-slate-400 focus:outline-none focus:border-purple-400 focus:ring-1 focus:ring-purple-400 transition-all">
            </div>

            <!-- Filter Pills (All / Found / Lost / Archived) -->
            <div class="flex items-center gap-2 overflow-x-auto py-1">
                <?php 
                    $isAll = empty($typeFilter) && $statusFilter !== 'returned';
                    $isFound = ($typeFilter === 'found');
                    $isLost = ($typeFilter === 'lost');
                    $isArchived = ($statusFilter === 'returned');
                ?>
                <a href="<?= BASE_URL ?>/admin/lost_found.php?search=<?= urlencode($search) ?>&date_filter=<?= urlencode($dateFilter) ?>" 
                   class="px-5 py-2 rounded-xl text-xs font-bold transition-all <?= $isAll ? 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-[0_0_15px_rgba(168,85,247,0.6)] border border-purple-400/60' : 'bg-[#120e33] hover:bg-[#1a1448] text-slate-300 hover:text-white border border-purple-500/30' ?>">
                    All
                </a>
                <a href="<?= BASE_URL ?>/admin/lost_found.php?type_filter=found&search=<?= urlencode($search) ?>&date_filter=<?= urlencode($dateFilter) ?>" 
                   class="px-5 py-2 rounded-xl text-xs font-bold transition-all <?= $isFound ? 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-[0_0_15px_rgba(168,85,247,0.6)] border border-purple-400/60' : 'bg-[#120e33] hover:bg-[#1a1448] text-slate-300 hover:text-white border border-purple-500/30' ?>">
                    Found
                </a>
                <a href="<?= BASE_URL ?>/admin/lost_found.php?type_filter=lost&search=<?= urlencode($search) ?>&date_filter=<?= urlencode($dateFilter) ?>" 
                   class="px-5 py-2 rounded-xl text-xs font-bold transition-all <?= $isLost ? 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-[0_0_15px_rgba(168,85,247,0.6)] border border-purple-400/60' : 'bg-[#120e33] hover:bg-[#1a1448] text-slate-300 hover:text-white border border-purple-500/30' ?>">
                    Lost
                </a>
                <a href="<?= BASE_URL ?>/admin/lost_found.php?status_filter=returned&search=<?= urlencode($search) ?>&date_filter=<?= urlencode($dateFilter) ?>" 
                   class="px-5 py-2 rounded-xl text-xs font-bold transition-all <?= $isArchived ? 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-[0_0_15px_rgba(168,85,247,0.6)] border border-purple-400/60' : 'bg-[#120e33] hover:bg-[#1a1448] text-slate-300 hover:text-white border border-purple-500/30' ?>">
                    Archived
                </a>
            </div>

            <!-- Date Filter Dropdown (Pill Button Matching Reference Screenshot) -->
            <div class="relative shrink-0">
                <input type="hidden" name="type_filter" value="<?= htmlspecialchars($typeFilter) ?>">
                <input type="hidden" name="status_filter" value="<?= htmlspecialchars($statusFilter) ?>">
                <select name="date_filter" onchange="this.form.submit()" 
                        class="px-4 py-2 rounded-xl bg-[#0d0928] border border-purple-500/40 text-white text-xs font-semibold focus:outline-none focus:border-purple-400 cursor-pointer shadow-sm">
                    <option value="all" <?= $dateFilter === 'all' ? 'selected' : '' ?>>📅 All Dates</option>
                    <option value="today" <?= $dateFilter === 'today' ? 'selected' : '' ?>>📅 Today</option>
                    <option value="week" <?= $dateFilter === 'week' ? 'selected' : '' ?>>📅 Last 7 Days</option>
                    <option value="month" <?= $dateFilter === 'month' ? 'selected' : '' ?>>📅 Last 30 Days</option>
                </select>
            </div>
        </form>
    </div>

    <!-- 5. MAIN ROSTER TABLE (Exact Match with Reference Mockup) -->
    <div class="admin-table-card" data-page-size="8">
        <div class="admin-table-wrapper">
            <table class="admin-table min-w-[1050px]">
                <thead>
                    <tr>
                        <th class="w-12 text-center">#</th>
                        <th class="w-[22%] min-w-[190px]">Item Name</th>
                        <th class="w-[14%] min-w-[120px]">Category</th>
                        <th class="w-[14%] min-w-[125px] text-center">Status</th>
                        <th class="w-[15%] min-w-[130px]">Date Found/Lost</th>
                        <th class="w-[14%] min-w-[120px]">Location</th>
                        <th class="w-[14%] min-w-[130px]">Reported By</th>
                        <th class="w-[9%] min-w-[100px] text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($items)): ?>
                        <tr>
                            <td colspan="8" class="p-12 text-center text-slate-400">
                                <div class="w-14 h-14 rounded-2xl bg-purple-500/10 border border-purple-500/20 flex items-center justify-center mx-auto text-purple-400 text-2xl mb-3">
                                    <i class="fa-solid fa-box-open"></i>
                                </div>
                                <div class="text-sm font-bold text-white">No items found matching the current criteria</div>
                                <p class="text-xs text-slate-400 mt-1 max-w-sm mx-auto">Try clearing filters or search keywords above.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($items as $idx => $it): 
                            $isLost      = ($it['type'] === 'lost');
                            $hasClaim    = !empty($it['claimed_by_user_id']);
                            $isPending   = ($it['status'] === 'claim_requested');
                            $isApproved  = ($it['status'] === 'approved');
                            $isReturned  = ($it['status'] === 'returned');

                            // Determine matching item icon
                            $c = strtolower($it['category'] ?? '');
                            $n = strtolower($it['item_name'] ?? '');
                            if (strpos($c, 'elec') !== false || strpos($n, 'phone') !== false || strpos($n, 'earbud') !== false || strpos($n, 'laptop') !== false) {
                                $itemIcon = 'fa-solid fa-headphones text-cyan-300';
                            } elseif (strpos($n, 'watch') !== false) {
                                $itemIcon = 'fa-solid fa-clock text-amber-300';
                            } elseif (strpos($n, 'bottle') !== false || strpos($c, 'bottle') !== false) {
                                $itemIcon = 'fa-solid fa-bottle-water text-cyan-400';
                            } elseif (strpos($c, 'card') !== false || strpos($n, 'card') !== false || strpos($n, 'id') !== false || strpos($c, 'doc') !== false) {
                                $itemIcon = 'fa-solid fa-id-card text-indigo-300';
                            } elseif (strpos($n, 'glass') !== false || strpos($n, 'spectacle') !== false) {
                                $itemIcon = 'fa-solid fa-glasses text-purple-300';
                            } elseif (strpos($c, 'access') !== false) {
                                $itemIcon = 'fa-solid fa-gem text-pink-300';
                            } else {
                                $itemIcon = 'fa-solid fa-box-archive text-purple-400';
                            }

                            // Format Date & Time cleanly
                            $dt = strtotime($it['item_date']);
                            $dateStr = date('d M Y', $dt);
                            $timeStr = date('h:i A', $dt);
                            if ($timeStr === '12:00 AM' && !empty($it['created_at'])) {
                                $timeStr = date('h:i A', strtotime($it['created_at']));
                            }
                        ?>
                            <tr>
                                <!-- Col 1: # Index -->
                                <td class="text-center font-mono font-bold text-white text-xs">
                                    <?= $idx + 1 ?>
                                </td>

                                <!-- Col 2: Item Name with Thumbnail Image or Icon -->
                                <td>
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-xl bg-[#140e38] border border-purple-500/40 flex items-center justify-center shrink-0 shadow-sm overflow-hidden">
                                            <?php if (!empty($it['photo']) && file_exists(__DIR__ . '/../' . $it['photo'])): ?>
                                                <img src="<?= BASE_URL . '/' . htmlspecialchars($it['photo']) ?>" alt="<?= htmlspecialchars($it['item_name']) ?>" class="w-full h-full object-cover">
                                            <?php else: ?>
                                                <i class="<?= $itemIcon ?> text-sm"></i>
                                            <?php endif; ?>
                                        </div>
                                        <div class="space-y-0.5 min-w-0">
                                            <strong class="text-white text-xs font-bold block truncate hover:text-purple-300 transition-colors" title="<?= htmlspecialchars($it['item_name']) ?>">
                                                <?= htmlspecialchars($it['item_name']) ?>
                                            </strong>
                                        </div>
                                    </div>
                                </td>

                                <!-- Col 3: Category -->
                                <td class="text-xs text-slate-200 font-medium">
                                    <?= htmlspecialchars($it['category'] ?: 'Others') ?>
                                </td>

                                <!-- Col 4: Status (Glowing Neon Badges Matching Reference Screenshot) -->
                                <td class="text-center whitespace-nowrap">
                                    <?php if ($isReturned): ?>
                                        <span class="status-badge-found" style="border-color:#06b6d4; color:#67e8f9; background:rgba(6,182,212,0.18); box-shadow:0 0 10px rgba(6,182,212,0.35);">
                                            <i class="fa-solid fa-check-double text-[10px]"></i> Returned
                                        </span>
                                    <?php elseif ($isApproved): ?>
                                        <span class="status-badge-found" style="border-color:#14b8a6; color:#5eead4; background:rgba(20,184,166,0.18); box-shadow:0 0 10px rgba(20,184,166,0.35);">
                                            <i class="fa-solid fa-hand-holding-hand text-[10px]"></i> Approved
                                        </span>
                                    <?php elseif ($isPending): ?>
                                        <span class="status-badge-pending">
                                            <i class="fa-solid fa-clock text-[10px]"></i> Claim Req
                                        </span>
                                    <?php elseif ($isLost): ?>
                                        <span class="status-badge-lost">
                                            <i class="fa-solid fa-circle-exclamation text-[10px]"></i> Lost
                                        </span>
                                    <?php else: ?>
                                        <span class="status-badge-found">
                                            <i class="fa-solid fa-check text-[10px]"></i> Found
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <!-- Col 5: Date Found/Lost -->
                                <td class="text-xs font-mono">
                                    <span class="text-white font-bold block"><?= $dateStr ?></span>
                                    <span class="text-[11px] text-slate-400 font-mono"><?= $timeStr ?></span>
                                </td>

                                <!-- Col 6: Location -->
                                <td class="text-xs text-slate-200">
                                    <span class="flex items-center gap-1.5 truncate" title="<?= htmlspecialchars($it['location']) ?>">
                                        <i class="fa-solid fa-location-dot text-purple-400 text-xs shrink-0"></i>
                                        <span class="truncate font-medium text-white"><?= htmlspecialchars($it['location']) ?></span>
                                    </span>
                                </td>

                                <!-- Col 7: Reported By -->
                                <td class="text-xs text-slate-200">
                                    <div class="flex items-center gap-1.5 truncate">
                                        <i class="fa-solid fa-user text-slate-300 text-xs shrink-0"></i>
                                        <span class="truncate font-semibold text-white" title="<?= htmlspecialchars($it['reporter_name']) ?>">
                                            <?= htmlspecialchars($it['reporter_name']) ?>
                                        </span>
                                    </div>
                                    <?php if ($hasClaim): ?>
                                        <div class="text-[10px] text-purple-300 font-mono truncate mt-0.5 flex items-center gap-1">
                                            <i class="fa-solid fa-user-check text-[9px] text-cyan-400"></i>
                                            <span class="truncate">Claim: <?= htmlspecialchars($it['claimant_name']) ?></span>
                                        </div>
                                    <?php endif; ?>
                                </td>

                                <!-- Col 8: Actions — ICON ONLY (Matching Reference Screenshot: Edit & Delete) -->
                                <td class="text-center whitespace-nowrap">
                                    <div class="flex items-center justify-center gap-1.5">
                                        <!-- Edit Button (Icon Only - Purple Rounded Button) -->
                                        <button type="button" onclick="openEditModal(<?= htmlspecialchars(json_encode($it), ENT_QUOTES, 'UTF-8') ?>)" 
                                                class="admin-btn-edit" title="Edit Item Details">
                                            <i class="fa-solid fa-pencil text-xs"></i>
                                        </button>

                                        <!-- Delete Button (Icon Only - Red Rounded Button) -->
                                        <form action="<?= BASE_URL ?>/admin/lost_found.php" method="POST" class="inline m-0" onsubmit="return confirm('Are you sure you want to delete <?= addslashes(htmlspecialchars($it['item_name'])) ?>?');">
                                            <input type="hidden" name="action" value="delete_item">
                                            <input type="hidden" name="item_id" value="<?= $it['id'] ?>">
                                            <button type="submit" class="admin-btn-delete" title="Delete Report">
                                                <i class="fa-solid fa-trash-can text-xs"></i>
                                            </button>
                                        </form>

                                        <?php if ($isPending): ?>
                                            <!-- Review Claim Action (for pending claims) -->
                                            <button type="button" onclick="openReviewModal(<?= htmlspecialchars(json_encode($it), ENT_QUOTES, 'UTF-8') ?>)" 
                                                    class="admin-btn-workspace bg-amber-500/20 hover:bg-amber-500/40 text-amber-300 border-amber-500/50" title="Review Ownership Claim">
                                                <i class="fa-solid fa-gavel text-xs"></i>
                                            </button>
                                        <?php elseif ($isApproved): ?>
                                            <!-- Confirm Handover Action (for approved claims) -->
                                            <button type="button" onclick="openHandoverModal(<?= htmlspecialchars(json_encode($it), ENT_QUOTES, 'UTF-8') ?>)" 
                                                    class="admin-btn-workspace bg-cyan-500/20 hover:bg-cyan-500/40 text-cyan-300 border-cyan-500/50" title="Confirm Handover to Student">
                                                <i class="fa-solid fa-hand-holding-hand text-xs"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- 6. BOTTOM TABLE CONTROLS & PAGINATION (Matching Reference Mockup) -->
        <div class="admin-table-footer-bar">
            <div>
                Showing <strong class="text-white font-bold"><?= count($items) === 0 ? 0 : 1 ?></strong> to <strong class="text-white font-bold"><?= min(count($items), 8) ?></strong> of <strong class="text-purple-300 font-bold"><?= count($items) ?></strong> items
            </div>
            <div class="flex items-center gap-1.5 admin-pagination-container">
                <button type="button" class="admin-pagination-btn disabled" title="Previous Page" disabled>&lsaquo;</button>
                <button type="button" class="admin-pagination-btn active">1</button>
                <button type="button" class="admin-pagination-btn <?= count($items) > 8 ? '' : 'disabled' ?>" title="Page 2" <?= count($items) > 8 ? '' : 'disabled' ?>>2</button>
                <button type="button" class="admin-pagination-btn <?= count($items) > 8 ? '' : 'disabled' ?>" title="Next Page" <?= count($items) > 8 ? '' : 'disabled' ?>>&rsaquo;</button>
            </div>
        </div>
    </div>
    </div>

<!-- ========================================================
     MODAL 0: EDIT ITEM MODAL (Full Admin CRUD Update)
     ======================================================== -->
<div id="editModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-md hidden transition-opacity">
    <div class="relative w-full max-w-xl bg-[#0e1026] border border-purple-500/40 rounded-3xl shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">
        <div class="p-6 border-b border-purple-500/20 bg-gradient-to-r from-[#1b1746] to-[#131235] flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-purple-600/20 border border-purple-500/40 flex items-center justify-center text-purple-300">
                    <i class="fa-solid fa-pencil text-base"></i>
                </div>
                <div>
                    <h3 class="text-base font-black text-white">Edit Lost & Found Record</h3>
                    <p class="text-[11px] text-purple-300/80">Update item details, location, and resolution status</p>
                </div>
            </div>
            <button type="button" onclick="closeModal('editModal')" class="w-8 h-8 rounded-full bg-white/5 hover:bg-white/10 text-slate-400 hover:text-white flex items-center justify-center border border-white/10 transition-colors">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form action="<?= BASE_URL ?>/admin/lost_found.php" method="POST" class="p-6 overflow-y-auto space-y-4 text-xs">
            <input type="hidden" name="action" value="edit_item">
            <input type="hidden" name="item_id" id="edtItemId" value="">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Item Name *</label>
                    <input type="text" name="item_name" id="edtItemName" required class="w-full px-3.5 py-2.5 rounded-xl bg-[#090b1c] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-400">
                </div>

                <div>
                    <label class="block font-bold text-slate-300 mb-1">Category *</label>
                    <select name="category" id="edtCategory" class="w-full px-3.5 py-2.5 rounded-xl bg-[#090b1c] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-400">
                        <option value="Accessories">Accessories</option>
                        <option value="Electronics">Electronics</option>
                        <option value="Documents">Documents / ID Cards</option>
                        <option value="Bags & Bottles">Bags & Bottles</option>
                        <option value="Books & Notes">Books & Notes</option>
                        <option value="Others">Others</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Report Type *</label>
                    <select name="type" id="edtType" class="w-full px-3.5 py-2.5 rounded-xl bg-[#090b1c] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-400">
                        <option value="found">📦 Found Item</option>
                        <option value="lost">🔍 Lost Item</option>
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-300 mb-1">Current Status *</label>
                    <select name="status" id="edtStatus" class="w-full px-3.5 py-2.5 rounded-xl bg-[#090b1c] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-400">
                        <option value="reported">Reported / Open</option>
                        <option value="searching">Searching</option>
                        <option value="claim_requested">Claim Requested</option>
                        <option value="under_verification">Under Verification</option>
                        <option value="approved">Approved for Handover</option>
                        <option value="returned">Returned & Closed</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Location Found / Lost *</label>
                    <input type="text" name="location" id="edtLocation" required class="w-full px-3.5 py-2.5 rounded-xl bg-[#090b1c] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-400">
                </div>

                <div>
                    <label class="block font-bold text-slate-300 mb-1">Date *</label>
                    <input type="date" name="item_date" id="edtItemDate" required class="w-full px-3.5 py-2.5 rounded-xl bg-[#090b1c] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-400">
                </div>
            </div>

            <div>
                <label class="block font-bold text-slate-300 mb-1">Deposit Desk / Current Location</label>
                <input type="text" name="deposit_location" id="edtDepositLoc" placeholder="e.g. Library Desk, Security Gate 1, Self-Held..." class="w-full px-3.5 py-2.5 rounded-xl bg-[#090b1c] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-400">
            </div>

            <div>
                <label class="block font-bold text-slate-300 mb-1">Security Verification Question (For Found Items)</label>
                <input type="text" name="security_question" id="edtSecurityQ" placeholder="e.g. What color is the phone cover?" class="w-full px-3.5 py-2.5 rounded-xl bg-[#090b1c] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-400">
            </div>

            <div>
                <label class="block font-bold text-slate-300 mb-1">Description / Distinguishing Marks</label>
                <textarea name="description" id="edtDescription" rows="3" class="w-full px-3.5 py-2.5 rounded-xl bg-[#090b1c] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-400"></textarea>
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-purple-500/20">
                <button type="button" onclick="closeModal('editModal')" class="px-5 py-2.5 rounded-xl bg-white/5 hover:bg-white/10 text-white font-bold transition-colors">
                    Cancel
                </button>
                <button type="submit" class="px-6 py-2.5 rounded-xl bg-gradient-to-r from-purple-600 to-indigo-600 hover:from-purple-500 hover:to-indigo-500 text-white font-bold shadow-lg shadow-purple-600/30 transition-all flex items-center gap-2">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span>Save Changes</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ========================================================
     MODAL 1: VIEW DETAILS MODAL
     ======================================================== -->
<div id="detailsModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-md hidden transition-opacity">
    <div class="relative w-full max-w-2xl bg-[#0e1026] border border-purple-500/30 rounded-3xl shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">
        
        <div class="p-6 border-b border-purple-500/20 bg-gradient-to-r from-[#141635] via-[#1a1c42] to-[#141635] flex items-start justify-between gap-4">
            <div>
                <span id="dtlTypeBadge" class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold uppercase border"></span>
                <h3 id="dtlItemName" class="text-xl font-black text-white mt-1.5"></h3>
            </div>
            <button type="button" onclick="closeModal('detailsModal')" class="w-8 h-8 rounded-full bg-white/5 hover:bg-white/10 text-slate-400 hover:text-white flex items-center justify-center border border-white/10 transition-colors">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="p-6 overflow-y-auto space-y-4 text-xs text-slate-300">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="p-3.5 rounded-2xl bg-black/40 border border-white/5 space-y-1">
                    <span class="text-slate-500 font-mono text-[10px] uppercase block">Reporter Details</span>
                    <p class="font-bold text-white text-sm" id="dtlReporterName"></p>
                    <p class="text-slate-400 font-mono" id="dtlReporterRoll"></p>
                    <p class="text-slate-400 truncate" id="dtlReporterEmail"></p>
                    <p class="text-cyan-300 font-mono text-[11px]" id="dtlContactPref"></p>
                </div>

                <div class="p-3.5 rounded-2xl bg-black/40 border border-white/5 space-y-1">
                    <span class="text-slate-500 font-mono text-[10px] uppercase block">Location & Category</span>
                    <p class="font-bold text-cyan-300" id="dtlCategory"></p>
                    <p class="text-white flex items-center gap-1"><i class="fa-solid fa-location-dot text-rose-400 text-xs"></i> <span id="dtlLocation"></span></p>
                    <p class="text-slate-400" id="dtlDate"></p>
                    <p class="text-emerald-300 font-bold" id="dtlDepositLoc"></p>
                </div>
            </div>

            <div class="p-4 rounded-2xl bg-black/40 border border-white/5 space-y-1.5">
                <span class="text-slate-500 font-mono text-[10px] uppercase block">Full Item Description</span>
                <p id="dtlDescription" class="leading-relaxed whitespace-pre-line text-slate-200"></p>
            </div>

            <div class="p-4 rounded-2xl bg-black/40 border border-white/5 space-y-1.5">
                <span class="text-slate-500 font-mono text-[10px] uppercase block">Security Verification Question</span>
                <p id="dtlSecurityQuestion" class="font-bold text-purple-300"></p>
            </div>

            <div id="dtlClaimSection" class="p-4 rounded-2xl bg-amber-950/20 border border-amber-500/30 space-y-2 hidden">
                <span class="text-amber-400 font-bold font-mono text-[10px] uppercase flex items-center gap-1.5">
                    <i class="fa-solid fa-user-check"></i> Ownership Claim Filed
                </span>
                <p class="text-white"><strong class="text-slate-400">Claimant:</strong> <span id="dtlClaimantName"></span> (<span id="dtlClaimantEmail" class="font-mono"></span>)</p>
                <div class="p-2.5 bg-black/50 rounded-xl border border-white/5">
                    <strong class="text-cyan-300 block text-[11px]">Submitted Security Answer:</strong>
                    <p id="dtlClaimAnswer" class="text-white mt-0.5 whitespace-pre-line"></p>
                </div>
                <div id="dtlClaimNotesWrapper" class="p-2.5 bg-black/50 rounded-xl border border-white/5 hidden">
                    <strong class="text-slate-400 block text-[11px]">Claimant Additional Notes:</strong>
                    <p id="dtlClaimNotes" class="text-slate-300 mt-0.5 whitespace-pre-line"></p>
                </div>
            </div>

            <div id="dtlAuditSection" class="p-4 rounded-2xl bg-black/40 border border-white/5 space-y-1 hidden">
                <span class="text-slate-500 font-mono text-[10px] uppercase block">Audit & Admin Review Notes</span>
                <p class="text-slate-400 text-[11px]">Reviewed by: <strong class="text-white" id="dtlReviewer"></strong> on <span id="dtlReviewDate" class="font-mono"></span></p>
                <p id="dtlAdminNotes" class="text-cyan-200 whitespace-pre-line mt-1 p-2 bg-white/[0.02] rounded-lg border border-white/5"></p>
            </div>
        </div>

        <div class="p-4 border-t border-purple-500/20 bg-black/50 flex justify-end">
            <button type="button" onclick="closeModal('detailsModal')" class="px-5 py-2.5 rounded-xl bg-white/5 hover:bg-white/10 text-white font-bold transition-colors">
                Close
            </button>
        </div>

    </div>
</div>

<!-- ========================================================
     MODAL 2: REVIEW CLAIM MODAL (Approve / Reject)
     ======================================================== -->
<div id="reviewModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-md hidden transition-opacity">
    <div class="relative w-full max-w-lg bg-[#0e1026] border border-amber-500/40 rounded-3xl shadow-2xl overflow-hidden flex flex-col">
        
        <div class="p-6 border-b border-amber-500/20 bg-gradient-to-r from-[#201830] to-[#141635] flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <div class="w-10 h-10 rounded-xl bg-amber-500/20 border border-amber-500/40 flex items-center justify-center text-amber-300">
                    <i class="fa-solid fa-gavel text-base"></i>
                </div>
                <div>
                    <h3 class="text-base font-black text-white">Review Ownership Claim</h3>
                    <p class="text-[11px] text-amber-300/80">Cross-examine security answer before decision</p>
                </div>
            </div>
            <button type="button" onclick="closeModal('reviewModal')" class="text-slate-400 hover:text-white">
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>
        </div>

        <form action="<?= BASE_URL ?>/admin/lost_found.php" method="POST" class="p-6 space-y-4 text-xs">
            <input type="hidden" name="action" value="review_claim">
            <input type="hidden" name="item_id" id="revItemId" value="">

            <div class="p-3.5 rounded-2xl bg-black/40 border border-white/10 space-y-1.5">
                <div class="flex justify-between items-center text-slate-400 text-[11px]">
                    <span>Item: <strong class="text-white" id="revItemName"></strong></span>
                    <span>Desk: <strong class="text-cyan-300" id="revDepositLoc"></strong></span>
                </div>
                <div class="pt-1 border-t border-white/5">
                    <span class="text-purple-300 font-bold block">Security Question:</span>
                    <p id="revQuestion" class="text-slate-300 italic"></p>
                </div>
            </div>

            <div class="p-3.5 rounded-2xl bg-amber-950/20 border border-amber-500/30 space-y-1.5">
                <div class="flex justify-between text-slate-400 text-[11px]">
                    <span>Claimant: <strong class="text-amber-300" id="revClaimant"></strong></span>
                    <span class="font-mono" id="revClaimantRoll"></span>
                </div>
                <div>
                    <strong class="text-cyan-300 block text-[11px]">Submitted Security Answer:</strong>
                    <p id="revAnswer" class="text-white mt-0.5 p-2 bg-black/50 rounded-lg border border-white/5 font-semibold"></p>
                </div>
                <div id="revNotesBox" class="hidden">
                    <strong class="text-slate-400 block text-[10px]">Claimant Notes:</strong>
                    <p id="revNotes" class="text-slate-300 text-[11px]"></p>
                </div>
            </div>

            <div>
                <label class="block font-bold text-slate-300 mb-1">Admin Resolution / Rejection Notes (Sent to Student)</label>
                <textarea name="admin_notes" rows="2" placeholder="e.g. Approved. Please bring student ID card to CS Lab 3 desk. OR: Rejection reason..."
                          class="w-full px-3 py-2.5 rounded-xl bg-[#090b1c] border border-white/10 text-white placeholder-slate-500 text-xs focus:outline-none focus:border-cyan-400"></textarea>
            </div>

            <div class="grid grid-cols-2 gap-3 pt-2">
                <button type="submit" name="decision" value="reject" onclick="return confirm('Reject this claim? The claimant will be notified with your reason.');"
                        class="py-2.5 rounded-xl bg-rose-500/15 hover:bg-rose-500/25 text-rose-300 border border-rose-500/30 font-bold text-xs uppercase tracking-wider transition-colors flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-xmark"></i>
                    <span>Reject Claim</span>
                </button>
                <button type="submit" name="decision" value="approve"
                        class="py-2.5 rounded-xl bg-emerald-500/20 hover:bg-emerald-500/30 text-emerald-300 border border-emerald-500/40 font-extrabold text-xs uppercase tracking-wider transition-colors flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-check"></i>
                    <span>Approve Claim</span>
                </button>
            </div>
        </form>

    </div>
</div>

<!-- ========================================================
     MODAL 3: CONFIRM HANDOVER MODAL
     ======================================================== -->
<div id="handoverModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-md hidden transition-opacity">
    <div class="relative w-full max-w-lg bg-[#0e1026] border border-cyan-500/40 rounded-3xl shadow-2xl overflow-hidden flex flex-col">
        
        <div class="p-6 border-b border-cyan-500/20 bg-gradient-to-r from-[#102038] to-[#141635] flex items-center justify-between">
            <div class="flex items-center gap-2.5">
                <div class="w-10 h-10 rounded-xl bg-cyan-500/20 border border-cyan-500/40 flex items-center justify-center text-cyan-300">
                    <i class="fa-solid fa-hand-holding-hand text-base"></i>
                </div>
                <div>
                    <h3 class="text-base font-black text-white">Authorize Physical Handover</h3>
                    <p class="text-[11px] text-cyan-300/80">Record student verification & close case</p>
                </div>
            </div>
            <button type="button" onclick="closeModal('handoverModal')" class="text-slate-400 hover:text-white">
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>
        </div>

        <form action="<?= BASE_URL ?>/admin/lost_found.php" method="POST" class="p-6 space-y-4 text-xs">
            <input type="hidden" name="action" value="confirm_handover">
            <input type="hidden" name="item_id" id="hndItemId" value="">

            <div class="p-3.5 rounded-2xl bg-black/40 border border-white/10 space-y-1">
                <p class="text-slate-400">Item: <strong class="text-white" id="hndItemName"></strong></p>
                <p class="text-slate-400">Recipient / Claimant: <strong class="text-cyan-300" id="hndClaimant"></strong></p>
            </div>

            <div>
                <label class="block font-bold text-slate-300 mb-1">Handover Verification Remarks *</label>
                <textarea name="handover_notes" rows="3" required placeholder="e.g. Verified Student ID Card Roll #21BCA104. Item boat airdopes handed over in working condition at Block B desk."
                          class="w-full px-3 py-2.5 rounded-xl bg-[#090b1c] border border-white/10 text-white placeholder-slate-500 text-xs focus:outline-none focus:border-cyan-400"></textarea>
            </div>

            <button type="submit" class="w-full py-3 rounded-xl bg-gradient-to-r from-cyan-500 to-blue-600 hover:from-cyan-400 hover:to-blue-500 text-slate-950 font-black text-xs uppercase tracking-wider shadow-lg shadow-cyan-500/25 transition-all flex items-center justify-center gap-2">
                <i class="fa-solid fa-check-double"></i>
                <span>Confirm Handover & Resolve Item</span>
            </button>
        </form>

    </div>
</div>

<script>
// JSON Items Registry for zero-latency client modal inspection
const allItems = <?= json_encode($items, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

function openEditModal(item) {
    if (typeof item === 'string') item = JSON.parse(item);
    document.getElementById('edtItemId').value = item.id;
    document.getElementById('edtItemName').value = item.item_name || '';
    document.getElementById('edtCategory').value = item.category || 'Others';
    document.getElementById('edtType').value = item.type || 'found';
    document.getElementById('edtStatus').value = item.status || 'reported';
    document.getElementById('edtLocation').value = item.location || '';
    document.getElementById('edtItemDate').value = item.item_date || '';
    document.getElementById('edtDepositLoc').value = item.deposit_location || '';
    document.getElementById('edtSecurityQ').value = item.security_question || '';
    document.getElementById('edtDescription').value = item.description || '';
    openModal('editModal');
}

function openDetailsModal(item) {
    if (typeof item === 'string') item = JSON.parse(item);

    document.getElementById('dtlItemName').textContent = item.item_name;
    document.getElementById('dtlTypeBadge').textContent = item.type === 'lost' ? '🔍 Lost Item' : '📦 Found & Deposited';
    document.getElementById('dtlTypeBadge').className = 'px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold uppercase border ' + 
        (item.type === 'lost' ? 'bg-rose-500/20 text-rose-300 border-rose-500/35' : 'bg-emerald-500/20 text-emerald-300 border-emerald-500/35');

    document.getElementById('dtlReporterName').textContent = item.reporter_name;
    document.getElementById('dtlReporterRoll').textContent = item.reporter_roll ? 'Roll: ' + item.reporter_roll : 'Campus Member';
    document.getElementById('dtlReporterEmail').textContent = item.reporter_email;
    document.getElementById('dtlContactPref').textContent = item.contact_preference ? 'Preferred Contact: ' + item.contact_preference : '';

    document.getElementById('dtlCategory').textContent = item.category;
    document.getElementById('dtlLocation').textContent = item.location;
    document.getElementById('dtlDate').textContent = 'Date: ' + item.item_date;
    document.getElementById('dtlDepositLoc').textContent = item.deposit_location ? 'Deposit Desk: ' + item.deposit_location : 'Self-Held';
    document.getElementById('dtlDescription').textContent = item.description;
    document.getElementById('dtlSecurityQuestion').textContent = item.security_question || 'No verification question set';

    // Claim Section
    const claimSec = document.getElementById('dtlClaimSection');
    if (item.claimed_by_user_id) {
        claimSec.classList.remove('hidden');
        document.getElementById('dtlClaimantName').textContent = item.claimant_name || 'Student ID #' + item.claimed_by_user_id;
        document.getElementById('dtlClaimantEmail').textContent = item.claimant_email || '';
        document.getElementById('dtlClaimAnswer').textContent = item.claim_answer || 'None provided';
        if (item.claim_notes) {
            document.getElementById('dtlClaimNotesWrapper').classList.remove('hidden');
            document.getElementById('dtlClaimNotes').textContent = item.claim_notes;
        } else {
            document.getElementById('dtlClaimNotesWrapper').classList.add('hidden');
        }
    } else {
        claimSec.classList.add('hidden');
    }

    // Audit Section
    const auditSec = document.getElementById('dtlAuditSection');
    if (item.reviewed_by || item.admin_notes) {
        auditSec.classList.remove('hidden');
        document.getElementById('dtlReviewer').textContent = item.reviewer_name || 'Admin ID #' + item.reviewed_by;
        document.getElementById('dtlReviewDate').textContent = item.reviewed_at || '';
        document.getElementById('dtlAdminNotes').textContent = item.admin_notes || 'No review notes recorded';
    } else {
        auditSec.classList.add('hidden');
    }

    openModal('detailsModal');
}

function openReviewModal(item) {
    if (typeof item === 'string') item = JSON.parse(item);
    document.getElementById('revItemId').value = item.id;
    document.getElementById('revItemName').textContent = item.item_name;
    document.getElementById('revDepositLoc').textContent = item.deposit_location || 'Campus Desk';
    document.getElementById('revQuestion').textContent = item.security_question || 'No specific question';
    document.getElementById('revClaimant').textContent = item.claimant_name || 'Student #' + item.claimed_by_user_id;
    document.getElementById('revClaimantRoll').textContent = item.claimant_roll ? 'Roll: ' + item.claimant_roll : '';
    document.getElementById('revAnswer').textContent = item.claim_answer || 'No answer submitted';

    if (item.claim_notes) {
        document.getElementById('revNotesBox').classList.remove('hidden');
        document.getElementById('revNotes').textContent = item.claim_notes;
    } else {
        document.getElementById('revNotesBox').classList.add('hidden');
    }

    openModal('reviewModal');
}

function openHandoverModal(item) {
    if (typeof item === 'string') item = JSON.parse(item);
    document.getElementById('hndItemId').value = item.id;
    document.getElementById('hndItemName').textContent = item.item_name;
    document.getElementById('hndClaimant').textContent = (item.claimant_name || item.reporter_name) + ' (' + (item.claimant_roll || item.reporter_roll || 'Student') + ')';
    openModal('handoverModal');
}

function inspectItemById(id) {
    const item = allItems.find(i => parseInt(i.id) === parseInt(id));
    if (item) openDetailsModal(item);
}

function openModal(id) {
    const m = document.getElementById(id);
    if (m) {
        m.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }
}

function closeModal(id) {
    const m = document.getElementById(id);
    if (m) {
        m.classList.add('hidden');
        document.body.style.overflow = '';
    }
}

document.querySelectorAll('[id$="Modal"]').forEach(m => {
    m.addEventListener('click', function(e) {
        if (e.target === this) closeModal(this.id);
    });
});

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        document.querySelectorAll('[id$="Modal"]').forEach(m => m.classList.add('hidden'));
        document.body.style.overflow = '';
    }
});
</script>

<?php include_once __DIR__ . '/../includes/admin_footer.php'; ?>
