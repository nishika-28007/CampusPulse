<?php
// admin/certificates.php - Automatic Certificate Generation & Digital Credentials Hub
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/certificate_helper.php';
checkAdminAuth();

$pageTitle = 'Certificates & Credentials Hub';

// Handle Action: Release Certificates for an Event
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'release_certificates') {
    $eventId = intval($_POST['event_id'] ?? 0);

    if ($eventId > 0) {
        $evStmt = $pdo->prepare("SELECT id, title, event_type FROM events WHERE id = ?");
        $evStmt->execute([$eventId]);
        $eventInfo = $evStmt->fetch();

        if ($eventInfo) {
            // Automatically generate Winner, Runner-Up, and Participation certificates
            $issuedCount = generateEventCertificates($pdo, $eventId);

            if ($issuedCount > 0) {
                setFlash('success', "Certificates successfully generated & released for '{$eventInfo['title']}'! Issued {$issuedCount} credential(s) and notified eligible students.");
            } else {
                setFlash('info', "Certificate release enabled for '{$eventInfo['title']}', but 0 verified checked-in attendees were found to issue credentials.");
            }
        } else {
            setFlash('error', 'Selected event was not found.');
        }
    } else {
        setFlash('error', 'Invalid event selected for certificate release.');
    }

    redirect(BASE_URL . '/admin/certificates.php');
}

// Filters for Events Catalog
$search = sanitize($_GET['search'] ?? '');
$typeFilter = sanitize($_GET['type'] ?? '');

$sql = "
    SELECT e.*, c.club_name, 
           COUNT(er.id) as total_attendees,
           SUM(CASE WHEN er.certificate_issued = 1 THEN 1 ELSE 0 END) as issued_count
    FROM events e 
    JOIN clubs c ON e.club_id = c.id 
    LEFT JOIN event_registrations er ON er.event_id = e.id AND er.status = 'checked_in'
    WHERE 1=1
";
$params = [];

if (!empty($search)) {
    $sql .= " AND (e.title LIKE ? OR c.club_name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($typeFilter)) {
    $sql .= " AND e.event_type = ?";
    $params[] = $typeFilter;
}

$sql .= " GROUP BY e.id ORDER BY e.id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$eventsList = $stmt->fetchAll();

// Metrics calculations for Events
$totalEventsCount = count($eventsList);
$releasedCount    = 0;
$pendingCount     = 0;
foreach ($eventsList as $ev) {
    if ($ev['certificates_released']) $releasedCount++;
    else $pendingCount++;
}

// Metrics calculations for Issued Certificates
$certCountsStmt = $pdo->query("SELECT certificate_type, COUNT(*) as cnt FROM certificates WHERE is_revoked = 0 GROUP BY certificate_type");
$certCounts = $certCountsStmt->fetchAll(PDO::FETCH_KEY_PAIR);
$totalIssuedCerts = array_sum($certCounts);
$winnerCertsCount = intval($certCounts['winner'] ?? 0);
$runnerUpCertsCount = intval($certCounts['runner_up'] ?? 0);
$participationCertsCount = intval($certCounts['participation'] ?? 0);

// Filters for All Issued Certificates Table
$certSearch = sanitize($_GET['cert_search'] ?? '');
$certTypeFilter = sanitize($_GET['cert_type'] ?? '');
$certEventFilter = intval($_GET['cert_event'] ?? 0);

$certListSql = "
    SELECT c.*, e.event_date, e.event_type, u.roll_number, u.department, cl.club_name
    FROM certificates c
    JOIN events e ON c.event_id = e.id
    JOIN users u ON c.user_id = u.id
    LEFT JOIN clubs cl ON e.club_id = cl.id
    WHERE 1=1
";
$certParams = [];

if (!empty($certSearch)) {
    $certListSql .= " AND (c.certificate_code LIKE ? OR c.recipient_name LIKE ? OR u.roll_number LIKE ?)";
    $certParams[] = "%$certSearch%";
    $certParams[] = "%$certSearch%";
    $certParams[] = "%$certSearch%";
}

if (!empty($certTypeFilter) && in_array($certTypeFilter, ['winner', 'runner_up', 'participation'])) {
    $certListSql .= " AND c.certificate_type = ?";
    $certParams[] = $certTypeFilter;
}

if ($certEventFilter > 0) {
    $certListSql .= " AND c.event_id = ?";
    $certParams[] = $certEventFilter;
}

$certListSql .= " ORDER BY c.id DESC LIMIT 100";
$certListStmt = $pdo->prepare($certListSql);
$certListStmt->execute($certParams);
$issuedCertificatesList = $certListStmt->fetchAll();

include_once __DIR__ . '/../includes/admin_header.php';
?>

<style>
/* CampusPulse Premium Admin Overview — Purple & Midnight Theme */
:root {
    --cp-indigo-950: #090a18;
    --cp-indigo-900: #0f122c;
    --cp-purple-card: #131432;
    --cp-purple-border: rgba(168, 85, 247, 0.22);
    --cp-purple-border-hover: rgba(216, 180, 254, 0.55);
    --cp-purple-glow: rgba(147, 51, 234, 0.18);
    --cp-accent-purple: #a855f7;
    --cp-accent-violet: #c084fc;
    --cp-accent-indigo: #818cf8;
}

.cert-page {
    position: relative;
    isolation: isolate;
}

/* Background Atmosphere */
.cert-page:before {
    content: "";
    position: fixed;
    inset: 0;
    z-index: -1;
    pointer-events: none;
    background: 
        radial-gradient(circle at 12% 10%, rgba(147, 51, 234, 0.14) 0%, transparent 45%),
        radial-gradient(circle at 88% 18%, rgba(99, 102, 241, 0.12) 0%, transparent 42%),
        radial-gradient(circle at 50% 80%, rgba(168, 85, 247, 0.08) 0%, transparent 50%),
        linear-gradient(180deg, #080916 0%, #0d0f26 40%, #090b1c 70%, #060712 100%);
    background-attachment: fixed;
}

/* Cards & Hero */
.cert-card {
    background: linear-gradient(145deg, rgba(20, 22, 48, 0.94) 0%, rgba(13, 15, 34, 0.98) 100%);
    border: 1px solid var(--cp-purple-border);
    border-radius: 1.5rem;
    box-shadow: 0 10px 30px -8px rgba(0, 0, 0, 0.6), 0 0 20px -3px var(--cp-purple-glow);
    transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease;
}
.cert-card:hover {
    border-color: var(--cp-purple-border-hover);
    box-shadow: 0 16px 40px -10px rgba(0, 0, 0, 0.7), 0 0 25px 2px rgba(168, 85, 247, 0.25);
}

.cert-hero {
    background: linear-gradient(135deg, rgba(35, 22, 70, 0.9) 0%, rgba(18, 19, 44, 0.96) 50%, rgba(10, 11, 26, 0.99) 100%);
    border: 1px solid rgba(168, 85, 247, 0.32);
    border-radius: 1.5rem;
    box-shadow: 0 20px 50px -10px rgba(0, 0, 0, 0.65), 0 0 35px -5px rgba(147, 51, 234, 0.22);
}

/* Table Wrapper & Animations */
.cert-table-wrapper {
    background: #070814;
    border: 1px solid var(--cp-purple-border);
    border-radius: 1.5rem;
    overflow: hidden;
    box-shadow: 0 14px 45px -8px rgba(0, 0, 0, 0.75), 0 0 25px -4px rgba(147, 51, 234, 0.15);
}

.cert-table thead th {
    background: #090a1c;
    color: #d8b4fe;
    letter-spacing: 0.08em;
    font-size: 0.7rem;
    font-weight: 800;
    text-transform: uppercase;
    border-bottom: 1px solid rgba(168, 85, 247, 0.25);
}

.cert-table tbody tr {
    background: #070814;
    border-bottom: 1px solid rgba(255, 255, 255, 0.06);
    transition: all 0.22s cubic-bezier(0.16, 1, 0.3, 1);
}

.cert-table tbody tr:nth-child(even) {
    background: #0a0b1c;
}

.cert-table tbody tr:hover {
    background: rgba(168, 85, 247, 0.09) !important;
    box-shadow: inset 4px 0 0 #a855f7;
}

.cert-table tbody td {
    vertical-align: middle;
}

/* Action Button Styles */
.btn-release-action {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: #ffffff;
    font-weight: 900;
    font-size: 0.75rem;
    padding: 0.5rem 1rem;
    border-radius: 0.75rem;
    border: 1px solid rgba(110, 231, 183, 0.45);
    box-shadow: 0 4px 15px rgba(16, 185, 129, 0.25);
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    cursor: pointer;
    transition: all 0.22s cubic-bezier(0.16, 1, 0.3, 1);
    outline: none;
}

.btn-release-action:hover {
    background: linear-gradient(135deg, #34d399 0%, #059669 100%);
    border-color: rgba(167, 243, 208, 0.85);
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(16, 185, 129, 0.45);
    color: #06110d;
}

.btn-sync-action {
    background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);
    color: #ffffff;
    font-weight: 900;
    font-size: 0.75rem;
    padding: 0.5rem 0.95rem;
    border-radius: 0.75rem;
    border: 1px solid rgba(165, 180, 252, 0.45);
    box-shadow: 0 4px 15px rgba(99, 102, 241, 0.25);
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    cursor: pointer;
    transition: all 0.22s cubic-bezier(0.16, 1, 0.3, 1);
    outline: none;
}

.btn-sync-action:hover {
    background: linear-gradient(135deg, #818cf8 0%, #4338ca 100%);
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(99, 102, 241, 0.45);
}

.btn-view-attendees {
    background: rgba(168, 85, 247, 0.16);
    color: #e9d5ff;
    font-weight: 800;
    font-size: 0.75rem;
    padding: 0.45rem 0.85rem;
    border-radius: 0.75rem;
    border: 1px solid rgba(168, 85, 247, 0.4);
    box-shadow: 0 2px 10px rgba(147, 51, 234, 0.18);
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    transition: all 0.22s cubic-bezier(0.16, 1, 0.3, 1);
}

.btn-view-attendees:hover {
    background: linear-gradient(135deg, #a855f7 0%, #7c3aed 100%);
    color: #ffffff;
    border-color: rgba(216, 180, 254, 0.8);
    transform: translateY(-2px);
}
</style>

<div class="cert-page space-y-8">
    
    <!-- Top Hero Banner with Purple Horizon -->
    <div class="cert-hero p-6 sm:p-8 flex flex-col md:flex-row md:items-center justify-between gap-6 relative overflow-hidden">
        <div class="space-y-1.5 relative z-10">
            <div class="flex items-center gap-2 mb-1">
                <span class="px-2.5 py-0.5 rounded-lg text-[10px] font-mono font-black uppercase tracking-wider bg-purple-500/20 text-purple-300 border border-purple-500/30">
                    <i class="fa-solid fa-stamp text-purple-400"></i> Automatic Accreditation Engine
                </span>
                <span class="text-xs text-purple-300/80 font-semibold">&bull; 3 Distinct Credential Designs</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-black text-white font-heading tracking-tight flex items-center gap-3">
                <i class="fa-solid fa-award text-purple-400"></i>
                <span>Automatic Certificate Generation & Verification</span>
            </h1>
            <p class="text-xs sm:text-sm text-slate-300 max-w-2xl leading-relaxed">
                Automatically issues <strong>Winner (1st Place)</strong>, <strong>Runner-Up (2nd Place)</strong>, and <strong>Participation</strong> certificates from event results, complete with cryptographically verifiable codes and student portal notifications.
            </p>
        </div>

        <!-- Metric Badges Row -->
        <div class="flex items-center gap-3 shrink-0 relative z-10 flex-wrap">
            <div class="px-4 py-3 rounded-2xl bg-[#090a1c] border border-purple-500/30 text-center min-w-[95px] shadow-sm">
                <div class="text-xl font-black text-purple-300 font-mono"><?= $totalIssuedCerts ?></div>
                <div class="text-[10px] text-slate-400 uppercase font-mono tracking-wider font-semibold">Total Issued</div>
            </div>
            <div class="px-4 py-3 rounded-2xl bg-[#090a1c] border border-amber-500/30 text-center min-w-[95px] shadow-sm">
                <div class="text-xl font-black text-amber-400 font-mono"><?= $winnerCertsCount ?></div>
                <div class="text-[10px] text-slate-400 uppercase font-mono tracking-wider font-semibold">🏆 Winners</div>
            </div>
            <div class="px-4 py-3 rounded-2xl bg-[#090a1c] border border-slate-400/30 text-center min-w-[95px] shadow-sm">
                <div class="text-xl font-black text-slate-300 font-mono"><?= $runnerUpCertsCount ?></div>
                <div class="text-[10px] text-slate-400 uppercase font-mono tracking-wider font-semibold">🥈 Runner-Up</div>
            </div>
            <div class="px-4 py-3 rounded-2xl bg-[#090a1c] border border-indigo-500/30 text-center min-w-[95px] shadow-sm">
                <div class="text-xl font-black text-indigo-300 font-mono"><?= $participationCertsCount ?></div>
                <div class="text-[10px] text-slate-400 uppercase font-mono tracking-wider font-semibold">🎓 Participation</div>
            </div>
        </div>
    </div>

    <!-- SECTION 1: EVENT CERTIFICATE RELEASE WORKSPACE -->
    <div class="space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-lg font-black text-white flex items-center gap-2">
                    <i class="fa-solid fa-calendar-check text-purple-400"></i>
                    <span>Events Release Manager</span>
                </h2>
                <p class="text-xs text-slate-400">Release certificates for completed workshops, competitions, and symposiums.</p>
            </div>
            <a href="<?= BASE_URL ?>/verify_certificate.php" target="_blank" class="px-3.5 py-2 rounded-xl bg-purple-500/15 hover:bg-purple-500/25 text-purple-200 border border-purple-500/30 text-xs font-bold transition-all flex items-center gap-2">
                <i class="fa-solid fa-shield-halved text-purple-400"></i>
                <span>Open Public Verifier</span>
            </a>
        </div>

        <!-- Search & Filter Controls -->
        <div class="cert-card p-4 flex flex-col md:flex-row items-center justify-between gap-4">
            <form action="<?= BASE_URL ?>/admin/certificates.php" method="GET" class="flex flex-col sm:flex-row items-center gap-3 w-full md:w-auto">
                <div class="relative w-full sm:w-64">
                    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search event title, club..."
                           class="w-full pl-9 pr-4 py-2 rounded-xl bg-[#090a1c] border border-purple-500/25 text-white text-xs placeholder-slate-500 focus:outline-none focus:border-purple-400 font-medium">
                    <i class="fa-solid fa-magnifying-glass text-purple-400 absolute left-3 top-3 text-xs"></i>
                </div>

                <select name="type" onchange="this.form.submit()" class="w-full sm:w-48 px-3.5 py-2 rounded-xl bg-[#090a1c] border border-purple-500/25 text-white text-xs focus:outline-none focus:border-purple-400 font-semibold cursor-pointer">
                    <option value="">🎪 All Categories</option>
                    <option value="workshop" <?= $typeFilter === 'workshop' ? 'selected' : '' ?>>🛠️ Workshop</option>
                    <option value="competition" <?= $typeFilter === 'competition' ? 'selected' : '' ?>>🏆 Competition</option>
                    <option value="seminar" <?= $typeFilter === 'seminar' ? 'selected' : '' ?>>🎙️ Seminar</option>
                    <option value="cultural" <?= $typeFilter === 'cultural' ? 'selected' : '' ?>>🎭 Cultural</option>
                </select>
            </form>

            <div class="text-xs text-slate-300 font-semibold">
                Showing <strong class="text-purple-300 font-mono"><?= count($eventsList) ?></strong> Event(s) &bull; <strong class="text-emerald-400 font-mono"><?= $releasedCount ?></strong> Released
            </div>
        </div>

        <!-- Events Table (Reference Grid Design) -->
        <div class="admin-table-card" data-page-size="8">
            <div class="admin-table-header-bar">
                <div class="flex items-center gap-2.5">
                    <i class="fa-solid fa-award text-purple-400 text-sm"></i>
                    <h3 class="text-xs sm:text-sm font-extrabold text-white uppercase tracking-wider">
                        Events Certificate Status
                    </h3>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-purple-950/80 text-purple-300 border border-purple-500/40">
                        <?= count($eventsList) ?> Events
                    </span>
                </div>
                <span class="text-[11px] text-emerald-400 font-mono font-bold"><?= $releasedCount ?> Released</span>
            </div>

            <div class="admin-table-wrapper">
                <table class="admin-table min-w-[1050px]">
                    <thead>
                        <tr>
                            <th class="w-12 text-center">#</th>
                            <th class="w-[25%] min-w-[200px]">Event Title & Date</th>
                            <th class="w-[15%] min-w-[120px]">Category</th>
                            <th class="w-[18%] min-w-[150px]">Organizing Club</th>
                            <th class="w-[14%] min-w-[110px] text-center">Attendees</th>
                            <th class="w-[14%] min-w-[110px] text-center">Certificate Status</th>
                            <th class="w-[14%] min-w-[120px] text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($eventsList)): ?>
                            <tr>
                                <td colspan="7" class="p-10 text-center text-slate-400">
                                    <div class="text-sm font-bold text-white">No matching events found</div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($eventsList as $idx => $ev): 
                                $isReleased = !empty($ev['certificates_released']);
                                $evType = strtolower($ev['event_type']);
                            ?>
                                <tr>
                                    <td class="text-center font-mono font-bold text-white text-xs"><?= $idx + 1 ?></td>
                                    <td>
                                        <strong class="text-white text-xs block leading-snug line-clamp-1"><?= htmlspecialchars($ev['title']) ?></strong>
                                        <span class="text-[11px] text-slate-400 font-mono flex items-center gap-1 mt-0.5"><i class="fa-regular fa-calendar text-[10px] text-purple-400"></i> <?= date('d M Y', strtotime($ev['event_date'])) ?></span>
                                    </td>
                                    <td>
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border bg-purple-950/60 border-purple-500/40 text-purple-300 uppercase">
                                            <?= htmlspecialchars(str_replace('_', ' ', $ev['event_type'])) ?>
                                        </span>
                                    </td>
                                    <td class="text-xs text-slate-200 font-semibold"><?= htmlspecialchars($ev['club_name']) ?></td>
                                    <td class="text-center">
                                        <span class="pass-pin-badge bg-purple-950/60 border-purple-500/30 text-purple-200"><?= $ev['total_attendees'] ?> Verified</span>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($isReleased): ?>
                                            <span class="status-badge-approved">✓ Released</span>
                                        <?php else: ?>
                                            <span class="status-badge-pending">⏳ Pending</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center whitespace-nowrap">
                                        <div class="flex items-center justify-center gap-1.5">
                                            <form action="<?= BASE_URL ?>/admin/certificates.php" method="POST" class="inline m-0">
                                                <input type="hidden" name="action" value="release_certificates">
                                                <input type="hidden" name="event_id" value="<?= $ev['id'] ?>">
                                                <button type="submit" 
                                                        onclick="return confirm('<?= $isReleased ? "Re-sync certificates for '".addslashes(htmlspecialchars($ev['title']))."'?" : "Release official certificates for '".addslashes(htmlspecialchars($ev['title']))."'?" ?>');" 
                                                        class="<?= $isReleased ? 'admin-btn-restore' : 'admin-btn-edit' ?>"
                                                        title="<?= $isReleased ? 'Re-Sync Certificates' : 'Release Certificates' ?>">
                                                    <i class="fa-solid <?= $isReleased ? 'fa-arrows-rotate' : 'fa-stamp' ?> text-xs"></i>
                                                </button>
                                            </form>
                                            <a href="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $ev['id'] ?>&tab=registrations" 
                                               class="admin-btn-workspace" title="Open Event Workspace">
                                                <i class="fa-solid fa-arrow-up-right-from-square text-xs"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="admin-table-footer-bar">
                <div>Showing <strong class="text-white font-bold"><?= count($eventsList) === 0 ? 0 : 1 ?></strong> to <strong class="text-white font-bold"><?= min(count($eventsList), 8) ?></strong> of <strong class="text-purple-300 font-bold"><?= count($eventsList) ?></strong> events</div>
                <div class="flex items-center gap-1.5 admin-pagination-container">
                    <button type="button" class="admin-pagination-btn disabled" title="Previous Page" disabled>&lsaquo;</button>
                    <button type="button" class="admin-pagination-btn active">1</button>
                    <button type="button" class="admin-pagination-btn <?= count($eventsList) > 8 ? '' : 'disabled' ?>" title="Page 2" <?= count($eventsList) > 8 ? '' : 'disabled' ?>>2</button>
                    <button type="button" class="admin-pagination-btn <?= count($eventsList) > 8 ? '' : 'disabled' ?>" title="Next Page" <?= count($eventsList) > 8 ? '' : 'disabled' ?>>&rsaquo;</button>
                </div>
            </div>
        </div>

    <!-- SECTION 2: ALL ISSUED DIGITAL CREDENTIALS REPOSITORY -->
    <div class="space-y-4 pt-4 border-t border-purple-500/20">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="text-lg font-black text-white flex items-center gap-2">
                    <i class="fa-solid fa-stamp text-purple-400"></i>
                    <span>Issued Credentials Repository</span>
                </h2>
                <p class="text-xs text-slate-400">Live registry of all authentic certificates issued across campus events.</p>
            </div>

            <!-- Credentials Filter Form -->
            <form action="<?= BASE_URL ?>/admin/certificates.php" method="GET" class="flex items-center gap-2 flex-wrap">
                <input type="text" name="cert_search" value="<?= htmlspecialchars($certSearch) ?>" placeholder="Student name, Roll No, Code..."
                       class="px-3 py-1.5 rounded-xl bg-[#090a1c] border border-purple-500/25 text-white text-xs placeholder-slate-500 focus:outline-none focus:border-purple-400 font-medium">

                <select name="cert_type" onchange="this.form.submit()" class="px-3 py-1.5 rounded-xl bg-[#090a1c] border border-purple-500/25 text-white text-xs focus:outline-none focus:border-purple-400 font-semibold cursor-pointer">
                    <option value="">All Credential Types</option>
                    <option value="winner" <?= $certTypeFilter === 'winner' ? 'selected' : '' ?>>🏆 Winner (1st Place)</option>
                    <option value="runner_up" <?= $certTypeFilter === 'runner_up' ? 'selected' : '' ?>>🥈 Runner-Up (2nd Place)</option>
                    <option value="participation" <?= $certTypeFilter === 'participation' ? 'selected' : '' ?>>🎓 Participation</option>
                </select>

                <?php if (!empty($certSearch) || !empty($certTypeFilter)): ?>
                    <a href="<?= BASE_URL ?>/admin/certificates.php" class="px-2.5 py-1.5 rounded-xl bg-slate-800 text-slate-300 hover:text-white text-xs font-bold transition-all">
                        <i class="fa-solid fa-xmark"></i> Clear
                    </a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Issued Credentials Table (Reference Grid Design) -->
        <div class="admin-table-card" data-page-size="8">
            <div class="admin-table-header-bar">
                <div class="flex items-center gap-2.5">
                    <i class="fa-solid fa-stamp text-purple-400 text-sm"></i>
                    <h3 class="text-xs sm:text-sm font-extrabold text-white uppercase tracking-wider">
                        Issued Digital Credentials Registry
                    </h3>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-purple-950/80 text-purple-300 border border-purple-500/40">
                        <?= count($issuedCertificatesList) ?> Credentials
                    </span>
                </div>
                <span class="text-[11px] text-purple-300/80 font-mono hidden sm:inline">Cryptographic Verification Desk</span>
            </div>

            <div class="admin-table-wrapper">
                <table class="admin-table min-w-[1050px]">
                    <thead>
                        <tr>
                            <th class="w-12 text-center">#</th>
                            <th class="w-[18%] min-w-[150px]">Certificate ID</th>
                            <th class="w-[20%] min-w-[170px]">Recipient Student</th>
                            <th class="w-[22%] min-w-[180px]">Event & Category</th>
                            <th class="w-[15%] min-w-[130px] text-center">Award Type</th>
                            <th class="w-[13%] min-w-[110px] text-center">Issue Date</th>
                            <th class="w-[12%] min-w-[100px] text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($issuedCertificatesList)): ?>
                            <tr>
                                <td colspan="7" class="p-10 text-center text-slate-400">
                                    <div class="text-sm font-bold text-white">No certificates issued yet</div>
                                    <p class="text-xs text-slate-500">Release certificates on any event above to generate credentials.</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($issuedCertificatesList as $cIdx => $cert): 
                                $cType = strtolower($cert['certificate_type']);
                                $previewUrl = BASE_URL . '/admin/view_certificate.php?cert_code=' . urlencode($cert['certificate_code']);
                            ?>
                                <tr>
                                    <td class="text-center font-mono font-bold text-white text-xs"><?= $cIdx + 1 ?></td>
                                    <td class="font-mono font-bold text-purple-300 text-xs">
                                        <span class="pass-pin-badge bg-purple-950/80 border-purple-500/40 text-purple-200"><?= htmlspecialchars($cert['certificate_code']) ?></span>
                                    </td>
                                    <td>
                                        <strong class="text-white text-xs block"><?= htmlspecialchars($cert['recipient_name']) ?></strong>
                                        <span class="text-[11px] text-slate-400 font-mono"><?= htmlspecialchars($cert['roll_number'] ?? 'Student') ?> <?= !empty($cert['department']) ? '&bull; ' . htmlspecialchars($cert['department']) : '' ?></span>
                                    </td>
                                    <td>
                                        <strong class="text-slate-100 block text-xs line-clamp-1"><?= htmlspecialchars($cert['event_title']) ?></strong>
                                        <span class="text-[11px] text-purple-300 font-mono uppercase"><?= htmlspecialchars(str_replace('_', ' ', $cert['event_type'])) ?></span>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($cType === 'winner'): ?>
                                            <span class="status-badge-pending"><i class="fa-solid fa-trophy mr-1"></i> Winner</span>
                                        <?php elseif ($cType === 'runner_up'): ?>
                                            <span class="status-badge-lost"><i class="fa-solid fa-medal mr-1"></i> Runner-Up</span>
                                        <?php else: ?>
                                            <span class="status-badge-approved"><i class="fa-solid fa-graduation-cap mr-1"></i> Participation</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center font-mono text-xs text-slate-300">
                                        <?= date('d M Y', strtotime($cert['issue_date'])) ?>
                                    </td>
                                    <td class="text-center whitespace-nowrap">
                                        <div class="flex items-center justify-center gap-1.5">
                                            <a href="<?= $previewUrl ?>" target="_blank" class="admin-btn-workspace" title="View Digital Certificate">
                                                <i class="fa-solid fa-arrow-up-right-from-square text-xs"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="admin-table-footer-bar">
                <div>Showing <strong class="text-white font-bold"><?= count($issuedCertificatesList) === 0 ? 0 : 1 ?></strong> to <strong class="text-white font-bold"><?= min(count($issuedCertificatesList), 8) ?></strong> of <strong class="text-purple-300 font-bold"><?= count($issuedCertificatesList) ?></strong> credentials</div>
                <div class="flex items-center gap-1.5 admin-pagination-container">
                    <button type="button" class="admin-pagination-btn disabled" title="Previous Page" disabled>&lsaquo;</button>
                    <button type="button" class="admin-pagination-btn active">1</button>
                    <button type="button" class="admin-pagination-btn <?= count($issuedCertificatesList) > 8 ? '' : 'disabled' ?>" title="Page 2" <?= count($issuedCertificatesList) > 8 ? '' : 'disabled' ?>>2</button>
                    <button type="button" class="admin-pagination-btn <?= count($issuedCertificatesList) > 8 ? '' : 'disabled' ?>" title="Next Page" <?= count($issuedCertificatesList) > 8 ? '' : 'disabled' ?>>&rsaquo;</button>
                </div>
            </div>
        </div>

</div>

<?php include_once __DIR__ . '/../includes/admin_footer.php'; ?>
