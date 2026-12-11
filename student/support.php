<?php
$pageTitle = "Help & Support";
require_once __DIR__ . '/../includes/header.php';

// Handle Action: Create Support Ticket
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_create_ticket'])) {
    $category = sanitize($_POST['category'] ?? 'other');
    $eventId  = !empty($_POST['event_id']) ? (int)$_POST['event_id'] : null;
    $subject  = sanitize($_POST['subject'] ?? '');
    $message  = sanitize($_POST['message'] ?? '');

    if (empty($subject) || empty($message)) {
        setFlash('error', 'Please fill in both the subject and description.');
    } else {
        $ins = $pdo->prepare("INSERT INTO support_tickets (user_id, event_id, category, subject, message, status) VALUES (?, ?, ?, ?, ?, 'open')");
        $ins->execute([$currentUser['id'], $eventId, $category, $subject, $message]);
        setFlash('success', 'Support ticket logged! Our help desk team will review your inquiry and respond shortly.');
    }
    redirect(BASE_URL . '/student/support.php');
}

// 1. Fetch Student's Past Tickets
$ticketStmt = $pdo->prepare("
    SELECT st.*, e.title AS event_title
    FROM support_tickets st
    LEFT JOIN events e ON st.event_id = e.id
    WHERE st.user_id = ?
    ORDER BY st.created_at DESC
");
$ticketStmt->execute([$currentUser['id']]);
$tickets = $ticketStmt->fetchAll();

// 2. Fetch Events for dropdown
$eventsStmt = $pdo->query("SELECT id, title FROM events ORDER BY event_date DESC LIMIT 15");
$allEvents = $eventsStmt->fetchAll();
?>

<!-- Header Banner -->
<div class="glass-card p-6 sm:p-8 space-y-6 mb-6">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
        <div>
            <div class="flex items-center gap-3">
                <span class="px-3 py-1 bg-purple-500/20 text-purple-300 rounded-xl text-xs font-black uppercase tracking-wider border border-purple-500/30">Student Support</span>
                <span class="text-xs text-slate-400 font-bold flex items-center gap-1"><i class="fa-solid fa-clock text-cyan-400"></i> Fast Resolution</span>
            </div>
            <h1 class="text-2xl sm:text-3xl font-black text-white mt-2 flex items-center gap-3">
                <i class="fa-solid fa-headset text-cyan-400"></i>
                <span>Help Desk & Support Resolver</span>
            </h1>
            <p class="text-xs sm:text-sm text-slate-400 mt-1">Get immediate assistance with passes, PIN check-in issues, venue queries, OD slips, and certificates</p>
        </div>

        <div class="flex items-center gap-3">
            <a href="<?= BASE_URL ?>/student/overview.php" class="px-5 py-3 btn-cyan-gradient font-black text-xs uppercase tracking-wider rounded-2xl shadow-lg shadow-cyan-500/30 flex items-center gap-2">
                <i class="fa-solid fa-house"></i>
                <span>Overview Dashboard</span>
            </a>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
    
    <!-- Left: Log Ticket Form -->
    <div class="lg:col-span-5 glass-card p-6 sm:p-7 space-y-5">
        <h2 class="text-sm font-black text-white uppercase tracking-wider flex items-center gap-2.5">
            <i class="fa-solid fa-pen-to-square text-cyan-400"></i>
            <span>Log a New Inquiry / Ticket</span>
        </h2>

        <form method="POST" action="" class="space-y-4 text-xs">
            <div>
                <label class="block font-bold text-slate-300 mb-1">Issue Category *</label>
                <select name="category" required class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl font-bold text-white focus:outline-none focus:border-cyan-400">
                    <option value="registration_issue">Event Registration / Seat Limit Issue</option>
                    <option value="checkin_pin_issue">Event Pass & Gate Check-in PIN</option>
                    <option value="venue_query">Venue Location & Landmark Directions</option>
                    <option value="volunteer_od">Volunteer Duty & OD Slip Exemption</option>
                    <option value="lost_found">Lost & Found Belongs / Claim Question</option>
                    <option value="certificate">Certificate Download / Feedback Unlock</option>
                    <option value="general_query">General Campus Activity Inquiry</option>
                </select>
            </div>

            <div>
                <label class="block font-bold text-slate-300 mb-1">Related Event (Optional)</label>
                <select name="event_id" class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white">
                    <option value="">-- Select Event (if applicable) --</option>
                    <?php foreach ($allEvents as $evt): ?>
                        <option value="<?= $evt['id'] ?>"><?= htmlspecialchars($evt['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block font-bold text-slate-300 mb-1">Subject / Summary *</label>
                <input type="text" name="subject" required placeholder="e.g. Need assistance with Check-in PIN" class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white">
            </div>

            <div>
                <label class="block font-bold text-slate-300 mb-1">Detailed Description *</label>
                <textarea name="message" rows="3" required placeholder="Explain your situation clearly..." class="w-full px-3 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-white"></textarea>
            </div>

            <button type="submit" name="action_create_ticket" class="w-full py-3.5 btn-cyan-gradient rounded-xl text-xs font-black uppercase tracking-wider flex items-center justify-center gap-2 shadow-lg shadow-cyan-500/20 hover:-translate-y-0.5 transition-all">
                <i class="fa-solid fa-paper-plane"></i>
                <span>Submit Ticket</span>
            </button>
        </form>
    </div>

    <!-- Right: Past Tickets History -->
    <div class="lg:col-span-7 glass-card p-6 sm:p-7 space-y-5">
        <div class="flex items-center justify-between pb-2 border-b border-white/10">
            <h2 class="text-sm font-black text-white uppercase tracking-wider flex items-center gap-2">
                <i class="fa-solid fa-ticket-simple text-indigo-400"></i>
                <span>My Support Tickets & Responses</span>
            </h2>
            <span class="text-xs text-slate-400 font-bold font-mono"><?= count($tickets) ?> Ticket(s)</span>
        </div>

        <?php if (empty($tickets)): ?>
            <div class="py-12 text-center text-slate-500 text-xs">
                <i class="fa-regular fa-comments text-3xl mb-2 block"></i>
                <span>No support tickets logged yet. You can submit one on the left.</span>
            </div>
        <?php else: ?>
            <div class="space-y-4">
                <?php foreach ($tickets as $t): 
                    $isOpen     = ($t['status'] === 'open');
                    $isInProg   = ($t['status'] === 'in_progress');
                    $isResolved = ($t['status'] === 'resolved');
                ?>
                    <div class="luxe-card p-5 border border-white/10 bg-[#0c1424] space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="px-2.5 py-0.5 rounded-lg text-[10px] font-black uppercase tracking-wider <?= $isResolved ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : ($isOpen ? 'bg-amber-500/20 text-amber-300 border border-amber-500/30' : 'bg-cyan-500/20 text-cyan-300 border border-cyan-500/30') ?>">
                                    <?= ucfirst(str_replace('_', ' ', $t['status'])) ?>
                                </span>
                                <span class="text-[11px] font-mono text-slate-400">#SUP-<?= $t['id'] ?></span>
                            </div>
                            <span class="text-[11px] text-slate-500 font-mono"><?= date('d M, h:i A', strtotime($t['created_at'])) ?></span>
                        </div>

                        <h3 class="text-sm sm:text-base font-black text-white"><?= htmlspecialchars($t['subject']) ?></h3>
                        <p class="text-xs text-slate-300 leading-relaxed"><?= htmlspecialchars($t['message']) ?></p>

                        <?php if (!empty($t['event_title'])): ?>
                            <p class="text-[11px] text-indigo-300 font-bold flex items-center gap-1.5">
                                <i class="fa-solid fa-calendar-check text-cyan-400 text-[10px]"></i>
                                <span>Event: <?= htmlspecialchars($t['event_title']) ?></span>
                            </p>
                        <?php endif; ?>

                        <!-- Ticket Status Step Tracker -->
                        <div class="pt-2 border-t border-white/[0.06] flex items-center gap-2 text-[10px] font-bold">
                            <span class="flex-1 py-1 rounded text-center <?= $isOpen || $isInProg || $isResolved ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' : 'bg-slate-900 text-slate-500' ?>">
                                1. Open
                            </span>
                            <span class="flex-1 py-1 rounded text-center <?= $isInProg || $isResolved ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' : 'bg-slate-900 text-slate-500' ?>">
                                2. Under Review
                            </span>
                            <span class="flex-1 py-1 rounded text-center <?= $isResolved ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' : 'bg-slate-900 text-slate-500' ?>">
                                3. Resolved
                            </span>
                        </div>

                        <!-- Official Admin Reply Thread -->
                        <?php if (!empty($t['admin_reply'])): ?>
                            <div class="mt-3 pt-3 border-t border-cyan-500/20 bg-black/60 p-3.5 rounded-2xl border border-cyan-500/30 space-y-1">
                                <span class="text-[10px] font-black text-cyan-300 uppercase tracking-wider flex items-center gap-1.5">
                                    <i class="fa-solid fa-user-shield text-cyan-400"></i> Event Desk Staff Response:
                                </span>
                                <p class="text-xs text-slate-200 leading-relaxed"><?= htmlspecialchars($t['admin_reply']) ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

