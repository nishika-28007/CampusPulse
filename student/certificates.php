<?php
/**
 * Student Certificates Listing Page
 * Displays all verified released certificates and credentials for the logged-in student.
 */
$pageTitle = "My Certificates";
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/header.php';

// Fetch all active certificates for logged-in student
$currentUserId = (int)$currentUser['id'];

$myCertsStmt = $pdo->prepare("
    SELECT c.*, 
           e.event_date, e.event_type, e.title AS raw_event_title, 
           cl.club_name, cl.category AS club_category
    FROM certificates c
    JOIN events e ON c.event_id = e.id
    LEFT JOIN clubs cl ON e.club_id = cl.id
    WHERE c.user_id = ? AND c.is_revoked = 0
    ORDER BY c.issue_date DESC, c.id DESC
");
$myCertsStmt->execute([$currentUserId]);
$certificates = $myCertsStmt->fetchAll();

// Fallback: If no records in certificates table, fetch verified completed registrations
if (empty($certificates)) {
    $legacyStmt = $pdo->prepare("
        SELECT er.id AS registration_id, er.event_id, 
               e.title AS event_title, e.title AS raw_event_title, e.event_type, e.event_date, 
               cl.club_name, cl.category AS club_category,
               'participation' AS certificate_type, 
               'Certificate of Participation' AS title,
               'Verified attendance and successful participation in campus event session.' AS achievement_desc,
               DATE(er.registered_at) AS issue_date,
               NULL AS certificate_code,
               0 AS cert_id
        FROM event_registrations er 
        JOIN events e ON er.event_id = e.id 
        LEFT JOIN clubs cl ON e.club_id = cl.id 
        WHERE er.user_id = ? 
          AND (er.certificate_issued = 1 OR e.certificates_released = 1) 
          AND er.status = 'checked_in'
        ORDER BY er.id DESC
    ");
    $legacyStmt->execute([$currentUserId]);
    $certificates = $legacyStmt->fetchAll();
}

// Search and filter handling
$search = trim($_GET['search'] ?? '');
$typeFilter = trim($_GET['type'] ?? 'all');

$filteredCertificates = [];
foreach ($certificates as $cert) {
    $cType = strtolower($cert['certificate_type'] ?? 'participation');
    $evTitle = $cert['event_title'] ?? $cert['raw_event_title'] ?? '';

    if ($typeFilter !== 'all' && $cType !== $typeFilter) {
        continue;
    }

    if ($search !== '') {
        $searchLower = strtolower($search);
        $matchesSearch = (
            strpos(strtolower($evTitle), $searchLower) !== false ||
            strpos(strtolower($cert['title'] ?? ''), $searchLower) !== false ||
            strpos(strtolower($cert['certificate_code'] ?? ''), $searchLower) !== false ||
            strpos(strtolower($cert['club_name'] ?? ''), $searchLower) !== false
        );
        if (!$matchesSearch) {
            continue;
        }
    }

    $filteredCertificates[] = $cert;
}

$totalCount = count($certificates);
?>

<!-- Breadcrumb Navigation -->
<div class="mb-5 flex flex-wrap items-center justify-between gap-3">
    <div class="flex items-center gap-3">
        <a href="<?= BASE_URL ?>/student/overview.php" class="inline-flex items-center gap-2 px-3.5 py-2 bg-slate-900/90 hover:bg-slate-800 text-slate-300 hover:text-white rounded-xl text-xs font-bold border border-white/10 transition-all shadow-sm">
            <i class="fa-solid fa-arrow-left text-cyan-400"></i>
            <span>Back to Overview</span>
        </a>
        <span class="text-xs text-slate-500 font-mono">/</span>
        <span class="text-xs text-cyan-400 font-bold uppercase tracking-wider">My Certificates</span>
    </div>

    <div class="flex items-center gap-2">
        <span class="px-3.5 py-1.5 bg-cyan-500/10 text-cyan-300 border border-cyan-500/30 rounded-xl text-xs font-black uppercase tracking-wider flex items-center gap-1.5">
            <i class="fa-solid fa-shield-check text-cyan-400"></i>
            <span><?= $totalCount ?> Credential(s) Issued</span>
        </span>
    </div>
</div>

<!-- Header Banner -->
<div class="luxe-card p-6 sm:p-8 border-2 border-cyan-500/30 shadow-[0_0_35px_rgba(0,210,255,0.12)] relative overflow-hidden bg-gradient-to-br from-[#0c1322] via-[#0d172e] to-[#0a1020] space-y-5 mb-7">
    <div class="absolute -right-24 -top-24 w-80 h-80 bg-cyan-500/10 rounded-full blur-3xl pointer-events-none"></div>

    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6 relative z-10">
        <div class="space-y-2">
            <div class="flex items-center gap-2.5 flex-wrap">
                <span class="px-3 py-1 bg-cyan-500/20 text-cyan-300 rounded-xl text-xs font-black uppercase tracking-widest border border-cyan-500/40 inline-flex items-center gap-1.5">
                    <i class="fa-solid fa-award text-cyan-400"></i>
                    <span>Verified Academic Credentials</span>
                </span>
                <span class="text-xs text-slate-400 font-medium">&bull; Official Campus Records</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-black text-white tracking-tight leading-tight">
                My Released Certificates
            </h1>
            <p class="text-xs sm:text-sm text-slate-300 max-w-2xl leading-relaxed">
                View, download, and verify all your official competition winner awards, merit honors, and verified workshop participation credentials.
            </p>
        </div>

        <!-- Student Summary Badge -->
        <div class="bg-slate-950/80 border border-white/10 p-4 rounded-2xl flex items-center gap-4 shrink-0 shadow-lg">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-cyan-400 to-indigo-600 text-slate-950 flex items-center justify-center font-black text-lg shadow-md">
                <i class="fa-solid fa-graduation-cap"></i>
            </div>
            <div class="text-xs">
                <p class="text-slate-400 font-medium">Recipient Name</p>
                <p class="text-sm font-black text-white"><?= htmlspecialchars($currentUser['full_name']) ?></p>
                <p class="text-slate-400 font-mono text-[11px]"><?= htmlspecialchars($currentUser['roll_number'] ?? 'Student') ?></p>
            </div>
        </div>
    </div>

    <!-- Filter & Search Controls -->
    <div class="pt-4 border-t border-white/10 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-4 relative z-10">
        <!-- Category Filter Tabs -->
        <div class="flex items-center gap-2 overflow-x-auto pb-1 sm:pb-0">
            <a href="?type=all<?= $search !== '' ? '&search=' . urlencode($search) : '' ?>" 
               class="px-3.5 py-1.5 rounded-xl text-xs font-extrabold transition-all whitespace-nowrap <?= $typeFilter === 'all' ? 'bg-cyan-500 text-slate-950 shadow-md shadow-cyan-500/30' : 'bg-slate-900/80 text-slate-300 hover:text-white border border-white/10' ?>">
                All Types (<?= $totalCount ?>)
            </a>
            <a href="?type=winner<?= $search !== '' ? '&search=' . urlencode($search) : '' ?>" 
               class="px-3.5 py-1.5 rounded-xl text-xs font-extrabold transition-all whitespace-nowrap <?= $typeFilter === 'winner' ? 'bg-amber-500 text-slate-950 shadow-md shadow-amber-500/30' : 'bg-slate-900/80 text-amber-300 hover:text-white border border-amber-500/20' ?>">
                🏆 Winners
            </a>
            <a href="?type=runner_up<?= $search !== '' ? '&search=' . urlencode($search) : '' ?>" 
               class="px-3.5 py-1.5 rounded-xl text-xs font-extrabold transition-all whitespace-nowrap <?= $typeFilter === 'runner_up' ? 'bg-slate-200 text-slate-950 shadow-md' : 'bg-slate-900/80 text-slate-300 hover:text-white border border-white/10' ?>">
                🥈 Runner-Ups
            </a>
            <a href="?type=participation<?= $search !== '' ? '&search=' . urlencode($search) : '' ?>" 
               class="px-3.5 py-1.5 rounded-xl text-xs font-extrabold transition-all whitespace-nowrap <?= $typeFilter === 'participation' ? 'bg-cyan-500 text-slate-950 shadow-md shadow-cyan-500/30' : 'bg-slate-900/80 text-cyan-300 hover:text-white border border-cyan-500/20' ?>">
                📜 Participation
            </a>
        </div>

        <!-- Search Bar -->
        <form method="GET" action="" class="relative sm:w-72">
            <input type="hidden" name="type" value="<?= htmlspecialchars($typeFilter) ?>">
            <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search by event or title..." 
                   class="w-full pl-9 pr-4 py-2 bg-slate-950/90 border border-white/10 rounded-xl text-xs text-white placeholder-slate-500 focus:outline-none focus:border-cyan-400 font-medium">
            <i class="fa-solid fa-magnifying-glass text-slate-500 absolute left-3 top-2.5 text-xs"></i>
            <?php if ($search !== ''): ?>
                <a href="?type=<?= htmlspecialchars($typeFilter) ?>" class="absolute right-3 top-2 text-slate-400 hover:text-white text-xs">
                    <i class="fa-solid fa-xmark"></i>
                </a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- Certificates Grid -->
<?php if (empty($filteredCertificates)): ?>
    <div class="glass-card p-12 text-center space-y-4 max-w-lg mx-auto my-8 border border-white/10">
        <div class="w-16 h-16 rounded-full bg-cyan-500/10 text-cyan-400 mx-auto flex items-center justify-center text-2xl border border-cyan-500/20">
            <i class="fa-solid fa-certificate"></i>
        </div>
        <h3 class="text-lg font-black text-white">No Certificates Found</h3>
        <p class="text-xs text-slate-300 leading-relaxed">
            <?= $search !== '' ? 'No certificates match your search query "' . htmlspecialchars($search) . '". Try a different keyword.' : 'You do not have any released certificates under this category yet. Attend campus events and competitions to earn verified credentials!' ?>
        </p>
        <div class="pt-2">
            <a href="<?= BASE_URL ?>/student/events.php" class="inline-flex items-center gap-2 px-5 py-2.5 btn-cyan-gradient rounded-xl text-xs font-black uppercase tracking-wider text-slate-950 shadow-lg shadow-cyan-500/25 hover:scale-105 transition-all">
                <i class="fa-regular fa-calendar-check"></i>
                <span>Explore Upcoming Events</span>
            </a>
        </div>
    </div>
<?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <?php foreach ($filteredCertificates as $c): 
            $cType = strtolower($c['certificate_type'] ?? 'participation');
            $evTitle = $c['event_title'] ?? $c['raw_event_title'] ?? 'Campus Event';
            $certCode = $c['certificate_code'] ?? '';
            $regId = (int)($c['registration_id'] ?? 0);

            // Construct exact target URL
            if (!empty($certCode)) {
                $viewUrl = BASE_URL . '/student/certificate.php?cert_code=' . urlencode($certCode);
            } elseif ($regId > 0) {
                $viewUrl = BASE_URL . '/student/certificate.php?registration_id=' . $regId;
            } elseif (!empty($c['id'])) {
                $viewUrl = BASE_URL . '/student/certificate.php?cert_id=' . (int)$c['id'];
            } else {
                $viewUrl = BASE_URL . '/student/certificate.php';
            }

            // Badge styling
            if ($cType === 'winner') {
                $badgeStyle = 'bg-amber-500/20 text-amber-300 border-amber-500/40 shadow-[0_0_15px_rgba(245,158,11,0.25)]';
                $badgeText = '🏆 1ST PLACE WINNER';
                $cardBorder = 'border-amber-500/30 hover:border-amber-400/60';
                $cardBg = 'from-[#141209] via-[#0d1424] to-[#070b16]';
                $iconColor = 'text-amber-400';
            } elseif ($cType === 'runner_up') {
                $badgeStyle = 'bg-slate-400/20 text-slate-200 border-slate-400/40 shadow-[0_0_15px_rgba(148,163,184,0.2)]';
                $badgeText = '🥈 2ND PLACE RUNNER-UP';
                $cardBorder = 'border-slate-400/30 hover:border-slate-300/60';
                $cardBg = 'from-[#10141e] via-[#0d1424] to-[#070b16]';
                $iconColor = 'text-slate-300';
            } else {
                $badgeStyle = 'bg-cyan-500/15 text-cyan-300 border-cyan-500/30';
                $badgeText = '📜 PARTICIPATION';
                $cardBorder = 'border-cyan-500/30 hover:border-cyan-400/60';
                $cardBg = 'from-[#0a1322] via-[#0b162c] to-[#070b16]';
                $iconColor = 'text-cyan-400';
            }
        ?>
            <div class="luxe-card p-6 rounded-2xl border <?= $cardBorder ?> bg-gradient-to-br <?= $cardBg ?> shadow-xl flex flex-col justify-between space-y-4 group transition-all duration-300 hover:-translate-y-1">
                <div class="space-y-3">
                    <!-- Top Badge & Date Row -->
                    <div class="flex items-center justify-between gap-2">
                        <span class="px-3 py-1 rounded-xl text-[10px] font-mono font-black uppercase tracking-wider border <?= $badgeStyle ?>">
                            <?= $badgeText ?>
                        </span>
                        <span class="text-xs text-slate-400 font-bold flex items-center gap-1.5">
                            <i class="fa-regular fa-calendar-check text-cyan-400"></i>
                            <?= date('d M Y', strtotime($c['issue_date'] ?? $c['event_date'] ?? 'now')) ?>
                        </span>
                    </div>

                    <!-- Certificate Title & Event -->
                    <div>
                        <h3 class="text-base sm:text-lg font-black text-white group-hover:text-cyan-300 transition-colors leading-snug">
                            <?= htmlspecialchars($c['title'] ?? 'Certificate of Excellence') ?>
                        </h3>
                        <p class="text-xs font-bold text-indigo-300 mt-1 flex items-center gap-1.5">
                            <i class="fa-solid fa-trophy <?= $iconColor ?> text-xs"></i>
                            <span><?= htmlspecialchars($evTitle) ?></span>
                        </p>
                    </div>

                    <!-- Achievement Description Excerpt -->
                    <?php if (!empty($c['achievement_desc'])): ?>
                        <p class="text-xs text-slate-300 line-clamp-2 leading-relaxed bg-black/30 p-3 rounded-xl border border-white/5">
                            <?= htmlspecialchars($c['achievement_desc']) ?>
                        </p>
                    <?php endif; ?>

                    <!-- Club & Reference Code Metadata -->
                    <div class="pt-1 flex items-center justify-between gap-2 text-[11px] text-slate-400 flex-wrap">
                        <span class="flex items-center gap-1.5 truncate">
                            <i class="fa-solid fa-people-roof text-indigo-400"></i>
                            <span><?= htmlspecialchars($c['club_name'] ?? 'Campus Organization') ?></span>
                        </span>
                        <?php if (!empty($certCode)): ?>
                            <span class="font-mono text-cyan-400 bg-black/60 px-2 py-0.5 rounded-lg border border-cyan-500/20 font-bold text-[10px] tracking-wider">
                                <?= htmlspecialchars($certCode) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Footer Action Buttons -->
                <div class="pt-4 border-t border-white/10 flex items-center justify-between gap-3">
                    <span class="inline-flex items-center gap-1.5 text-[11px] font-bold text-emerald-400">
                        <i class="fa-solid fa-badge-check"></i>
                        <span>Verified Digital Credential</span>
                    </span>

                    <a href="<?= $viewUrl ?>" 
                       target="_blank" 
                       class="px-5 py-2.5 rounded-xl btn-cyan-gradient text-slate-950 font-black text-xs uppercase tracking-wider flex items-center gap-2 shadow-lg shadow-cyan-500/25 hover:scale-105 transition-all">
                        <i class="fa-solid fa-arrow-up-right-from-square text-[11px]"></i>
                        <span>View Certificate</span>
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
