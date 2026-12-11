<?php
$pageTitle = "Campus Guide & Venues";
require_once __DIR__ . '/../includes/header.php';

$highlightId = (int)($_GET['highlight_id'] ?? 0);

// Fetch All Venues with their upcoming events count
$stmt = $pdo->query("
    SELECT v.*,
           (SELECT COUNT(*) FROM events WHERE venue_id = v.id AND event_date >= CURDATE()) AS upcoming_events_count
    FROM venues v
    ORDER BY v.building_block ASC, v.venue_name ASC
");
$venues = $stmt->fetchAll();
?>

<!-- Header -->
<div class="glass-card p-6 sm:p-7 mb-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-black text-white flex items-center gap-2.5">
                <i class="fa-solid fa-map-location-dot text-sky-400"></i>
                <span>Campus Guide & Event Venues</span>
            </h1>
            <p class="text-xs text-slate-400 mt-1">Easily find auditoriums, computer labs, seminar halls, and nearby facilities</p>
        </div>
        <div class="text-xs text-sky-300 bg-sky-950/60 border border-sky-800/40 px-4 py-2 rounded-2xl">
            <span class="font-bold"><?= count($venues) ?> Registered Event Venues</span>
        </div>
    </div>
</div>

<!-- Venues Grid (Blueprint Architecture Style) -->
<div class="grid grid-cols-1 md:grid-cols-2 gap-5">
    <?php foreach ($venues as $v): 
        $isHighlighted = ($highlightId === (int)$v['id']);
        $facilitiesList = array_filter(array_map('trim', explode(',', $v['facilities'] ?? '')));
    ?>
        <div class="blueprint-grid rounded-3xl p-6 <?= $isHighlighted ? 'border-2 border-sky-400 shadow-[0_0_30px_rgba(56,189,248,0.3)]' : '' ?> flex flex-col justify-between transition-all">
            
            <div>
                <!-- Block & Floor Badge -->
                <div class="flex items-center justify-between gap-2 mb-3">
                    <span class="px-3 py-1 bg-white/10 text-sky-200 rounded-xl text-[10px] font-bold uppercase tracking-wider border border-sky-400/20">
                        <?= htmlspecialchars($v['floor_level']) ?>
                    </span>
                    <span class="text-xs font-bold text-sky-400 flex items-center gap-1">
                        <i class="fa-solid fa-users text-[11px]"></i>
                        <span><?= $v['seating_capacity'] ?> Seats</span>
                    </span>
                </div>

                <!-- Venue Name -->
                <h2 class="text-lg font-black text-white">
                    <?= htmlspecialchars($v['venue_name']) ?>
                </h2>

                <p class="text-xs font-semibold text-sky-300 mt-0.5 flex items-center gap-1.5">
                    <i class="fa-regular fa-building"></i>
                    <span><?= htmlspecialchars($v['building_block']) ?></span>
                </p>

                <!-- Landmark -->
                <div class="mt-3 p-3 bg-black/40 rounded-2xl border border-white/5 text-xs text-slate-300">
                    <span class="text-[10px] uppercase font-bold text-slate-500 block tracking-wider">Exact Landmark</span>
                    <p class="font-semibold text-white mt-0.5 flex items-start gap-1.5">
                        <i class="fa-solid fa-diamond-turn-right text-rose-400 mt-0.5 text-xs"></i>
                        <span><?= htmlspecialchars($v['landmark']) ?></span>
                    </p>
                </div>

                <!-- Facilities Tags -->
                <?php if (!empty($facilitiesList)): ?>
                    <div class="mt-4">
                        <span class="text-[10px] uppercase font-bold text-slate-500 block tracking-wider mb-2">Available Facilities</span>
                        <div class="flex flex-wrap gap-1.5">
                            <?php foreach ($facilitiesList as $fac): ?>
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-emerald-950/80 text-emerald-300 rounded-lg text-[11px] font-medium border border-emerald-500/30">
                                    <i class="fa-solid fa-check text-[9px] text-emerald-400"></i>
                                    <span><?= htmlspecialchars($fac) ?></span>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Footer Meta & Activities linked -->
            <div class="mt-5 pt-4 border-t border-white/10 flex items-center justify-between">
                <span class="text-xs text-slate-400 font-medium">
                    <strong class="text-white"><?= $v['upcoming_events_count'] ?></strong> upcoming activities
                </span>
                <a href="<?= BASE_URL ?>/student/events.php" class="text-xs font-bold text-sky-400 hover:text-sky-300">
                    View Schedule &rarr;
                </a>
            </div>

        </div>
    <?php endforeach; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
