<?php
// admin/dashboard.php - CampusPulse Premium Admin Command Center
require_once __DIR__ . '/../config/db.php';
checkAdminAuth();

$currentUser = getCurrentUser();
$adminName   = htmlspecialchars($currentUser['full_name'] ?? 'Administrator');
$pageTitle   = 'Operations Command Center';

// Time-based greeting & formatted date
$hour = (int)date('G');
if ($hour < 12) {
    $greeting = 'Good morning';
} elseif ($hour < 17) {
    $greeting = 'Good afternoon';
} else {
    $greeting = 'Good evening';
}
$currentFormattedDate = date('l, d F Y');

// =========================================================================
// 1. DATABASE METRICS: 6 CORE KPIS
// =========================================================================
$totalEvents        = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE is_deleted = 0")->fetchColumn();
$upcomingEvents     = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE status = 'upcoming' AND is_deleted = 0")->fetchColumn();
$ongoingEvents      = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE status = 'ongoing' AND is_deleted = 0")->fetchColumn();
$completedEvents    = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE status = 'completed' AND is_deleted = 0")->fetchColumn();

$totalRegistrations = (int)$pdo->query("
    SELECT COUNT(DISTINCT er.id)
    FROM event_registrations er
    JOIN events e ON er.event_id = e.id
    WHERE er.is_deleted = 0
      AND er.status NOT IN ('cancelled', 'expired')
      AND e.is_deleted = 0
")->fetchColumn();
$checkedInCount     = (int)$pdo->query("
    SELECT COUNT(DISTINCT er.id)
    FROM event_registrations er
    JOIN events e ON er.event_id = e.id
    WHERE er.status = 'checked_in'
      AND er.is_deleted = 0
      AND e.is_deleted = 0
")->fetchColumn();

$pendingWaitlistEvents = [];
try {
    $waitlistedCount = (int)$pdo->query("
        SELECT COUNT(DISTINCT er.id)
        FROM event_registrations er
        JOIN events e ON er.event_id = e.id
        WHERE (er.status = 'waitlisted' OR er.is_waitlist = 1 OR er.confirmation_status = 'pending_confirmation')
          AND er.status NOT IN ('cancelled', 'expired', 'checked_in', 'registered', 'approved')
          AND er.is_deleted = 0
          AND e.is_deleted = 0
    ")->fetchColumn();

    $pendingWaitlistEvents = $pdo->query("
        SELECT e.id, e.title, e.max_seats, e.event_date,
               COUNT(DISTINCT CASE WHEN er.is_deleted = 0 AND (er.status = 'waitlisted' OR er.is_waitlist = 1) AND er.status NOT IN ('cancelled', 'expired', 'registered', 'approved', 'checked_in') THEN er.user_id END) AS waiting_count,
               COUNT(DISTINCT CASE WHEN er.is_deleted = 0 AND er.is_waitlist = 0 AND er.status IN ('registered', 'approved', 'checked_in') THEN er.user_id END) AS confirmed_count
        FROM events e
        JOIN event_registrations er ON er.event_id = e.id
        WHERE e.is_deleted = 0
        GROUP BY e.id
        HAVING waiting_count > 0
        ORDER BY waiting_count DESC, e.event_date ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $waitlistedCount = 0;
    $pendingWaitlistEvents = [];
}

$volunteersCount        = (int)$pdo->query("SELECT COUNT(*) FROM volunteer_applications WHERE is_deleted = 0")->fetchColumn();
$pendingVolunteersCount = (int)$pdo->query("SELECT COUNT(*) FROM volunteer_applications WHERE status = 'pending' AND is_deleted = 0")->fetchColumn();

$openTicketsCount = (int)$pdo->query("SELECT COUNT(*) FROM support_tickets WHERE status IN ('open', 'in_progress') AND is_deleted = 0")->fetchColumn();

try {
    $crisisAlertsCount = (int)$pdo->query("SELECT COUNT(*) FROM event_broadcasts")->fetchColumn();
} catch (Exception $e) {
    $crisisAlertsCount = 0;
}

// =========================================================================
// 2. SMART ADMIN ACTION CENTER: GENUINE PENDING TASKS
// =========================================================================
$pendingTasks = [];

// A. Pending Support Tickets
$pendingTickets = $pdo->query("
    SELECT st.*, u.full_name, u.roll_number, e.title as event_title 
    FROM support_tickets st 
    JOIN users u ON st.user_id = u.id 
    LEFT JOIN events e ON st.event_id = e.id 
    WHERE st.status IN ('open', 'in_progress') AND st.is_deleted = 0
    ORDER BY st.id DESC 
    LIMIT 3
")->fetchAll(PDO::FETCH_ASSOC);

if (!empty($pendingTickets)) {
    $pendingTasks[] = [
        'type'        => 'support',
        'icon'        => 'fa-solid fa-headset',
        'badge'       => 'High Priority',
        'badge_class' => 'bg-rose-500/15 text-rose-300 border-rose-500/30',
        'title'       => 'Student Support Queries',
        'count'       => count($pendingTickets),
        'count_label' => count($pendingTickets) . ' Open',
        'description' => 'Unresolved student inquiries requiring administrative responses or gate entry clarification.',
        'action_text' => 'View Support Desk',
        'action_url'  => BASE_URL . '/admin/support.php',
        'btn_class'   => 'bg-rose-500/20 hover:bg-rose-500 text-rose-300 hover:text-slate-950 border border-rose-500/40'
    ];
}

// B. Pending Volunteer OD Reviews
$pendingVolunteers = $pdo->query("
    SELECT va.*, u.full_name, u.roll_number, e.title as event_title, vo.role_title
    FROM volunteer_applications va
    JOIN users u ON va.user_id = u.id
    JOIN events e ON va.event_id = e.id
    LEFT JOIN volunteer_openings vo ON va.opening_id = vo.id
    WHERE (va.status = 'pending' OR va.duty_status = 'checked_in') AND va.is_deleted = 0
    ORDER BY va.id DESC
    LIMIT 3
")->fetchAll(PDO::FETCH_ASSOC);

if (!empty($pendingVolunteers)) {
    $pendingTasks[] = [
        'type'        => 'volunteer',
        'icon'        => 'fa-solid fa-handshake-angle',
        'badge'       => 'Review Needed',
        'badge_class' => 'bg-indigo-500/15 text-indigo-300 border-indigo-500/30',
        'title'       => 'Volunteer OD Clearances',
        'count'       => count($pendingVolunteers),
        'count_label' => count($pendingVolunteers) . ' Pending',
        'description' => 'Students awaiting duty verification and official on-duty academic reference code issuance.',
        'action_text' => 'Verify OD Slips',
        'action_url'  => BASE_URL . '/admin/volunteers.php',
        'btn_class'   => 'bg-indigo-500/20 hover:bg-indigo-500 text-indigo-300 hover:text-slate-950 border border-indigo-500/40'
    ];
}

// C. Unpublished Multi-Round Stages
$pendingRounds = $pdo->query("
    SELECT er.id, er.round_name, er.round_number, er.passing_score, er.event_id, e.title as event_title
    FROM event_rounds er
    JOIN events e ON er.event_id = e.id
    WHERE er.is_published = 0
    ORDER BY er.id ASC
    LIMIT 3
")->fetchAll(PDO::FETCH_ASSOC);

if (!empty($pendingRounds)) {
    $pendingTasks[] = [
        'type'        => 'rounds',
        'icon'        => 'fa-solid fa-trophy',
        'badge'       => 'Results Pending',
        'badge_class' => 'bg-amber-500/15 text-amber-300 border-amber-500/30',
        'title'       => 'Multi-Round Stage Results',
        'count'       => count($pendingRounds),
        'count_label' => count($pendingRounds) . ' Unpublished',
        'description' => 'Competition stages with evaluated scores waiting to be published to student portals.',
        'action_text' => 'Open Scoring Hub',
        'action_url'  => BASE_URL . '/admin/results.php',
        'btn_class'   => 'bg-amber-500/20 hover:bg-amber-500 text-amber-300 hover:text-slate-950 border border-amber-500/40'
    ];
}

// D. Eligible Pending Certificate Releases
$pendingCertEvents = $pdo->query("
    SELECT e.id, e.title, e.event_date, COUNT(er.id) as attendee_count
    FROM events e
    JOIN event_registrations er ON er.event_id = e.id AND er.status = 'checked_in' AND er.is_deleted = 0
    WHERE e.certificates_released = 0 AND e.is_deleted = 0
    GROUP BY e.id
    ORDER BY e.event_date DESC
    LIMIT 3
")->fetchAll(PDO::FETCH_ASSOC);

if (!empty($pendingCertEvents)) {
    $pendingTasks[] = [
        'type'        => 'certificates',
        'icon'        => 'fa-solid fa-award',
        'badge'       => 'Ready to Release',
        'badge_class' => 'bg-purple-500/15 text-purple-300 border-purple-500/30',
        'title'       => 'Eligible Certificate Releases',
        'count'       => count($pendingCertEvents),
        'count_label' => count($pendingCertEvents) . ' Events',
        'description' => 'Events with verified attendee check-ins ready for automated digital credential generation.',
        'action_text' => 'Release Credentials',
        'action_url'  => BASE_URL . '/admin/certificates.php',
        'btn_class'   => 'bg-purple-500/20 hover:bg-purple-500 text-purple-300 hover:text-slate-950 border border-purple-500/40'
    ];
}

// E. Waitlist Pending Requests
if ($waitlistedCount > 0) {
    $firstWaitEventId = !empty($pendingWaitlistEvents[0]['id']) ? (int)$pendingWaitlistEvents[0]['id'] : 0;
    $waitlistUrl = $firstWaitEventId > 0
        ? (BASE_URL . '/admin/event_workspace.php?id=' . $firstWaitEventId . '&tab=waitlist')
        : (BASE_URL . '/admin/participants.php?status=waitlisted');
    $pendingTasks[] = [
        'type'        => 'waitlist',
        'icon'        => 'fa-solid fa-clock',
        'badge'       => 'Pending Waitlist',
        'badge_class' => 'bg-amber-500/20 text-amber-300 border-amber-500/40',
        'title'       => 'Pending Waitlist Requests',
        'count'       => $waitlistedCount,
        'count_label' => $waitlistedCount . ' Waiting',
        'description' => 'Students waiting for seat availability across full-capacity events. Review and accept or reject requests.',
        'action_text' => 'Review Waitlist',
        'action_url'  => $waitlistUrl,
        'btn_class'   => 'bg-amber-500/20 hover:bg-amber-500 text-amber-300 hover:text-slate-950 border border-amber-500/40'
    ];
}

// =========================================================================
// 3. ANALYTICS & INSIGHTS DATA (Chart.js Integration)
// =========================================================================

// A. Registration Trends (7 Days / 30 Days)
$trendLabels7 = [];
$trendValues7 = [];
$trendLabels30 = [];
$trendValues30 = [];
$trendTotal7 = 0;
$trendAvg7 = 0;
$trendPeak7 = 0;
$trendTotal30 = 0;
$trendAvg30 = 0;
$trendPeak30 = 0;

try {
    $trendRows = $pdo->query("
        SELECT DATE(er.registered_at) AS reg_day, COUNT(DISTINCT er.id) AS reg_count 
        FROM event_registrations er
        JOIN events e ON er.event_id = e.id
        WHERE er.registered_at IS NOT NULL
          AND er.is_deleted = 0
          AND er.status NOT IN ('cancelled', 'expired')
          AND e.is_deleted = 0
        GROUP BY DATE(er.registered_at) 
        ORDER BY reg_day ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $trendByDate = [];
    foreach ($trendRows as $row) {
        if (!empty($row['reg_day'])) {
            $trendByDate[$row['reg_day']] = (int)$row['reg_count'];
        }
    }

    $anchorDate = new DateTimeImmutable('today');

    for ($offset = 29; $offset >= 0; $offset--) {
        $day = $anchorDate->sub(new DateInterval('P' . $offset . 'D'));
        $key = $day->format('Y-m-d');
        $val = $trendByDate[$key] ?? 0;
        
        $trendLabels30[] = $day->format('d M');
        $trendValues30[] = $val;

        if ($offset < 7) {
            $trendLabels7[] = $day->format('D, d M');
            $trendValues7[] = $val;
        }
    }

    $trendTotal7  = array_sum($trendValues7);
    $trendAvg7    = round($trendTotal7 / 7, 1);
    $trendPeak7   = empty($trendValues7) ? 0 : max($trendValues7);

    $trendTotal30 = array_sum($trendValues30);
    $trendAvg30   = round($trendTotal30 / 30, 1);
    $trendPeak30  = empty($trendValues30) ? 0 : max($trendValues30);
} catch (Exception $e) {
    $trendLabels7 = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $trendValues7 = [0, 0, 0, 0, 0, 0, 0];
    $trendLabels30 = [];
    $trendValues30 = [];
}

// B. Event Category Distribution
$categoryData = [];
try {
    $categoryData = $pdo->query("
        SELECT 
            COALESCE(NULLIF(TRIM(event_type), ''), 'General Event') AS category,
            COUNT(*) AS event_count
        FROM events 
        WHERE is_deleted = 0
        GROUP BY category 
        ORDER BY event_count DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $categoryData = [];
}

$catLabels = [];
$catCounts = [];
$catPalette = ['#a855f7', '#6366f1', '#38bdf8', '#ec4899', '#f59e0b', '#10b981', '#8b5cf6'];
foreach ($categoryData as $idx => $cd) {
    $catLabels[] = ucwords(str_replace('_', ' ', $cd['category']));
    $catCounts[] = (int)$cd['event_count'];
}

// C. Event Performance (Registrations vs Capacity)
$eventPerformance = [];
try {
    $eventPerformance = $pdo->query("
        SELECT 
            e.id,
            e.title,
            e.event_type,
            e.event_date,
            e.max_seats,
            COUNT(DISTINCT CASE WHEN er.id IS NOT NULL AND er.status NOT IN ('cancelled', 'expired') AND er.is_deleted = 0 THEN er.user_id END) AS filled_seats,
            COUNT(DISTINCT CASE WHEN er.id IS NOT NULL AND er.status = 'checked_in' AND er.is_deleted = 0 THEN er.user_id END) AS checked_in_count,
            c.club_name,
            v.venue_name
        FROM events e
        LEFT JOIN event_registrations er ON er.event_id = e.id
        LEFT JOIN clubs c ON e.club_id = c.id
        LEFT JOIN venues v ON e.venue_id = v.id
        WHERE e.is_deleted = 0
        GROUP BY e.id
        ORDER BY filled_seats DESC, e.event_date DESC, e.id DESC
        LIMIT 12
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $eventPerformance = [];
}

$perfLabels = [];
$perfFilled = [];
$perfCapacity = [];
foreach ($eventPerformance as $ep) {
    $titleShort = strlen($ep['title']) > 22 ? substr($ep['title'], 0, 20) . '...' : $ep['title'];
    $perfLabels[]   = $titleShort;
    $perfFilled[]   = (int)$ep['filled_seats'];
    $perfCapacity[] = (int)$ep['max_seats'];
}

// D. Student Participation Insights
$totalCertsCount = (int)$pdo->query("SELECT COUNT(*) FROM certificates WHERE is_revoked = 0")->fetchColumn();
$completedDutiesCount = (int)$pdo->query("SELECT COUNT(*) FROM volunteer_applications WHERE status = 'duty_completed' AND is_deleted = 0")->fetchColumn();
$qualifiedStudentsCount = (int)$pdo->query("SELECT COUNT(DISTINCT registration_id) FROM competition_qualifications WHERE status IN ('qualified', 'winner', 'runner_up')")->fetchColumn();
$checkInRate = $totalRegistrations > 0 ? round(($checkedInCount / $totalRegistrations) * 100, 1) : 0;

// =========================================================================
// 4. EVENT OPERATIONS: UPCOMING & ONGOING EVENTS
// =========================================================================
$eventsList = $pdo->query("
    SELECT e.*, c.club_name, v.venue_name, 
           COUNT(DISTINCT CASE WHEN er.is_deleted = 0 AND er.status NOT IN ('cancelled', 'expired') THEN er.user_id END) as reg_count 
    FROM events e 
    JOIN clubs c ON e.club_id = c.id 
    JOIN venues v ON e.venue_id = v.id 
    LEFT JOIN event_registrations er ON er.event_id = e.id 
    WHERE e.is_deleted = 0
    GROUP BY e.id 
    ORDER BY (CASE WHEN e.status = 'ongoing' THEN 1 WHEN e.status = 'upcoming' THEN 2 ELSE 3 END), e.event_date ASC 
    LIMIT 6
")->fetchAll(PDO::FETCH_ASSOC);

// =========================================================================
// 5. LIVE CAMPUS ACTIVITY FEED & BROADCASTS
// =========================================================================
// Feed 1: Recent Registrations
$recentRegistrations = $pdo->query("
    SELECT er.*, u.full_name, u.roll_number, u.department, e.title as event_title 
    FROM event_registrations er 
    JOIN users u ON er.user_id = u.id 
    JOIN events e ON er.event_id = e.id 
    WHERE er.is_deleted = 0 AND er.status NOT IN ('cancelled', 'expired') AND e.is_deleted = 0
    ORDER BY er.id DESC 
    LIMIT 6
")->fetchAll(PDO::FETCH_ASSOC);

// Feed 2: Recent Broadcast Advisories
try {
    $activeBroadcasts = $pdo->query("
        SELECT b.*, e.title as event_title, u.full_name as author_name
        FROM event_broadcasts b 
        JOIN events e ON b.event_id = e.id 
        LEFT JOIN users u ON b.admin_id = u.id
        ORDER BY b.id DESC 
        LIMIT 4
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $activeBroadcasts = [];
}

include_once __DIR__ . '/../includes/admin_header.php';
?>

<!-- Chart.js Library -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>
/* CampusPulse Premium Operations Command Center Styles */
:root {
    --cp-bg: #080916;
    --cp-card: rgba(14, 16, 38, 0.92);
    --cp-card-hover: rgba(22, 25, 56, 0.98);
    --cp-border: rgba(168, 85, 247, 0.22);
    --cp-border-hover: rgba(192, 132, 252, 0.55);
    --cp-glow: rgba(147, 51, 234, 0.22);
}

.cmd-center-wrapper {
    animation: cmdFadeIn 0.35s cubic-bezier(0.16, 1, 0.3, 1) forwards;
}

@keyframes cmdFadeIn {
    from { opacity: 0; transform: translateY(8px); }
    to { opacity: 1; transform: translateY(0); }
}

/* Glass Command Cards */
.cmd-card {
    background: linear-gradient(145deg, rgba(17, 19, 44, 0.95) 0%, rgba(10, 12, 28, 0.98) 100%);
    border: 1px solid var(--cp-border);
    border-radius: 1.25rem;
    padding: 1.35rem;
    box-shadow: 0 10px 30px -8px rgba(0, 0, 0, 0.55), 0 0 20px -4px var(--cp-glow);
    transition: transform 0.22s ease, box-shadow 0.22s ease, border-color 0.22s ease;
    position: relative;
    overflow: hidden;
}

.cmd-card:hover {
    border-color: var(--cp-border-hover);
    box-shadow: 0 16px 40px -8px rgba(0, 0, 0, 0.7), 0 0 28px rgba(168, 85, 247, 0.28);
    transform: translateY(-2.5px);
}

.cmd-card-link {
    cursor: pointer;
    text-decoration: none;
    display: block;
}

/* Tab Filter Buttons */
.cmd-filter-btn {
    padding: 0.45rem 1rem;
    border-radius: 0.75rem;
    font-size: 0.75rem;
    font-weight: 700;
    font-family: ui-monospace, SFMono-Regular, monospace;
    transition: all 0.2s ease;
    border: 1px solid rgba(255, 255, 255, 0.08);
    background: rgba(255, 255, 255, 0.03);
    color: #94a3b8;
    cursor: pointer;
}

.cmd-filter-btn:hover {
    color: #ffffff;
    border-color: rgba(168, 85, 247, 0.4);
    background: rgba(168, 85, 247, 0.1);
}

.cmd-filter-btn.active {
    color: #ffffff;
    background: linear-gradient(135deg, #7c3aed 0%, #6366f1 100%);
    border-color: #a855f7;
    box-shadow: 0 4px 14px rgba(124, 58, 237, 0.4);
}

/* Metric Pills */
.cmd-metric-pill {
    padding: 0.5rem 0.85rem;
    border-radius: 0.85rem;
    background: rgba(139, 92, 246, 0.1);
    border: 1px solid rgba(139, 92, 246, 0.2);
}

@media (prefers-reduced-motion: reduce) {
    .cmd-center-wrapper, .cmd-card, .cmd-card:hover {
        animation: none !important;
        transition: none !important;
        transform: none !important;
    }
}
</style>

<div class="cmd-center-wrapper space-y-8">

    <!-- ========================================================================= -->
    <!-- SECTION 01: ADMIN WELCOME HEADER & LIVE TELEMETRY -->
    <!-- ========================================================================= -->
    <div class="bg-gradient-to-r from-purple-950/80 via-[#141538] to-[#0a0c1b] p-6 sm:p-8 rounded-3xl border border-purple-500/30 shadow-2xl relative overflow-hidden">
        <div class="absolute -right-20 -top-20 w-80 h-80 bg-purple-600/15 rounded-full blur-3xl pointer-events-none"></div>
        <div class="absolute -left-20 -bottom-20 w-72 h-72 bg-indigo-600/15 rounded-full blur-3xl pointer-events-none"></div>

        <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-2.5">
                    <!-- Live System Indicator -->
                    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-mono font-bold bg-emerald-500/10 text-emerald-400 border border-emerald-500/30">
                        <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                        <span>System Operational</span>
                    </div>

                    <span class="text-xs text-purple-300/80 font-mono hidden sm:inline">
                        <i class="fa-solid fa-server mr-1 text-purple-400"></i> campus_events_db Connected
                    </span>

                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-purple-500/15 text-purple-300 border border-purple-500/30">
                        <?= $currentFormattedDate ?>
                    </span>
                </div>

                <h1 class="text-2xl sm:text-4xl font-black text-white font-heading tracking-tight">
                    <?= $greeting ?>, <span class="text-transparent bg-clip-text bg-gradient-to-r from-purple-400 via-indigo-300 to-violet-300"><?= $adminName ?></span>
                </h1>

                <p class="text-xs sm:text-sm text-slate-300 max-w-2xl leading-relaxed">
                    Central Operations Command Center for overseeing campus events, monitoring live student check-ins, releasing academic credentials, and executing immediate administrative tasks.
                </p>
            </div>

            <!-- Quick Action Command Strip -->
            <div class="flex flex-wrap items-center gap-2.5 shrink-0 relative z-10">
                <a href="<?= BASE_URL ?>/admin/events.php" class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-purple-600 via-indigo-600 to-violet-600 hover:from-purple-500 hover:to-indigo-500 text-white font-black text-xs shadow-lg shadow-purple-600/30 flex items-center gap-2 transition-all">
                    <i class="fa-solid fa-plus-circle text-sm"></i>
                    <span>Create Event</span>
                </a>

                <a href="<?= BASE_URL ?>/admin/participants.php" class="px-4 py-2.5 rounded-xl bg-[#090b1c] hover:bg-white/10 text-slate-200 border border-white/10 text-xs font-bold flex items-center gap-2 transition-all">
                    <i class="fa-solid fa-users text-purple-400"></i>
                    <span>Participants</span>
                </a>

                <a href="<?= BASE_URL ?>/admin/results.php" class="px-4 py-2.5 rounded-xl bg-[#090b1c] hover:bg-white/10 text-slate-200 border border-white/10 text-xs font-bold flex items-center gap-2 transition-all">
                    <i class="fa-solid fa-trophy text-amber-400"></i>
                    <span>Multi-Rounds</span>
                </a>

                <a href="<?= BASE_URL ?>/admin/certificates.php" class="px-4 py-2.5 rounded-xl bg-[#090b1c] hover:bg-white/10 text-slate-200 border border-white/10 text-xs font-bold flex items-center gap-2 transition-all">
                    <i class="fa-solid fa-award text-violet-400"></i>
                    <span>Certificates</span>
                </a>
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- PENDING WAITLIST ALERT BANNER (CLICK TO OPEN EVENT WORKSPACE) -->
    <!-- ========================================================================= -->
    <?php if (!empty($pendingWaitlistEvents)): ?>
        <div id="pending-waitlist-alert" class="p-5 sm:p-6 rounded-3xl bg-gradient-to-r from-amber-950/55 via-[#18142c] to-[#0c1224] border border-amber-400/40 shadow-xl space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-2xl bg-amber-500/20 text-amber-300 border border-amber-400/40 flex items-center justify-center shrink-0">
                        <i class="fa-solid fa-user-clock"></i>
                    </div>
                    <div>
                        <h2 class="text-sm sm:text-base font-black text-white font-heading flex items-center gap-2">
                            <span>Pending Waitlist</span>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-mono font-bold bg-amber-500/25 text-amber-200 border border-amber-400/40">
                                <?= $waitlistedCount ?> Waiting Student<?= $waitlistedCount === 1 ? '' : 's' ?>
                            </span>
                        </h2>
                        <p class="text-xs text-amber-100/80">Click an event alert below to open its Event Workspace and accept or reject waitlist requests.</p>
                    </div>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                <?php foreach ($pendingWaitlistEvents as $pw):
                    $pwOpenSeats = max(0, (int)$pw['max_seats'] - (int)$pw['confirmed_count']);
                ?>
                    <a href="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= (int)$pw['id'] ?>&tab=waitlist"
                       class="p-4 rounded-2xl bg-[#0b0d1f]/90 hover:bg-[#151836] border border-amber-400/30 hover:border-amber-300 transition-all flex items-center justify-between gap-3 group">
                        <div class="min-w-0">
                            <div class="text-xs font-black text-white group-hover:text-amber-300 transition-colors truncate">
                                <?= htmlspecialchars($pw['title']) ?>
                            </div>
                            <div class="text-[11px] text-slate-300 font-mono mt-1">
                                <?= (int)$pw['waiting_count'] ?> student<?= (int)$pw['waiting_count'] === 1 ? '' : 's' ?> waiting
                                <?php if ($pwOpenSeats > 0): ?>
                                    &bull; <span class="text-emerald-300 font-bold"><?= $pwOpenSeats ?> seat<?= $pwOpenSeats === 1 ? '' : 's' ?> available</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <span class="px-3 py-1.5 rounded-xl bg-amber-500/20 text-amber-200 border border-amber-400/40 text-[11px] font-black shrink-0">
                            Open &rarr;
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- ========================================================================= -->
    <!-- SECTION 02: CAMPUS OVERVIEW (6 INTERACTIVE KPI CARDS) -->
    <!-- ========================================================================= -->
    <div class="space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="text-sm font-black text-white uppercase tracking-wider font-heading flex items-center gap-2">
                <i class="fa-solid fa-gauge-high text-purple-400"></i>
                <span>Campus Operations Telemetry</span>
            </h2>
            <span class="text-xs text-slate-400 font-mono hidden sm:inline">Click any metric card to open its respective manager</span>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
            
            <!-- KPI 1: Total Events -->
            <a href="<?= BASE_URL ?>/admin/events.php" class="cmd-card cmd-card-link group">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 font-mono">Total Events</span>
                    <span class="w-8 h-8 rounded-xl bg-purple-500/15 text-purple-400 group-hover:scale-110 flex items-center justify-center text-sm transition-transform">
                        <i class="fa-solid fa-calendar-days"></i>
                    </span>
                </div>
                <div class="text-3xl font-black text-white font-mono tracking-tight group-hover:text-purple-300 transition-colors">
                    <?= $totalEvents ?>
                </div>
                <div class="text-[11px] text-purple-300 font-semibold mt-1 flex items-center gap-1.5">
                    <span><?= $upcomingEvents ?> Upcoming</span> &bull; <span><?= $ongoingEvents ?> Live</span>
                </div>
            </a>

            <!-- KPI 2: Total Registrations -->
            <a href="<?= BASE_URL ?>/admin/participants.php" class="cmd-card cmd-card-link group">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-[10px] font-black uppercase tracking-wider text-indigo-400 font-mono">Registrations</span>
                    <span class="w-8 h-8 rounded-xl bg-indigo-500/15 text-indigo-400 group-hover:scale-110 flex items-center justify-center text-sm transition-transform">
                        <i class="fa-solid fa-ticket"></i>
                    </span>
                </div>
                <div class="text-3xl font-black text-indigo-200 font-mono tracking-tight group-hover:text-white transition-colors">
                    <?= $totalRegistrations ?>
                </div>
                <div class="text-[11px] text-slate-400 font-semibold mt-1 flex items-center gap-1.5">
                    <span><strong class="text-emerald-400"><?= $checkedInCount ?></strong> Checked-In</span>
                </div>
            </a>

            <!-- KPI 3: Waitlisted Students -->
            <a href="<?= BASE_URL ?>/admin/participants.php?status=waitlisted" class="cmd-card cmd-card-link group">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-[10px] font-black uppercase tracking-wider text-amber-400 font-mono">Waitlisted</span>
                    <span class="w-8 h-8 rounded-xl bg-amber-500/15 text-amber-400 group-hover:scale-110 flex items-center justify-center text-sm transition-transform">
                        <i class="fa-solid fa-clock font-bold"></i>
                    </span>
                </div>
                <div class="text-3xl font-black text-amber-300 font-mono tracking-tight group-hover:text-white transition-colors">
                    <?= $waitlistedCount ?>
                </div>
                <div class="text-[11px] text-amber-300/80 font-semibold mt-1">
                    <span>15m Seat Reclaim</span>
                </div>
            </a>

            <!-- KPI 4: Volunteers on Duty -->
            <a href="<?= BASE_URL ?>/admin/volunteers.php" class="cmd-card cmd-card-link group">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-[10px] font-black uppercase tracking-wider text-cyan-400 font-mono">Volunteers</span>
                    <span class="w-8 h-8 rounded-xl bg-cyan-500/15 text-cyan-400 group-hover:scale-110 flex items-center justify-center text-sm transition-transform">
                        <i class="fa-solid fa-handshake-angle"></i>
                    </span>
                </div>
                <div class="text-3xl font-black text-cyan-200 font-mono tracking-tight group-hover:text-white transition-colors">
                    <?= $volunteersCount ?>
                </div>
                <div class="text-[11px] text-cyan-300/80 font-semibold mt-1">
                    <span><?= $pendingVolunteersCount ?> Pending Review</span>
                </div>
            </a>

            <!-- KPI 5: Open Support Tickets -->
            <a href="<?= BASE_URL ?>/admin/support.php" class="cmd-card cmd-card-link group">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-[10px] font-black uppercase tracking-wider text-rose-400 font-mono">Support Help</span>
                    <span class="w-8 h-8 rounded-xl bg-rose-500/15 text-rose-400 group-hover:scale-110 flex items-center justify-center text-sm transition-transform">
                        <i class="fa-solid fa-headset"></i>
                    </span>
                </div>
                <div class="text-3xl font-black text-rose-300 font-mono tracking-tight group-hover:text-white transition-colors">
                    <?= $openTicketsCount ?>
                </div>
                <div class="text-[11px] text-rose-300/80 font-semibold mt-1">
                    <span>Open Student Queries</span>
                </div>
            </a>

            <!-- KPI 6: Active Crisis Advisories -->
            <a href="<?= BASE_URL ?>/admin/events.php" class="cmd-card cmd-card-link group">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-[10px] font-black uppercase tracking-wider text-orange-400 font-mono">Crisis Alerts</span>
                    <span class="w-8 h-8 rounded-xl bg-orange-500/15 text-orange-400 group-hover:scale-110 flex items-center justify-center text-sm transition-transform">
                        <i class="fa-solid fa-bullhorn"></i>
                    </span>
                </div>
                <div class="text-3xl font-black text-orange-300 font-mono tracking-tight group-hover:text-white transition-colors">
                    <?= $crisisAlertsCount ?>
                </div>
                <div class="text-[11px] text-slate-400 font-semibold mt-1">
                    <span>Broadcast Advisories</span>
                </div>
            </a>

        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- SECTION 03: SMART ADMIN ACTION CENTER -->
    <!-- ========================================================================= -->
    <div class="bg-[#0c1224] p-6 sm:p-7 rounded-3xl border border-purple-500/25 shadow-xl space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-white/10 pb-3">
            <div>
                <h2 class="text-lg font-black text-white font-heading flex items-center gap-2">
                    <i class="fa-solid fa-bolt text-purple-400"></i>
                    <span>Smart Admin Action Center</span>
                </h2>
                <p class="text-xs text-slate-400 mt-0.5">High-priority operational workflows requiring administrative decisions</p>
            </div>
            <span class="px-3 py-1 rounded-full text-xs font-mono font-bold bg-purple-500/15 text-purple-300 border border-purple-500/30 self-start sm:self-auto">
                <?= count($pendingTasks) ?> Actionable Item<?= count($pendingTasks) === 1 ? '' : 's' ?>
            </span>
        </div>

        <?php if (empty($pendingTasks)): ?>
            <!-- Clean Empty State When Caught Up -->
            <div class="p-8 rounded-2xl bg-white/[0.02] border border-white/5 text-center space-y-2">
                <div class="w-12 h-12 rounded-full bg-emerald-500/10 text-emerald-400 flex items-center justify-center mx-auto text-xl">
                    <i class="fa-solid fa-circle-check"></i>
                </div>
                <h3 class="text-sm font-bold text-white font-heading">You're all caught up!</h3>
                <p class="text-xs text-slate-400 max-w-md mx-auto">No pending tickets, unverified volunteer duties, or unpublished stages require administrative attention right now.</p>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <?php foreach ($pendingTasks as $task): ?>
                    <div class="p-5 rounded-2xl bg-[#090b1c] border border-white/10 hover:border-purple-500/40 transition-all flex flex-col justify-between gap-4 group">
                        <div class="space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold uppercase border <?= $task['badge_class'] ?>">
                                    <?= $task['badge'] ?>
                                </span>
                                <span class="text-xs font-mono font-bold text-white"><?= $task['count_label'] ?></span>
                            </div>

                            <div class="flex items-start gap-3 pt-1">
                                <div class="w-9 h-9 rounded-xl bg-purple-500/15 text-purple-300 border border-purple-500/30 flex items-center justify-center shrink-0">
                                    <i class="<?= $task['icon'] ?> text-sm"></i>
                                </div>
                                <div>
                                    <h4 class="text-sm font-bold text-white group-hover:text-purple-300 transition-colors"><?= $task['title'] ?></h4>
                                    <p class="text-xs text-slate-400 leading-relaxed mt-1"><?= $task['description'] ?></p>
                                </div>
                            </div>
                        </div>

                        <div class="pt-2 border-t border-white/5">
                            <a href="<?= $task['action_url'] ?>" class="w-full py-2 px-3 rounded-xl text-xs font-bold text-center block transition-all <?= $task['btn_class'] ?>">
                                <?= $task['action_text'] ?> &rarr;
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- ========================================================================= -->
    <!-- SECTION 04: ANALYTICS & INSIGHTS (CHART.JS SUITE) -->
    <!-- ========================================================================= -->
    <div class="space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-lg font-black text-white font-heading flex items-center gap-2">
                    <i class="fa-solid fa-chart-line text-purple-400"></i>
                    <span>Campus Event Analytics &amp; Insights</span>
                </h2>
                <p class="text-xs text-slate-400 mt-0.5">Live telemetry connected to event_registrations and events catalog</p>
            </div>
            <span class="text-xs text-purple-300/80 font-mono hidden sm:inline">Telemetry powered by real database records</span>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

            <!-- Chart A: Registration Trends (7D / 30D Line Chart) -->
            <div class="lg:col-span-7 bg-[#0c1224] p-6 rounded-3xl border border-purple-500/25 shadow-xl space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-white/10 pb-4">
                    <div>
                        <div class="text-[10px] font-mono uppercase font-bold text-purple-400">Velocity Analysis</div>
                        <h3 class="text-base font-bold text-white font-heading">Pass Registration Momentum</h3>
                    </div>

                    <div class="flex items-center gap-1.5 self-start sm:self-auto">
                        <button type="button" id="btnTrend7" onclick="toggleTrendRange(7)" class="cmd-filter-btn active">7 Days</button>
                        <button type="button" id="btnTrend30" onclick="toggleTrendRange(30)" class="cmd-filter-btn">30 Days</button>
                    </div>
                </div>

                <!-- Trend Summary Metrics Ribbon -->
                <div class="grid grid-cols-3 gap-3">
                    <div class="cmd-metric-pill">
                        <div class="text-[10px] text-slate-400 font-mono uppercase">Total Passes</div>
                        <div class="text-lg font-black text-white font-mono" id="trendMetricTotal"><?= $trendTotal7 ?></div>
                    </div>
                    <div class="cmd-metric-pill">
                        <div class="text-[10px] text-slate-400 font-mono uppercase">Daily Average</div>
                        <div class="text-lg font-black text-purple-300 font-mono" id="trendMetricAvg"><?= $trendAvg7 ?>/day</div>
                    </div>
                    <div class="cmd-metric-pill">
                        <div class="text-[10px] text-slate-400 font-mono uppercase">Peak Registration</div>
                        <div class="text-lg font-black text-cyan-300 font-mono" id="trendMetricPeak"><?= $trendPeak7 ?> passes</div>
                    </div>
                </div>

                <!-- Line Chart Canvas -->
                <div class="relative h-64 w-full">
                    <canvas id="registrationTrendsChart"></canvas>
                    <div id="trendsEmptyState" class="hidden absolute inset-0 flex flex-col items-center justify-center text-center bg-[#090b1c]/80 rounded-2xl border border-dashed border-purple-500/30 p-4">
                        <i class="fa-solid fa-chart-line text-2xl text-purple-400/70 mb-2"></i>
                        <p class="text-xs font-bold text-slate-200">No active registrations recorded in this period</p>
                        <p class="text-[11px] text-slate-400 mt-0.5">New student registrations will automatically appear here.</p>
                    </div>
                </div>
            </div>

            <!-- Chart B: Event Category Distribution (Doughnut Chart) -->
            <div class="lg:col-span-5 bg-[#0c1224] p-6 rounded-3xl border border-purple-500/25 shadow-xl space-y-4">
                <div class="border-b border-white/10 pb-4">
                    <div class="text-[10px] font-mono uppercase font-bold text-violet-400">Catalog Composition</div>
                    <h3 class="text-base font-bold text-white font-heading">Event Category Distribution</h3>
                </div>

                <div class="relative h-56 flex items-center justify-center">
                    <canvas id="eventCategoryChart"></canvas>
                    <div id="categoryEmptyState" class="hidden absolute inset-0 flex flex-col items-center justify-center text-center bg-[#090b1c]/80 rounded-2xl border border-dashed border-purple-500/30 p-4">
                        <i class="fa-solid fa-chart-pie text-2xl text-purple-400/70 mb-2"></i>
                        <p class="text-xs font-bold text-slate-200">No active events in catalog</p>
                    </div>
                </div>

                <!-- Category Legend List -->
                <div class="grid grid-cols-2 gap-2 pt-2 border-t border-white/5 text-xs">
                    <?php foreach ($categoryData as $idx => $cat): 
                        $catColor = $catPalette[$idx % count($catPalette)];
                    ?>
                        <div class="flex items-center justify-between p-2 rounded-xl bg-white/[0.02]">
                            <span class="flex items-center gap-1.5 truncate text-slate-300">
                                <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background: <?= $catColor ?>;"></span>
                                <span class="truncate capitalize"><?= htmlspecialchars(str_replace('_', ' ', $cat['category'])) ?></span>
                            </span>
                            <span class="font-mono font-bold text-white ml-2"><?= $cat['event_count'] ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Chart C: Event Performance (Bar Chart: Booked vs Capacity) -->
            <div class="lg:col-span-8 bg-[#0c1224] p-6 rounded-3xl border border-purple-500/25 shadow-xl space-y-4">
                <div class="flex items-center justify-between border-b border-white/10 pb-4">
                    <div>
                        <div class="text-[10px] font-mono uppercase font-bold text-amber-400">Venue &amp; Capacity Utilization</div>
                        <h3 class="text-base font-bold text-white font-heading">Event Performance &amp; Seat Bookings</h3>
                    </div>
                    <a href="<?= BASE_URL ?>/admin/events.php" class="text-xs text-purple-300 hover:text-white font-bold flex items-center gap-1">
                        <span>All Events</span> &rarr;
                    </a>
                </div>

                <div class="relative h-64 w-full">
                    <canvas id="eventPerformanceChart"></canvas>
                    <div id="performanceEmptyState" class="hidden absolute inset-0 flex flex-col items-center justify-center text-center bg-[#090b1c]/80 rounded-2xl border border-dashed border-purple-500/30 p-4">
                        <i class="fa-solid fa-chart-column text-2xl text-purple-400/70 mb-2"></i>
                        <p class="text-xs font-bold text-slate-200">No active events or participant bookings to display</p>
                        <p class="text-[11px] text-slate-400 mt-0.5">Event-wise participant counts will appear once events and registrations exist.</p>
                    </div>
                </div>
            </div>

            <!-- Chart D / Insights: Student Engagement Summary -->
            <div class="lg:col-span-4 bg-[#0c1224] p-6 rounded-3xl border border-purple-500/25 shadow-xl space-y-4 flex flex-col justify-between">
                <div>
                    <div class="text-[10px] font-mono uppercase font-bold text-cyan-400">Engagement Metrics</div>
                    <h3 class="text-base font-bold text-white font-heading">Student Lifecycle Insights</h3>
                    <p class="text-xs text-slate-400 mt-0.5">Real academic milestones across all campus activities</p>
                </div>

                <div class="space-y-3">
                    <div class="p-3.5 rounded-2xl bg-[#090b1c] border border-white/5 flex items-center justify-between">
                        <div>
                            <div class="text-[11px] text-slate-400 font-mono">Check-in Attendance Rate</div>
                            <div class="text-lg font-black text-white"><?= $checkInRate ?>%</div>
                        </div>
                        <span class="text-xs font-mono font-bold text-emerald-400"><?= $checkedInCount ?> / <?= $totalRegistrations ?></span>
                    </div>

                    <div class="p-3.5 rounded-2xl bg-[#090b1c] border border-white/5 flex items-center justify-between">
                        <div>
                            <div class="text-[11px] text-slate-400 font-mono">Total Verified Certificates</div>
                            <div class="text-lg font-black text-purple-300"><?= $totalCertsCount ?></div>
                        </div>
                        <span class="text-xs font-mono font-bold text-purple-300">Issued</span>
                    </div>

                    <div class="p-3.5 rounded-2xl bg-[#090b1c] border border-white/5 flex items-center justify-between">
                        <div>
                            <div class="text-[11px] text-slate-400 font-mono">Volunteer Duties Completed</div>
                            <div class="text-lg font-black text-cyan-300"><?= $completedDutiesCount ?></div>
                        </div>
                        <span class="text-xs font-mono font-bold text-cyan-300">OD Slips Issued</span>
                    </div>

                    <div class="p-3.5 rounded-2xl bg-[#090b1c] border border-white/5 flex items-center justify-between">
                        <div>
                            <div class="text-[11px] text-slate-400 font-mono">Multi-Round Qualifiers</div>
                            <div class="text-lg font-black text-amber-300"><?= $qualifiedStudentsCount ?></div>
                        </div>
                        <span class="text-xs font-mono font-bold text-amber-300">Advancing Students</span>
                    </div>
                </div>

                <a href="<?= BASE_URL ?>/admin/certificates.php" class="py-2.5 px-3 rounded-xl bg-purple-500/10 hover:bg-purple-500/20 text-purple-300 text-xs font-bold text-center block border border-purple-500/30 transition-all">
                    Verify Academic Certificates &rarr;
                </a>
            </div>

        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- SECTION 05: EVENT OPERATIONS (UPCOMING & ONGOING CARDS) -->
    <!-- ========================================================================= -->
    <div class="bg-[#0c1224] p-6 sm:p-7 rounded-3xl border border-purple-500/25 shadow-xl space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-white/10 pb-4">
            <div>
                <h2 class="text-lg font-black text-white font-heading flex items-center gap-2">
                    <i class="fa-solid fa-calendar-check text-purple-400"></i>
                    <span>Event Operations Overview</span>
                </h2>
                <p class="text-xs text-slate-400 mt-0.5">Live event schedules, capacity occupancy, and operational workspaces</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div class="flex items-center gap-1.5">
                    <button type="button" onclick="filterEvents('all')" id="evFilterAll" class="cmd-filter-btn active">All Events</button>
                    <button type="button" onclick="filterEvents('ongoing')" id="evFilterOngoing" class="cmd-filter-btn">Ongoing</button>
                    <button type="button" onclick="filterEvents('upcoming')" id="evFilterUpcoming" class="cmd-filter-btn">Upcoming</button>
                </div>
                <a href="<?= BASE_URL ?>/admin/events.php" class="px-3.5 py-2 rounded-xl bg-white/5 hover:bg-white/10 text-slate-300 text-xs font-bold border border-white/10 transition-all">
                    Manage All Events &rarr;
                </a>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4" id="eventsGridContainer">
            <?php if (empty($eventsList)): ?>
                <div class="col-span-3 p-8 text-center text-slate-500 text-xs">
                    No active events found in the database.
                </div>
            <?php else: ?>
                <?php foreach ($eventsList as $ev): 
                    $seatsMax = max(1, (int)$ev['max_seats']);
                    $seatsReg = (int)$ev['reg_count'];
                    $pctOccupied = min(100, round(($seatsReg / $seatsMax) * 100));
                    $isOngoing = ($ev['status'] === 'ongoing');
                ?>
                    <div class="p-5 rounded-2xl bg-[#090b1c] border border-white/10 hover:border-purple-500/40 transition-all flex flex-col justify-between gap-4 event-item-card" data-status="<?= htmlspecialchars($ev['status']) ?>">
                        <div class="space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold uppercase <?= $isOngoing ? 'bg-amber-500/15 text-amber-300 border border-amber-500/30' : 'bg-purple-500/15 text-purple-300 border border-purple-500/30' ?>">
                                    <?= htmlspecialchars($ev['event_type']) ?>
                                </span>
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-mono font-bold <?= $isOngoing ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : 'bg-cyan-500/20 text-cyan-300 border border-cyan-500/30' ?>">
                                    <?= ucfirst($ev['status']) ?>
                                </span>
                            </div>

                            <h4 class="text-base font-bold text-white font-heading line-clamp-1 hover:text-purple-300 transition-colors">
                                <a href="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $ev['id'] ?>">
                                    <?= htmlspecialchars($ev['title']) ?>
                                </a>
                            </h4>

                            <div class="text-xs font-mono text-slate-400 space-y-1">
                                <div class="flex items-center gap-1.5">
                                    <i class="fa-solid fa-calendar-day text-purple-400 w-3.5"></i>
                                    <span><?= date('d M Y', strtotime($ev['event_date'])) ?> &bull; <?= date('h:i A', strtotime($ev['start_time'])) ?></span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <i class="fa-solid fa-location-dot text-purple-400 w-3.5"></i>
                                    <span class="truncate"><?= htmlspecialchars($ev['venue_name']) ?></span>
                                </div>
                            </div>

                            <!-- Occupancy Progress Bar -->
                            <div class="space-y-1 pt-1">
                                <div class="flex items-center justify-between text-[11px] font-mono">
                                    <span class="text-slate-400">Occupancy</span>
                                    <span class="text-white font-bold"><?= $seatsReg ?> / <?= $seatsMax ?> <span class="text-purple-300">(<?= $pctOccupied ?>%)</span></span>
                                </div>
                                <div class="w-full h-1.5 rounded-full bg-white/5 overflow-hidden">
                                    <div class="h-full rounded-full bg-gradient-to-r from-purple-500 to-indigo-500" style="width: <?= $pctOccupied ?>%;"></div>
                                </div>
                            </div>
                        </div>

                        <div class="pt-2 border-t border-white/5 flex items-center justify-between gap-2">
                            <span class="text-[11px] font-mono text-slate-400 truncate">
                                🏛️ <?= htmlspecialchars($ev['club_name']) ?>
                            </span>
                            <a href="<?= BASE_URL ?>/admin/event_workspace.php?id=<?= $ev['id'] ?>" class="px-3 py-1.5 rounded-xl bg-purple-600/20 hover:bg-purple-600 text-purple-300 hover:text-white font-bold text-xs border border-purple-500/30 transition-all shrink-0">
                                Open Workspace &rarr;
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- SECTION 06: LIVE CAMPUS ACTIVITY FEED & BROADCASTS (2 COLUMNS) -->
    <!-- ========================================================================= -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        
        <!-- Left Column: Campus Pulse Activity Feed (7 Cols) -->
        <div class="lg:col-span-7 bg-[#0c1224] p-6 rounded-3xl border border-purple-500/25 shadow-xl space-y-4">
            <div class="flex items-center justify-between border-b border-white/10 pb-3">
                <div class="flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-cyan-400 animate-ping"></span>
                    <h3 class="text-base font-bold text-white font-heading">Campus Pulse Activity Stream</h3>
                </div>
                <a href="<?= BASE_URL ?>/admin/participants.php" class="text-xs text-purple-300 hover:text-white font-bold">
                    All Passes &rarr;
                </a>
            </div>

            <div class="space-y-3">
                <?php if (empty($recentRegistrations)): ?>
                    <div class="p-6 text-center text-slate-500 text-xs">No recent registrations logged yet.</div>
                <?php else: ?>
                    <?php foreach ($recentRegistrations as $rr): ?>
                        <div class="p-3.5 rounded-2xl bg-[#090b1c] border border-white/5 hover:border-purple-500/30 transition-all flex items-center justify-between gap-3 text-xs">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-9 h-9 rounded-xl bg-purple-500/15 text-purple-300 border border-purple-500/30 flex items-center justify-center font-bold text-xs shrink-0">
                                    <i class="fa-solid fa-user-graduate"></i>
                                </div>
                                <div class="min-w-0">
                                    <div class="font-bold text-white truncate"><?= htmlspecialchars($rr['full_name']) ?></div>
                                    <div class="text-[11px] text-slate-400 font-mono truncate">
                                        <?= htmlspecialchars($rr['roll_number']) ?> &bull; <?= htmlspecialchars($rr['event_title']) ?>
                                    </div>
                                </div>
                            </div>

                            <div class="text-right shrink-0">
                                <span class="px-2.5 py-1 rounded-lg bg-purple-950/80 text-purple-300 border border-purple-500/40 font-mono font-bold text-[11px]">
                                    #<?= htmlspecialchars($rr['pass_pin']) ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Right Column: Campus Announcements & Crisis Advisories (5 Cols) -->
        <div class="lg:col-span-5 bg-[#0c1224] p-6 rounded-3xl border border-purple-500/25 shadow-xl space-y-4">
            <div class="flex items-center justify-between border-b border-white/10 pb-3">
                <div class="flex items-center gap-2">
                    <i class="fa-solid fa-bullhorn text-amber-400"></i>
                    <h3 class="text-base font-bold text-white font-heading">Announcements &amp; Advisories</h3>
                </div>
                <span class="text-xs text-amber-300 font-mono"><?= count($activeBroadcasts) ?> Broadcasts</span>
            </div>

            <div class="space-y-3">
                <?php if (empty($activeBroadcasts)): ?>
                    <div class="p-6 text-center text-slate-500 text-xs">
                        No active broadcast advisories published.
                    </div>
                <?php else: ?>
                    <?php foreach ($activeBroadcasts as $bc): ?>
                        <div class="p-4 rounded-2xl bg-amber-950/20 border border-amber-500/30 space-y-2">
                            <div class="flex items-center justify-between text-[10px] font-mono">
                                <span class="px-2 py-0.5 rounded bg-amber-500/20 text-amber-300 font-bold uppercase border border-amber-500/30">
                                    <?= htmlspecialchars(str_replace('_', ' ', $bc['broadcast_type'])) ?>
                                </span>
                                <span class="text-slate-400"><?= date('d M, h:i A', strtotime($bc['created_at'])) ?></span>
                            </div>
                            <h4 class="text-xs font-bold text-white"><?= htmlspecialchars($bc['title']) ?></h4>
                            <p class="text-xs text-amber-200/90 leading-relaxed"><?= htmlspecialchars($bc['message']) ?></p>
                            <div class="text-[10px] font-mono text-slate-400">
                                Event: <strong><?= htmlspecialchars($bc['event_title']) ?></strong>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

    </div>

</div>

<!-- Interactive Chart.js and Filter Script Engine -->
<script>
// Data from PHP
const trendData7 = {
    labels: <?= json_encode($trendLabels7) ?>,
    values: <?= json_encode($trendValues7) ?>
};
const trendData30 = {
    labels: <?= json_encode($trendLabels30) ?>,
    values: <?= json_encode($trendValues30) ?>
};

const categoryLabels = <?= json_encode($catLabels) ?>;
const categoryCounts = <?= json_encode($catCounts) ?>;

const perfLabels   = <?= json_encode($perfLabels) ?>;
const perfFilled   = <?= json_encode($perfFilled) ?>;
const perfCapacity = <?= json_encode($perfCapacity) ?>;

let trendsChartInstance = null;
let categoryChartInstance = null;
let performanceChartInstance = null;

document.addEventListener('DOMContentLoaded', function() {
    if (typeof Chart === 'undefined') {
        console.warn('Chart.js library failed to load.');
        return;
    }
    initTrendsChart(7);
    initCategoryChart();
    initPerformanceChart();
});

// 1. Registration Trends Line Chart
function initTrendsChart(days) {
    const ctx = document.getElementById('registrationTrendsChart');
    const emptyEl = document.getElementById('trendsEmptyState');
    if (!ctx) return;

    const data = (days === 30) ? trendData30 : trendData7;
    const hasValues = Array.isArray(data.values) && data.values.some(v => Number(v) > 0);
    if (emptyEl) {
        emptyEl.classList.toggle('hidden', hasValues);
    }

    if (trendsChartInstance) {
        trendsChartInstance.destroy();
    }

    const gradient = ctx.getContext('2d').createLinearGradient(0, 0, 0, 240);
    gradient.addColorStop(0, 'rgba(168, 85, 247, 0.4)');
    gradient.addColorStop(1, 'rgba(124, 58, 237, 0.0)');

    trendsChartInstance = new Chart(ctx, {
        type: 'line',
        data: {
            labels: data.labels,
            datasets: [{
                label: 'Registered Passes',
                data: data.values,
                borderColor: '#c084fc',
                borderWidth: 3,
                backgroundColor: gradient,
                fill: true,
                tension: 0.35,
                pointBackgroundColor: '#0c1224',
                pointBorderColor: '#c084fc',
                pointBorderWidth: 2.5,
                pointRadius: (days === 30) ? 2.5 : 4.5,
                pointHoverRadius: 6.5,
                pointHoverBackgroundColor: '#a855f7',
                pointHoverBorderColor: '#ffffff'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#131432',
                    titleColor: '#c4b5fd',
                    bodyColor: '#ffffff',
                    borderColor: 'rgba(168, 85, 247, 0.35)',
                    borderWidth: 1,
                    padding: 10,
                    boxPadding: 4,
                    displayColors: false,
                    callbacks: {
                        label: function(context) {
                            return context.parsed.y + ' passes registered';
                        }
                    }
                }
            },
            scales: {
                x: {
                    grid: { color: 'rgba(255, 255, 255, 0.05)' },
                    ticks: { color: '#94a3b8', font: { family: 'Inter', size: 10 } }
                },
                y: {
                    beginAtZero: true,
                    grid: { color: 'rgba(255, 255, 255, 0.05)' },
                    ticks: { 
                        color: '#94a3b8', 
                        font: { family: 'ui-monospace', size: 10 },
                        precision: 0 
                    }
                }
            }
        }
    });
}

function toggleTrendRange(days) {
    const btn7 = document.getElementById('btnTrend7');
    const btn30 = document.getElementById('btnTrend30');
    const totalEl = document.getElementById('trendMetricTotal');
    const avgEl = document.getElementById('trendMetricAvg');
    const peakEl = document.getElementById('trendMetricPeak');

    if (days === 7) {
        if (btn7) btn7.classList.add('active');
        if (btn30) btn30.classList.remove('active');
        if (totalEl) totalEl.textContent = '<?= $trendTotal7 ?>';
        if (avgEl) avgEl.textContent = '<?= $trendAvg7 ?>/day';
        if (peakEl) peakEl.textContent = '<?= $trendPeak7 ?> passes';
        initTrendsChart(7);
    } else {
        if (btn30) btn30.classList.add('active');
        if (btn7) btn7.classList.remove('active');
        if (totalEl) totalEl.textContent = '<?= $trendTotal30 ?>';
        if (avgEl) avgEl.textContent = '<?= $trendAvg30 ?>/day';
        if (peakEl) peakEl.textContent = '<?= $trendPeak30 ?> passes';
        initTrendsChart(30);
    }
}

// 2. Event Category Doughnut Chart
function initCategoryChart() {
    const ctx = document.getElementById('eventCategoryChart');
    const emptyEl = document.getElementById('categoryEmptyState');
    if (!ctx) return;

    const hasCategories = Array.isArray(categoryCounts) && categoryCounts.some(c => Number(c) > 0);
    if (emptyEl) {
        emptyEl.classList.toggle('hidden', hasCategories);
    }
    if (!hasCategories) return;

    if (categoryChartInstance) {
        categoryChartInstance.destroy();
    }

    categoryChartInstance = new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: categoryLabels,
            datasets: [{
                data: categoryCounts,
                backgroundColor: ['#a855f7', '#6366f1', '#38bdf8', '#ec4899', '#f59e0b', '#10b981'],
                borderColor: '#0c1224',
                borderWidth: 3,
                hoverOffset: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '72%',
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#131432',
                    titleColor: '#c4b5fd',
                    bodyColor: '#ffffff',
                    borderColor: 'rgba(168, 85, 247, 0.35)',
                    borderWidth: 1,
                    padding: 10
                }
            }
        }
    });
}

// 3. Event Performance Bar Chart
function initPerformanceChart() {
    const ctx = document.getElementById('eventPerformanceChart');
    const emptyEl = document.getElementById('performanceEmptyState');
    if (!ctx) return;

    const hasEvents = Array.isArray(perfLabels) && perfLabels.length > 0;
    if (emptyEl) {
        emptyEl.classList.toggle('hidden', hasEvents);
    }
    if (!hasEvents) return;

    if (performanceChartInstance) {
        performanceChartInstance.destroy();
    }

    performanceChartInstance = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: perfLabels,
            datasets: [
                {
                    label: 'Booked Seats',
                    data: perfFilled,
                    backgroundColor: '#a855f7',
                    borderRadius: 6,
                    maxBarThickness: 28
                },
                {
                    label: 'Total Capacity',
                    data: perfCapacity,
                    backgroundColor: 'rgba(255, 255, 255, 0.08)',
                    borderRadius: 6,
                    maxBarThickness: 28
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    labels: { color: '#cbd5e1', font: { family: 'Inter', size: 11, weight: '600' } }
                },
                tooltip: {
                    backgroundColor: '#131432',
                    titleColor: '#c4b5fd',
                    bodyColor: '#ffffff',
                    borderColor: 'rgba(168, 85, 247, 0.35)',
                    borderWidth: 1,
                    padding: 10
                }
            },
            scales: {
                x: {
                    grid: { display: false },
                    ticks: { color: '#94a3b8', font: { size: 10 } }
                },
                y: {
                    beginAtZero: true,
                    grid: { color: 'rgba(255, 255, 255, 0.05)' },
                    ticks: { color: '#94a3b8', font: { family: 'ui-monospace', size: 10 } }
                }
            }
        }
    });
}

// 4. Event Operations Filter
function filterEvents(type) {
    document.querySelectorAll('.cmd-filter-btn').forEach(btn => {
        if (btn.id.startsWith('evFilter')) btn.classList.remove('active');
    });

    if (type === 'all') document.getElementById('evFilterAll').classList.add('active');
    if (type === 'ongoing') document.getElementById('evFilterOngoing').classList.add('active');
    if (type === 'upcoming') document.getElementById('evFilterUpcoming').classList.add('active');

    document.querySelectorAll('.event-item-card').forEach(card => {
        const cardStatus = card.getAttribute('data-status');
        if (type === 'all') {
            card.style.display = '';
        } else if (cardStatus === type) {
            card.style.display = '';
        } else {
            card.style.display = 'none';
        }
    });
}
</script>

<?php include_once __DIR__ . '/../includes/admin_footer.php'; ?>
