<?php
$pageTitle = "Campus Activities & Events";
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/progression_helper.php';

// Filter by activity type
$typeFilter = sanitize($_GET['type'] ?? 'all');
$search     = sanitize($_GET['search'] ?? '');

$sql = "
    SELECT e.*, v.venue_name, v.building_block, v.floor_level, c.club_name, c.logo AS club_logo,
           (SELECT COUNT(*) FROM event_registrations WHERE event_id = e.id AND is_deleted = 0 AND is_waitlist = 0 AND status IN ('registered', 'approved', 'checked_in')) AS registered_count,
           (SELECT status FROM event_registrations WHERE event_id = e.id AND user_id = ? AND is_deleted = 0 AND status NOT IN ('cancelled', 'expired') ORDER BY id DESC LIMIT 1) AS user_reg_status,
           (SELECT id FROM event_registrations WHERE event_id = e.id AND user_id = ? AND is_deleted = 0 AND status NOT IN ('cancelled', 'expired') ORDER BY id DESC LIMIT 1) AS user_reg_id,
           (SELECT competition_round FROM event_registrations WHERE event_id = e.id AND user_id = ? AND is_deleted = 0 AND status NOT IN ('cancelled', 'expired') ORDER BY id DESC LIMIT 1) AS user_comp_round
    FROM events e
    JOIN venues v ON e.venue_id = v.id
    JOIN clubs c ON e.club_id = c.id
    WHERE e.is_deleted = 0 AND e.status != 'cancelled'
";
$params = [$currentUser['id'], $currentUser['id'], $currentUser['id']];

if ($typeFilter !== 'all') {
    $sql .= " AND e.event_type = ?";
    $params[] = $typeFilter;
}

if (!empty($search)) {
    $sql .= " AND (e.title LIKE ? OR e.description LIKE ? OR c.club_name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql .= " ORDER BY e.event_date ASC, e.start_time ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$events = $stmt->fetchAll();
?>

<!-- Header & Filter Tabs -->
<div class="glass-card p-6 sm:p-7 space-y-5">
    
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <span class="px-2.5 py-0.5 bg-cyan-500/15 text-cyan-300 rounded-lg text-[11px] font-black uppercase tracking-wider border border-cyan-500/30">Action Center</span>
                <span class="text-xs text-slate-400 font-bold">&bull; Real-time status & passes</span>
            </div>
            <h1 class="text-xl sm:text-2xl font-black text-white flex items-center gap-2.5">
                <i class="fa-solid fa-calendar-star text-cyan-400"></i>
                <span>Explore Campus Activities</span>
            </h1>
            <p class="text-xs text-slate-400 mt-1">Browse workshops, technical competitions, seminars, and live club fests</p>
        </div>

        <!-- Search Bar -->
        <form method="GET" action="" class="flex items-center gap-2 w-full md:w-auto">
            <input type="hidden" name="type" value="<?= htmlspecialchars($typeFilter) ?>">
            <div class="relative w-full md:w-64">
                <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-500">
                    <i class="fa-solid fa-magnifying-glass text-xs"></i>
                </span>
                <input type="text" name="search" placeholder="Search events or clubs..." value="<?= htmlspecialchars($search) ?>"
                       class="w-full pl-9 pr-4 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-xs focus:outline-none focus:border-cyan-400 text-white placeholder-slate-500">
            </div>
            <button type="submit" class="px-4 py-2.5 btn-cyan-gradient rounded-xl text-xs font-black uppercase tracking-wider">
                Filter
            </button>
        </form>
    </div>

    <!-- Category Tabs -->
    <div class="flex items-center gap-2 overflow-x-auto pb-1 text-xs font-bold border-t border-white/[0.06] pt-4">
        <a href="?type=all<?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" 
           class="px-4 py-2 rounded-xl transition-all whitespace-nowrap <?= ($typeFilter === 'all') ? 'bg-cyan-500/20 text-cyan-300 border border-cyan-400/40 shadow-md' : 'bg-white/[0.03] text-slate-400 hover:bg-white/[0.07] hover:text-white' ?>">
            All Activities
        </a>
        <a href="?type=workshop<?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" 
           class="px-4 py-2 rounded-xl transition-all whitespace-nowrap <?= ($typeFilter === 'workshop') ? 'tag-gold text-amber-300 border border-amber-500/40' : 'bg-white/[0.03] text-slate-400 hover:bg-white/[0.07] hover:text-white' ?>">
            🛠️ Workshops
        </a>
        <a href="?type=competition<?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" 
           class="px-4 py-2 rounded-xl transition-all whitespace-nowrap <?= ($typeFilter === 'competition') ? 'tag-rose text-rose-300 border border-rose-500/40' : 'bg-white/[0.03] text-slate-400 hover:bg-white/[0.07] hover:text-white' ?>">
            🏆 Competitions
        </a>
        <a href="?type=seminar<?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" 
           class="px-4 py-2 rounded-xl transition-all whitespace-nowrap <?= ($typeFilter === 'seminar') ? 'tag-cyan text-cyan-300 border border-cyan-500/40' : 'bg-white/[0.03] text-slate-400 hover:bg-white/[0.07] hover:text-white' ?>">
            🎙️ Seminars
        </a>
        <a href="?type=club_activity<?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" 
           class="px-4 py-2 rounded-xl transition-all whitespace-nowrap <?= ($typeFilter === 'club_activity') ? 'bg-indigo-500/20 text-indigo-300 border border-indigo-500/40' : 'bg-white/[0.03] text-slate-400 hover:bg-white/[0.07] hover:text-white' ?>">
            🎪 Club Activities
        </a>
    </div>

</div>

<!-- Events Cards List -->
<?php if (empty($events)): ?>
    <div class="glass-card p-12 text-center">
        <div class="w-14 h-14 bg-white/5 text-slate-500 rounded-full flex items-center justify-center mx-auto mb-3 text-xl">
            <i class="fa-solid fa-calendar-xmark"></i>
        </div>
        <h3 class="text-base font-bold text-white">No activities found</h3>
        <p class="text-xs text-slate-400 mt-1">Try resetting the category filter or search query.</p>
    </div>
<?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <?php foreach ($events as $e): 
            $imgUrl = getStudentEventImageUrl($e);
            $userReg = !empty($e['user_reg_status']) ? [
                'id' => (int)($e['user_reg_id'] ?? 0),
                'status' => $e['user_reg_status'],
                'user_id' => $currentUser['id']
            ] : null;

            $isRegistered = ($userReg !== null);
            $isCompetition = ($e['event_type'] === 'competition');

            $compProg = null;
            if ($isCompetition && $userReg) {
                $compProg = getStudentCompetitionProgression($pdo, (int)$e['id'], (int)$userReg['id']);
            }

            $lifecycle = getStudentEventLifecycleStatus($e, $userReg, $compProg);
            $pct = min(100, round(($e['registered_count'] / $e['max_seats']) * 100));
            $elig = checkStudentEventEligibility($pdo, (int)$currentUser['id'], $e);
        ?>
            <div class="glass-card p-6 sm:p-7 flex flex-col justify-between group hover:border-cyan-500/40 transition-all overflow-hidden">
                
                <div>
                    <!-- Top Banner Image with Overlay Badges (Matches Admin Event Content) -->
                    <div class="h-44 sm:h-48 w-full rounded-2xl overflow-hidden relative mb-4 bg-slate-900 border border-white/10 group-hover:border-cyan-400/30 transition-colors shadow-md">
                        <img src="<?= htmlspecialchars($imgUrl) ?>" 
                             alt="<?= htmlspecialchars($e['title']) ?>" 
                             class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                             onerror="this.onerror=null; this.src='<?= BASE_URL ?>/assets/images/events/default.svg';">
                        <div class="absolute inset-0 bg-gradient-to-t from-[#0b1120] via-black/20 to-black/60 p-3.5 flex flex-col justify-between">
                            
                            <!-- Floating Top Badges -->
                            <div class="flex items-center justify-between z-10">
                                <span class="px-2.5 py-1 rounded-xl text-[10px] font-black uppercase tracking-wider backdrop-blur-md shadow-md <?= $e['event_type'] === 'workshop' ? 'bg-amber-500/90 text-white' : ($e['event_type'] === 'competition' ? 'bg-rose-500/90 text-white' : 'bg-cyan-500/90 text-slate-950') ?>">
                                    <?= htmlspecialchars(str_replace('_', ' ', $e['event_type'])) ?>
                                </span>

                                <?php if ($lifecycle['status_key'] === 'not_attended'): ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-rose-600/90 text-white rounded-full text-[10px] font-black uppercase tracking-wider shadow-md">
                                        <i class="fa-solid fa-user-xmark"></i> Not Attended
                                    </span>
                                <?php elseif ($lifecycle['status_key'] === 'winner'): ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-amber-500/95 text-slate-950 rounded-full text-[10px] font-black uppercase tracking-wider shadow-md">
                                        <i class="fa-solid fa-trophy"></i> Winner
                                    </span>
                                <?php elseif ($lifecycle['status_key'] === 'runner_up'): ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-slate-200 text-slate-950 rounded-full text-[10px] font-black uppercase tracking-wider shadow-md">
                                        <i class="fa-solid fa-medal"></i> Runner-Up
                                    </span>
                                <?php elseif ($lifecycle['status_key'] === 'third_place'): ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-amber-700/95 text-white rounded-full text-[10px] font-black uppercase tracking-wider shadow-md">
                                        <i class="fa-solid fa-award"></i> 2nd Runner-Up
                                    </span>
                                <?php elseif ($lifecycle['status_key'] === 'eliminated'): ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-rose-500/90 text-white rounded-full text-[10px] font-black uppercase tracking-wider shadow-md">
                                        <i class="fa-solid fa-circle-xmark"></i> Eliminated
                                    </span>
                                <?php elseif ($lifecycle['status_key'] === 'result_awaited'): ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-amber-500/90 text-slate-950 rounded-full text-[10px] font-black uppercase tracking-wider shadow-md">
                                        <i class="fa-solid fa-clock-rotate-left"></i> Result Awaited
                                    </span>
                                <?php elseif ($lifecycle['status_key'] === 'completed'): ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-emerald-500/90 text-white rounded-full text-[10px] font-black uppercase tracking-wider shadow-md">
                                        <i class="fa-solid fa-circle-check"></i> Completed
                                    </span>
                                <?php elseif ($lifecycle['status_key'] === 'in_progress'): ?>
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-emerald-500/90 text-white rounded-full text-[10px] font-black uppercase tracking-wider shadow-md">
                                        <span class="w-1.5 h-1.5 rounded-full bg-white animate-ping"></span>
                                        <span>Live Now</span>
                                    </span>
                                <?php elseif ($isRegistered && ($userReg['status'] ?? '') === 'waitlisted'): ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-amber-500/95 text-slate-950 rounded-full text-[10px] font-black uppercase tracking-wider shadow-md">
                                        <i class="fa-solid fa-clock"></i> Waitlisted
                                    </span>
                                <?php elseif ($isRegistered): ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-cyan-500/95 text-slate-950 rounded-full text-[10px] font-black uppercase tracking-wider shadow-md">
                                        <i class="fa-solid fa-ticket"></i> Registered
                                    </span>
                                <?php elseif ($lifecycle['is_ended']): ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-slate-800/90 text-slate-300 rounded-full text-[10px] font-bold border border-white/10 backdrop-blur-md">
                                        <i class="fa-solid fa-flag-checkered"></i> Concluded
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-indigo-600/90 text-white rounded-full text-[10px] font-black uppercase tracking-wider shadow-md">
                                        <i class="fa-solid fa-lock-open"></i> Open
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Title & Details -->
                    <h2 class="text-lg sm:text-xl font-black text-white group-hover:text-cyan-300 transition-colors leading-snug">
                        <?= htmlspecialchars($e['title']) ?>
                    </h2>

                    <p class="text-xs text-slate-300 mt-2 line-clamp-2 leading-relaxed">
                        <?= htmlspecialchars($e['description']) ?>
                    </p>

                    <!-- Organizer & Venue Meta -->
                    <div class="mt-4 space-y-2 text-xs text-slate-300 bg-white/[0.02] p-3.5 rounded-2xl border border-white/[0.05]">
                        <div class="flex items-center justify-between">
                            <span class="text-slate-400 font-semibold">Schedule:</span>
                            <span class="font-bold text-white flex items-center gap-1.5">
                                <i class="fa-regular fa-calendar text-cyan-400"></i>
                                <?= date('d M Y', strtotime($e['event_date'])) ?> &bull; <?= date('h:i A', strtotime($e['start_time'])) ?> - <?= date('h:i A', strtotime($e['end_time'])) ?>
                            </span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-slate-400 font-semibold">Venue:</span>
                            <span class="font-bold text-slate-200 flex items-center gap-1 truncate max-w-[200px]">
                                <i class="fa-solid fa-location-dot text-rose-400"></i>
                                <?= htmlspecialchars($e['venue_name']) ?>
                            </span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-slate-400 font-semibold">Club:</span>
                            <span class="font-bold text-indigo-300 flex items-center gap-1 truncate">
                                <i class="fa-solid fa-people-roof text-indigo-400"></i>
                                <?= htmlspecialchars($e['club_name']) ?>
                            </span>
                        </div>
                        <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-white/[0.05]">
                            <span class="text-slate-400 font-semibold shrink-0">Eligibility:</span>
                            <div class="flex items-center gap-1.5 min-w-0">
                                <span class="text-[11px] text-slate-300 truncate" title="<?= htmlspecialchars($elig['requirement_summary']) ?>">
                                    <?= htmlspecialchars($elig['requirement_summary']) ?>
                                </span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase shrink-0 <?= $elig['eligible'] ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/35' : 'bg-rose-500/20 text-rose-300 border border-rose-500/35' ?>">
                                    <?= $elig['eligible'] ? 'Eligible' : 'Not Eligible' ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Footer Dynamic Action Buttons -->
                <div class="mt-5 pt-4 border-t border-white/[0.06] flex items-center justify-between gap-3">
                    <a href="<?= BASE_URL ?>/student/event_detail.php?id=<?= $e['id'] ?>" 
                       class="px-3.5 py-2.5 bg-white/5 hover:bg-white/10 text-slate-300 hover:text-white rounded-xl text-xs font-bold transition-colors">
                        Details
                    </a>

                    <!-- Contextual Dynamic Primary Action -->
                    <?php if ($lifecycle['status_key'] === 'in_progress'): ?>
                        <a href="<?= BASE_URL ?>/student/event_detail.php?id=<?= $e['id'] ?>" 
                           class="px-5 py-2.5 bg-gradient-to-r from-emerald-500 to-teal-500 hover:from-emerald-400 hover:to-teal-400 text-slate-950 font-black rounded-xl text-xs uppercase tracking-wider flex items-center gap-1.5 shadow-lg shadow-emerald-500/30 hover:-translate-y-0.5 transition-all">
                            <i class="fa-solid fa-tower-broadcast animate-pulse"></i>
                            <span>Open Event</span>
                        </a>
                    <?php elseif ($lifecycle['status_key'] === 'not_attended'): ?>
                        <a href="<?= BASE_URL ?>/student/event_detail.php?id=<?= $e['id'] ?>" 
                           class="px-5 py-2.5 bg-slate-900 border border-white/10 text-slate-300 hover:text-white rounded-xl text-xs font-bold flex items-center gap-1.5 transition-colors">
                            <i class="fa-solid fa-circle-info text-rose-400"></i>
                            <span>Event Closed</span>
                        </a>
                    <?php elseif ($isRegistered && ($userReg['status'] ?? '') === 'waitlisted'): ?>
                        <a href="<?= BASE_URL ?>/student/event_detail.php?id=<?= $e['id'] ?>" 
                           class="px-5 py-2.5 bg-amber-500/20 hover:bg-amber-500/30 text-amber-200 border border-amber-400/45 rounded-xl text-xs font-black uppercase tracking-wider flex items-center gap-1.5 transition-all">
                            <i class="fa-solid fa-clock"></i>
                            <span>Waitlisted</span>
                        </a>
                    <?php elseif ($isRegistered && $lifecycle['is_upcoming']): ?>
                        <a href="<?= BASE_URL ?>/student/event_detail.php?id=<?= $e['id'] ?>" 
                           class="px-5 py-2.5 btn-cyan-gradient rounded-xl text-xs font-black uppercase tracking-wider flex items-center gap-1.5 shadow-lg shadow-cyan-500/30 hover:-translate-y-0.5 transition-all">
                            <i class="fa-solid fa-ticket"></i>
                            <span>View Pass</span>
                        </a>
                    <?php elseif ($isRegistered && ($lifecycle['is_completed'] || $lifecycle['status_key'] === 'winner' || $lifecycle['status_key'] === 'runner_up' || $lifecycle['status_key'] === 'third_place' || $lifecycle['status_key'] === 'eliminated' || $lifecycle['status_key'] === 'result_awaited')): ?>
                        <a href="<?= BASE_URL ?>/student/event_detail.php?id=<?= $e['id'] ?>" 
                           class="px-5 py-2.5 bg-slate-900 border border-cyan-500/30 text-cyan-300 hover:text-white rounded-xl text-xs font-bold flex items-center gap-1.5 transition-colors">
                            <i class="fa-solid fa-award text-cyan-400"></i>
                            <span>View Results</span>
                        </a>
                    <?php elseif ($isCompetition && $isRegistered && $compProg && !empty($compProg['has_rounds'])): ?>
                        <a href="<?= BASE_URL ?>/student/event_detail.php?id=<?= $e['id'] ?>#competition-tracker" 
                           class="px-5 py-2.5 btn-purple-gradient rounded-xl text-xs font-black uppercase tracking-wider flex items-center gap-1.5 shadow-lg shadow-purple-500/30 hover:-translate-y-0.5 transition-all">
                            <i class="fa-solid fa-trophy"></i>
                            <span>Track Progress</span>
                        </a>
                    <?php elseif ($lifecycle['is_ended']): ?>
                        <a href="<?= BASE_URL ?>/student/event_detail.php?id=<?= $e['id'] ?>" 
                           class="px-5 py-2.5 bg-slate-900 border border-white/10 text-slate-300 hover:text-white rounded-xl text-xs font-bold flex items-center gap-1.5 transition-colors">
                            <i class="fa-solid fa-circle-info text-slate-400"></i>
                            <span>View Details</span>
                        </a>
                    <?php elseif (!$elig['eligible']): ?>
                        <button type="button"
                                onclick='showIneligibleAlert(<?= json_encode($elig["reason"]) ?>, <?= json_encode($elig["requirement_summary"]) ?>, <?= json_encode(trim($elig["student_course"] . " " . $elig["student_semester"])) ?>)'
                                class="px-5 py-2.5 bg-rose-950/70 hover:bg-rose-900/80 text-rose-200 border border-rose-500/40 rounded-xl text-xs font-black uppercase tracking-wider flex items-center gap-1.5 cursor-not-allowed transition-all"
                                title="<?= htmlspecialchars($elig['reason']) ?>">
                            <i class="fa-solid fa-ban"></i>
                            <span>Not Eligible</span>
                        </button>
                    <?php else: ?>
                        <?php $isFullForWaitlist = ((int)$e['registered_count'] >= (int)$e['max_seats']); ?>
                        <a href="<?= BASE_URL ?>/student/event_detail.php?id=<?= $e['id'] ?>" 
                           class="px-5 py-2.5 <?= $isFullForWaitlist ? 'bg-gradient-to-r from-amber-400 to-orange-500 text-slate-950 shadow-amber-500/30' : 'btn-cyan-gradient shadow-cyan-500/30' ?> rounded-xl text-xs font-black uppercase tracking-wider flex items-center gap-1.5 shadow-lg hover:-translate-y-0.5 transition-all">
                            <i class="fa-solid <?= $isFullForWaitlist ? 'fa-user-clock' : 'fa-arrow-right-to-bracket' ?>"></i>
                            <span><?= $isFullForWaitlist ? 'Join Waitlist' : 'Register Now' ?></span>
                        </a>
                    <?php endif; ?>
                </div>

            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<script>
function escapeEligHtml(str) {
    return String(str || '').replace(/[&<>"']/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s]));
}
function showIneligibleAlert(reason, requirement, studentProfile) {
    if (typeof Swal !== 'undefined') {
        Swal.fire({
            icon: 'warning',
            title: 'Registration Not Available',
            html: `<div style="text-align:left;font-size:13px;line-height:1.6;color:#cbd5e1;">
                    <p style="margin-bottom:10px;color:#fecdd3;font-weight:600;">${escapeEligHtml(reason)}</p>
                    <div style="background:rgba(15,23,42,0.9);border:1px solid rgba(255,255,255,0.12);border-radius:12px;padding:12px;font-size:12px;">
                        <div><strong style="color:#67e8f9;">Event Eligibility:</strong> ${escapeEligHtml(requirement)}</div>
                        <div style="margin-top:4px;"><strong style="color:#c4b5fd;">Your Profile:</strong> ${escapeEligHtml(studentProfile || 'Not specified')}</div>
                    </div>
                   </div>`,
            background: '#0c1224',
            color: '#f8fafc',
            confirmButtonColor: '#6366f1',
            confirmButtonText: 'Understood'
        });
    } else {
        alert('Registration Not Available\n\n' + reason);
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

