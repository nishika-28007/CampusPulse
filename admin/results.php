<?php
// admin/results.php - Multi-Round Score Entry & Progression Hub (Updated: 26 Oct 2026)
require_once __DIR__ . '/../config/db.php';
checkAdminAuth();

// ----------------------------------------------------
// POST ACTION HANDLERS (Add Round, Toggle Publish, Delete Round)
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // Action A: Add New Competition Round
    if ($action === 'add_round') {
        $eventId      = intval($_POST['event_id'] ?? 0);
        $roundName    = sanitize($_POST['round_name'] ?? '');
        $roundNumber  = intval($_POST['round_number'] ?? 1);
        $passingScore = floatval($_POST['passing_score'] ?? 50.0);
        $description  = sanitize($_POST['description'] ?? '');

        if ($eventId > 0 && !empty($roundName)) {
            $stmt = $pdo->prepare("
                INSERT INTO event_rounds (event_id, round_name, round_number, passing_score, description, is_published)
                VALUES (?, ?, ?, ?, ?, 0)
            ");
            $stmt->execute([$eventId, $roundName, $roundNumber, $passingScore, $description]);
            setFlash('success', "New stage '$roundName' added successfully.");
        } else {
            setFlash('error', 'Event selection and round name are required.');
        }
        redirect(BASE_URL . '/admin/results.php');
    }

    // Action B: Toggle Round Publication (Publish / Unpublish)
    if ($action === 'toggle_publish') {
        $roundId = intval($_POST['round_id'] ?? 0);
        if ($roundId > 0) {
            $curr = (int)$pdo->query("SELECT is_published FROM event_rounds WHERE id = $roundId")->fetchColumn();
            $newPub = $curr ? 0 : 1;
            $pdo->prepare("UPDATE event_rounds SET is_published = ? WHERE id = ?")->execute([$newPub, $roundId]);
            $msg = $newPub ? "Round results published live to student portals!" : "Round results unpublished to draft mode.";
            setFlash('success', $msg);
        }
        redirect(BASE_URL . '/admin/results.php');
    }

    // Action C: Delete Round Safely
    if ($action === 'delete_round') {
        $roundId = intval($_POST['round_id'] ?? 0);
        if ($roundId > 0) {
            // Check if scores exist
            $scoreCount = (int)$pdo->query("SELECT COUNT(*) FROM competition_qualifications WHERE round_id = $roundId")->fetchColumn();
            if ($scoreCount > 0) {
                setFlash('error', "Cannot delete round! It already contains $scoreCount evaluated participant score(s). Clear scores first.");
            } else {
                $pdo->prepare("DELETE FROM event_rounds WHERE id = ?")->execute([$roundId]);
                setFlash('success', 'Competition round removed successfully.');
            }
        }
        redirect(BASE_URL . '/admin/results.php');
    }
}


$pageTitle = 'Multi-Round Results Hub';

// Fetch all competition events that have rounds configured
try {
    $eventsWithRounds = $pdo->query("
        SELECT DISTINCT e.id, e.title, e.event_type, e.status,
               e.winner_first_id, e.winner_second_id, e.winner_third_id,
               c.club_name,
               COUNT(DISTINCT er.id) AS total_rounds,
               SUM(CASE WHEN er.is_published = 1 THEN 1 ELSE 0 END) AS published_rounds,
               COUNT(DISTINCT reg.id) AS total_participants
        FROM event_rounds er
        JOIN events e ON er.event_id = e.id
        JOIN clubs c ON e.club_id = c.id
        LEFT JOIN event_registrations reg ON reg.event_id = e.id
        GROUP BY e.id
        ORDER BY e.id DESC
    ")->fetchAll();
} catch (Exception $e) {
    $eventsWithRounds = [];
}

// Fetch all rounds with their qualification statistics
try {
    $allRounds = $pdo->query("
        SELECT er.*,
               e.title AS event_title, e.id AS event_id,
               COUNT(DISTINCT cq.id) AS scored_count,
               SUM(CASE WHEN cq.status IN ('qualified','winner','runner_up') THEN 1 ELSE 0 END) AS qualified_count,
               SUM(CASE WHEN cq.status = 'eliminated' THEN 1 ELSE 0 END) AS eliminated_count
        FROM event_rounds er
        JOIN events e ON er.event_id = e.id
        LEFT JOIN competition_qualifications cq ON cq.round_id = er.id
        GROUP BY er.id
        ORDER BY er.event_id DESC, er.round_number ASC
    ")->fetchAll();
} catch (Exception $e) {
    $allRounds = [];
}

// Build round lookup keyed by event_id
$roundsByEvent = [];
foreach ($allRounds as $rnd) {
    $roundsByEvent[$rnd['event_id']][] = $rnd;
}

// Summary metrics
$totalRounds      = count($allRounds);
$publishedRounds  = array_reduce($allRounds, fn($c, $r) => $c + (int)$r['is_published'], 0);
$totalQualified   = array_reduce($allRounds, fn($c, $r) => $c + (int)$r['qualified_count'], 0);
$totalEliminated  = array_reduce($allRounds, fn($c, $r) => $c + (int)$r['eliminated_count'], 0);

include_once __DIR__ . '/../includes/admin_header.php';
?>

<div class="space-y-8">

    <!-- HERO BANNER -->
    <div class="bg-[#0c1224] p-6 sm:p-8 rounded-3xl border border-white/10 flex flex-col md:flex-row md:items-center justify-between gap-6">
        <div class="space-y-1.5">
            <div class="flex items-center gap-2">
                <span class="px-3 py-1 rounded-full text-xs font-mono font-bold bg-amber-500/10 text-amber-400 border border-amber-500/30 uppercase">
                    <i class="fa-solid fa-trophy me-1"></i> Evaluation Hub
                </span>
                <span class="text-xs text-slate-400 font-mono">Multi-Round Results &amp; Score Progression</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-black text-white font-heading tracking-tight">Multi-Round Progression &amp; Results</h1>
            <p class="text-xs sm:text-sm text-slate-400 leading-relaxed">Score evaluation dashboard, qualification status, and official round result publication controls. Open any event workspace to enter or update scores.</p>
        </div>
        <div class="flex items-center gap-3 shrink-0">
            <button onclick="document.getElementById('add-round-modal').classList.remove('hidden')" class="px-5 py-3 rounded-xl bg-gradient-to-r from-purple-600 via-indigo-600 to-violet-600 text-white font-bold text-xs shadow-lg shadow-purple-600/25 flex items-center gap-2 hover:from-purple-500 hover:to-indigo-500 transition-all cursor-pointer">
                <i class="fa-solid fa-plus-circle"></i>
                <span>Add Round</span>
            </button>
            <a href="<?= BASE_URL ?>/admin/events.php" class="px-4 py-3 rounded-xl bg-white/5 hover:bg-white/10 text-slate-200 border border-white/10 text-xs font-bold flex items-center gap-2 transition-all">
                <i class="fa-solid fa-calendar-days text-purple-400"></i>
                <span>Events</span>
            </a>
        </div>
    </div>

    <!-- SUMMARY METRIC CARDS -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <div class="p-5 rounded-2xl bg-[#0c1224] border border-white/10 space-y-1.5">
            <div class="text-[10px] text-slate-400 font-mono uppercase font-bold">Total Stages</div>
            <div class="text-3xl font-black text-purple-300 font-mono"><?= $totalRounds ?></div>
            <div class="text-[11px] text-slate-500">Configured Rounds</div>
        </div>
        <div class="p-5 rounded-2xl bg-[#0c1224] border border-white/10 space-y-1.5">
            <div class="text-[10px] text-slate-400 font-mono uppercase font-bold">Published</div>
            <div class="text-3xl font-black text-emerald-400 font-mono"><?= $publishedRounds ?></div>
            <div class="text-[11px] text-emerald-400/70">Results Live</div>
        </div>
        <div class="p-5 rounded-2xl bg-[#0c1224] border border-white/10 space-y-1.5">
            <div class="text-[10px] text-slate-400 font-mono uppercase font-bold">Qualified</div>
            <div class="text-3xl font-black text-amber-400 font-mono"><?= $totalQualified ?></div>
            <div class="text-[11px] text-amber-400/70">Advancing</div>
        </div>
        <div class="p-5 rounded-2xl bg-[#0c1224] border border-white/10 space-y-1.5">
            <div class="text-[10px] text-slate-400 font-mono uppercase font-bold">Eliminated</div>
            <div class="text-3xl font-black text-rose-400 font-mono"><?= $totalEliminated ?></div>
            <div class="text-[11px] text-rose-400/70">Knocked Out</div>
        </div>
    </div>

    <!-- PER-EVENT RESULTS SECTIONS -->
    <?php if (empty($eventsWithRounds)): ?>
        <div class="p-10 rounded-3xl bg-[#0c1224] border border-white/10 text-center space-y-2">
            <i class="fa-solid fa-trophy text-4xl text-slate-700"></i>
            <p class="text-slate-500 text-sm">No multi-round stages created yet.</p>
            <p class="text-slate-600 text-xs">Open an event workspace and go to the <strong>Multi-Rounds</strong> tab to create Stage rounds.</p>
        </div>
    <?php else: ?>
        <?php foreach ($eventsWithRounds as $ev):
            $evRounds = $roundsByEvent[$ev['id']] ?? [];
        ?>
        <div class="bg-[#0c1224] rounded-3xl border border-white/10 overflow-hidden">

            <!-- Event Header -->
            <div class="p-5 sm:p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-white/10 bg-[#070b16]">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-purple-500/10 text-purple-300 border border-purple-500/30 uppercase">
                            <?= htmlspecialchars($ev['event_type']) ?>
                        </span>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold <?= $ev['status'] === 'completed' ? 'bg-slate-500/20 text-slate-300 border border-slate-500/30' : 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' ?>">
                            <?= ucfirst($ev['status']) ?>
                        </span>
                        <span class="text-[10px] text-slate-500 font-mono"><?= (int)$ev['total_rounds'] ?> Stage(s) &bull; <?= (int)$ev['published_rounds'] ?> Published</span>
                    </div>
                    <h2 class="text-base sm:text-lg font-black text-white font-heading"><?= htmlspecialchars($ev['title']) ?></h2>
                    <div class="text-[11px] text-slate-400 font-mono"><?= htmlspecialchars($ev['club_name']) ?> &bull; <?= (int)$ev['total_participants'] ?> Registered Participants</div>
                </div>
                <a href="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= (int)$ev['id'] ?>&tab=rounds"
                   class="shrink-0 px-4 py-2.5 rounded-xl bg-gradient-to-r from-purple-600 via-indigo-600 to-violet-600 text-white font-bold text-xs shadow-lg shadow-purple-600/25 flex items-center gap-2 hover:from-purple-500 hover:to-indigo-500 transition-all">
                    <i class="fa-solid fa-pen-ruler"></i>
                    <span>Open Score Sheet</span>
                </a>
            </div>

            <!-- Rounds Breakdown -->
            <?php if (empty($evRounds)): ?>
                <div class="p-6 text-center text-slate-600 text-xs">No stages configured for this event.</div>
            <?php else: ?>
                <div class="divide-y divide-white/5">
                    <?php foreach ($evRounds as $rnd):
                        // Fetch participants with their scores for this round
                        $scoreStmt = $pdo->prepare("
                            SELECT er.id AS reg_id, u.full_name, u.roll_number, u.department,
                                   cq.score, cq.feedback, cq.status AS qual_status
                            FROM event_registrations er
                            JOIN users u ON er.user_id = u.id
                            LEFT JOIN competition_qualifications cq ON cq.registration_id = er.id AND cq.round_id = ?
                            WHERE er.event_id = ?
                            ORDER BY COALESCE(cq.score, -1) DESC
                        ");
                        $scoreStmt->execute([$rnd['id'], $ev['id']]);
                        $participants = $scoreStmt->fetchAll();
                    ?>
                    <div class="p-5 sm:p-6 space-y-4">
                        <!-- Round Header -->
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="flex items-center gap-3 flex-wrap">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-purple-500/10 text-purple-300 border border-purple-500/30">
                                    STAGE #<?= $rnd['round_number'] ?>
                                </span>
                                <h3 class="text-sm font-bold text-white font-heading"><?= htmlspecialchars($rnd['round_name']) ?></h3>
                                <?php if ($rnd['is_published']): ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                                        <i class="fa-solid fa-circle-check text-[9px]"></i> Published
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-amber-500/20 text-amber-300 border border-amber-500/30">
                                        <i class="fa-regular fa-clock text-[9px]"></i> Pending Evaluation
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="flex items-center gap-3 text-[11px] font-mono text-slate-400">
                                <span><i class="fa-solid fa-location-dot text-purple-400"></i> <?= htmlspecialchars($rnd["venue"]) ?></span>
                                <span><i class="fa-solid fa-bullseye text-purple-400"></i> Pass: <strong class="text-purple-300"><?= $rnd['passing_score'] ?> / <?= $rnd['max_score'] ?></strong></span>
                            </div>
                        </div>

                        <!-- Participant Score Table -->
                        <?php if (empty($participants)): ?>
                            <p class="text-xs text-slate-600 text-center py-2">No registrations found.</p>
                        <?php else: ?>
                        <div class="admin-table-card m-0" data-page-size="8">
                            <div class="admin-table-wrapper">
                                <table class="admin-table">
                                    <thead>
                                        <tr>
                                            <th class="w-[28%] min-w-[180px]">Participant</th>
                                            <th class="w-[18%] min-w-[120px]">Roll No</th>
                                            <th class="w-[16%] min-w-[110px] text-center">Score</th>
                                            <th class="w-[18%] min-w-[130px] text-center">Status</th>
                                            <th class="w-[20%] min-w-[150px]">Feedback</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($participants as $p):
                                            $hasScore = $p['qual_status'] !== null;
                                            $isPassed = in_array($p['qual_status'], ['qualified', 'winner', 'runner_up']);
                                            $isEliminated = $p['qual_status'] === 'eliminated';
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="flex items-center gap-2">
                                                    <div class="w-7 h-7 rounded-lg bg-[#141538] border border-purple-500/40 flex items-center justify-center shrink-0">
                                                        <i class="fa-solid fa-user text-[10px] text-purple-300"></i>
                                                    </div>
                                                    <strong class="text-white capitalize text-xs"><?= htmlspecialchars($p['full_name']) ?></strong>
                                                </div>
                                            </td>
                                            <td class="font-mono text-purple-300 text-xs font-bold"><?= htmlspecialchars($p['roll_number'] ?? '—') ?></td>
                                            <td class="text-center font-mono">
                                                <?php if ($hasScore): ?>
                                                    <span class="pass-pin-badge <?= $isPassed ? 'bg-emerald-950/60 border-emerald-500/40 text-emerald-300' : 'bg-rose-950/60 border-rose-500/40 text-rose-300' ?>">
                                                        <?= $p['score'] ?> / <?= $rnd['max_score'] ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="text-slate-500 font-mono text-xs">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <?php if (!$hasScore): ?>
                                                    <span class="status-badge-pending">Not Scored</span>
                                                <?php elseif ($isPassed): ?>
                                                    <span class="status-badge-approved">
                                                        <i class="fa-solid fa-check text-[9px]"></i>
                                                        <?= $p['qual_status'] === 'winner' ? 'Winner' : ($p['qual_status'] === 'runner_up' ? 'Runner-Up' : 'Qualified') ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="status-badge-cancelled">
                                                        <i class="fa-solid fa-xmark text-[9px]"></i> Eliminated
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-slate-300 text-xs max-w-xs truncate font-medium">
                                                <?= $p['feedback'] ? htmlspecialchars($p['feedback']) : '<span class="text-slate-500">—</span>' ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <div class="admin-table-footer-bar">
                                <div>
                                    Showing <strong class="text-white font-bold"><?= count($participants) === 0 ? 0 : 1 ?></strong> to <strong class="text-white font-bold"><?= min(count($participants), 8) ?></strong> of <strong class="text-purple-300 font-bold"><?= count($participants) ?></strong> entries
                                </div>
                                <div class="flex items-center gap-1.5 admin-pagination-container">
                                    <button type="button" class="admin-pagination-btn disabled" title="Previous Page" disabled>&lsaquo;</button>
                                    <button type="button" class="admin-pagination-btn active">1</button>
                                    <button type="button" class="admin-pagination-btn <?= count($participants) > 8 ? '' : 'disabled' ?>" title="Page 2" <?= count($participants) > 8 ? '' : 'disabled' ?>>2</button>
                                    <button type="button" class="admin-pagination-btn <?= count($participants) > 8 ? '' : 'disabled' ?>" title="Next Page" <?= count($participants) > 8 ? '' : 'disabled' ?>>&rsaquo;</button>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- Qualification summary for this round -->
                        <?php if ($hasScore ?? false || (int)$rnd['scored_count'] > 0): ?>
                        <div class="flex items-center gap-3 text-[11px] font-mono pt-1">
                            <span class="text-emerald-400 font-bold"><?= (int)$rnd['qualified_count'] ?> Qualified</span>
                            <span class="text-rose-400 font-bold"><?= (int)$rnd['eliminated_count'] ?> Eliminated</span>
                            <?php if (!$rnd['is_published']): ?>
                                <a href="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= (int)$ev['id'] ?>&tab=rounds" class="ml-auto text-amber-400 hover:text-amber-300 font-bold transition-colors">
                                    <i class="fa-solid fa-arrow-up-right-from-square text-[10px] me-1"></i>Publish Results â†’
                                </a>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        </div>
        <?php endforeach; ?>
    <?php endif; ?>

</div>


<!-- ADD ROUND MODAL (Purple/Indigo Theme) -->
<div id="add-round-modal" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-md hidden flex items-center justify-center p-4">
    <div class="max-w-lg w-full bg-[#0e1124] p-8 rounded-3xl border border-purple-500/30 relative space-y-5 shadow-2xl">
        <button onclick="document.getElementById('add-round-modal').classList.add('hidden')" class="absolute top-5 right-5 text-slate-400 hover:text-white text-lg">✕</button>
        <div class="space-y-1">
            <h3 class="text-xl font-bold text-white font-heading flex items-center gap-2">
                <i class="fa-solid fa-trophy text-amber-400"></i> Add Competition Round
            </h3>
            <p class="text-xs text-slate-400">Configure a preliminary, quarter-final, semi-final, or grand finale round.</p>
        </div>

        <form action="<?= BASE_URL ?>/admin/results.php" method="POST" class="space-y-4">
            <input type="hidden" name="action" value="add_round">

            <div>
                <label class="block text-xs font-mono font-bold text-slate-400 uppercase tracking-wider mb-1.5">Competition Event *</label>
                <select name="event_id" required class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-500">
                    <option value="">Select Event...</option>
                    <?php 
                    $allCompEvents = $pdo->query("SELECT id, title FROM events WHERE is_deleted = 0 ORDER BY id DESC")->fetchAll();
                    foreach ($allCompEvents as $ev): ?>
                        <option value="<?= $ev['id'] ?>"><?= htmlspecialchars($ev['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-mono font-bold text-slate-400 uppercase tracking-wider mb-1.5">Round Number *</label>
                    <input type="number" name="round_number" value="1" min="1" max="10" required 
                           class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-500">
                </div>
                <div>
                    <label class="block text-xs font-mono font-bold text-slate-400 uppercase tracking-wider mb-1.5">Passing Score (Cutoff)</label>
                    <input type="number" name="passing_score" value="50" step="0.5" min="0" max="100" 
                           class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-500">
                </div>
            </div>

            <div>
                <label class="block text-xs font-mono font-bold text-slate-400 uppercase tracking-wider mb-1.5">Round Title / Stage Name *</label>
                <input type="text" name="round_name" placeholder="e.g. Round 1: Online Coding Aptitude" required 
                       class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-500">
            </div>

            <div>
                <label class="block text-xs font-mono font-bold text-slate-400 uppercase tracking-wider mb-1.5">Evaluation Criteria / Description</label>
                <textarea name="description" rows="3" placeholder="Describe instructions, evaluation rubric, or qualifications criteria..." 
                          class="w-full px-4 py-2.5 rounded-xl bg-[#070914] border border-white/10 text-white text-xs focus:outline-none focus:border-purple-500"></textarea>
            </div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <button type="button" onclick="document.getElementById('add-round-modal').classList.add('hidden')" class="px-4 py-2.5 rounded-xl bg-white/5 hover:bg-white/10 text-slate-300 text-xs font-bold">
                    Cancel
                </button>
                <button type="submit" class="px-6 py-2.5 rounded-xl bg-gradient-to-r from-purple-600 via-indigo-600 to-violet-600 text-white text-xs font-bold shadow-lg shadow-purple-600/25">
                    Save Round
                </button>
            </div>
        </form>
    </div>
</div>

<?php include_once __DIR__ . '/../includes/admin_footer.php'; ?>
