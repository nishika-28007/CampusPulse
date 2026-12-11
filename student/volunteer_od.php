<?php
// student/volunteer_od.php - Student Volunteer Hub & Official OD Slip Center
$pageTitle = "Volunteer & OD Hub";
require_once __DIR__ . '/../includes/header.php';

// Handle Action: Apply for Volunteer Role
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_apply_volunteer'])) {
    $openingId = (int)$_POST['opening_id'];
    $eventId   = (int)$_POST['event_id'];

    $chk = $pdo->prepare("SELECT id FROM volunteer_applications WHERE opening_id = ? AND user_id = ?");
    $chk->execute([$openingId, $currentUser['id']]);

    if ($chk->fetch()) {
        setFlash('info', 'You have already applied for this duty opening.');
    } else {
        $odCode = generateOdRefCode($currentUser['id']);
        $ins = $pdo->prepare("INSERT INTO volunteer_applications (opening_id, event_id, user_id, od_reference_code, status, od_issued) VALUES (?, ?, ?, ?, 'pending', 0)");
        $ins->execute([$openingId, $eventId, $currentUser['id'], $odCode]);

        setFlash('success', 'Volunteer application submitted successfully! It is now under admin review.');
    }
    redirect(BASE_URL . '/student/volunteer_od.php');
}

// 1. Fetch Student's Volunteer Duties & OD Passes
$myDutiesStmt = $pdo->prepare("
    SELECT va.*, vo.role_title, vo.reporting_time, vo.duty_description,
           e.title AS event_title, e.event_date, e.start_time, e.end_time,
           v.venue_name, v.building_block, c.club_name, c.faculty_advisor
    FROM volunteer_applications va
    JOIN volunteer_openings vo ON va.opening_id = vo.id
    JOIN events e ON va.event_id = e.id
    JOIN venues v ON e.venue_id = v.id
    JOIN clubs c ON e.club_id = c.id
    WHERE va.user_id = ? AND va.is_deleted = 0 AND vo.is_deleted = 0 AND e.is_deleted = 0
    ORDER BY va.id DESC
");
$myDutiesStmt->execute([$currentUser['id']]);
$myDuties = $myDutiesStmt->fetchAll();

// 2. Fetch Open Volunteer Calls
$openingsStmt = $pdo->query("
    SELECT vo.*, e.title AS event_title, e.event_date, e.start_time, e.end_time,
           v.venue_name, c.club_name
    FROM volunteer_openings vo
    JOIN events e ON vo.event_id = e.id
    JOIN venues v ON e.venue_id = v.id
    JOIN clubs c ON e.club_id = c.id
    WHERE vo.status = 'open' AND vo.is_deleted = 0 AND e.is_deleted = 0 AND e.status != 'cancelled' AND e.event_date >= CURDATE()
    ORDER BY e.event_date ASC
");
$openings = $openingsStmt->fetchAll();
?>

<!-- Header Banner -->
<div class="glass-card p-6 sm:p-8 space-y-6">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
        <div>
            <div class="flex items-center gap-3">
                <span class="px-3 py-1 bg-emerald-500/20 text-emerald-300 rounded-xl text-xs font-black uppercase tracking-wider border border-emerald-500/30">Academic Exemption</span>
                <span class="text-xs text-slate-400 font-bold flex items-center gap-1"><i class="fa-solid fa-stamp text-cyan-400"></i> Verified OD System</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-black text-white mt-2 flex items-center gap-3">
                <i class="fa-solid fa-handshake-angle text-cyan-400"></i>
                <span>Volunteer & On-Duty (OD) Leave Hub</span>
            </h1>
            <p class="text-xs sm:text-sm text-slate-400 mt-1">Serve on event organizing committees, track your duty stages, and obtain official academic OD attendance passes</p>
        </div>

        <div class="flex items-center gap-3">
            <a href="<?= BASE_URL ?>/student/overview.php" class="px-5 py-3 btn-cyan-gradient font-black text-xs uppercase tracking-wider rounded-2xl shadow-lg shadow-cyan-500/30 flex items-center gap-2">
                <i class="fa-solid fa-house"></i>
                <span>Back to Overview</span>
            </a>
        </div>
    </div>
</div>

<!-- ==========================================
     MY VOLUNTEER DUTIES & PROGRESS JOURNEYS
     ========================================== -->
<div class="glass-card p-6 sm:p-8 space-y-6">
    <div class="flex items-center justify-between pb-3 border-b border-white/10">
        <h2 class="text-base sm:text-lg font-black text-white flex items-center gap-2.5">
            <i class="fa-solid fa-file-signature text-emerald-400"></i>
            <span>My Duty Assignments & Visual OD Status Journey</span>
        </h2>
        <span class="text-xs text-slate-400 font-bold font-mono"><?= count($myDuties) ?> Duty Record(s)</span>
    </div>

    <?php if (empty($myDuties)): ?>
        <div class="py-10 text-center text-slate-500 text-xs">
            <i class="fa-solid fa-user-clock text-3xl mb-2 block"></i>
            <span>You have not applied for any event volunteer roles yet. Explore open calls below!</span>
        </div>
    <?php else: ?>
        <div class="space-y-6">
            <?php foreach ($myDuties as $duty): 
                $st = $duty['status'];
                $isRejected = ($st === 'rejected');
                $isApproved = ($st === 'approved' || $st === 'duty_completed');
                $isOdReady  = (!$isRejected) && ($st === 'duty_completed' || (!empty($duty['od_issued']) && $duty['od_issued'] == 1));

                $badgeClass = 'bg-amber-500/20 text-amber-300 border-amber-500/40';
                $badgeText  = 'Under Review (Pending)';
                if ($isRejected) {
                    $badgeClass = 'bg-rose-500/20 text-rose-300 border-rose-500/40';
                    $badgeText  = 'Application Rejected';
                } elseif ($isOdReady) {
                    $badgeClass = 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40';
                    $badgeText  = 'Duty Verified & OD Issued';
                } elseif ($isApproved) {
                    $badgeClass = 'bg-indigo-500/20 text-indigo-300 border-indigo-500/40';
                    $badgeText  = 'Shift Approved';
                }
            ?>
                <div class="luxe-card p-6 sm:p-7 border <?= $isRejected ? 'border-rose-500/30' : ($isOdReady ? 'border-emerald-500/40' : 'border-indigo-500/30') ?> bg-[#0c1424] space-y-5">
                    
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                        <div>
                            <div class="flex items-center gap-2.5 mb-2 flex-wrap">
                                <span class="px-3 py-1 rounded-xl text-[10px] font-black uppercase tracking-wider border <?= $badgeClass ?>">
                                    <?= $badgeText ?>
                                </span>
                                <?php if (!$isRejected && !empty($duty['od_reference_code'])): ?>
                                    <span class="text-xs font-mono font-bold text-cyan-300 bg-black/60 px-3 py-1 rounded-xl border border-white/10">
                                        OD Ref: <?= htmlspecialchars($duty['od_reference_code']) ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <h3 class="text-lg sm:text-xl font-black text-white leading-snug">
                                <?= htmlspecialchars($duty['role_title']) ?> &bull; <?= htmlspecialchars($duty['event_title']) ?>
                            </h3>
                            <p class="text-xs text-slate-300 mt-1 flex flex-wrap items-center gap-3">
                                <span><i class="fa-regular fa-calendar text-cyan-400 mr-1"></i> <?= date('l, d M Y', strtotime($duty['event_date'])) ?></span>
                                <span>&bull;</span>
                                <span>Reporting: <strong class="text-white"><?= date('h:i A', strtotime($duty['reporting_time'])) ?></strong></span>
                                <span>&bull;</span>
                                <span>Venue: <strong class="text-slate-200"><?= htmlspecialchars($duty['venue_name']) ?></strong></span>
                            </p>
                        </div>

                        <!-- Action Buttons: View OD Slip & Download PDF -->
                        <div class="flex items-center gap-2.5 shrink-0 flex-wrap">
                            <?php if ($isOdReady): ?>
                                <!-- On-Screen View Modal Button -->
                                <button type="button" 
                                        onclick='openStudentOdModal(<?= json_encode($duty) ?>)' 
                                        class="px-4 py-2.5 rounded-xl bg-purple-500/20 hover:bg-purple-500 text-purple-300 hover:text-white border border-purple-500/40 font-black text-xs transition-all flex items-center gap-2 cursor-pointer shadow-sm">
                                    <i class="fa-solid fa-eye text-xs"></i>
                                    <span>View Slip</span>
                                </button>

                                <!-- Direct Print / Download PDF Window -->
                                <a href="<?= BASE_URL ?>/student/print_od.php?id=<?= $duty['id'] ?>" 
                                   target="_blank" 
                                   class="px-5 py-2.5 btn-cyan-gradient rounded-xl text-xs font-black uppercase tracking-wider flex items-center gap-2 shadow-lg shadow-cyan-500/30 hover:scale-105 transition-all">
                                    <i class="fa-solid fa-download"></i>
                                    <span>Download OD Slip</span>
                                </a>
                            <?php elseif ($isRejected): ?>
                                <span class="px-3.5 py-2 rounded-xl bg-rose-500/15 text-rose-300 border border-rose-500/30 text-xs font-black flex items-center gap-1.5">
                                    <i class="fa-solid fa-ban text-xs"></i>
                                    <span>Duty Application Rejected</span>
                                </span>
                            <?php elseif ($isApproved): ?>
                                <span class="px-3.5 py-2 rounded-xl bg-indigo-500/15 text-indigo-300 border border-indigo-500/30 text-xs font-black flex items-center gap-1.5">
                                    <i class="fa-solid fa-circle-check text-xs"></i>
                                    <span>Approved &bull; OD unlocks after duty</span>
                                </span>
                            <?php else: ?>
                                <span class="px-3.5 py-2 rounded-xl bg-amber-500/15 text-amber-300 border border-amber-500/30 text-xs font-black flex items-center gap-1.5">
                                    <i class="fa-regular fa-clock text-xs"></i>
                                    <span>Review in progress</span>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Rejection Alert Notice -->
                    <?php if ($isRejected): ?>
                        <div class="p-3.5 rounded-xl bg-rose-500/10 border border-rose-500/30 text-xs text-rose-300 flex items-center gap-2.5">
                            <i class="fa-solid fa-circle-exclamation text-base shrink-0"></i>
                            <span>This volunteer duty application was declined by the event organizing committee. An academic On-Duty attendance slip is not issued for this application.</span>
                        </div>
                    <?php endif; ?>

                    <!-- Visual 5-Stage Status Journey Tracker -->
                    <div class="pt-3 border-t border-white/[0.06]">
                        <span class="text-[11px] font-black text-slate-400 uppercase tracking-widest block mb-3">Volunteer Progress Lifecycle:</span>
                        <div class="grid grid-cols-1 sm:grid-cols-5 gap-2.5 text-xs">
                            
                            <!-- 1. Applied -->
                            <div class="bg-black/50 p-3 rounded-xl border border-emerald-500/40 text-center">
                                <i class="fa-solid fa-circle-check text-emerald-400 block mb-1"></i>
                                <span class="font-bold text-white block">1. Applied</span>
                                <span class="text-[10px] text-emerald-400 font-semibold">Done ✓</span>
                            </div>

                            <!-- 2. Approval -->
                            <div class="bg-black/50 p-3 rounded-xl border <?= $isRejected ? 'border-rose-500/40' : ($isApproved ? 'border-emerald-500/40' : 'border-amber-500/40') ?> text-center">
                                <i class="fa-solid <?= $isRejected ? 'fa-circle-xmark text-rose-400' : ($isApproved ? 'fa-circle-check text-emerald-400' : 'fa-spinner animate-spin text-amber-400') ?> block mb-1"></i>
                                <span class="font-bold text-white block">2. Approval</span>
                                <span class="text-[10px] <?= $isRejected ? 'text-rose-400' : ($isApproved ? 'text-emerald-400' : 'text-amber-400') ?> font-semibold">
                                    <?= $isRejected ? 'Rejected ✕' : ($isApproved ? 'Approved ✓' : 'Under Review') ?>
                                </span>
                            </div>

                            <!-- 3. Duty Assigned -->
                            <div class="bg-black/50 p-3 rounded-xl border <?= $isRejected ? 'border-white/10 opacity-50' : ($isApproved ? 'border-emerald-500/40' : 'border-white/10') ?> text-center">
                                <i class="fa-solid <?= $isApproved ? 'fa-circle-check text-emerald-400' : 'fa-hourglass text-slate-500' ?> block mb-1"></i>
                                <span class="font-bold text-white block">3. Duty Assigned</span>
                                <span class="text-[10px] <?= $isApproved ? 'text-emerald-400' : 'text-slate-500' ?> font-semibold"><?= $isApproved ? 'Active ✓' : 'Scheduled' ?></span>
                            </div>

                            <!-- 4. Deployment -->
                            <div class="bg-black/50 p-3 rounded-xl border <?= $isOdReady ? 'border-emerald-500/40' : 'border-white/10' ?> text-center">
                                <i class="fa-solid fa-flag <?= $isOdReady ? 'text-emerald-400' : 'text-slate-400' ?> block mb-1"></i>
                                <span class="font-bold text-white block">4. Deployment</span>
                                <span class="text-[10px] <?= $isOdReady ? 'text-emerald-400' : 'text-slate-400' ?> font-semibold"><?= $isOdReady ? 'Completed ✓' : 'On Event Day' ?></span>
                            </div>

                            <!-- 5. OD Ready -->
                            <div class="bg-black/50 p-3 rounded-xl border <?= $isOdReady ? 'border-emerald-500/40' : 'border-white/10' ?> text-center">
                                <i class="fa-solid <?= $isOdReady ? 'fa-stamp text-emerald-400' : 'fa-lock text-slate-500' ?> block mb-1"></i>
                                <span class="font-bold text-white block">5. OD Ready</span>
                                <span class="text-[10px] <?= $isOdReady ? 'text-emerald-400' : 'text-slate-500' ?> font-semibold"><?= $isOdReady ? 'Verified Slip ✓' : 'Locked' ?></span>
                            </div>

                        </div>
                    </div>

                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- ==========================================
     OPEN VOLUNTEER CALLS
     ========================================== -->
<div class="glass-card p-6 sm:p-8 space-y-6">
    <div class="flex items-center justify-between pb-3 border-b border-white/10">
        <h2 class="text-base sm:text-lg font-black text-white flex items-center gap-2.5">
            <i class="fa-solid fa-bullhorn text-amber-400"></i>
            <span>Open Volunteer Calls (Apply for Duty)</span>
        </h2>
        <span class="text-xs text-slate-400 font-bold"><?= count($openings) ?> Open Position(s)</span>
    </div>

    <?php if (empty($openings)): ?>
        <p class="text-xs text-slate-500 py-4 text-center">No open volunteer requirements currently.</p>
    <?php else: ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
            <?php foreach ($openings as $op): ?>
                <div class="glass-card p-6 flex flex-col justify-between group hover:border-cyan-500/40 transition-all">
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-2">
                            <span class="px-2.5 py-1 bg-cyan-500/15 text-cyan-300 border border-cyan-500/30 rounded-xl text-[10px] font-black uppercase tracking-wider">
                                <?= $op['slots_required'] ?> Slots Needed
                            </span>
                            <span class="text-xs font-bold text-indigo-300 truncate max-w-[150px]">
                                <?= htmlspecialchars($op['club_name']) ?>
                            </span>
                        </div>

                        <h3 class="text-base sm:text-lg font-black text-white group-hover:text-cyan-300 transition-colors">
                            <?= htmlspecialchars($op['role_title']) ?>
                        </h3>
                        <p class="text-xs font-bold text-slate-300 mt-1"><?= htmlspecialchars($op['event_title']) ?></p>
                        <p class="text-xs text-slate-400 mt-2 leading-relaxed"><?= htmlspecialchars($op['duty_description']) ?></p>

                        <div class="mt-4 text-xs text-slate-300 space-y-1.5 bg-white/[0.02] p-3 rounded-2xl border border-white/[0.05]">
                            <p><i class="fa-regular fa-clock text-cyan-400 mr-1.5"></i> Reporting: <strong class="text-white"><?= date('h:i A', strtotime($op['reporting_time'])) ?></strong></p>
                            <p><i class="fa-solid fa-location-dot text-rose-400 mr-1.5"></i> Venue: <strong class="text-slate-200"><?= htmlspecialchars($op['venue_name']) ?></strong></p>
                        </div>
                    </div>

                    <form method="POST" action="" class="mt-5 pt-4 border-t border-white/[0.06]">
                        <input type="hidden" name="opening_id" value="<?= $op['id'] ?>">
                        <input type="hidden" name="event_id" value="<?= $op['event_id'] ?>">
                        <button type="submit" name="action_apply_volunteer" class="w-full py-3 btn-cyan-gradient rounded-xl text-xs font-black uppercase tracking-wider flex items-center justify-center gap-2 shadow-lg shadow-cyan-500/20 hover:-translate-y-0.5 transition-all">
                            <i class="fa-solid fa-hand-holding-hand"></i>
                            <span>Apply for Duty Role</span>
                        </button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- ==========================================
     STUDENT OD SLIP PREVIEW MODAL
     ========================================== -->
<div id="student-od-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/85 backdrop-blur-md p-4">
    <div class="bg-[#0b1020] border border-cyan-500/40 rounded-3xl max-w-xl w-full p-6 sm:p-8 space-y-5 shadow-2xl relative">
        
        <div class="flex items-center justify-between border-b border-white/10 pb-4">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-cyan-500 to-blue-600 text-slate-950 font-black flex items-center justify-center text-lg shadow-md shadow-cyan-500/20">
                    <i class="fa-solid fa-stamp"></i>
                </div>
                <div>
                    <h3 class="text-base sm:text-lg font-black text-white font-heading">Official OD Attendance Slip</h3>
                    <p class="text-[11px] text-cyan-300/80 font-mono">Academic Duty Exemption & Attendance Clearance</p>
                </div>
            </div>
            <button type="button" onclick="closeStudentOdModal()" class="text-slate-400 hover:text-white text-lg cursor-pointer">✕</button>
        </div>

        <!-- Slip Content Preview -->
        <div class="bg-[#070b16] p-6 rounded-2xl border border-white/10 space-y-4">
            <div class="flex items-center justify-between border-b border-white/10 pb-3">
                <div>
                    <span class="text-xs uppercase font-mono font-bold text-cyan-400">CampusPulse &bull; Office of Student Affairs</span>
                    <h4 class="text-sm font-black text-white mt-0.5">ACADEMIC ON-DUTY (OD) CLEARANCE</h4>
                </div>
                <div class="text-right">
                    <span class="text-[10px] text-slate-400 uppercase font-mono">Reference Code</span>
                    <div id="st_modal_od_code" class="text-xs font-black font-mono text-emerald-400">OD-REF</div>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4 text-xs">
                <div>
                    <span class="text-slate-400">Student:</span>
                    <div class="font-extrabold text-white text-sm"><?= htmlspecialchars($currentUser['full_name']) ?></div>
                    <div class="text-[11px] text-cyan-300 font-mono"><?= htmlspecialchars($currentUser['roll_number']) ?></div>
                </div>
                <div>
                    <span class="text-slate-400">Department:</span>
                    <div class="font-bold text-slate-200"><?= htmlspecialchars($currentUser['department']) ?> &bull; Sem <?= htmlspecialchars($currentUser['semester']) ?></div>
                </div>
                <div>
                    <span class="text-slate-400">Event Activity:</span>
                    <div id="st_modal_event_title" class="font-bold text-white">Event</div>
                </div>
                <div>
                    <span class="text-slate-400">Assigned Role:</span>
                    <div id="st_modal_role_title" class="font-bold text-cyan-300">Role</div>
                </div>
            </div>

            <div class="p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/30 flex items-center justify-between text-xs">
                <span class="text-emerald-300 font-bold flex items-center gap-2">
                    <i class="fa-solid fa-circle-check text-emerald-400"></i>
                    <span>Status: Verified by Event Coordinator</span>
                </span>
                <span class="text-[11px] font-mono text-slate-400">System Stamped</span>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3 pt-2 border-t border-white/10">
            <a id="st_modal_download_btn" href="#" target="_blank" class="px-5 py-2.5 btn-cyan-gradient rounded-xl text-xs font-black uppercase tracking-wider flex items-center gap-2 shadow-lg shadow-cyan-500/30">
                <i class="fa-solid fa-download"></i>
                <span>Download / Print Slip (PDF)</span>
            </a>
            <button type="button" onclick="closeStudentOdModal()" class="px-4 py-2.5 rounded-xl bg-white/10 hover:bg-white/20 text-white font-bold text-xs">
                Close
            </button>
        </div>

    </div>
</div>

<script>
function openStudentOdModal(duty) {
    document.getElementById('st_modal_od_code').innerText = duty.od_reference_code || 'OD-VERIFIED';
    document.getElementById('st_modal_event_title').innerText = duty.event_title;
    document.getElementById('st_modal_role_title').innerText = duty.role_title;
    document.getElementById('st_modal_download_btn').href = '<?= BASE_URL ?>/student/print_od.php?id=' + duty.id;

    document.getElementById('student-od-modal').classList.remove('hidden');
    document.getElementById('student-od-modal').classList.add('flex');
}

function closeStudentOdModal() {
    document.getElementById('student-od-modal').classList.add('hidden');
    document.getElementById('student-od-modal').classList.remove('flex');
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
