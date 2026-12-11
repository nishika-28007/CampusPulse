<?php
// student/lost_found.php - Campus Lost & Found Resolver
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

// Helper: Handle Secure File Upload
function handleLfPhotoUpload() {
    if (!empty($_FILES['photo']['name']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        $fileTmp  = $_FILES['photo']['tmp_name'];
        $fileName = $_FILES['photo']['name'];
        $fileSize = $_FILES['photo']['size'];
        $ext      = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $allowed  = ['jpg', 'jpeg', 'png', 'webp'];

        if (in_array($ext, $allowed, true) && $fileSize <= 3 * 1024 * 1024) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime  = finfo_file($finfo, $fileTmp);
            finfo_close($finfo);

            $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
            if (in_array($mime, $allowedMimes, true)) {
                $uploadDir = __DIR__ . '/../assets/images/lost_found/';
                if (!is_dir($uploadDir)) {
                    @mkdir($uploadDir, 0777, true);
                }
                $newName = 'lf_' . time() . '_' . mt_rand(1000, 9999) . '.' . $ext;
                if (move_uploaded_file($fileTmp, $uploadDir . $newName)) {
                    return 'assets/images/lost_found/' . $newName;
                }
            }
        }
    }
    return null;
}

// ----------------------------------------------------
// 1. ACTION: REPORT LOST ITEM
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_report_lost'])) {
    $category          = sanitize($_POST['category'] ?? 'Other');
    $itemName          = sanitize($_POST['item_name'] ?? '');
    $description       = sanitize($_POST['description'] ?? '');
    $location          = sanitize($_POST['location'] ?? '');
    $itemDate          = sanitize($_POST['item_date'] ?? date('Y-m-d'));
    $contactPreference = sanitize($_POST['contact_preference'] ?? 'Email');
    $eventId           = !empty($_POST['event_id']) ? (int)$_POST['event_id'] : null;
    $photoPath         = handleLfPhotoUpload();

    if (empty($itemName) || empty($description) || empty($location)) {
        setFlash('error', 'Please complete all required fields for your lost item report.');
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO lost_found_items (type, user_id, event_id, category, item_name, description, location, contact_preference, item_date, photo, status)
            VALUES ('lost', ?, ?, ?, ?, ?, ?, ?, ?, ?, 'searching')
        ");
        $stmt->execute([$currentUser['id'], $eventId, $category, $itemName, $description, $location, $contactPreference, $itemDate, $photoPath]);
        $newLostId = (int)$pdo->lastInsertId();

        // Immediate Smart Match Check against active found items
        $matchStmt = $pdo->prepare("
            SELECT id, item_name, location, deposit_location, security_question 
            FROM lost_found_items 
            WHERE type = 'found' AND category = ? AND status IN ('reported', 'searching')
              AND (location LIKE ? OR item_name LIKE ? OR ABS(DATEDIFF(item_date, ?)) <= 7)
            LIMIT 1
        ");
        $matchStmt->execute([$category, "%$location%", "%$itemName%", $itemDate]);
        $match = $matchStmt->fetch();

        if ($match) {
            // Notify current student of immediate potential match
            $notifTitle = "Possible Match for Lost Item 🔍: " . $itemName;
            $notifMsg   = "A deposited item ('" . $match['item_name'] . "') was reported at '" . ($match['deposit_location'] ?: 'Campus Security Desk') . "'. Check the Potential Matches section to verify.";
            $ins = $pdo->prepare("INSERT INTO user_notifications (user_id, type, title, message, link, reference_id, is_read) VALUES (?, 'lost_found', ?, ?, ?, ?, 0)");
            $ins->execute([$currentUser['id'], $notifTitle, $notifMsg, BASE_URL . '/student/lost_found.php?tab=my_items', $match['id']]);

            setFlash('success', 'Lost item reported! ✨ Potential match detected at "' . htmlspecialchars($match['deposit_location'] ?: $match['location']) . '". See Potential Matches below.');
        } else {
            setFlash('success', 'Your missing item notice has been published. Campus security and students will be on alert.');
        }
    }
    redirect(BASE_URL . '/student/lost_found.php?tab=my_items');
}

// ----------------------------------------------------
// 2. ACTION: REPORT FOUND ITEM
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_report_found'])) {
    $category          = sanitize($_POST['category'] ?? 'Other');
    $itemName          = sanitize($_POST['item_name'] ?? '');
    $description       = sanitize($_POST['description'] ?? '');
    $location          = sanitize($_POST['location'] ?? '');
    $itemDate          = sanitize($_POST['item_date'] ?? date('Y-m-d'));
    $depositLocation   = sanitize($_POST['deposit_location'] ?? 'Campus Security Desk');
    $securityQuestion  = sanitize($_POST['security_question'] ?? '');
    $contactPreference = sanitize($_POST['contact_preference'] ?? 'Desk Collection');
    $eventId           = !empty($_POST['event_id']) ? (int)$_POST['event_id'] : null;
    $photoPath         = handleLfPhotoUpload();

    if (empty($itemName) || empty($description) || empty($location) || empty($depositLocation)) {
        setFlash('error', 'Please fill in all required fields including the custody/deposit location.');
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO lost_found_items (type, user_id, event_id, category, item_name, description, location, contact_preference, item_date, deposit_location, security_question, photo, status)
            VALUES ('found', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'reported')
        ");
        $stmt->execute([$currentUser['id'], $eventId, $category, $itemName, $description, $location, $contactPreference, $itemDate, $depositLocation, $securityQuestion, $photoPath]);
        $newFoundId = (int)$pdo->lastInsertId();

        // Cross-match: Look for any student who reported a matching lost item
        $crossMatch = $pdo->prepare("
            SELECT id, user_id, item_name 
            FROM lost_found_items 
            WHERE type = 'lost' AND category = ? AND status IN ('reported', 'searching')
              AND (location LIKE ? OR item_name LIKE ? OR ABS(DATEDIFF(item_date, ?)) <= 7)
            LIMIT 3
        ");
        $crossMatch->execute([$category, "%$location%", "%$itemName%", $itemDate]);
        foreach ($crossMatch->fetchAll() as $lost) {
            if ($lost['user_id'] != $currentUser['id']) {
                $notifTitle = "Possible Match for Lost Item 🔍: " . $lost['item_name'];
                $chkNotif = $pdo->prepare("SELECT id FROM user_notifications WHERE user_id = ? AND type = 'lost_found' AND reference_id = ? AND title = ?");
                $chkNotif->execute([$lost['user_id'], $newFoundId, $notifTitle]);
                if (!$chkNotif->fetchColumn()) {
                    $notifMsg = "A newly deposited item ('" . $itemName . "') matching your lost report was submitted at '" . $depositLocation . "'. Check the Lost & Found resolver to claim.";
                    $ins = $pdo->prepare("INSERT INTO user_notifications (user_id, type, title, message, link, reference_id, is_read) VALUES (?, 'lost_found', ?, ?, ?, ?, 0)");
                    $ins->execute([$lost['user_id'], $notifTitle, $notifMsg, BASE_URL . '/student/lost_found.php?tab=my_items', $newFoundId]);
                }
            }
        }

        setFlash('success', 'Thank you! The found item has been logged and marked in custody at "' . htmlspecialchars($depositLocation) . '".');
    }
    redirect(BASE_URL . '/student/lost_found.php?tab=found');
}

// ----------------------------------------------------
// 3. ACTION: SUBMIT ITEM CLAIM
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_claim_item'])) {
    $itemId      = (int)($_POST['item_id'] ?? 0);
    $claimAnswer = sanitize($_POST['claim_answer'] ?? '');
    $claimNotes  = sanitize($_POST['claim_notes'] ?? '');

    $chk = $pdo->prepare("SELECT * FROM lost_found_items WHERE id = ? AND type = 'found'");
    $chk->execute([$itemId]);
    $item = $chk->fetch();

    if (!$item) {
        setFlash('error', 'Item record not found.');
    } elseif ($item['user_id'] == $currentUser['id']) {
        setFlash('info', 'You cannot claim an item that you reported finding yourself.');
    } elseif ($item['status'] === 'claim_requested' && $item['claimed_by_user_id'] != $currentUser['id']) {
        setFlash('error', 'This item currently has a pending claim under administrator review.');
    } elseif ($item['status'] === 'returned') {
        setFlash('error', 'This item has already been returned and resolved.');
    } elseif (empty($claimAnswer)) {
        setFlash('error', 'Please provide an answer to the verification question to prove ownership.');
    } else {
        $upd = $pdo->prepare("
            UPDATE lost_found_items 
            SET claimed_by_user_id = ?, claim_answer = ?, claim_notes = ?, status = 'claim_requested'
            WHERE id = ?
        ");
        $upd->execute([$currentUser['id'], $claimAnswer, $claimNotes, $itemId]);

        // Create student notification acknowledging claim receipt
        $notifTitle = "Claim Submitted: Under Review ⏳ (" . $item['item_name'] . ")";
        $notifMsg   = "Your claim for '" . $item['item_name'] . "' is submitted. The campus administration will verify your answers and contact you for handover at '" . ($item['deposit_location'] ?: 'Campus Security Desk') . "'.";
        $ins = $pdo->prepare("INSERT INTO user_notifications (user_id, type, title, message, link, reference_id, is_read) VALUES (?, 'lost_found', ?, ?, ?, ?, 0)");
        $ins->execute([$currentUser['id'], $notifTitle, $notifMsg, BASE_URL . '/student/lost_found.php?tab=my_items', $itemId]);

        setFlash('success', 'Claim request submitted! The administrator will review your security answers. Track status under "My Reports & Claims".');
    }
    redirect(BASE_URL . '/student/lost_found.php?tab=my_items');
}

// ----------------------------------------------------
// 4. ACTION: MARK OWN LOST ITEM RECOVERED
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_mark_recovered'])) {
    $itemId = (int)($_POST['item_id'] ?? 0);
    // Student can only self-resolve their own LOST report
    $upd = $pdo->prepare("UPDATE lost_found_items SET status = 'returned' WHERE id = ? AND user_id = ? AND type = 'lost'");
    $upd->execute([$itemId, $currentUser['id']]);

    if ($upd->rowCount() > 0) {
        setFlash('success', 'Great news! Your lost item notice has been closed and marked as Recovered.');
    } else {
        setFlash('error', 'Unauthorized or invalid item resolution request.');
    }
    redirect(BASE_URL . '/student/lost_found.php?tab=my_items');
}

// ----------------------------------------------------
// 5. QUERY FILTERS & SMART MATCHES
// ----------------------------------------------------
$tabFilter = sanitize($_GET['tab'] ?? 'all');
$catFilter = sanitize($_GET['category'] ?? 'all');
$search    = sanitize($_GET['search'] ?? '');

$sql = "
    SELECT lfi.*, 
           u.full_name AS reporter_name, u.roll_number AS reporter_roll,
           cu.full_name AS claimant_name,
           e.title AS event_title
    FROM lost_found_items lfi
    JOIN users u ON lfi.user_id = u.id
    LEFT JOIN users cu ON lfi.claimed_by_user_id = cu.id
    LEFT JOIN events e ON lfi.event_id = e.id
    WHERE 1=1
";
$params = [];

if ($tabFilter === 'lost') {
    $sql .= " AND lfi.type = 'lost'";
} elseif ($tabFilter === 'found') {
    $sql .= " AND lfi.type = 'found'";
} elseif ($tabFilter === 'my_items') {
    $sql .= " AND (lfi.user_id = ? OR lfi.claimed_by_user_id = ?)";
    $params[] = $currentUser['id'];
    $params[] = $currentUser['id'];
}

if ($catFilter !== 'all') {
    $sql .= " AND lfi.category = ?";
    $params[] = $catFilter;
}

if (!empty($search)) {
    $sql .= " AND (lfi.item_name LIKE ? OR lfi.description LIKE ? OR lfi.location LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql .= " ORDER BY lfi.id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll();

// Fetch Possible Matches for the logged-in student's active lost items
$matchQuery = $pdo->prepare("
    SELECT lost.id AS lost_id, lost.item_name AS lost_name, lost.location AS lost_loc, lost.item_date AS lost_date, lost.category, lost.photo AS lost_photo,
           found.id AS found_id, found.item_name AS found_name, found.location AS found_loc, found.item_date AS found_date, found.photo AS found_photo,
           found.deposit_location, found.security_question, found.description AS found_desc
    FROM lost_found_items lost
    JOIN lost_found_items found 
      ON lost.category = found.category 
     AND found.type = 'found' 
     AND found.status IN ('reported', 'searching')
     AND (
         found.location LIKE CONCAT('%', lost.location, '%') 
         OR lost.location LIKE CONCAT('%', found.location, '%')
         OR found.item_name LIKE CONCAT('%', lost.item_name, '%')
         OR lost.item_name LIKE CONCAT('%', found.item_name, '%')
         OR ABS(DATEDIFF(lost.item_date, found.item_date)) <= 7
     )
    WHERE lost.user_id = ? AND lost.type = 'lost' AND lost.status IN ('reported', 'searching')
    ORDER BY found.id DESC
    LIMIT 4
");
$matchQuery->execute([$currentUser['id']]);
$possibleMatches = $matchQuery->fetchAll();

// Dynamic Match Explanation Generator
function generateMatchExplanation($lostLoc, $foundLoc, $lostDate, $foundDate, $cat) {
    $reasons = [];
    $reasons[] = "Same category ('" . htmlspecialchars($cat) . "')";
    if (stripos($foundLoc, $lostLoc) !== false || stripos($lostLoc, $foundLoc) !== false) {
        $reasons[] = "Matching location proximity near " . htmlspecialchars($foundLoc);
    }
    $diffDays = abs((strtotime($lostDate) - strtotime($foundDate)) / 86400);
    if ($diffDays <= 3) {
        $reasons[] = "Reported within " . round($diffDays) . " day(s)";
    }
    return implode(' • ', $reasons);
}

// Events dropdown list for association
$eventsList = $pdo->query("SELECT id, title FROM events WHERE event_date >= CURDATE() - INTERVAL 14 DAY ORDER BY event_date DESC LIMIT 10")->fetchAll();

$pageTitle = "Lost & Found Resolver";
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Header Banner -->
<div class="glass-card p-6 sm:p-8 space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
        <div>
            <div class="flex items-center gap-3">
                <span class="px-3 py-1 bg-amber-500/20 text-amber-300 rounded-xl text-xs font-black uppercase tracking-wider border border-amber-500/30">Campus Utility</span>
                <span class="text-xs text-slate-400 font-bold flex items-center gap-1"><i class="fa-solid fa-bolt text-cyan-400"></i> Smart Match Enabled</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-black text-white mt-2 flex items-center gap-3">
                <i class="fa-solid fa-boxes-packing text-cyan-400"></i>
                <span>Campus Lost & Found Resolver</span>
            </h1>
            <p class="text-xs sm:text-sm text-slate-400 mt-1">Smart matching engine for lost belongings, custody desk deposits, and verified campus return claims</p>
        </div>

        <!-- Two Primary CTAs -->
        <div class="flex flex-wrap items-center gap-3 shrink-0">
            <button onclick="document.getElementById('reportLostModal').classList.remove('hidden')" 
                    class="px-5 py-3.5 bg-gradient-to-r from-rose-600 to-amber-600 hover:from-rose-500 hover:to-amber-500 text-white font-extrabold text-xs uppercase tracking-wider rounded-2xl shadow-lg shadow-rose-600/30 hover:-translate-y-0.5 transition-all flex items-center gap-2">
                <i class="fa-solid fa-magnifying-glass"></i>
                <span>I Lost Something</span>
            </button>

            <button onclick="document.getElementById('reportFoundModal').classList.remove('hidden')" 
                    class="px-5 py-3.5 btn-cyan-gradient font-black text-xs uppercase tracking-wider rounded-2xl shadow-lg shadow-cyan-500/30 hover:-translate-y-0.5 transition-all flex items-center gap-2">
                <i class="fa-solid fa-box-open"></i>
                <span>I Found Something</span>
            </button>
        </div>
    </div>

    <!-- Filter & Search Row -->
    <div class="pt-4 border-t border-white/[0.08] flex flex-col md:flex-row items-stretch md:items-center justify-between gap-4">
        <!-- Tabs -->
        <div class="flex items-center gap-2 overflow-x-auto pb-1 text-xs font-bold">
            <a href="?tab=all<?= !empty($catFilter) && $catFilter !== 'all' ? '&category=' . urlencode($catFilter) : '' ?>" 
               class="px-4 py-2 rounded-xl transition-all whitespace-nowrap <?= ($tabFilter === 'all') ? 'bg-cyan-500/20 text-cyan-300 border border-cyan-400/40 shadow-md' : 'bg-white/[0.03] text-slate-400 hover:bg-white/[0.06] hover:text-white' ?>">
                All Items
            </a>
            <a href="?tab=lost<?= !empty($catFilter) && $catFilter !== 'all' ? '&category=' . urlencode($catFilter) : '' ?>" 
               class="px-4 py-2 rounded-xl transition-all whitespace-nowrap <?= ($tabFilter === 'lost') ? 'bg-rose-500/20 text-rose-300 border border-rose-400/40 shadow-md' : 'bg-white/[0.03] text-slate-400 hover:bg-white/[0.06] hover:text-white' ?>">
                🔍 Lost Notices
            </a>
            <a href="?tab=found<?= !empty($catFilter) && $catFilter !== 'all' ? '&category=' . urlencode($catFilter) : '' ?>" 
               class="px-4 py-2 rounded-xl transition-all whitespace-nowrap <?= ($tabFilter === 'found') ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-400/40 shadow-md' : 'bg-white/[0.03] text-slate-400 hover:bg-white/[0.06] hover:text-white' ?>">
                📦 Found & Deposited
            </a>
            <a href="?tab=my_items" 
               class="px-4 py-2 rounded-xl transition-all whitespace-nowrap <?= ($tabFilter === 'my_items') ? 'bg-indigo-500/20 text-indigo-300 border border-indigo-400/40 shadow-md' : 'bg-white/[0.03] text-slate-400 hover:bg-white/[0.06] hover:text-white' ?>">
                👤 My Reports & Claims
            </a>
        </div>

        <!-- Search & Category Dropdown -->
        <form method="GET" action="" class="flex items-center gap-2">
            <input type="hidden" name="tab" value="<?= htmlspecialchars($tabFilter) ?>">
            <select name="category" onchange="this.form.submit()" class="px-3 py-2 bg-slate-900 border border-white/10 rounded-xl text-xs font-bold text-white focus:outline-none focus:border-cyan-400">
                <option value="all" <?= $catFilter === 'all' ? 'selected' : '' ?>>All Categories</option>
                <option value="Electronics" <?= $catFilter === 'Electronics' ? 'selected' : '' ?>>Electronics</option>
                <option value="ID Card & Keys" <?= $catFilter === 'ID Card & Keys' ? 'selected' : '' ?>>ID Cards & Keys</option>
                <option value="Books & Notes" <?= $catFilter === 'Books & Notes' ? 'selected' : '' ?>>Books & Notes</option>
                <option value="Bags & Bottles" <?= $catFilter === 'Bags & Bottles' ? 'selected' : '' ?>>Bags & Bottles</option>
                <option value="Other" <?= $catFilter === 'Other' ? 'selected' : '' ?>>Other Items</option>
            </select>
            
            <div class="relative">
                <input type="text" name="search" placeholder="Search item or location..." value="<?= htmlspecialchars($search) ?>"
                       class="pl-8 pr-3 py-2 bg-slate-900 border border-white/10 rounded-xl text-xs text-white placeholder-slate-500 focus:outline-none focus:border-cyan-400">
                <i class="fa-solid fa-magnifying-glass text-[11px] text-slate-500 absolute left-2.5 top-3"></i>
            </div>
        </form>
    </div>
</div>

<!-- ==========================================
     POSSIBLE MATCHES HIGHLIGHT (Dynamic Smart Resolver)
     ========================================== -->
<?php if (!empty($possibleMatches)): ?>
    <div class="luxe-card p-6 border-2 border-cyan-500/40 bg-gradient-to-r from-[#0c182d] via-[#10223d] to-[#0c182d] shadow-[0_0_30px_rgba(0,210,255,0.15)] relative overflow-hidden">
        <div class="flex items-center justify-between pb-4 border-b border-cyan-500/20">
            <h2 class="text-sm font-black text-cyan-300 uppercase tracking-wider flex items-center gap-2">
                <i class="fa-solid fa-sparkles text-amber-400 animate-pulse"></i>
                <span>✨ Potential Smart Matches Found for Your Lost Items!</span>
            </h2>
            <span class="px-2.5 py-0.5 bg-cyan-500/20 text-cyan-300 rounded-md text-[10px] font-black uppercase"><?= count($possibleMatches) ?> Potential Match(es)</span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-4">
            <?php foreach ($possibleMatches as $pm): 
                $explanation = generateMatchExplanation($pm['lost_loc'], $pm['found_loc'], $pm['lost_date'], $pm['found_date'], $pm['category']);
            ?>
                <div class="bg-black/50 border border-cyan-500/30 rounded-2xl p-4 flex flex-col justify-between space-y-3">
                    <div>
                        <div class="flex items-center justify-between text-xs mb-1">
                            <span class="text-rose-400 font-bold truncate max-w-[48%]">Your Lost: <strong><?= htmlspecialchars($pm['lost_name']) ?></strong></span>
                            <span class="text-slate-500">&bull;</span>
                            <span class="text-emerald-400 font-bold truncate max-w-[48%]">Found: <strong><?= htmlspecialchars($pm['found_name']) ?></strong></span>
                        </div>
                        <p class="text-xs text-slate-300">
                            <i class="fa-solid fa-location-dot text-rose-400 mr-1"></i> Found at: <strong class="text-white"><?= htmlspecialchars($pm['found_loc']) ?></strong>
                        </p>
                        <p class="text-[11px] text-slate-400 mt-0.5">
                            <i class="fa-solid fa-building-shield text-cyan-400 mr-1"></i> Custody Desk: <strong class="text-cyan-300"><?= htmlspecialchars($pm['deposit_location'] ?: 'Campus Security Desk') ?></strong>
                        </p>
                        <div class="mt-2 p-2 rounded-xl bg-cyan-950/40 border border-cyan-500/20 text-[10px] text-cyan-200">
                            <i class="fa-solid fa-circle-info mr-1 text-cyan-400"></i> Match Explanation: <?= $explanation ?>
                        </div>
                    </div>

                    <button onclick="openClaimModal(<?= $pm['found_id'] ?>, '<?= htmlspecialchars(addslashes($pm['found_name'])) ?>', '<?= htmlspecialchars(addslashes($pm['deposit_location'] ?: 'Campus Security Desk')) ?>', '<?= htmlspecialchars(addslashes($pm['security_question'] ?? 'Please describe identifying details or marks.')) ?>')"
                            class="w-full py-2.5 btn-cyan-gradient rounded-xl text-xs font-black uppercase tracking-wider flex items-center justify-center gap-1.5 shadow-md">
                        <i class="fa-solid fa-hand-holding-hand"></i>
                        <span>This Item Is Mine (Verify & Claim)</span>
                    </button>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<!-- ==========================================
     ITEMS GRID
     ========================================== -->
<?php if (empty($items)): ?>
    <div class="glass-card p-12 text-center">
        <div class="w-14 h-14 bg-white/5 text-slate-500 rounded-full flex items-center justify-center mx-auto mb-3 text-xl">
            <i class="fa-solid fa-box-open"></i>
        </div>
        <h3 class="text-base font-bold text-white">No items found</h3>
        <p class="text-xs text-slate-400 mt-1">Try resetting the category filter or submit a new report using the buttons above.</p>
    </div>
<?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
        <?php foreach ($items as $it): 
            $isLost        = ($it['type'] === 'lost');
            $isMine        = ($it['user_id'] == $currentUser['id']);
            $isClaimedByMe = ($it['claimed_by_user_id'] == $currentUser['id']);
            $isClaimed     = !empty($it['claimed_by_user_id']);
        ?>
            <div class="glass-card p-6 flex flex-col justify-between group hover:border-cyan-500/40 transition-all duration-300">
                <div class="space-y-3">
                    
                    <!-- Top Type & Category Badges -->
                    <div class="flex items-center justify-between gap-2">
                        <span class="px-2.5 py-1 rounded-xl text-[10px] font-black uppercase tracking-wider <?= $isLost ? 'bg-rose-500/20 text-rose-300 border border-rose-500/30' : 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' ?>">
                            <?= $isLost ? '🔍 Lost Notice' : '📦 Found & Deposited' ?>
                        </span>
                        <span class="px-2.5 py-1 bg-slate-800 text-slate-300 rounded-xl text-[10px] font-bold border border-white/10">
                            <?= htmlspecialchars($it['category']) ?>
                        </span>
                    </div>

                    <!-- Photo Display on Item Card with Lightbox Zoom or Professional Placeholder -->
                    <?php 
                    $hasPhoto = false;
                    $photoSrc = '';
                    if (!empty($it['photo'])) {
                        $cleanedPhoto = ltrim($it['photo'], '/\\');
                        $photoLocal = dirname(__DIR__) . '/' . $cleanedPhoto;
                        if (file_exists($photoLocal) && is_file($photoLocal)) {
                            $hasPhoto = true;
                            $photoSrc = BASE_URL . '/' . htmlspecialchars($cleanedPhoto);
                        }
                    }
                    ?>
                    <?php if ($hasPhoto): ?>
                        <div class="w-full h-44 rounded-2xl overflow-hidden border border-white/10 relative bg-black/50 group/img cursor-pointer shadow-md" 
                             onclick="openImageLightbox('<?= $photoSrc ?>', '<?= htmlspecialchars(addslashes($it['item_name'])) ?>', '<?= htmlspecialchars(addslashes($it['category'])) ?>')">
                            <img src="<?= $photoSrc ?>" alt="<?= htmlspecialchars($it['item_name']) ?>" class="w-full h-full object-cover group-hover/img:scale-105 transition-transform duration-300" loading="lazy">
                            <div class="absolute inset-0 bg-black/40 opacity-0 group-hover/img:opacity-100 transition-opacity flex items-center justify-center gap-2 text-white text-xs font-bold backdrop-blur-[2px]">
                                <i class="fa-solid fa-magnifying-glass-plus text-cyan-400 text-sm"></i>
                                <span>Click to Enlarge</span>
                            </div>
                            <span class="absolute bottom-2 right-2 px-2.5 py-1 rounded-lg bg-black/80 backdrop-blur-md text-[10px] font-bold text-cyan-300 border border-cyan-500/30 flex items-center gap-1.5 shadow-sm">
                                <i class="fa-regular fa-image text-cyan-400"></i>
                                <span>Attached Photo</span>
                            </span>
                        </div>
                    <?php else: 
                        $placeholderSrc = BASE_URL . '/assets/images/lost_found/placeholder.svg';
                    ?>
                        <div class="w-full h-44 rounded-2xl overflow-hidden border border-white/10 relative bg-[#070b16] group/ph shadow-md flex items-center justify-center select-none">
                            <img src="<?= $placeholderSrc ?>" alt="No image uploaded" class="w-full h-full object-cover opacity-90 group-hover/ph:opacity-100 group-hover/ph:scale-[1.02] transition-all duration-300" loading="lazy">
                            <span class="absolute bottom-2 right-2 px-2.5 py-1 rounded-lg bg-slate-950/85 backdrop-blur-md text-[10px] font-bold text-slate-300 border border-white/10 flex items-center gap-1.5 shadow-sm">
                                <i class="fa-solid fa-camera-slash text-slate-400"></i>
                                <span>Standard Listing</span>
                            </span>
                        </div>
                    <?php endif; ?>

                    <!-- Item Title -->
                    <h3 class="text-lg font-black text-white group-hover:text-cyan-300 transition-colors leading-snug">
                        <?= htmlspecialchars($it['item_name']) ?>
                    </h3>

                    <p class="text-xs text-slate-300 line-clamp-2 leading-relaxed">
                        <?= htmlspecialchars($it['description']) ?>
                    </p>

                    <!-- Meta Details -->
                    <div class="space-y-1.5 text-xs text-slate-400 bg-white/[0.02] p-3 rounded-2xl border border-white/[0.05]">
                        <p class="flex items-center gap-2 truncate">
                            <i class="fa-solid fa-location-dot text-rose-400 w-4 text-center"></i>
                            <span><?= htmlspecialchars($it['location']) ?></span>
                        </p>
                        <p class="flex items-center gap-2">
                            <i class="fa-regular fa-calendar text-cyan-400 w-4 text-center"></i>
                            <span><?= date('d M Y', strtotime($it['item_date'])) ?></span>
                        </p>
                        <?php if (!$isLost && !empty($it['deposit_location'])): ?>
                            <p class="flex items-center gap-2 text-emerald-400 font-semibold truncate">
                                <i class="fa-solid fa-building-shield w-4 text-center"></i>
                                <span>Custody: <?= htmlspecialchars($it['deposit_location']) ?></span>
                            </p>
                        <?php endif; ?>
                        <?php if (!empty($it['event_title'])): ?>
                            <p class="flex items-center gap-2 text-indigo-300 font-semibold truncate">
                                <i class="fa-solid fa-calendar-check w-4 text-center"></i>
                                <span>Event: <?= htmlspecialchars($it['event_title']) ?></span>
                            </p>
                        <?php endif; ?>
                    </div>

                    <!-- Security Question Prompt (for Found items) -->
                    <?php if (!$isLost && !empty($it['security_question'])): ?>
                        <div class="p-2.5 rounded-xl bg-purple-950/30 border border-purple-500/20 text-[11px] text-purple-200">
                            <strong class="text-purple-300 block mb-0.5"><i class="fa-solid fa-key mr-1"></i> Verification Question:</strong>
                            <span class="text-slate-300"><?= htmlspecialchars($it['security_question']) ?></span>
                        </div>
                    <?php endif; ?>

                </div>

                <!-- Footer Status & Actions -->
                <div class="mt-5 pt-4 border-t border-white/[0.06] flex items-center justify-between gap-2 flex-wrap">
                    <!-- Status Chip -->
                    <div>
                        <?php if ($it['status'] === 'returned'): ?>
                            <span class="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-400">
                                <i class="fa-solid fa-circle-check"></i> Handed Over / Closed
                            </span>
                        <?php elseif ($it['status'] === 'approved'): ?>
                            <span class="inline-flex items-center gap-1 text-[11px] font-bold text-cyan-400">
                                <i class="fa-solid fa-box-archive"></i> Approved (Pickup Ready)
                            </span>
                        <?php elseif ($it['status'] === 'claim_requested'): ?>
                            <span class="inline-flex items-center gap-1 text-[11px] font-bold text-amber-400">
                                <i class="fa-solid fa-hourglass-half"></i> Claim Under Review
                            </span>
                        <?php elseif ($isLost): ?>
                            <span class="inline-flex items-center gap-1 text-[11px] font-bold text-rose-400">
                                <i class="fa-solid fa-magnifying-glass"></i> Searching
                            </span>
                        <?php else: ?>
                            <span class="inline-flex items-center gap-1 text-[11px] font-bold text-slate-400">
                                <i class="fa-solid fa-circle-dot text-cyan-400"></i> Deposited & Live
                            </span>
                        <?php endif; ?>
                    </div>

                    <!-- Contextual Actions -->
                    <div>
                        <?php if ($it['status'] === 'returned'): ?>
                            <span class="text-xs text-slate-500 font-mono">Case Resolved</span>
                        <?php elseif (!$isLost && !$isMine && ($it['status'] === 'reported' || $it['status'] === 'searching')): ?>
                            <button onclick="openClaimModal(<?= $it['id'] ?>, '<?= htmlspecialchars(addslashes($it['item_name'])) ?>', '<?= htmlspecialchars(addslashes($it['deposit_location'] ?: 'Campus Security Desk')) ?>', '<?= htmlspecialchars(addslashes($it['security_question'] ?? 'Please describe identifying details.')) ?>')" 
                                    class="px-3.5 py-1.5 btn-cyan-gradient rounded-xl text-xs font-black uppercase tracking-wider flex items-center gap-1.5 shadow-sm">
                                <i class="fa-solid fa-hand-holding-hand"></i>
                                <span>Claim This</span>
                            </button>
                        <?php elseif ($isClaimedByMe && $it['status'] === 'approved'): ?>
                            <span class="px-3 py-1 rounded-xl bg-cyan-500/20 text-cyan-300 border border-cyan-500/40 text-[11px] font-bold">
                                Ready at <?= htmlspecialchars($it['deposit_location'] ?: 'Desk') ?>
                            </span>
                        <?php elseif ($isClaimedByMe && $it['status'] === 'claim_requested'): ?>
                            <span class="text-[11px] text-amber-400 font-mono">Your Claim is Pending</span>
                        <?php elseif ($isMine && $isLost && $it['status'] !== 'returned'): ?>
                            <form method="POST" action="" onsubmit="return confirm('Did you recover this item? Mark as resolved?');">
                                <input type="hidden" name="item_id" value="<?= $it['id'] ?>">
                                <button type="submit" name="action_mark_recovered" class="px-3 py-1.5 bg-emerald-950/80 hover:bg-emerald-900 text-emerald-300 border border-emerald-500/30 rounded-xl text-xs font-bold flex items-center gap-1">
                                    <i class="fa-solid fa-check"></i>
                                    <span>I Recovered Item</span>
                                </button>
                            </form>
                        <?php elseif ($isMine): ?>
                            <span class="text-[11px] text-slate-400 font-mono">Reported by You</span>
                        <?php else: ?>
                            <span class="text-[11px] text-slate-500 font-mono">Notice Active</span>
                        <?php endif; ?>
                    </div>
                </div>

            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- ==========================================
     MODAL 1: REPORT LOST ITEM
     ========================================== -->
<div id="reportLostModal" class="hidden fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="glass-card max-w-lg w-full p-6 sm:p-7 space-y-4 border border-rose-500/30 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-3 border-b border-white/10">
            <h3 class="text-base font-black text-white flex items-center gap-2">
                <i class="fa-solid fa-magnifying-glass text-rose-400"></i>
                <span>Report a Lost Item</span>
            </h3>
            <button onclick="document.getElementById('reportLostModal').classList.add('hidden')" class="text-slate-400 hover:text-white text-lg">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST" action="" enctype="multipart/form-data" class="space-y-3.5 text-xs">
            <div>
                <label class="block font-bold text-slate-300 mb-1">Item Category *</label>
                <select name="category" required class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white font-semibold">
                    <option value="Electronics">Electronics (Earbuds, Charger, PenDrive, Phone, Laptop)</option>
                    <option value="ID Card & Keys">ID Card & Keys (College ID, Bike Keys, Room Keys)</option>
                    <option value="Books & Notes">Books & Notebooks / Calculator</option>
                    <option value="Bags & Bottles">Bags, Wallets & Water Bottles</option>
                    <option value="Other">Other Personal Belonging</option>
                </select>
            </div>

            <div>
                <label class="block font-bold text-slate-300 mb-1">Item Name *</label>
                <input type="text" name="item_name" required placeholder="e.g. Boat Airdopes 141 (Black Case)" class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white">
            </div>

            <div>
                <label class="block font-bold text-slate-300 mb-1">Detailed Description *</label>
                <textarea name="description" rows="3" required placeholder="Color, brand, identifying marks, stickers, model, serial hint..." class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white"></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Last Seen Location *</label>
                    <input type="text" name="location" required placeholder="e.g. CS Lab 3 / Quadrangle" class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white">
                </div>
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Date Lost *</label>
                    <input type="date" name="item_date" value="<?= date('Y-m-d') ?>" required class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Contact Preference</label>
                    <select name="contact_preference" class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white font-semibold">
                        <option value="Email & Campus Notification">Email & Campus Notification</option>
                        <option value="Student Help Desk">Student Help Desk</option>
                        <option value="Department Coordinator">Department Coordinator</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Attach Item Photo (Max 3MB)</label>
                    <input type="file" name="photo" id="lost_photo_input" accept="image/png, image/jpeg, image/jpg, image/webp" 
                           onchange="previewUploadImage(this, 'lost_preview_box', 'lost_preview_img', 'lost_preview_name', 'lost_preview_size')"
                           class="w-full px-2 py-1.5 bg-slate-900 border border-white/10 rounded-xl text-[11px] text-slate-300 cursor-pointer">
                </div>
            </div>

            <!-- Instant Image Preview Box -->
            <div id="lost_preview_box" class="hidden p-3 rounded-2xl bg-black/60 border border-cyan-500/30 flex items-center justify-between gap-3 shadow-md">
                <div class="flex items-center gap-3">
                    <img id="lost_preview_img" src="" alt="Lost Item Preview" class="w-14 h-14 rounded-xl object-cover border border-white/20">
                    <div class="text-xs">
                        <span class="text-cyan-400 font-bold block text-[10px] uppercase tracking-wider">Image Attached:</span>
                        <p id="lost_preview_name" class="font-bold text-white truncate max-w-[200px]"></p>
                        <p id="lost_preview_size" class="text-slate-400 text-[11px] font-mono"></p>
                    </div>
                </div>
                <button type="button" onclick="clearUploadImage('lost_photo_input', 'lost_preview_box')" class="px-3 py-1.5 bg-rose-500/20 hover:bg-rose-500/30 text-rose-300 border border-rose-500/30 rounded-xl text-xs font-bold transition-colors">
                    <i class="fa-solid fa-trash-can mr-1"></i> Remove
                </button>
            </div>

            <div>
                <label class="block font-bold text-slate-300 mb-1">Related Campus Event (Optional)</label>
                <select name="event_id" class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white">
                    <option value="">-- No specific event --</option>
                    <?php foreach ($eventsList as $el): ?>
                        <option value="<?= $el['id'] ?>"><?= htmlspecialchars($el['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="submit" name="action_report_lost" class="w-full py-3 bg-gradient-to-r from-rose-600 to-amber-600 hover:from-rose-500 hover:to-amber-500 text-white font-extrabold rounded-xl text-xs uppercase tracking-wider shadow-lg transition-all">
                Publish Lost Item Notice
            </button>
        </form>
    </div>
</div>

<!-- ==========================================
     MODAL 2: REPORT FOUND ITEM
     ========================================== -->
<div id="reportFoundModal" class="hidden fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="glass-card max-w-lg w-full p-6 sm:p-7 space-y-4 border border-cyan-500/30 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-3 border-b border-white/10">
            <h3 class="text-base font-black text-white flex items-center gap-2">
                <i class="fa-solid fa-box-open text-cyan-400"></i>
                <span>Report a Found Item</span>
            </h3>
            <button onclick="document.getElementById('reportFoundModal').classList.add('hidden')" class="text-slate-400 hover:text-white text-lg">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST" action="" enctype="multipart/form-data" class="space-y-3.5 text-xs">
            <div>
                <label class="block font-bold text-slate-300 mb-1">Item Category *</label>
                <select name="category" required class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white font-semibold">
                    <option value="Electronics">Electronics (Earbuds, Charger, PenDrive, Phone, Laptop)</option>
                    <option value="ID Card & Keys">ID Card & Keys (College ID, Bike Keys, Room Keys)</option>
                    <option value="Books & Notes">Books & Notebooks / Calculator</option>
                    <option value="Bags & Bottles">Bags, Wallets & Water Bottles</option>
                    <option value="Other">Other Personal Belonging</option>
                </select>
            </div>

            <div>
                <label class="block font-bold text-slate-300 mb-1">Item Name *</label>
                <input type="text" name="item_name" required placeholder="e.g. Wireless Earbuds Charging Case" class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Found Location *</label>
                    <input type="text" name="location" required placeholder="e.g. CS Lab 3 Desk 14" class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white">
                </div>
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Date Found *</label>
                    <input type="date" name="item_date" value="<?= date('Y-m-d') ?>" required class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white">
                </div>
            </div>

            <div>
                <label class="block font-bold text-slate-300 mb-1">Where is the item currently deposited? *</label>
                <input type="text" name="deposit_location" required placeholder="e.g. CS Lab 3 Instructor Desk (Prof. Sharma) / Main Gate Desk" class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white">
                <span class="text-[10px] text-slate-400 mt-0.5 block">Legitimate owners will be directed to this physical desk to collect it.</span>
            </div>

            <div>
                <label class="block font-bold text-cyan-300 mb-1">Verification Security Question for Owner (Recommended)</label>
                <input type="text" name="security_question" placeholder="e.g. What color is the sticker on the back? What is the keychain shape?" class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white">
                <span class="text-[10px] text-slate-400 mt-0.5 block">Owner must answer this during claim review before admin approval.</span>
            </div>

            <div>
                <label class="block font-bold text-slate-300 mb-1">Public Description (Avoid revealing secret identifying details) *</label>
                <textarea name="description" rows="2" required placeholder="General description of what was found..." class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white"></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Attach Found Item Photo (Max 3MB)</label>
                    <input type="file" name="photo" id="found_photo_input" accept="image/png, image/jpeg, image/jpg, image/webp" 
                           onchange="previewUploadImage(this, 'found_preview_box', 'found_preview_img', 'found_preview_name', 'found_preview_size')"
                           class="w-full px-2 py-1.5 bg-slate-900 border border-white/10 rounded-xl text-[11px] text-slate-300 cursor-pointer">
                </div>
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Related Event (Optional)</label>
                    <select name="event_id" class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white">
                        <option value="">-- No specific event --</option>
                        <?php foreach ($eventsList as $el): ?>
                            <option value="<?= $el['id'] ?>"><?= htmlspecialchars($el['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Instant Image Preview Box -->
            <div id="found_preview_box" class="hidden p-3 rounded-2xl bg-black/60 border border-cyan-500/30 flex items-center justify-between gap-3 shadow-md">
                <div class="flex items-center gap-3">
                    <img id="found_preview_img" src="" alt="Found Item Preview" class="w-14 h-14 rounded-xl object-cover border border-white/20">
                    <div class="text-xs">
                        <span class="text-cyan-400 font-bold block text-[10px] uppercase tracking-wider">Image Attached:</span>
                        <p id="found_preview_name" class="font-bold text-white truncate max-w-[200px]"></p>
                        <p id="found_preview_size" class="text-slate-400 text-[11px] font-mono"></p>
                    </div>
                </div>
                <button type="button" onclick="clearUploadImage('found_photo_input', 'found_preview_box')" class="px-3 py-1.5 bg-rose-500/20 hover:bg-rose-500/30 text-rose-300 border border-rose-500/30 rounded-xl text-xs font-bold transition-colors">
                    <i class="fa-solid fa-trash-can mr-1"></i> Remove
                </button>
            </div>

            <button type="submit" name="action_report_found" class="w-full py-3 btn-cyan-gradient font-black rounded-xl text-xs uppercase tracking-wider shadow-lg transition-all">
                Publish Found Item Notice
            </button>
        </form>
    </div>
</div>

<!-- ==========================================
     MODAL 3: SUBMIT OWNERSHIP CLAIM
     ========================================== -->
<div id="claimModal" class="hidden fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="glass-card max-w-md w-full p-6 space-y-4 border border-cyan-500/30">
        <div class="flex items-center justify-between pb-3 border-b border-white/10">
            <h3 class="text-base font-black text-white flex items-center gap-2">
                <i class="fa-solid fa-hand-holding-hand text-cyan-400"></i>
                <span>Ownership Claim Request</span>
            </h3>
            <button onclick="document.getElementById('claimModal').classList.add('hidden')" class="text-slate-400 hover:text-white text-lg">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST" action="" class="space-y-3.5 text-xs">
            <input type="hidden" name="action_claim_item" value="1">
            <input type="hidden" name="item_id" id="claimItemId" value="">

            <div class="bg-black/40 p-3.5 rounded-xl border border-white/10 space-y-1">
                <p class="text-slate-400">Item: <strong class="text-white" id="claimItemName"></strong></p>
                <p class="text-slate-400">Custody Desk: <strong class="text-cyan-300" id="claimDepositLoc"></strong></p>
            </div>

            <div>
                <label class="block font-bold text-cyan-300 mb-1" id="claimQuestionLabel">Verification Question:</label>
                <input type="text" name="claim_answer" required placeholder="Your answer to prove this item is yours..." class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white">
                <span class="text-[10px] text-slate-400 mt-0.5 block">Kept private. Only the administrator reviews this answer.</span>
            </div>

            <div>
                <label class="block font-bold text-slate-300 mb-1">Additional Proof / Identifying Marks (Optional)</label>
                <textarea name="claim_notes" rows="2" placeholder="Scratches, wallpaper, unique sticker, or serial number..." class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white"></textarea>
            </div>

            <div class="p-2.5 rounded-xl bg-cyan-950/40 border border-cyan-500/20 text-[10px] text-cyan-200">
                <i class="fa-solid fa-shield-halved mr-1"></i> Admin Authorization: Once submitted, the administrator will verify your claim. You will receive a notification when it is ready for collection with your Student ID card.
            </div>

            <button type="submit" class="w-full py-3 btn-cyan-gradient font-black rounded-xl text-xs uppercase tracking-wider shadow-lg transition-all">
                Submit Verified Claim
            </button>
        </form>
    </div>
</div>

<!-- ==========================================
     MODAL 4: FULL IMAGE LIGHTBOX
     ========================================== -->
<div id="imageLightboxModal" class="hidden fixed inset-0 z-50 bg-black/90 backdrop-blur-md flex items-center justify-center p-4">
    <div class="relative max-w-2xl w-full bg-[#0c1322] border border-cyan-500/40 rounded-3xl p-5 space-y-4 shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-white/10">
            <div>
                <span id="lightboxCategory" class="px-2.5 py-0.5 rounded-lg text-[10px] font-mono font-black uppercase tracking-wider bg-cyan-500/20 text-cyan-300 border border-cyan-500/30"></span>
                <h3 id="lightboxTitle" class="text-base sm:text-lg font-black text-white mt-1"></h3>
            </div>
            <button onclick="closeImageLightbox()" class="w-9 h-9 rounded-full bg-white/10 hover:bg-white/20 text-slate-300 hover:text-white flex items-center justify-center transition-colors">
                <i class="fa-solid fa-xmark text-base"></i>
            </button>
        </div>
        <div class="w-full max-h-[70vh] flex items-center justify-center overflow-hidden rounded-2xl bg-black/60 border border-white/10 p-2">
            <img id="lightboxImg" src="" alt="Full view" class="max-h-[66vh] w-auto max-w-full object-contain rounded-xl shadow-lg">
        </div>
        <div class="text-right">
            <button onclick="closeImageLightbox()" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-bold rounded-xl transition-colors">
                Close Viewer
            </button>
        </div>
    </div>
</div>

<script>
function previewUploadImage(input, boxId, imgId, nameId, sizeId) {
    const file = input.files && input.files[0];
    const box = document.getElementById(boxId);
    const img = document.getElementById(imgId);
    const nameEl = document.getElementById(nameId);
    const sizeEl = document.getElementById(sizeId);

    if (!file) {
        if (box) box.classList.add('hidden');
        return;
    }

    // Validate size (3MB = 3 * 1024 * 1024)
    if (file.size > 3 * 1024 * 1024) {
        alert('File size exceeds 3MB limit. Please choose a smaller image.');
        input.value = '';
        if (box) box.classList.add('hidden');
        return;
    }

    // Validate type
    const validTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
    if (!validTypes.includes(file.type.toLowerCase())) {
        alert('Invalid file format. Only JPG, PNG, and WebP images are allowed.');
        input.value = '';
        if (box) box.classList.add('hidden');
        return;
    }

    const reader = new FileReader();
    reader.onload = function(e) {
        if (img) img.src = e.target.result;
        if (nameEl) nameEl.textContent = file.name;
        if (sizeEl) sizeEl.textContent = (file.size / 1024).toFixed(1) + ' KB';
        if (box) box.classList.remove('hidden');
    };
    reader.readAsDataURL(file);
}

function clearUploadImage(inputId, boxId) {
    const input = document.getElementById(inputId);
    const box = document.getElementById(boxId);
    if (input) input.value = '';
    if (box) box.classList.add('hidden');
}

function openImageLightbox(src, title, category) {
    const modal = document.getElementById('imageLightboxModal');
    const img = document.getElementById('lightboxImg');
    const titleEl = document.getElementById('lightboxTitle');
    const catEl = document.getElementById('lightboxCategory');
    if (!modal || !img) return;

    img.src = src;
    if (titleEl) titleEl.textContent = title || 'Item Photo';
    if (catEl) catEl.textContent = category || 'Lost & Found';
    modal.classList.remove('hidden');
}

function closeImageLightbox() {
    const modal = document.getElementById('imageLightboxModal');
    if (modal) modal.classList.add('hidden');
}

function openClaimModal(id, name, depositLoc, question) {
    document.getElementById('claimItemId').value = id;
    document.getElementById('claimItemName').innerText = name;
    document.getElementById('claimDepositLoc').innerText = depositLoc || 'Campus Security Desk';
    document.getElementById('claimQuestionLabel').innerText = 'Verification Question: ' + (question || 'Please describe identifying details.');
    document.getElementById('claimModal').classList.remove('hidden');
}

// Close modals when clicking outside
document.querySelectorAll('[id$="Modal"]').forEach(m => {
    m.addEventListener('click', function(e) {
        if (e.target === this) this.classList.add('hidden');
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
