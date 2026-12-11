<?php
/**
 * Student Multi-Round Tracking View
 * Displays round-wise progression, qualification status, marks, and feedback
 * Strictly enforces student privacy and automatic round unlocking.
 */
$pageTitle = "Track Competition Rounds";
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/progression_helper.php';

$eventId = (int)($_GET['event_id'] ?? 0);
$currentUserId = (int)($currentUser['id'] ?? 0);

// 1. Validate Event & Student Registration (Privacy & Security Rule 5)
if (!$eventId || !$currentUserId) {
    echo "<div class='glass-card p-8 text-center space-y-4'>
            <div class='w-16 h-16 rounded-full bg-rose-500/20 text-rose-400 mx-auto flex items-center justify-center text-2xl'>
                <i class='fa-solid fa-triangle-exclamation'></i>
            </div>
            <h2 class='text-2xl font-black text-white'>Invalid Event Parameter</h2>
            <p class='text-slate-400 text-sm'>No event specified for round tracking.</p>
            <a href='overview.php#active-passes' class='inline-block px-5 py-2.5 bg-cyan-500 hover:bg-cyan-400 text-slate-950 font-extrabold text-xs uppercase tracking-wider rounded-xl transition-all'>Back to My Passes</a>
          </div>";
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

$regStmt = $pdo->prepare("
    SELECT er.*, 
           e.id AS event_id, e.title AS event_title, e.event_date, e.start_time, e.end_time, e.event_type, 
           e.description AS event_desc, e.competition_rules, e.rounds_info, e.certificates_released,
           c.club_name, c.faculty_advisor, c.contact_email, c.category AS club_category,
           v.venue_name, v.building_block, v.floor_level
    FROM event_registrations er
    JOIN events e ON er.event_id = e.id
    JOIN clubs c ON e.club_id = c.id
    JOIN venues v ON e.venue_id = v.id
    WHERE er.event_id = ? AND er.user_id = ?
    LIMIT 1
");
$regStmt->execute([$eventId, $currentUserId]);
$registration = $regStmt->fetch();

if (!$registration) {
    echo "<div class='glass-card p-8 text-center space-y-4 max-w-xl mx-auto my-12 border border-rose-500/30 shadow-[0_0_30px_rgba(244,63,94,0.15)]'>
            <div class='w-16 h-16 rounded-full bg-rose-500/20 text-rose-400 mx-auto flex items-center justify-center text-2xl'>
                <i class='fa-solid fa-lock'></i>
            </div>
            <h2 class='text-2xl font-black text-white'>Access Denied</h2>
            <p class='text-slate-300 text-sm'>You do not have a verified registration for this event. Scoreboards and round stages are protected for registered participants only.</p>
            <div class='pt-2'>
                <a href='overview.php#active-passes' class='inline-flex items-center gap-2 px-5 py-2.5 bg-cyan-500 hover:bg-cyan-400 text-slate-950 font-extrabold text-xs uppercase tracking-wider rounded-xl transition-all'>
                    <i class='fa-solid fa-arrow-left'></i>
                    <span>Back to My Passes</span>
                </a>
            </div>
          </div>";
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

// 2. Fetch Event Rounds in Chronological Order
$roundsStmt = $pdo->prepare("
    SELECT * 
    FROM event_rounds 
    WHERE event_id = ? 
    ORDER BY round_number ASC
");
$roundsStmt->execute([$eventId]);
$rounds = $roundsStmt->fetchAll();

if (empty($rounds)) {
    echo "<div class='glass-card p-8 sm:p-10 text-center space-y-4 max-w-xl mx-auto my-12 border border-cyan-500/30 shadow-[0_0_35px_rgba(0,210,255,0.12)]'>
            <div class='w-16 h-16 rounded-2xl bg-cyan-500/15 text-cyan-400 mx-auto flex items-center justify-center text-3xl border border-cyan-500/30 shadow-[0_0_20px_rgba(0,210,255,0.2)]'>
                <i class='fa-solid fa-clock-rotate-left'></i>
            </div>
            <h2 class='text-2xl font-black text-white'>Round details are not available yet</h2>
            <p class='text-slate-300 text-sm leading-relaxed'>The tournament organizers have not published the official round stages and schedule for this event yet. Your registration is confirmed — please check back soon as stage rounds are published by the jury.</p>
            <div class='pt-2 flex items-center justify-center gap-3 flex-wrap'>
                <a href='event_detail.php?id=" . (int)$eventId . "' class='inline-flex items-center gap-2 px-5 py-2.5 bg-slate-900 hover:bg-slate-800 text-slate-200 hover:text-white font-bold text-xs uppercase tracking-wider rounded-xl border border-white/10 transition-all'>
                    <i class='fa-solid fa-circle-info text-cyan-400'></i>
                    <span>View Event Details</span>
                </a>
                <a href='overview.php#active-passes' class='inline-flex items-center gap-2 px-5 py-2.5 btn-cyan-gradient rounded-xl text-xs uppercase tracking-wider font-extrabold'>
                    <i class='fa-solid fa-ticket text-xs'></i>
                    <span>Back to My Passes</span>
                </a>
            </div>
          </div>";
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

// 3. Use Shared Canonical Progression Helper (Unified across Event Details & Tracking Dashboard)
$progression = getStudentCompetitionProgression($pdo, $eventId, (int)$registration['id']);
$processedRounds      = $progression['rounds'];
$completedCount       = $progression['completed_count'];
$totalRounds          = $progression['total_rounds'];
$progressPercent      = $progression['progress_percent'];
$isEliminated         = $progression['is_eliminated'];
$currentUnlockedRound = $progression['current_unlocked_round'];
$lastQualifiedRound   = $progression['last_qualified_round'];
$hasResultAwaited     = $progression['has_result_awaited'];
?>

<!-- ==========================================
     TOP BREADCRUMB & EVENT SUMMARY
     ========================================== -->
<div class="space-y-6">

    <!-- Top Action / Back Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <a href="overview.php#active-passes" class="inline-flex items-center gap-2 px-3.5 py-2 bg-slate-900/90 hover:bg-slate-800 text-slate-300 hover:text-white rounded-xl text-xs font-bold border border-white/10 transition-all">
                <i class="fa-solid fa-arrow-left text-cyan-400"></i>
                <span>Back to My Passes</span>
            </a>
            <span class="text-xs text-slate-500 font-mono">/</span>
            <span class="text-xs text-cyan-400 font-bold uppercase tracking-wider">Multi-Round Tracker</span>
        </div>

        <div class="flex items-center gap-2">
            <span class="px-3 py-1 bg-cyan-500/15 text-cyan-300 border border-cyan-500/30 rounded-xl text-xs font-bold">
                <i class="fa-solid fa-shield-halved mr-1.5 text-cyan-400"></i> Live Verification ID #<?= htmlspecialchars($registration['id']) ?>
            </span>
        </div>
    </div>

    <!-- Event & Registration Overview Card -->
    <div class="luxe-card p-7 sm:p-8 border-2 border-cyan-500/30 shadow-[0_0_35px_rgba(0,210,255,0.12)] relative overflow-hidden bg-gradient-to-br from-[#0c1322] via-[#0e172e] to-[#0a1020]">
        <div class="absolute -right-24 -top-24 w-80 h-80 bg-cyan-500/10 rounded-full blur-3xl pointer-events-none"></div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 relative z-10">
            <!-- Col 1 & 2: Event Details -->
            <div class="lg:col-span-2 space-y-3">
                <div class="flex items-center gap-2.5 flex-wrap">
                    <span class="px-3 py-1 bg-cyan-500/20 text-cyan-300 border border-cyan-500/40 rounded-xl text-xs font-black uppercase tracking-wider">
                        <i class="fa-solid fa-trophy mr-1 text-cyan-400"></i> Multi-Round Tournament
                    </span>
                    <span class="text-xs text-slate-400 flex items-center gap-1.5 font-medium">
                        <i class="fa-solid fa-users text-indigo-400"></i> Organized by <strong class="text-white"><?= htmlspecialchars($registration['club_name']) ?></strong>
                    </span>
                </div>

                <h1 class="text-2xl sm:text-3xl font-black text-white tracking-tight leading-tight">
                    <?= htmlspecialchars($registration['event_title']) ?>
                </h1>

                <p class="text-xs sm:text-sm text-slate-300 flex items-center gap-3 flex-wrap">
                    <span class="flex items-center gap-1.5 text-rose-400"><i class="fa-solid fa-location-dot"></i> <strong class="text-slate-200"><?= htmlspecialchars($registration['venue_name']) ?></strong></span>
                    <span class="text-slate-600">&bull;</span>
                    <span class="flex items-center gap-1.5 text-cyan-400"><i class="fa-regular fa-calendar"></i> <?= date('d M Y', strtotime($registration['event_date'])) ?></span>
                    <span class="text-slate-600">&bull;</span>
                    <span class="text-slate-400"><i class="fa-regular fa-clock mr-1"></i><?= date('h:i A', strtotime($registration['start_time'])) ?> - <?= date('h:i A', strtotime($registration['end_time'])) ?></span>
                </p>

                <!-- Registration Meta Strip -->
                <div class="pt-2 flex items-center gap-3 flex-wrap text-xs">
                    <span class="px-3 py-1.5 bg-slate-950/80 border border-white/10 rounded-xl text-slate-300 font-mono">
                        Attendee: <strong class="text-white"><?= htmlspecialchars($currentUser['full_name']) ?></strong> (<?= htmlspecialchars($currentUser['roll_number']) ?>)
                    </span>
                    <span class="px-3 py-1.5 bg-slate-950/80 border border-amber-400/30 rounded-xl text-amber-300 font-mono font-bold">
                        Gate PIN: <strong class="text-amber-400"><?= htmlspecialchars($registration['pass_pin']) ?></strong>
                    </span>
                    <span class="px-3 py-1.5 bg-emerald-950/60 border border-emerald-500/30 rounded-xl text-emerald-300 font-semibold uppercase text-[11px]">
                        Status: <?= htmlspecialchars($registration['status']) ?>
                    </span>
                </div>
            </div>

            <!-- Col 3: Progression Gauge -->
            <div class="lg:col-span-1 flex flex-col justify-between bg-slate-950/70 border border-white/10 p-5 rounded-2xl">
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-xs font-extrabold text-slate-300 uppercase tracking-wider">Tournament Progress</span>
                        <span class="text-xs font-mono font-black text-cyan-400"><?= $completedCount ?> of <?= $totalRounds ?> Completed</span>
                    </div>

                    <!-- Progress Bar -->
                    <div class="w-full h-3 bg-slate-900 rounded-full overflow-hidden border border-white/10 p-0.5">
                        <div class="h-full bg-gradient-to-r from-cyan-500 via-blue-500 to-emerald-400 rounded-full transition-all duration-700 shadow-[0_0_12px_rgba(0,210,255,0.6)]" style="width: <?= $progressPercent ?>%;"></div>
                    </div>
                </div>

                <div class="mt-4 pt-3 border-t border-white/10 flex items-center justify-between text-xs">
                    <div>
                        <span class="text-[11px] text-slate-400 block font-medium">Current Unlocked Round</span>
                        <strong class="text-cyan-300 font-extrabold">
                            <?= $currentUnlockedRound ? htmlspecialchars($currentUnlockedRound['round_name']) : ($isEliminated ? 'Eliminated' : 'All Rounds Completed') ?>
                        </strong>
                    </div>
                    <div class="text-right">
                        <span class="text-[11px] text-slate-400 block font-medium">Total Stages</span>
                        <strong class="text-white font-mono text-sm"><?= $totalRounds ?></strong>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ==========================================
         NOTIFICATION BANNERS (Rule 3)
         ========================================== -->
    <?php if ($lastQualifiedRound && $currentUnlockedRound): ?>
        <div class="p-5 rounded-2xl bg-gradient-to-r from-emerald-950/90 via-[#0a2318] to-slate-900 border-2 border-emerald-500/50 shadow-[0_0_25px_rgba(16,185,129,0.25)] flex items-start gap-4">
            <div class="w-12 h-12 rounded-xl bg-emerald-500/20 border border-emerald-400/50 flex items-center justify-center text-emerald-400 text-2xl shrink-0 animate-bounce">
                <i class="fa-solid fa-trophy"></i>
            </div>
            <div class="flex-1">
                <div class="flex items-center gap-2">
                    <span class="px-2.5 py-0.5 bg-emerald-500/20 text-emerald-300 rounded-md text-[10px] font-black uppercase tracking-wider border border-emerald-500/40">Qualification Notice</span>
                    <span class="text-xs text-slate-400">&bull; Automatically Unlocked</span>
                </div>
                <h4 class="text-base font-extrabold text-emerald-300 mt-1">Congratulations! You have qualified for the next round.</h4>
                <p class="text-xs text-slate-300 mt-1 leading-relaxed">
                    You met the passing threshold in <strong><?= htmlspecialchars($lastQualifiedRound['round_name']) ?></strong>. Stage <strong><?= htmlspecialchars($currentUnlockedRound['round_name']) ?></strong> has been unlocked for your pass. Please inspect the reporting time, venue, and technical instructions below.
                </p>
            </div>
        </div>
    <?php elseif ($isEliminated): ?>
        <div class="p-5 rounded-2xl bg-gradient-to-r from-rose-950/90 via-[#270e15] to-slate-900 border-2 border-rose-500/50 shadow-[0_0_25px_rgba(244,63,94,0.2)] flex items-start gap-4">
            <div class="w-12 h-12 rounded-xl bg-rose-500/20 border border-rose-400/50 flex items-center justify-center text-rose-400 text-2xl shrink-0">
                <i class="fa-solid fa-circle-xmark"></i>
            </div>
            <div class="flex-1">
                <div class="flex items-center gap-2">
                    <span class="px-2.5 py-0.5 bg-rose-500/20 text-rose-300 rounded-md text-[10px] font-black uppercase tracking-wider border border-rose-500/40">Status: Eliminated</span>
                </div>
                <h4 class="text-base font-extrabold text-rose-300 mt-1">Tournament Journey Concluded</h4>
                <p class="text-xs text-slate-300 mt-1 leading-relaxed">
                    Your score did not meet the required passing threshold for this competition round. In accordance with tournament rules, subsequent rounds remain locked. We appreciate your dedication and competitive spirit!
                </p>
            </div>
        </div>
    <?php elseif ($hasResultAwaited): ?>
        <div class="p-5 rounded-2xl bg-gradient-to-r from-amber-950/90 via-[#28180c] to-slate-900 border-2 border-amber-500/50 shadow-[0_0_25px_rgba(245,158,11,0.2)] flex items-start gap-4">
            <div class="w-12 h-12 rounded-xl bg-amber-500/20 border border-amber-400/50 flex items-center justify-center text-amber-400 text-2xl shrink-0">
                <i class="fa-solid fa-clock-rotate-left"></i>
            </div>
            <div class="flex-1">
                <div class="flex items-center gap-2">
                    <span class="px-2.5 py-0.5 bg-amber-500/20 text-amber-300 rounded-md text-[10px] font-black uppercase tracking-wider border border-amber-500/40">Evaluation In Progress</span>
                </div>
                <h4 class="text-base font-extrabold text-amber-300 mt-1">Result Awaited</h4>
                <p class="text-xs text-slate-300 mt-1 leading-relaxed">
                    Your round submission is currently under formal evaluation by the jury and organizers. Marks, feedback, and subsequent round unlocking will be updated here as soon as results are officially published.
                </p>
            </div>
        </div>
    <?php endif; ?>

    <!-- ==========================================
         ROUND PROGRESSION TIMELINE (Rule 4)
         ========================================== -->
    <div class="space-y-4">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span class="px-3 py-1 bg-cyan-500/15 text-cyan-300 rounded-xl text-xs font-black uppercase tracking-wider border border-cyan-500/30">Stage Timeline</span>
                <h3 class="text-lg sm:text-xl font-black text-white">Chronological Round Progression</h3>
            </div>
            <span class="text-xs text-slate-400 font-mono">
                Legend: 
                <span class="text-emerald-400 font-bold ml-1.5"><i class="fa-solid fa-circle text-[8px] mr-1"></i>Qualified</span>
                <span class="text-cyan-400 font-bold ml-2"><i class="fa-solid fa-circle text-[8px] mr-1"></i>Unlocked</span>
                <span class="text-amber-400 font-bold ml-2"><i class="fa-solid fa-circle text-[8px] mr-1"></i>Awaited</span>
                <span class="text-rose-400 font-bold ml-2"><i class="fa-solid fa-circle text-[8px] mr-1"></i>Eliminated</span>
                <span class="text-slate-500 font-bold ml-2"><i class="fa-solid fa-circle text-[8px] mr-1"></i>Locked</span>
            </span>
        </div>

        <!-- Vertical Timeline Container -->
        <div class="relative pl-6 sm:pl-8 space-y-6 before:content-[''] before:absolute before:left-3 sm:before:left-4 before:top-4 before:bottom-4 before:w-0.5 before:bg-gradient-to-b before:from-cyan-500/60 before:via-indigo-500/40 before:to-slate-800">

            <?php foreach ($processedRounds as $rIdx => $pr): 
                $r = $pr['round'];
                $ev = $pr['eval'];
                $st = $pr['status'];
                $thm = $pr['status_theme'];

                // Visual styling configurations per state
                $themeConfig = [
                    'emerald' => [
                        'border' => 'border-emerald-500/60 shadow-[0_0_25px_rgba(16,185,129,0.15)] bg-gradient-to-br from-[#091e14] via-[#0c2419] to-[#081510]',
                        'dot' => 'bg-emerald-400 text-slate-950 border-emerald-300 shadow-[0_0_15px_rgba(16,185,129,0.8)]',
                        'icon' => 'fa-solid fa-check',
                        'badge' => 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40',
                    ],
                    'cyan' => [
                        'border' => 'border-cyan-500/60 shadow-[0_0_25px_rgba(0,210,255,0.18)] bg-gradient-to-br from-[#091a2a] via-[#0c2238] to-[#081520]',
                        'dot' => 'bg-cyan-400 text-slate-950 border-cyan-300 shadow-[0_0_15px_rgba(0,210,255,0.8)] animate-pulse',
                        'icon' => 'fa-solid fa-unlock',
                        'badge' => 'bg-cyan-500/20 text-cyan-300 border border-cyan-500/40 animate-pulse',
                    ],
                    'amber' => [
                        'border' => 'border-amber-500/60 shadow-[0_0_25px_rgba(245,158,11,0.15)] bg-gradient-to-br from-[#1e1509] via-[#2a1c0d] to-[#140e06]',
                        'dot' => 'bg-amber-400 text-slate-950 border-amber-300 shadow-[0_0_15px_rgba(245,158,11,0.8)]',
                        'icon' => 'fa-regular fa-clock',
                        'badge' => 'bg-amber-500/20 text-amber-300 border border-amber-500/40',
                    ],
                    'rose' => [
                        'border' => 'border-rose-500/60 shadow-[0_0_25px_rgba(244,63,94,0.15)] bg-gradient-to-br from-[#1f0a0f] via-[#2c0e16] to-[#14070a]',
                        'dot' => 'bg-rose-500 text-white border-rose-300 shadow-[0_0_15px_rgba(244,63,94,0.8)]',
                        'icon' => 'fa-solid fa-xmark',
                        'badge' => 'bg-rose-500/20 text-rose-300 border border-rose-500/40',
                    ],
                    'slate' => [
                        'border' => 'border-slate-800/80 bg-slate-950/40 opacity-75',
                        'dot' => 'bg-slate-800 text-slate-400 border-slate-700',
                        'icon' => 'fa-solid fa-lock',
                        'badge' => 'bg-slate-800/60 text-slate-400 border border-slate-700/50',
                    ]
                ];
                $style = $themeConfig[$thm] ?? $themeConfig['slate'];
            ?>

                <!-- Individual Round Node Card -->
                <div class="relative group">
                    <!-- Timeline Node Icon -->
                    <div class="absolute -left-9 sm:-left-11 top-6 w-7 h-7 sm:w-8 sm:h-8 rounded-full flex items-center justify-center text-xs sm:text-sm font-black border-2 z-10 <?= $style['dot'] ?>">
                        <i class="<?= $style['icon'] ?>"></i>
                    </div>

                    <!-- Round Content Card -->
                    <div class="luxe-card p-6 sm:p-7 border-2 rounded-2xl relative transition-all duration-300 <?= $style['border'] ?>">
                        <div class="flex flex-col md:flex-row md:items-start justify-between gap-4">
                            <div>
                                <div class="flex items-center gap-2.5 flex-wrap">
                                    <span class="px-2.5 py-0.5 rounded-lg text-[11px] font-black uppercase tracking-wider <?= $style['badge'] ?>">
                                        <?= $pr['status_label'] ?>
                                    </span>
                                    <span class="text-xs text-slate-400 font-mono">
                                        Round <?= htmlspecialchars($r['round_number']) ?>
                                    </span>
                                    <?php if (!empty($r['stage_type'])): ?>
                                        <span class="text-xs text-slate-500 uppercase tracking-widest font-mono">
                                            &bull; <?= htmlspecialchars($r['stage_type']) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <h4 class="text-xl sm:text-2xl font-black text-white mt-2 leading-tight">
                                    <?= htmlspecialchars($r['round_name']) ?>
                                </h4>

                                <!-- Meta: Date, Time & Venue -->
                                <div class="mt-2 flex items-center gap-4 flex-wrap text-xs text-slate-300">
                                    <?php if (!empty($r['event_datetime'])): ?>
                                        <span class="flex items-center gap-1.5 text-cyan-400">
                                            <i class="fa-regular fa-calendar-check"></i>
                                            <span><?= htmlspecialchars($r['event_datetime']) ?></span>
                                        </span>
                                    <?php endif; ?>

                                    <?php if (!empty($r['venue'])): ?>
                                        <span class="flex items-center gap-1.5 text-rose-400">
                                            <i class="fa-solid fa-location-dot"></i>
                                            <span class="text-slate-200"><?= htmlspecialchars($r['venue']) ?></span>
                                        </span>
                                    <?php endif; ?>

                                    <span class="flex items-center gap-1.5 text-slate-400">
                                        <i class="fa-solid fa-bullseye"></i>
                                        <span>Passing Marks: <strong class="text-slate-200"><?= htmlspecialchars($r['passing_score']) ?> / <?= htmlspecialchars($r['max_score'] ?? 100) ?></strong></span>
                                    </span>
                                </div>
                            </div>

                            <!-- Score Badge Column (Only when published) -->
                            <?php if ($pr['score_display'] !== null): ?>
                                <div class="bg-black/60 border border-white/10 px-5 py-3 rounded-2xl text-center shrink-0 min-w-[130px]">
                                    <span class="text-[10px] text-slate-400 uppercase tracking-widest font-black block">Your Score</span>
                                    <span class="text-3xl font-black font-mono <?= $thm === 'emerald' ? 'text-emerald-400 drop-shadow-[0_0_15px_rgba(16,185,129,0.7)]' : 'text-rose-400 drop-shadow-[0_0_15px_rgba(244,63,94,0.7)]' ?> mt-0.5 block">
                                        <?= $pr['score_display'] ?>
                                        <span class="text-xs text-slate-400 font-normal">/ <?= htmlspecialchars($r['max_score'] ?? 100) ?></span>
                                    </span>
                                </div>
                            <?php elseif ($st === 'awaited'): ?>
                                <div class="bg-black/60 border border-amber-400/30 px-5 py-3 rounded-2xl text-center shrink-0">
                                    <span class="text-[10px] text-amber-300 uppercase tracking-widest font-black block">Score Status</span>
                                    <span class="text-xs text-slate-300 font-bold mt-1 block flex items-center justify-center gap-1.5">
                                        <i class="fa-solid fa-spinner fa-spin-pulse text-amber-400"></i>
                                        <span>Result Awaited</span>
                                    </span>
                                </div>
                            <?php elseif ($st === 'unlocked'): ?>
                                <div class="bg-black/60 border border-cyan-400/30 px-5 py-3 rounded-2xl text-center shrink-0">
                                    <span class="text-[10px] text-cyan-300 uppercase tracking-widest font-black block">Round State</span>
                                    <span class="text-xs text-cyan-300 font-bold mt-1 block flex items-center justify-center gap-1.5">
                                        <i class="fa-solid fa-bolt text-cyan-400"></i>
                                        <span>Ready to Compete</span>
                                    </span>
                                </div>
                            <?php else: ?>
                                <div class="bg-black/40 border border-white/5 px-4 py-2.5 rounded-2xl text-center shrink-0">
                                    <span class="text-xs text-slate-500 font-semibold block flex items-center justify-center gap-1.5">
                                        <i class="fa-solid fa-lock text-slate-600"></i>
                                        <span>Locked</span>
                                    </span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Instructions & Description (If Configured) -->
                        <?php if (!empty($r['instructions']) || !empty($r['rules'])): ?>
                            <div class="mt-4 pt-4 border-t border-white/10 text-xs text-slate-300 space-y-2">
                                <?php if (!empty($r['instructions'])): ?>
                                    <p class="leading-relaxed">
                                        <strong class="text-white font-bold"><i class="fa-solid fa-list-check text-cyan-400 mr-1.5"></i>Instructions:</strong> 
                                        <?= nl2br(htmlspecialchars($r['instructions'])) ?>
                                    </p>
                                <?php endif; ?>

                                <?php if (!empty($r['rules'])): ?>
                                    <p class="leading-relaxed text-slate-400">
                                        <strong class="text-slate-300 font-bold"><i class="fa-solid fa-scale-balanced text-indigo-400 mr-1.5"></i>Evaluation Rules:</strong> 
                                        <?= nl2br(htmlspecialchars($r['rules'])) ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <!-- Admin Feedback Block (Strict Rule 3: Only after results are published) -->
                        <?php if (!empty($pr['feedback_display'])): ?>
                            <div class="mt-4 p-4 rounded-xl bg-slate-950/90 border border-white/10 flex items-start gap-3">
                                <div class="w-8 h-8 rounded-lg bg-indigo-500/20 text-indigo-400 flex items-center justify-center text-sm shrink-0">
                                    <i class="fa-regular fa-comment-dots"></i>
                                </div>
                                <div class="flex-1 text-xs">
                                    <span class="text-[10px] text-slate-400 uppercase tracking-widest font-black block">Official Jury Feedback</span>
                                    <p class="text-slate-200 mt-0.5 leading-relaxed italic">
                                        "<?= htmlspecialchars($pr['feedback_display']) ?>"
                                    </p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            <?php endforeach; ?>

        </div>
    </div>

</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
