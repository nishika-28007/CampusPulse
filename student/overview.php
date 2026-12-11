<?php
$pageTitle = "Overview Dashboard";
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/progression_helper.php';

// Dynamic Time-Based Greeting Logic
$currentHour = (int)date('H');
if ($currentHour >= 5 && $currentHour < 12) {
    $greeting = "Good Morning";
} elseif ($currentHour >= 12 && $currentHour < 17) {
    $greeting = "Good Afternoon";
} elseif ($currentHour >= 17 && $currentHour < 21) {
    $greeting = "Good Evening";
} else {
    $greeting = "Good Night";
}

$userFirstName = htmlspecialchars(explode(' ', $currentUser['full_name'])[0]);
$userInitials  = strtoupper(substr($currentUser['full_name'], 0, 2));

// 1. Fetch Student's Active Registered Passes with PIN
$passStmt = $pdo->prepare("
    SELECT er.*, e.title, e.event_date, e.start_time, e.end_time, e.event_type, e.status as event_status,
           v.venue_name, v.building_block, v.floor_level, c.club_name,
           (SELECT COUNT(*) FROM event_rounds er_cnt WHERE er_cnt.event_id = e.id) AS rounds_count
    FROM event_registrations er
    JOIN events e ON er.event_id = e.id
    JOIN venues v ON e.venue_id = v.id
    JOIN clubs c ON e.club_id = c.id
    WHERE er.user_id = ?
      AND er.status NOT IN ('cancelled', 'expired')
      AND er.is_deleted = 0
      AND e.is_deleted = 0
      AND e.status != 'cancelled'
    ORDER BY er.id DESC
");
$passStmt->execute([$currentUser['id']]);
$activePasses = $passStmt->fetchAll();

// 2. Fetch Live / Happening Now Event (or next upcoming if none live)
$liveStmt = $pdo->prepare("
    SELECT e.*, v.venue_name, v.building_block, v.floor_level, c.club_name,
           (SELECT COUNT(*) FROM event_registrations WHERE event_id = e.id AND is_deleted = 0 AND status NOT IN ('cancelled', 'expired')) AS registered_count
    FROM events e
    JOIN venues v ON e.venue_id = v.id
    JOIN clubs c ON e.club_id = c.id
    WHERE e.is_deleted = 0
      AND e.status != 'cancelled'
      AND (
          e.status = 'ongoing' 
          OR (e.event_date = CURDATE() AND e.start_time <= CURRENT_TIME() AND e.end_time >= CURRENT_TIME())
      )
    ORDER BY e.start_time ASC
    LIMIT 1
");
$liveStmt->execute();
$liveEvent = $liveStmt->fetch();

$isLiveNow = true;
if (!$liveEvent) {
    $isLiveNow = false;
    $upcomingBannerStmt = $pdo->prepare("
        SELECT e.*, v.venue_name, v.building_block, v.floor_level, c.club_name,
               (SELECT COUNT(*) FROM event_registrations WHERE event_id = e.id AND is_deleted = 0 AND status NOT IN ('cancelled', 'expired')) AS registered_count
        FROM events e
        JOIN venues v ON e.venue_id = v.id
        JOIN clubs c ON e.club_id = c.id
        WHERE e.is_deleted = 0 AND e.status = 'upcoming' AND e.event_date >= CURDATE()
        ORDER BY e.event_date ASC, e.start_time ASC
        LIMIT 1
    ");
    $upcomingBannerStmt->execute();
    $liveEvent = $upcomingBannerStmt->fetch();
}

// 3. Metric Counters for Student Summary Cards
$attendedStmt = $pdo->prepare("SELECT COUNT(*) FROM event_registrations WHERE user_id = ? AND status = 'checked_in'");
$attendedStmt->execute([$currentUser['id']]);
$totalAttendedCount = (int)$attendedStmt->fetchColumn();

$clubsJoinedStmt = $pdo->prepare("SELECT COUNT(*) FROM club_memberships WHERE user_id = ? AND status = 'approved'");
$clubsJoinedStmt->execute([$currentUser['id']]);
$totalClubsJoined = (int)$clubsJoinedStmt->fetchColumn();

// 4. Fetch All Events and Rounds for LET'S SEE MY EVENTS Interactive Calendar
$calEventsStmt = $pdo->prepare("
    SELECT e.id, e.title, e.event_type, e.event_date, e.start_time, e.end_time, e.status,
           v.venue_name, v.building_block, c.club_name,
           er.id as registration_id, er.status as reg_status, er.pass_pin
    FROM events e
    JOIN venues v ON e.venue_id = v.id
    JOIN clubs c ON e.club_id = c.id
    LEFT JOIN event_registrations er ON (e.id = er.event_id AND er.user_id = ? AND er.status NOT IN ('cancelled', 'expired') AND er.is_deleted = 0)
    WHERE e.event_date IS NOT NULL AND e.is_deleted = 0 AND e.status != 'cancelled'
    ORDER BY e.event_date ASC, e.start_time ASC
");
$calEventsStmt->execute([$currentUser['id']]);
$allCalendarEvents = $calEventsStmt->fetchAll();

$allRoundsStmt = $pdo->query("SELECT * FROM event_rounds ORDER BY event_id ASC, round_number ASC");
$allCalendarRounds = $allRoundsStmt->fetchAll();

$calendarDateMap = [];
foreach ($allCalendarEvents as $ev) {
    $eDate = $ev['event_date'];
    if ($eDate) {
        if (!isset($calendarDateMap[$eDate])) $calendarDateMap[$eDate] = [];
        $calendarDateMap[$eDate][] = [
            'id' => (int)$ev['id'],
            'title' => $ev['title'],
            'category' => strtolower($ev['event_type']),
            'date' => $eDate,
            'time' => date('h:i A', strtotime($ev['start_time'])) . ' - ' . date('h:i A', strtotime($ev['end_time'])),
            'venue' => $ev['venue_name'] . ' (' . $ev['building_block'] . ')',
            'is_registered' => !empty($ev['registration_id']),
            'reg_status' => $ev['reg_status'] ?: null,
            'pass_pin' => $ev['pass_pin'] ?: null,
            'club_name' => $ev['club_name']
        ];
    }

    $evRounds = array_filter($allCalendarRounds, fn($r) => $r['event_id'] == $ev['id']);
    foreach ($evRounds as $rnd) {
        $ts = strtotime($rnd['event_datetime']);
        if ($ts) {
            $rDate = date('Y-m-d', $ts);
            if (!isset($calendarDateMap[$rDate])) $calendarDateMap[$rDate] = [];
            $alreadyPresent = false;
            foreach ($calendarDateMap[$rDate] as $item) {
                if ($item['id'] == $ev['id']) {
                    $alreadyPresent = true;
                    break;
                }
            }
            if (!$alreadyPresent) {
                $calendarDateMap[$rDate][] = [
                    'id' => (int)$ev['id'],
                    'title' => $ev['title'] . ' (Round ' . $rnd['round_number'] . ')',
                    'category' => strtolower($ev['event_type']),
                    'date' => $rDate,
                    'time' => date('h:i A', $ts),
                    'venue' => $rnd['venue'] ?: ($ev['venue_name'] . ' (' . $ev['building_block'] . ')'),
                    'is_registered' => !empty($ev['registration_id']),
                    'reg_status' => $ev['reg_status'] ?: null,
                    'pass_pin' => $ev['pass_pin'] ?: null,
                    'club_name' => $ev['club_name']
                ];
            }
        }
    }
}

// Select default date for calendar
$defaultCalendarDate = date('Y-m-d');
if (!isset($calendarDateMap[$defaultCalendarDate]) && !empty($calendarDateMap)) {
    $cDates = array_keys($calendarDateMap);
    sort($cDates);
    $defaultCalendarDate = $cDates[0];
    foreach ($cDates as $cd) {
        if ($cd >= date('Y-m-d')) {
            $defaultCalendarDate = $cd;
            break;
        }
    }
}

// 5. Data for Campus Analytics (Switchable Charts)
// Tab 1: Monthly Events Trends
$monthlyStmt = $pdo->query("
    SELECT DATE_FORMAT(event_date, '%b %Y') as m_label, COUNT(*) as total 
    FROM events 
    WHERE event_date IS NOT NULL 
    GROUP BY DATE_FORMAT(event_date, '%Y-%m') 
    ORDER BY event_date ASC
");
$monthlyTrends = $monthlyStmt->fetchAll(PDO::FETCH_ASSOC);
$monthlyLabels = array_column($monthlyTrends, 'm_label');
$monthlyCounts = array_map('intval', array_column($monthlyTrends, 'total'));

// Tab 2: Student Personal Participation
$upStmt = $pdo->prepare("
    SELECT COUNT(*) FROM event_registrations er 
    JOIN events e ON er.event_id = e.id 
    WHERE er.user_id = ? AND er.is_deleted = 0 AND e.is_deleted = 0 AND er.status IN ('registered', 'approved') AND (e.event_date >= CURDATE() OR e.status IN ('upcoming', 'ongoing'))
");
$upStmt->execute([$currentUser['id']]);
$studentUpcomingCount = (int)$upStmt->fetchColumn();

$attActStmt = $pdo->prepare("SELECT COUNT(*) FROM event_registrations WHERE user_id = ? AND status = 'checked_in'");
$attActStmt->execute([$currentUser['id']]);
$studentAttendedCount = (int)$attActStmt->fetchColumn();

$canStmt = $pdo->prepare("SELECT COUNT(*) FROM event_registrations WHERE user_id = ? AND status = 'cancelled'");
$canStmt->execute([$currentUser['id']]);
$studentCancelledCount = (int)$canStmt->fetchColumn();

$studentTotalActivity = $studentUpcomingCount + $studentAttendedCount + $studentCancelledCount;

// 6. Student Competition Journey Tracker
$compListStmt = $pdo->prepare("
    SELECT er.id as reg_id, er.competition_round, er.status as reg_status, er.registered_at,
           e.id as event_id, e.title as event_title, e.event_date, e.winner_first_id, e.winner_second_id, e.winner_third_id,
           e.status as comp_event_status, c.club_name,
           (SELECT COUNT(*) FROM event_rounds er_cnt WHERE er_cnt.event_id = e.id) as rounds_count
    FROM event_registrations er
    JOIN events e ON er.event_id = e.id
    LEFT JOIN clubs c ON e.club_id = c.id
    WHERE er.user_id = ? AND e.event_type = 'competition'
    ORDER BY e.event_date DESC, er.id DESC
");
$compListStmt->execute([$currentUser['id']]);
$registeredCompetitions = $compListStmt->fetchAll(PDO::FETCH_ASSOC);

$selectedCompId = (int)($_GET['comp_id'] ?? 0);
$competitionJourney = null;
if (!empty($registeredCompetitions)) {
    if ($selectedCompId > 0) {
        foreach ($registeredCompetitions as $rc) {
            if ($rc['event_id'] == $selectedCompId) {
                $competitionJourney = $rc;
                break;
            }
        }
    }
    if (!$competitionJourney) {
        foreach ($registeredCompetitions as $rc) {
            if ($rc['rounds_count'] > 0) {
                $competitionJourney = $rc;
                break;
            }
        }
    }
    if (!$competitionJourney) {
        $competitionJourney = $registeredCompetitions[0];
    }
}

$compProgression = null;
if ($competitionJourney) {
    $compProgression = getStudentCompetitionProgression($pdo, (int)$competitionJourney['event_id'], (int)$competitionJourney['reg_id']);
}

// 7. Released Certificates Query
$myCertsStmt = $pdo->prepare("
    SELECT c.id as cert_id, c.certificate_code, c.certificate_type, c.event_title, c.issue_date, e.event_date, cl.club_name, c.registration_id
    FROM certificates c
    JOIN events e ON c.event_id = e.id
    LEFT JOIN clubs cl ON e.club_id = cl.id
    WHERE c.user_id = ? AND c.is_revoked = 0
    ORDER BY c.issue_date DESC, c.id DESC
");
$myCertsStmt->execute([$currentUser['id']]);
$myReleasedCerts = $myCertsStmt->fetchAll();

if (empty($myReleasedCerts)) {
    $legacyStmt = $pdo->prepare("
        SELECT er.id AS registration_id, e.id AS event_id, e.title AS event_title, e.event_type, e.event_date, cl.club_name, 'participation' as certificate_type, NULL as certificate_code
        FROM event_registrations er 
        JOIN events e ON er.event_id = e.id 
        JOIN clubs cl ON e.club_id = cl.id 
        WHERE er.user_id = ? AND (er.certificate_issued = 1 OR e.certificates_released = 1) AND er.status = 'checked_in'
        ORDER BY er.id DESC
    ");
    $legacyStmt->execute([$currentUser['id']]);
    $myReleasedCerts = $legacyStmt->fetchAll();
}

// Fetch ALL Unread Notifications for Overview Update Center
$overviewNotifStmt = $pdo->prepare("
    SELECT id, type, title, message, link, reference_id, created_at
    FROM user_notifications
    WHERE user_id = ? AND is_read = 0
    ORDER BY id DESC
    LIMIT 8
");
$overviewNotifStmt->execute([$currentUser['id']]);
$overviewUnreadNotifs = $overviewNotifStmt->fetchAll(PDO::FETCH_ASSOC);

$scheduleUpdateByEvent = [];
foreach ($overviewUnreadNotifs as $suItem) {
    if (($suItem['type'] ?? '') === 'event_schedule_update') {
        $refEvId = (int)($suItem['reference_id'] ?? 0);
        if ($refEvId > 0 && !isset($scheduleUpdateByEvent[$refEvId])) {
            $scheduleUpdateByEvent[$refEvId] = $suItem;
        }
    }
}

// Build Live Campus Updates stream (events, volunteer openings, club announcements, released certificates)
$recentCampusUpdates = [];

$recentEvStmt = $pdo->query("
    SELECT e.id, e.title, e.event_type, e.event_date, e.start_time, e.created_at, c.club_name
    FROM events e
    JOIN clubs c ON e.club_id = c.id
    WHERE e.is_deleted = 0 AND e.status != 'cancelled' AND e.event_date >= CURDATE()
    ORDER BY e.id DESC
    LIMIT 2
");
foreach ($recentEvStmt->fetchAll(PDO::FETCH_ASSOC) as $ev) {
    $recentCampusUpdates[] = [
        'type'       => 'new_event',
        'title'      => $ev['title'],
        'message'    => ucfirst(str_replace('_', ' ', $ev['event_type'])) . ' by ' . $ev['club_name'] . ' on ' . date('d M Y, h:i A', strtotime($ev['event_date'] . ' ' . $ev['start_time'])),
        'link'       => BASE_URL . '/student/event_detail.php?id=' . (int)$ev['id'],
        'created_at' => $ev['created_at'] ?: ($ev['event_date'] . ' ' . $ev['start_time']),
    ];
}

$recentVolStmt = $pdo->query("
    SELECT vo.id, vo.role_title, vo.slots_required, vo.reporting_time, vo.created_at, e.title AS event_title
    FROM volunteer_openings vo
    JOIN events e ON vo.event_id = e.id
    WHERE vo.status = 'open' AND vo.is_deleted = 0 AND e.is_deleted = 0 AND e.status != 'cancelled' AND e.event_date >= CURDATE()
    ORDER BY vo.id DESC
    LIMIT 2
");
foreach ($recentVolStmt->fetchAll(PDO::FETCH_ASSOC) as $vo) {
    $recentCampusUpdates[] = [
        'type'       => 'volunteer_opening',
        'title'      => 'Volunteer Call: ' . $vo['role_title'],
        'message'    => $vo['event_title'] . ' • ' . (int)$vo['slots_required'] . ' slot(s) open (Reporting ' . date('h:i A', strtotime($vo['reporting_time'])) . ')',
        'link'       => BASE_URL . '/student/volunteer_od.php',
        'created_at' => $vo['created_at'],
    ];
}

$recentClubStmt = $pdo->query("
    SELECT ca.id, ca.title, ca.content, ca.created_at, c.club_name
    FROM club_announcements ca
    JOIN clubs c ON ca.club_id = c.id
    WHERE ca.is_deleted = 0 AND c.is_deleted = 0
    ORDER BY ca.id DESC
    LIMIT 2
");
foreach ($recentClubStmt->fetchAll(PDO::FETCH_ASSOC) as $ca) {
    $recentCampusUpdates[] = [
        'type'       => 'club_announcement',
        'title'      => $ca['club_name'] . ': ' . $ca['title'],
        'message'    => $ca['content'],
        'link'       => BASE_URL . '/student/clubs.php',
        'created_at' => $ca['created_at'],
    ];
}

foreach (array_slice($myReleasedCerts, 0, 2) as $rcert) {
    $certUrl = !empty($rcert['certificate_code'])
        ? BASE_URL . '/student/certificate.php?cert_code=' . urlencode($rcert['certificate_code'])
        : BASE_URL . '/student/certificate.php?registration_id=' . (int)$rcert['registration_id'];
    $recentCampusUpdates[] = [
        'type'       => 'certificate',
        'title'      => 'Certificate Released: ' . $rcert['event_title'],
        'message'    => 'Your verified ' . ucfirst(str_replace('_', ' ', $rcert['certificate_type'] ?? 'participation')) . ' credential is ready to view and download.',
        'link'       => $certUrl,
        'created_at' => $rcert['issue_date'] ?? date('Y-m-d H:i:s'),
    ];
}

usort($recentCampusUpdates, fn($a, $b) => strtotime($b['created_at']) <=> strtotime($a['created_at']));
$recentCampusUpdates = array_slice($recentCampusUpdates, 0, 4);

// 8. My Schedule: Registered Today & Tomorrow Events (Asia/Kolkata)
$istTz        = new DateTimeZone('Asia/Kolkata');
$istNow       = new DateTimeImmutable('now', $istTz);
$todayDateStr = $istNow->format('Y-m-d');
$tomorrowDateStr = $istNow->modify('+1 day')->format('Y-m-d');

$myScheduleStmt = $pdo->prepare("
    SELECT er.id AS registration_id, er.status AS reg_status, er.pass_pin, er.is_waitlist,
           e.id AS event_id, e.title, e.event_type, e.event_date, e.start_time, e.end_time, e.status AS event_status,
           v.venue_name, v.building_block, v.floor_level,
           c.club_name,
           (
               SELECT vo.reporting_time
               FROM volunteer_applications va
               JOIN volunteer_openings vo ON va.opening_id = vo.id
               WHERE va.event_id = e.id
                 AND va.user_id = er.user_id
                 AND va.is_deleted = 0
                 AND va.status != 'rejected'
                 AND vo.is_deleted = 0
               ORDER BY va.id DESC
               LIMIT 1
           ) AS reporting_time
    FROM event_registrations er
    JOIN events e ON er.event_id = e.id
    JOIN venues v ON e.venue_id = v.id
    JOIN clubs c ON e.club_id = c.id
    WHERE er.user_id = ?
      AND er.is_deleted = 0
      AND er.status NOT IN ('cancelled', 'expired')
      AND e.is_deleted = 0
      AND e.status != 'cancelled'
      AND e.event_date IN (?, ?)
    ORDER BY e.event_date ASC, e.start_time ASC
");
$myScheduleStmt->execute([$currentUser['id'], $todayDateStr, $tomorrowDateStr]);
$scheduleRows = $myScheduleStmt->fetchAll(PDO::FETCH_ASSOC);

$todayScheduleEvents = [];
$tomorrowScheduleEvents = [];
foreach ($scheduleRows as $sr) {
    if ($sr['event_date'] === $todayDateStr) {
        $todayScheduleEvents[] = $sr;
    } elseif ($sr['event_date'] === $tomorrowDateStr) {
        $tomorrowScheduleEvents[] = $sr;
    }
}
?>

<div class="space-y-8 pb-12">

    <!-- ==========================================
         SECTION 3: WELCOME SECTION
         ========================================== -->
    <div class="welcome-banner p-7 sm:p-9 flex flex-col lg:flex-row items-start lg:items-center justify-between gap-6 relative rounded-3xl bg-gradient-to-r from-[#0d162a] via-[#101b33] to-[#0d162a] border border-cyan-500/20 shadow-[0_0_40px_rgba(0,210,255,0.08)]">
        
        <div class="flex items-center gap-6">
            <!-- Student Avatar -->
            <div class="w-18 h-18 sm:w-20 sm:h-20 rounded-3xl bg-gradient-to-tr from-cyan-400 via-sky-500 to-indigo-600 text-slate-950 font-black text-2xl sm:text-3xl flex items-center justify-center shadow-xl shadow-cyan-500/25 shrink-0 border-2 border-white/20">
                <?= $userInitials ?>
            </div>

            <div class="space-y-3">
                <!-- Dynamic Time-Based Greeting & Student Name -->
                <h1 class="text-2xl sm:text-4xl font-black text-white flex items-center gap-3 flex-wrap">
                    <span class="animate-wave text-3xl sm:text-4xl">👋</span>
                    <span><?= $greeting ?>,</span>
                    <span class="text-transparent bg-clip-text bg-gradient-to-r from-cyan-400 via-sky-300 to-indigo-300 font-black"><?= $userFirstName ?>!</span>
                </h1>

                <!-- Semester, Dept, Roll Number, Date Badges -->
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="pill-badge px-3.5 py-1.5 rounded-xl bg-white/5 border border-white/10 text-xs text-slate-300 flex items-center gap-2">
                        <i class="fa-solid fa-layer-group text-cyan-400 text-sm"></i>
                        <span>Semester: <strong class="text-white font-bold"><?= htmlspecialchars(str_replace('Semester ', '', $currentUser['semester'] ?? '3')) ?></strong></span>
                    </span>

                    <span class="pill-badge px-3.5 py-1.5 rounded-xl bg-white/5 border border-white/10 text-xs text-slate-300 flex items-center gap-2">
                        <i class="fa-solid fa-graduation-cap text-indigo-400 text-sm"></i>
                        <span>Dept: <strong class="text-white font-bold"><?= htmlspecialchars($currentUser['department'] ?? 'BCA') ?></strong></span>
                    </span>

                    <span class="pill-badge px-3.5 py-1.5 rounded-xl bg-white/5 border border-white/10 text-xs text-slate-300 flex items-center gap-2">
                        <i class="fa-regular fa-id-badge text-amber-400 text-sm"></i>
                        <span>Roll No: <strong class="text-white font-mono font-bold"><?= htmlspecialchars($currentUser['roll_number'] ?? 'N/A') ?></strong></span>
                    </span>

                    <span class="pill-badge px-3.5 py-1.5 rounded-xl bg-white/5 border border-white/10 text-xs text-slate-300 flex items-center gap-2">
                        <i class="fa-regular fa-calendar-check text-emerald-400 text-sm"></i>
                        <span>Today: <strong class="text-white font-bold"><?= date('l, d F Y') ?></strong></span>
                    </span>
                </div>
            </div>
        </div>

        <!-- Explore Events Button -->
        <div class="shrink-0 w-full lg:w-auto">
            <a href="<?= BASE_URL ?>/student/events.php" class="w-full lg:w-auto px-8 py-4 btn-cyan-gradient flex items-center justify-center gap-3 text-sm font-black uppercase tracking-wider shadow-xl shadow-cyan-500/30 rounded-2xl group transition-all">
                <i class="fa-solid fa-compass text-base group-hover:rotate-45 transition-transform duration-300"></i>
                <span>Explore Events</span>
            </a>
        </div>

    </div>

    <!-- ==========================================
         CAMPUS UPDATES & UNREAD ALERTS CENTER
         ========================================== -->
    <?php if (!empty($overviewUnreadNotifs) || !empty($recentCampusUpdates)): ?>
        <div id="overview-updates" class="luxe-card p-6 sm:p-7 rounded-3xl border border-cyan-500/25 bg-[#090f1f] shadow-[0_0_30px_rgba(0,210,255,0.08)] space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-white/10">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-2xl bg-cyan-500/15 text-cyan-400 border border-cyan-500/30 flex items-center justify-center">
                        <i class="fa-solid fa-bell"></i>
                    </div>
                    <div>
                        <h2 class="text-base sm:text-lg font-black text-white tracking-tight">Campus Updates &amp; Alerts</h2>
                        <p class="text-xs text-slate-400">Live updates for certificates, volunteer openings, new events, club chapters &amp; schedule changes</p>
                    </div>
                </div>

                <?php if (!empty($overviewUnreadNotifs)): ?>
                    <div class="flex items-center gap-2.5">
                        <span class="px-3 py-1 rounded-full text-xs font-black bg-rose-500/20 text-rose-300 border border-rose-500/40 font-mono">
                            <?= count($overviewUnreadNotifs) ?> Unread
                        </span>
                        <a href="<?= BASE_URL ?>/student/read_notif.php?action=mark_all" class="px-3.5 py-1.5 rounded-xl bg-cyan-500/15 hover:bg-cyan-500/25 text-cyan-300 border border-cyan-500/30 text-xs font-bold transition-all">
                            Mark all read
                        </a>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (!empty($overviewUnreadNotifs)): ?>
                <div class="space-y-3">
                    <?php foreach ($overviewUnreadNotifs as $un):
                        $meta = getNotificationMeta($un['type'] ?? 'notification');
                    ?>
                        <div class="p-4 sm:p-5 rounded-2xl border shadow-lg flex flex-col sm:flex-row sm:items-center justify-between gap-4 <?= $meta['banner_class'] ?>">
                            <div class="flex items-start gap-3">
                                <div class="w-10 h-10 rounded-xl border flex items-center justify-center shrink-0 <?= $meta['icon_class'] ?>">
                                    <i class="fa-solid <?= $meta['icon'] ?>"></i>
                                </div>
                                <div class="space-y-1">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase <?= $meta['badge_class'] ?>"><?= htmlspecialchars($meta['label']) ?></span>
                                        <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase bg-cyan-500/20 text-cyan-300 border border-cyan-500/30">New</span>
                                        <span class="text-[11px] text-slate-400 font-mono"><?= date('d M Y, h:i A', strtotime($un['created_at'])) ?></span>
                                    </div>
                                    <h3 class="text-sm font-black text-white"><?= htmlspecialchars($un['title']) ?></h3>
                                    <p class="text-xs text-slate-200 leading-relaxed"><?= htmlspecialchars($un['message']) ?></p>
                                </div>
                            </div>
                            <a href="<?= BASE_URL ?>/student/read_notif.php?id=<?= (int)$un['id'] ?>" class="px-4 py-2.5 rounded-xl font-black text-xs uppercase tracking-wider shrink-0 inline-flex items-center gap-1.5 shadow-md transition-all <?= $meta['btn_class'] ?>">
                                <span><?= htmlspecialchars($meta['action_label']) ?></span>
                                <i class="fa-solid fa-arrow-right text-[10px]"></i>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($recentCampusUpdates)): ?>
                <div class="space-y-2.5 <?= !empty($overviewUnreadNotifs) ? 'pt-3 border-t border-white/10' : '' ?>">
                    <div class="text-[11px] font-black uppercase tracking-wider text-slate-400">Latest Campus Highlights</div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <?php foreach ($recentCampusUpdates as $cu):
                            $cMeta = getNotificationMeta($cu['type']);
                        ?>
                            <a href="<?= htmlspecialchars($cu['link']) ?>" class="p-3.5 rounded-2xl bg-white/[0.03] hover:bg-white/[0.06] border border-white/10 hover:border-cyan-500/40 transition-all flex items-start gap-3 group">
                                <div class="w-9 h-9 rounded-xl border flex items-center justify-center shrink-0 <?= $cMeta['icon_class'] ?>">
                                    <i class="fa-solid <?= $cMeta['icon'] ?> text-sm"></i>
                                </div>
                                <div class="min-w-0 flex-1 space-y-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase <?= $cMeta['badge_class'] ?>"><?= htmlspecialchars($cMeta['label']) ?></span>
                                        <span class="text-[10px] text-slate-500 font-mono shrink-0"><?= date('d M', strtotime($cu['created_at'])) ?></span>
                                    </div>
                                    <h4 class="text-xs font-black text-white group-hover:text-cyan-300 transition-colors truncate"><?= htmlspecialchars($cu['title']) ?></h4>
                                    <p class="text-[11px] text-slate-400 line-clamp-2 leading-snug"><?= htmlspecialchars($cu['message']) ?></p>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- ==========================================
         MY SCHEDULE: TODAY & TOMORROW REGISTERED EVENTS
         ========================================== -->
    <div id="my-schedule" class="luxe-card p-6 sm:p-7 rounded-3xl border border-purple-500/30 bg-gradient-to-br from-[#0c0e24] via-[#10132e] to-[#090b1a] shadow-[0_0_35px_rgba(168,85,247,0.12)] space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-4 pb-4 border-b border-purple-500/20">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-2xl bg-purple-500/15 text-purple-300 border border-purple-500/35 flex items-center justify-center shadow-[0_0_15px_rgba(168,85,247,0.2)]">
                    <i class="fa-solid fa-calendar-week"></i>
                </div>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h2 class="text-lg sm:text-xl font-black text-white tracking-tight">My Schedule</h2>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-indigo-500/20 text-indigo-300 border border-indigo-400/30 font-mono">
                            Today &amp; Tomorrow
                        </span>
                    </div>
                    <p class="text-xs text-slate-400">Your registered events for <?= $istNow->format('D, d M') ?> and <?= $istNow->modify('+1 day')->format('D, d M') ?> (IST)</p>
                </div>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                <?php if (!empty($todayScheduleEvents) || !empty($tomorrowScheduleEvents)): ?>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-amber-500/15 text-amber-300 border border-amber-400/35 text-xs font-black">
                        <i class="fa-solid fa-bell animate-pulse"></i>
                        <span><?= count($todayScheduleEvents) ?> Today &bull; <?= count($tomorrowScheduleEvents) ?> Tomorrow</span>
                    </span>
                <?php endif; ?>
                <a href="<?= BASE_URL ?>/student/events.php" class="px-3.5 py-1.5 rounded-xl bg-purple-500/15 hover:bg-purple-500/25 text-purple-200 border border-purple-500/30 text-xs font-bold transition-all">
                    Browse Events
                </a>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <?php
            $scheduleGroups = [
                [
                    'title'      => "Today's Events",
                    'subtitle'   => $istNow->format('l, d M Y'),
                    'events'     => $todayScheduleEvents,
                    'badge_cls'  => 'bg-emerald-500/20 text-emerald-300 border-emerald-500/35',
                    'dot_cls'    => 'bg-emerald-400 animate-ping',
                    'empty_text' => 'No registered events scheduled for today.',
                ],
                [
                    'title'      => "Tomorrow's Events",
                    'subtitle'   => $istNow->modify('+1 day')->format('l, d M Y'),
                    'events'     => $tomorrowScheduleEvents,
                    'badge_cls'  => 'bg-purple-500/20 text-purple-300 border-purple-500/35',
                    'dot_cls'    => 'bg-purple-400',
                    'empty_text' => 'No registered events scheduled for tomorrow.',
                ],
            ];
            foreach ($scheduleGroups as $grp):
            ?>
                <div class="rounded-2xl bg-[#070a18]/90 border border-white/10 p-4 sm:p-5 space-y-3.5">
                    <div class="flex items-center justify-between gap-2 pb-2.5 border-b border-white/[0.07]">
                        <div class="flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full <?= $grp['dot_cls'] ?>"></span>
                            <h3 class="text-sm font-black text-white"><?= htmlspecialchars($grp['title']) ?></h3>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-lg text-[10px] font-bold border <?= $grp['badge_cls'] ?> font-mono">
                            <?= htmlspecialchars($grp['subtitle']) ?> &bull; <?= count($grp['events']) ?>
                        </span>
                    </div>

                    <?php if (empty($grp['events'])): ?>
                        <div class="py-6 text-center text-xs text-slate-400 space-y-1.5">
                            <i class="fa-regular fa-calendar text-xl text-slate-500 block"></i>
                            <p><?= htmlspecialchars($grp['empty_text']) ?></p>
                        </div>
                    <?php else: ?>
                        <div class="space-y-3">
                            <?php foreach ($grp['events'] as $se):
                                $regMeta    = registrationStatusMeta(['status' => $se['reg_status'], 'is_waitlist' => $se['is_waitlist']]);
                                $evDateFmt  = date('D, d M Y', strtotime($se['event_date']));
                                $evTimeFmt  = date('h:i A', strtotime($se['start_time'])) . ' - ' . date('h:i A', strtotime($se['end_time']));
                                $evVenueFmt = $se['venue_name'] . ' (' . $se['building_block'] . (!empty($se['floor_level']) ? ', ' . $se['floor_level'] : '') . ')';
                            ?>
                                <div class="p-4 rounded-2xl bg-white/[0.03] hover:bg-white/[0.06] border border-purple-500/20 hover:border-purple-400/45 transition-all space-y-2.5">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <a href="<?= BASE_URL ?>/student/event_detail.php?id=<?= (int)$se['event_id'] ?>" class="text-sm font-black text-white hover:text-cyan-300 transition-colors block leading-snug">
                                                <?= htmlspecialchars($se['title']) ?>
                                            </a>
                                            <span class="text-[11px] text-slate-400"><?= htmlspecialchars($se['club_name']) ?></span>
                                        </div>
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black border shrink-0 <?= $regMeta['class'] ?>">
                                            <?= htmlspecialchars($regMeta['label']) ?>
                                        </span>
                                    </div>

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 text-xs text-slate-300 pt-1">
                                        <div class="flex items-center gap-2">
                                            <i class="fa-regular fa-calendar text-indigo-400 w-4 text-center"></i>
                                            <span><?= htmlspecialchars($evDateFmt) ?></span>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <i class="fa-regular fa-clock text-cyan-400 w-4 text-center"></i>
                                            <strong class="text-white"><?= htmlspecialchars($evTimeFmt) ?></strong>
                                        </div>
                                        <?php if (!empty($se['reporting_time'])): ?>
                                            <div class="flex items-center gap-2 sm:col-span-2">
                                                <i class="fa-solid fa-bell-concierge text-amber-400 w-4 text-center"></i>
                                                <span>Reporting Time: <strong class="text-amber-300"><?= date('h:i A', strtotime($se['reporting_time'])) ?></strong></span>
                                            </div>
                                        <?php endif; ?>
                                        <div class="flex items-center gap-2 sm:col-span-2">
                                            <i class="fa-solid fa-location-dot text-rose-400 w-4 text-center"></i>
                                            <span class="truncate" title="<?= htmlspecialchars($evVenueFmt) ?>"><?= htmlspecialchars($evVenueFmt) ?></span>
                                        </div>
                                    </div>

                                    <div class="pt-2 border-t border-white/[0.06] flex items-center justify-between gap-2 text-[11px]">
                                        <?php if (($se['reg_status'] ?? '') === 'waitlisted' || !empty($se['is_waitlist'])): ?>
                                            <span class="font-mono text-amber-300 font-bold">Waitlist (Pass Pending)</span>
                                        <?php elseif (!empty($se['pass_pin'])): ?>
                                            <span class="font-mono text-amber-300 font-bold">PIN: <?= htmlspecialchars($se['pass_pin']) ?></span>
                                        <?php else: ?>
                                            <span></span>
                                        <?php endif; ?>
                                        <a href="<?= BASE_URL ?>/student/event_detail.php?id=<?= (int)$se['event_id'] ?>" class="text-cyan-300 hover:text-cyan-200 font-bold inline-flex items-center gap-1">
                                            <span>View Pass &amp; Details</span>
                                            <i class="fa-solid fa-arrow-right text-[9px]"></i>
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ==========================================
         SECTION 4: LIVE CAMPUS EVENT BANNER
         ========================================== -->
    <div class="luxe-card p-6 sm:p-7 rounded-3xl border-2 <?= $liveEvent ? ($isLiveNow ? 'border-emerald-500/40 bg-gradient-to-r from-[#071a17] via-[#0b2823] to-[#071a17] shadow-[0_0_35px_rgba(16,185,129,0.2)]' : 'border-indigo-500/30 bg-gradient-to-r from-[#0b1224] via-[#0f1a36] to-[#0b1224] shadow-[0_0_35px_rgba(99,102,241,0.15)]') : 'border-white/10 bg-[#0b1120]' ?>">
        <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-5">
            <div class="flex items-start gap-4">
                <div class="w-12 h-12 rounded-2xl <?= $liveEvent ? ($isLiveNow ? 'bg-emerald-500/20 text-emerald-400 border border-emerald-500/40 shadow-[0_0_15px_rgba(16,185,129,0.3)]' : 'bg-indigo-500/20 text-indigo-400 border border-indigo-500/40 shadow-[0_0_15px_rgba(99,102,241,0.3)]') : 'bg-white/5 text-slate-400 border border-white/10' ?> flex items-center justify-center text-xl shrink-0">
                    <i class="fa-solid <?= $liveEvent ? ($isLiveNow ? 'fa-tower-broadcast animate-pulse' : 'fa-calendar-star') : 'fa-clock' ?>"></i>
                </div>

                <div>
                    <div class="flex items-center gap-2.5">
                        <?php if ($liveEvent): ?>
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 <?= $isLiveNow ? 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40' : 'bg-indigo-500/20 text-indigo-300 border-indigo-500/40' ?> rounded-full text-xs font-black uppercase tracking-wider border">
                                <span class="w-2 h-2 rounded-full <?= $isLiveNow ? 'bg-emerald-400 animate-ping' : 'bg-indigo-400' ?>"></span>
                                <span><?= $isLiveNow ? 'Live Now' : 'Upcoming Event Spotlight' ?></span>
                            </span>
                            <span class="text-xs font-bold text-slate-300">
                                <?= date('h:i A', strtotime($liveEvent['start_time'])) ?> - <?= date('h:i A', strtotime($liveEvent['end_time'])) ?> &bull; <?= htmlspecialchars($liveEvent['club_name']) ?>
                            </span>
                        <?php else: ?>
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 bg-slate-800 text-slate-300 rounded-full text-xs font-bold border border-white/10">
                                <i class="fa-solid fa-moon text-indigo-400"></i>
                                <span>Campus Schedule</span>
                            </span>
                            <span class="text-xs text-slate-400 font-bold">No active sessions right now</span>
                        <?php endif; ?>
                    </div>

                    <h3 class="text-lg sm:text-xl font-black text-white mt-1.5 leading-snug">
                        <?= $liveEvent ? htmlspecialchars($liveEvent['title']) : 'No events happening right now.' ?>
                    </h3>

                    <p class="text-xs text-slate-400 mt-1">
                        <?php if ($liveEvent): ?>
                            <i class="fa-solid fa-location-dot text-rose-400 mr-1"></i> Venue: <strong class="text-white"><?= htmlspecialchars($liveEvent['venue_name']) ?></strong> (<?= htmlspecialchars($liveEvent['building_block']) ?>) &bull; <?= date('l, d M Y', strtotime($liveEvent['event_date'])) ?>
                        <?php else: ?>
                            Explore campus workshops, technical hackathons, and guest seminars to register and get your live gate pass!
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <!-- Action Button -->
            <div class="shrink-0 w-full md:w-auto">
                <?php if ($liveEvent): ?>
                    <a href="<?= BASE_URL ?>/student/event_detail.php?id=<?= $liveEvent['id'] ?>" class="w-full md:w-auto px-6 py-3 bg-gradient-to-r from-emerald-500 to-teal-500 hover:from-emerald-400 hover:to-teal-400 text-slate-950 font-black rounded-xl text-xs uppercase tracking-wider flex items-center justify-center gap-2 shadow-lg shadow-emerald-500/30 hover:-translate-y-0.5 transition-all">
                        <span>Open Event Pass</span>
                        <i class="fa-solid fa-arrow-right text-[10px]"></i>
                    </a>
                <?php else: ?>
                    <a href="<?= BASE_URL ?>/student/events.php" class="w-full md:w-auto px-5 py-2.5 bg-slate-900 hover:bg-slate-800 text-cyan-300 hover:text-cyan-200 border border-cyan-500/30 rounded-xl text-xs font-bold flex items-center justify-center gap-2 transition-all">
                        <span>Browse Schedule</span>
                        <i class="fa-solid fa-calendar-days text-[11px]"></i>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ==========================================
         SECTION 5: STUDENT SUMMARY CARDS
         ========================================== -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-6">
        
        <!-- Active Passes -->
        <a href="#active-passes" class="luxe-card p-6 sm:p-7 rounded-3xl flex flex-col justify-between group hover:border-cyan-400/50 transition-all border border-cyan-500/20 bg-[#0b1224]">
            <div class="flex items-center justify-between">
                <span class="text-xs sm:text-sm font-extrabold text-slate-300 uppercase tracking-wider">Active Passes</span>
                <div class="w-11 h-11 rounded-2xl bg-cyan-500/10 text-cyan-400 flex items-center justify-center text-base border border-cyan-500/30 shadow-[0_0_15px_rgba(0,210,255,0.2)] group-hover:scale-110 transition-transform">
                    <i class="fa-solid fa-ticket"></i>
                </div>
            </div>
            <div class="mt-5 flex items-baseline justify-between">
                <p class="text-5xl font-black text-cyan-400 tracking-tight drop-shadow-[0_0_20px_rgba(0,210,255,0.4)] font-mono">
                    <?= count($activePasses) ?>
                </p>
                <span class="px-3 py-1 bg-cyan-500/15 text-cyan-300 rounded-lg text-xs font-bold border border-cyan-500/30">Entry Ready</span>
            </div>
        </a>

        <!-- Events Attended -->
        <div class="luxe-card p-6 sm:p-7 rounded-3xl flex flex-col justify-between group border border-indigo-500/20 bg-[#0b1224]">
            <div class="flex items-center justify-between">
                <span class="text-xs sm:text-sm font-extrabold text-slate-300 uppercase tracking-wider">Events Attended</span>
                <div class="w-11 h-11 rounded-2xl bg-indigo-500/10 text-indigo-400 flex items-center justify-center text-base border border-indigo-500/30 shadow-[0_0_15px_rgba(99,102,241,0.2)] group-hover:scale-110 transition-transform">
                    <i class="fa-solid fa-award"></i>
                </div>
            </div>
            <div class="mt-5 flex items-baseline justify-between">
                <p class="text-5xl font-black text-indigo-400 tracking-tight drop-shadow-[0_0_20px_rgba(99,102,241,0.4)] font-mono">
                    <?= $totalAttendedCount ?>
                </p>
                <span class="px-3 py-1 bg-indigo-500/15 text-indigo-300 rounded-lg text-xs font-bold border border-indigo-500/30">Completed</span>
            </div>
        </div>

        <!-- My Clubs -->
        <a href="<?= BASE_URL ?>/student/clubs.php" class="luxe-card p-6 sm:p-7 rounded-3xl flex flex-col justify-between group hover:border-purple-400/50 transition-all border border-purple-500/20 bg-[#0b1224]">
            <div class="flex items-center justify-between">
                <span class="text-xs sm:text-sm font-extrabold text-slate-300 uppercase tracking-wider">My Clubs</span>
                <div class="w-11 h-11 rounded-2xl bg-purple-500/10 text-purple-400 flex items-center justify-center text-base border border-purple-500/30 shadow-[0_0_15px_rgba(168,85,247,0.2)] group-hover:scale-110 transition-transform">
                    <i class="fa-solid fa-people-roof"></i>
                </div>
            </div>
            <div class="mt-5 flex items-baseline justify-between">
                <p class="text-5xl font-black text-purple-400 tracking-tight drop-shadow-[0_0_20px_rgba(168,85,247,0.4)] font-mono">
                    <?= $totalClubsJoined ?>
                </p>
                <span class="px-3 py-1 bg-purple-500/15 text-purple-300 rounded-lg text-xs font-bold border border-purple-500/30">Memberships</span>
            </div>
        </a>

    </div>

    <!-- ==========================================
         MY PASSES CONTAINER (Anchor Target & Pass Cards)
         ========================================== -->
    <div id="active-passes" class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-2xl bg-cyan-500/10 border border-cyan-500/30 flex items-center justify-center text-cyan-400 shadow-[0_0_15px_rgba(0,210,255,0.2)]">
                    <i class="fa-solid fa-ticket text-lg"></i>
                </div>
                <div>
                    <h2 class="text-xl sm:text-2xl font-black text-white font-heading tracking-tight">MY PASSES</h2>
                    <p class="text-xs text-slate-400">All your active registrations with verified Gate Entry PINs</p>
                </div>
                <span class="px-3 py-1 rounded-full text-xs font-black bg-cyan-500/15 text-cyan-300 border border-cyan-500/30 font-mono ml-2">
                    <?= count($activePasses) ?> Passes
                </span>
            </div>

            <div>
                <a href="<?= BASE_URL ?>/student/events.php" class="text-xs font-bold text-cyan-400 hover:text-cyan-300 transition-colors flex items-center gap-1.5">
                    <span>Browse All Events</span>
                    <i class="fa-solid fa-arrow-right text-[10px]"></i>
                </a>
            </div>
        </div>

        <?php if (empty($activePasses)): ?>
            <div class="luxe-card p-8 text-center space-y-3 border border-white/10 bg-slate-900/60 rounded-3xl">
                <div class="w-12 h-12 rounded-2xl bg-cyan-500/10 text-cyan-400 border border-cyan-500/30 flex items-center justify-center mx-auto text-xl">
                    <i class="fa-solid fa-ticket"></i>
                </div>
                <h3 class="text-base font-bold text-white">No active event passes</h3>
                <p class="text-xs text-slate-400 max-w-sm mx-auto">You do not have any registered upcoming passes. Explore campus workshops, technical hackathons, and guest seminars to register and get your live gate pass!</p>
                <a href="<?= BASE_URL ?>/student/events.php" class="inline-flex items-center gap-2 px-5 py-2.5 btn-cyan-gradient text-slate-950 font-black text-xs uppercase tracking-wider rounded-xl">
                    <i class="fa-solid fa-compass"></i>
                    <span>Explore Events</span>
                </a>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                <?php foreach ($activePasses as $pass): 
                    $pDate = date('d M Y', strtotime($pass['event_date']));
                    $pTime = date('h:i A', strtotime($pass['start_time'])) . ' - ' . date('h:i A', strtotime($pass['end_time']));
                    $pVenue = $pass['venue_name'] . ' (' . $pass['building_block'] . ')';
                    $passStatus = ucfirst($pass['status']);
                    $viewPassUrl = ($pass['event_type'] === 'competition')
                        ? BASE_URL . '/student/round_tracking.php?event_id=' . (int)$pass['event_id']
                        : BASE_URL . '/student/event_detail.php?id=' . (int)$pass['event_id'];
                    $viewDetailUrl = BASE_URL . '/student/event_detail.php?id=' . (int)$pass['event_id'];
                ?>
                    <div class="luxe-card p-6 sm:p-7 border-2 border-cyan-500/30 shadow-[0_0_25px_rgba(0,210,255,0.12)] rounded-3xl relative overflow-hidden bg-gradient-to-br from-[#0c1322] via-[#0e172e] to-[#0a1020] flex flex-col justify-between space-y-5 group hover:border-cyan-400/60 transition-all">
                        <div class="absolute -right-16 -bottom-16 w-48 h-48 bg-cyan-500/10 rounded-full blur-3xl pointer-events-none"></div>

                        <div class="relative z-10 space-y-3">
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 bg-cyan-500/20 text-cyan-300 rounded-xl text-[10px] font-black uppercase tracking-widest border border-cyan-500/40">
                                    <span class="w-1.5 h-1.5 rounded-full bg-cyan-400 animate-pulse"></span>
                                    <span><?= strtoupper(htmlspecialchars($pass['event_type'])) ?> PASS</span>
                                </span>
                                <div class="flex items-center gap-1.5">
                                    <?php if (!empty($scheduleUpdateByEvent[(int)$pass['event_id']])): ?>
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-amber-500/20 text-amber-300 border border-amber-400/40">
                                            Schedule Updated
                                        </span>
                                    <?php endif; ?>
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/20 text-emerald-400 border border-emerald-500/30">
                                        <?= htmlspecialchars($passStatus) ?>
                                    </span>
                                </div>
                            </div>

                            <h3 class="text-lg font-black text-white leading-tight group-hover:text-cyan-300 transition-colors">
                                <?= htmlspecialchars($pass['title']) ?>
                            </h3>

                            <p class="text-xs text-slate-400">Organized by <?= htmlspecialchars($pass['club_name']) ?></p>

                            <div class="space-y-2 text-xs text-slate-300 bg-slate-950/80 p-3.5 rounded-2xl border border-white/5">
                                <div class="flex items-center gap-2">
                                    <i class="fa-regular fa-calendar text-cyan-400 w-4 text-center"></i>
                                    <span class="text-slate-400">Date:</span>
                                    <strong class="text-white"><?= htmlspecialchars($pDate) ?></strong>
                                </div>
                                <div class="flex items-center gap-2">
                                    <i class="fa-regular fa-clock text-cyan-400 w-4 text-center"></i>
                                    <span class="text-slate-400">Time:</span>
                                    <strong class="text-white"><?= htmlspecialchars($pTime) ?></strong>
                                </div>
                                <div class="flex items-center gap-2">
                                    <i class="fa-solid fa-location-dot text-rose-400 w-4 text-center"></i>
                                    <span class="text-slate-400">Venue:</span>
                                    <span class="text-white truncate" title="<?= htmlspecialchars($pVenue) ?>"><?= htmlspecialchars($pVenue) ?></span>
                                </div>
                            </div>

                            <?php if (($pass['status'] ?? '') === 'waitlisted' || !empty($pass['is_waitlist'])): ?>
                                <div class="flex items-center justify-between p-3 rounded-2xl bg-amber-950/40 border border-amber-400/40 shadow-inner">
                                    <span class="text-[11px] text-amber-200 uppercase tracking-widest font-black">Waitlist Status:</span>
                                    <span class="text-xs font-black font-mono text-amber-300">
                                        Pending Seat Acceptance
                                    </span>
                                </div>
                            <?php elseif (!empty($pass['pass_pin'])): ?>
                                <div class="flex items-center justify-between p-3 rounded-2xl bg-slate-950 border border-amber-400/40 shadow-inner">
                                    <span class="text-[11px] text-slate-400 uppercase tracking-widest font-black">Gate Check-in PIN:</span>
                                    <span class="text-2xl font-black font-mono tracking-widest text-amber-400 drop-shadow-[0_0_15px_rgba(251,191,36,0.8)]">
                                        <?= htmlspecialchars($pass['pass_pin']) ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="pt-3 border-t border-white/10 flex items-center gap-2.5 relative z-10">
                            <a href="<?= $viewPassUrl ?>" class="flex-1 py-2.5 px-3 btn-cyan-gradient rounded-xl text-xs font-black uppercase tracking-wider text-slate-950 text-center flex items-center justify-center gap-1.5 shadow-md shadow-cyan-500/20 hover:scale-105 transition-all">
                                <i class="fa-solid fa-ticket text-xs"></i>
                                <span>View Pass</span>
                            </a>
                            <a href="<?= $viewDetailUrl ?>" class="py-2.5 px-4 bg-slate-800/80 hover:bg-slate-700 text-slate-200 hover:text-white font-bold text-xs rounded-xl border border-white/10 transition-colors flex items-center justify-center gap-1">
                                <span>Details</span>
                                <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i>
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- ==========================================
         SECTION 6: INTERACTIVE CAMPUS CALENDAR ("LET'S SEE MY EVENTS")
         ========================================== -->
    <div class="space-y-6">
        
        <!-- Calendar Card Header & Navigation -->
        <div class="luxe-card p-6 sm:p-8 rounded-3xl border border-purple-500/30 bg-[#090d1a] shadow-[0_0_35px_rgba(168,85,247,0.12)] space-y-6">
            
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-white/10">
                <div>
                    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-bold bg-purple-500/10 text-purple-300 border border-purple-500/30 mb-2 font-mono">
                        <i class="fa-regular fa-calendar-check text-purple-400"></i>
                        <span>Interactive Schedule</span>
                    </div>
                    <h2 class="text-2xl sm:text-3xl font-black text-white font-heading tracking-tight">
                        LET'S SEE MY EVENTS
                    </h2>
                    <p class="text-xs text-slate-400 mt-1">Browse campus schedule, view workshop and competition dates, and click any date to inspect scheduled events.</p>
                </div>

                <!-- Month Navigation Controls -->
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" id="cal-prev-btn" aria-label="Previous Month" class="p-2.5 rounded-xl bg-slate-900 border border-white/10 hover:border-cyan-500/50 text-slate-300 hover:text-white transition-all shadow-sm cursor-pointer">
                        <i class="fa-solid fa-chevron-left text-xs"></i>
                    </button>
                    <span id="cal-month-year" class="px-5 py-2.5 rounded-xl bg-slate-900 border border-purple-500/30 font-black text-white text-sm min-w-[170px] text-center shadow-inner font-mono tracking-wide">
                        November 2026
                    </span>
                    <button type="button" id="cal-next-btn" aria-label="Next Month" class="p-2.5 rounded-xl bg-slate-900 border border-white/10 hover:border-cyan-500/50 text-slate-300 hover:text-white transition-all shadow-sm cursor-pointer">
                        <i class="fa-solid fa-chevron-right text-xs"></i>
                    </button>
                    <button type="button" id="cal-today-btn" class="px-4 py-2.5 rounded-xl bg-cyan-500/15 border border-cyan-500/40 text-cyan-300 hover:bg-cyan-500/25 text-xs font-black uppercase tracking-wider transition-all cursor-pointer">
                        Current Month
                    </button>
                </div>
            </div>

            <!-- Weekday Headers -->
            <div class="grid grid-cols-7 gap-1 text-center font-mono text-xs font-black uppercase tracking-wider text-slate-400 py-1">
                <div class="text-rose-400">Sun</div>
                <div>Mon</div>
                <div>Tue</div>
                <div>Wed</div>
                <div>Thu</div>
                <div>Fri</div>
                <div class="text-cyan-400">Sat</div>
            </div>

            <!-- Dynamic Days Container (Responsive Full Width) -->
            <div id="cal-days-grid" class="grid grid-cols-7 gap-2 sm:gap-2.5">
                <!-- Populated dynamically by JS with actual event names directly inside cells -->
            </div>

            <!-- Color Legend Below Calendar -->
            <div class="pt-5 border-t border-white/10 flex flex-wrap items-center justify-between gap-4 text-xs">
                <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-slate-300">
                    <span class="font-bold text-slate-400 uppercase text-[10px] tracking-wider">Category Legend:</span>
                    
                    <div class="flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded-md bg-purple-500 shadow-sm shadow-purple-500/50"></span>
                        <span class="font-bold text-purple-200">Workshop (Purple)</span>
                    </div>

                    <div class="flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded-md bg-emerald-500 shadow-sm shadow-emerald-500/50"></span>
                        <span class="font-bold text-emerald-200">Competition (Green)</span>
                    </div>

                    <div class="flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded-md bg-amber-500 shadow-sm shadow-amber-500/50"></span>
                        <span class="font-bold text-amber-200">Seminar (Orange)</span>
                    </div>

                    <div class="flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded-md bg-cyan-500 shadow-sm shadow-cyan-500/50"></span>
                        <span class="font-bold text-cyan-200">Other Categories (Cyan)</span>
                    </div>
                </div>

                <div class="text-[11px] text-slate-400 italic">
                    Click any date cell to view that day's scheduled roster below.
                </div>
            </div>

            <!-- ==========================================
                 DYNAMIC SELECTED DATE EVENT DETAILS BELOW CALENDAR
                 ========================================== -->
            <div id="cal-selected-date-section" class="pt-5 border-t border-white/10 space-y-4">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <div class="w-8 h-8 rounded-xl bg-cyan-500/10 border border-cyan-500/30 flex items-center justify-center text-cyan-400">
                            <i class="fa-regular fa-calendar-day"></i>
                        </div>
                        <div>
                            <span class="text-[10px] font-bold uppercase tracking-wider text-cyan-400 font-mono block">Roster For Selected Date</span>
                            <h3 id="cal-selected-date-heading" class="text-base sm:text-lg font-black text-white">
                                Select a date
                            </h3>
                        </div>
                    </div>
                    <span id="cal-event-count-badge" class="px-3 py-1 rounded-full text-xs font-bold bg-slate-800 text-slate-300 border border-white/10 font-mono">
                        0 Events
                    </span>
                </div>

                <!-- Event Details Container -->
                <div id="cal-date-events-list" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 pt-2">
                    <!-- Populated dynamically by JS -->
                </div>
            </div>

        </div>

    </div>

    <!-- ==========================================
         SECTION 7: CAMPUS ANALYTICS – SWITCHABLE CHARTS
         ========================================== -->
    <div class="luxe-card p-6 sm:p-8 rounded-3xl border border-cyan-500/25 bg-[#090d1a] shadow-[0_0_35px_rgba(0,210,255,0.08)] space-y-6">
        
        <!-- Header & Switchable Tabs -->
        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 pb-4 border-b border-white/10">
            <div class="space-y-1">
                <div class="flex items-center gap-2">
                    <span class="px-3 py-1 rounded-full text-xs font-mono font-bold bg-cyan-500/10 text-cyan-300 border border-cyan-500/30 inline-flex items-center gap-1.5">
                        <i class="fa-solid fa-chart-line text-cyan-400"></i>
                        <span>Campus Intelligence</span>
                    </span>
                </div>
                <h3 class="text-xl sm:text-2xl font-black text-white font-heading tracking-tight">
                    Campus Analytics
                </h3>
                <p class="text-xs text-slate-400">Switch tabs to analyze overall monthly campus events or your personal participation breakdown.</p>
            </div>

            <!-- Two Switchable Tabs -->
            <div class="flex items-center gap-1.5 p-1 rounded-2xl bg-slate-950 border border-white/10 shrink-0">
                <button type="button" 
                        id="tabMonthlyEvents" 
                        class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider transition-all duration-200 cursor-pointer bg-cyan-500 text-slate-950 shadow-[0_0_15px_rgba(0,210,255,0.4)]">
                    <i class="fa-solid fa-chart-column mr-1.5"></i>
                    <span>Monthly Events</span>
                </button>
                <button type="button" 
                        id="tabMyParticipation" 
                        class="px-4 py-2 rounded-xl text-xs font-extrabold uppercase tracking-wider transition-all duration-200 cursor-pointer text-slate-400 hover:text-white">
                    <i class="fa-solid fa-chart-pie mr-1.5"></i>
                    <span>My Participation</span>
                </button>
            </div>
        </div>

        <!-- Single Chart Canvas Container (Fixed Area for Smooth Transitions) -->
        <div class="relative w-full h-72 sm:h-80 flex items-center justify-center p-2 bg-slate-950/60 rounded-2xl border border-white/5">
            <canvas id="campusAnalyticsChart"></canvas>
            
            <!-- Dynamic Centered Metric for Donut Chart (hidden when bar chart is active) -->
            <div id="donutCenterMetric" class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none hidden">
                <span class="text-4xl font-black font-mono text-white tracking-tight"><?= $studentTotalActivity ?></span>
                <span class="text-[10px] uppercase font-black tracking-widest text-slate-400">Total Activities</span>
            </div>
        </div>

        <!-- Chart Legend / Context Row -->
        <div id="analyticsMetaRow" class="pt-2 flex flex-wrap items-center justify-between gap-4 text-xs text-slate-400">
            <span id="chartSubtext">Showing month-wise distribution of verified campus events from the database.</span>
            <span class="font-mono text-[11px] text-cyan-400 font-bold">Real-time DB Sync</span>
        </div>

    </div>

    <!-- ==========================================
         SECTION 8: MY COMPETITION JOURNEY
         ========================================== -->
    <div id="competition-journey" class="luxe-card p-6 sm:p-8 rounded-3xl space-y-6 border border-indigo-500/30 relative overflow-hidden bg-gradient-to-br from-[#0c1322] via-[#0e172e] to-[#0a1020] shadow-[0_0_35px_rgba(99,102,241,0.12)]">
        <div class="absolute -right-24 -top-24 w-60 h-60 bg-indigo-500/10 rounded-full blur-3xl pointer-events-none"></div>

        <!-- Header -->
        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 relative z-10 pb-4 border-b border-white/10">
            <div class="space-y-1">
                <div class="flex items-center gap-2 mb-1">
                    <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-mono font-bold bg-amber-500/10 text-amber-300 border border-amber-500/30">
                        <i class="fa-solid fa-trophy text-amber-400"></i>
                        <span>Tournament & Multi-Round Progression</span>
                    </span>
                    <span class="text-xs text-slate-400 font-bold">&bull; Live Evaluation Tracker</span>
                </div>
                <h2 class="text-xl sm:text-2xl font-black text-white font-heading tracking-tight flex items-center gap-2.5">
                    <i class="fa-solid fa-sitemap text-cyan-400"></i>
                    <span>My Competition Journey</span>
                </h2>
                <?php if ($competitionJourney): ?>
                    <p class="text-xs sm:text-sm text-slate-300">
                        Tournament: <strong class="text-white"><?= htmlspecialchars($competitionJourney['event_title']) ?></strong>
                        <span class="text-slate-500">&bull;</span>
                        <span class="text-cyan-400 font-medium"><?= htmlspecialchars($competitionJourney['club_name']) ?></span>
                    </p>
                <?php endif; ?>

                <?php if (!empty($registeredCompetitions) && count($registeredCompetitions) > 1): ?>
                    <div class="pt-2 flex items-center gap-2 flex-wrap">
                        <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Switch Tournament:</span>
                        <?php foreach ($registeredCompetitions as $rc): 
                            $isSelected = ($competitionJourney && $competitionJourney['event_id'] == $rc['event_id']);
                        ?>
                            <a href="?comp_id=<?= $rc['event_id'] ?>#competition-journey" 
                               class="px-3 py-1.5 rounded-xl text-xs font-bold transition-all flex items-center gap-1.5 <?= $isSelected ? 'bg-cyan-500 text-slate-950 font-black shadow-[0_0_15px_rgba(0,210,255,0.4)]' : 'bg-slate-900/90 text-slate-300 hover:text-white border border-white/10 hover:border-cyan-500/40' ?>">
                                <i class="fa-solid fa-trophy text-[11px] <?= $isSelected ? 'text-slate-950' : 'text-amber-400' ?>"></i>
                                <span><?= htmlspecialchars($rc['event_title']) ?></span>
                                <?php if ((int)$rc['rounds_count'] > 0): ?>
                                    <span class="px-1.5 py-0.2 rounded text-[10px] <?= $isSelected ? 'bg-slate-950 text-cyan-300' : 'bg-cyan-500/20 text-cyan-300' ?>"><?= (int)$rc['rounds_count'] ?> Rds</span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($competitionJourney): 
                $isWinner1 = ($competitionJourney['winner_first_id'] == $currentUser['id']);
                $isWinner2 = ($competitionJourney['winner_second_id'] == $currentUser['id']);
                $isWinner3 = ($competitionJourney['winner_third_id'] == $currentUser['id']);

                $compCertStmt = $pdo->prepare("
                    SELECT certificate_code, certificate_type 
                    FROM certificates 
                    WHERE registration_id = ? AND user_id = ? AND is_revoked = 0 
                    ORDER BY CASE WHEN certificate_type = 'winner' THEN 1 WHEN certificate_type = 'runner_up' THEN 2 ELSE 3 END 
                    LIMIT 1
                ");
                $compCertStmt->execute([$competitionJourney['reg_id'], $currentUser['id']]);
                $compCert = $compCertStmt->fetch();
            ?>
                <!-- Standing Badge & Actions -->
                <div class="shrink-0 flex items-center gap-2.5 flex-wrap">
                    <a href="<?= BASE_URL ?>/student/round_tracking.php?event_id=<?= (int)$competitionJourney['event_id'] ?>" 
                       class="px-4 py-2.5 rounded-xl bg-purple-950/70 hover:bg-purple-900 text-purple-200 border border-purple-500/40 text-xs font-black transition-all flex items-center gap-1.5 shadow-sm">
                        <i class="fa-solid fa-arrow-up-right-from-square text-[11px]"></i>
                        <span>View Competition Details</span>
                    </a>

                    <?php if ($isWinner1): ?>
                        <span class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider bg-amber-500/20 text-amber-300 border border-amber-500/50 shadow-[0_0_20px_rgba(245,158,11,0.3)] inline-flex items-center gap-2">
                            <i class="fa-solid fa-trophy text-amber-400 text-sm"></i>
                            <span>1st Place Champion</span>
                        </span>
                    <?php elseif ($isWinner2): ?>
                        <span class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider bg-slate-400/20 text-slate-200 border border-slate-400/50 shadow-[0_0_20px_rgba(148,163,184,0.3)] inline-flex items-center gap-2">
                            <i class="fa-solid fa-medal text-slate-300 text-sm"></i>
                            <span>2nd Place Runner-Up</span>
                        </span>
                    <?php elseif ($isWinner3): ?>
                        <span class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider bg-amber-700/20 text-amber-200 border border-amber-700/50 inline-flex items-center gap-2">
                            <i class="fa-solid fa-award text-amber-500 text-sm"></i>
                            <span>3rd Place Finalist</span>
                        </span>
                    <?php else: ?>
                        <span class="px-3.5 py-1.5 rounded-xl text-xs font-black uppercase tracking-wider bg-cyan-500/20 text-cyan-300 border border-cyan-500/40 inline-flex items-center gap-2">
                            <i class="fa-solid fa-user-check text-cyan-400"></i>
                            <span>Active Competitor</span>
                        </span>
                    <?php endif; ?>

                    <?php if ($compCert): ?>
                        <a href="<?= BASE_URL ?>/student/certificate.php?cert_code=<?= urlencode($compCert['certificate_code']) ?>" 
                           target="_blank" 
                           class="px-4 py-2 rounded-xl btn-cyan-gradient text-slate-950 font-black text-xs transition-all flex items-center gap-1.5 shrink-0 shadow-lg shadow-cyan-500/25 hover:scale-105"
                           title="View Official Tournament Certificate">
                            <i class="fa-solid fa-graduation-cap text-xs"></i>
                            <span>View Certificate</span>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($competitionJourney && $compProgression && $compProgression['has_rounds']): 
            $processedRounds = $compProgression['rounds'];
        ?>
            <!-- Interactive Multi-Stage Progression Timeline -->
            <div class="space-y-4 relative z-10">
                <div class="flex items-center justify-between text-xs font-bold uppercase tracking-wider text-slate-400">
                    <span>Tournament Stages & Results (<?= $compProgression['completed_count'] ?> of <?= $compProgression['total_rounds'] ?> Evaluated)</span>
                    <span class="text-cyan-400 font-mono"><?= $compProgression['progress_percent'] ?>% Completed</span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-<?= min(4, count($processedRounds) + 1) ?> gap-4">
                    
                    <!-- Stage 0: Registration Confirmed -->
                    <div class="p-4 rounded-2xl bg-[#070b16] border border-cyan-500/30 flex flex-col justify-between space-y-3 relative group">
                        <div class="flex items-center justify-between">
                            <span class="px-2.5 py-0.5 rounded-md text-[10px] font-mono font-black uppercase tracking-wider bg-cyan-500/20 text-cyan-300 border border-cyan-500/30">
                                Entry Pass
                            </span>
                            <div class="w-7 h-7 rounded-full bg-cyan-500/20 text-cyan-400 flex items-center justify-center text-xs">
                                <i class="fa-solid fa-check"></i>
                            </div>
                        </div>

                        <div>
                            <h4 class="text-sm font-black text-white">Registration Confirmed</h4>
                            <p class="text-[11px] text-slate-400 mt-0.5">Verified on <?= date('d M Y', strtotime($competitionJourney['registered_at'])) ?></p>
                        </div>

                        <div class="pt-2 border-t border-white/5 text-[11px] text-cyan-400 font-bold flex items-center gap-1.5">
                            <i class="fa-solid fa-circle-check text-[10px]"></i>
                            <span>Gate Admitted</span>
                        </div>
                    </div>

                    <!-- Stages 1..N: Competition Rounds -->
                    <?php foreach ($processedRounds as $pr): 
                        $r = $pr['round'];
                        $st = $pr['status'];

                        if ($st === 'qualified') {
                            $cardBorder = 'border-emerald-500/40 bg-gradient-to-b from-[#071a17] to-[#070b16]';
                            $statusBadge = '<span class="px-2 py-0.5 rounded text-[10px] font-mono font-black uppercase bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">Qualified</span>';
                            $iconBox = '<div class="w-7 h-7 rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center text-xs"><i class="fa-solid fa-check"></i></div>';
                        } elseif ($st === 'eliminated') {
                            $cardBorder = 'border-rose-500/40 bg-gradient-to-b from-[#1c090e] to-[#070b16]';
                            $statusBadge = '<span class="px-2 py-0.5 rounded text-[10px] font-mono font-black uppercase bg-rose-500/20 text-rose-300 border border-rose-500/30">Eliminated</span>';
                            $iconBox = '<div class="w-7 h-7 rounded-full bg-rose-500/20 text-rose-400 flex items-center justify-center text-xs"><i class="fa-solid fa-xmark"></i></div>';
                        } elseif ($st === 'awaited') {
                            $cardBorder = 'border-amber-500/40 bg-gradient-to-b from-[#1c1404] to-[#070b16]';
                            $statusBadge = '<span class="px-2 py-0.5 rounded text-[10px] font-mono font-black uppercase bg-amber-500/20 text-amber-300 border border-amber-500/30 animate-pulse">Result Awaited</span>';
                            $iconBox = '<div class="w-7 h-7 rounded-full bg-amber-500/20 text-amber-400 flex items-center justify-center text-xs"><i class="fa-solid fa-hourglass-half"></i></div>';
                        } elseif ($st === 'unlocked') {
                            $cardBorder = 'border-cyan-500/40 bg-gradient-to-b from-[#091a2a] to-[#070b16]';
                            $statusBadge = '<span class="px-2 py-0.5 rounded text-[10px] font-mono font-black uppercase bg-cyan-500/20 text-cyan-300 border border-cyan-500/40">Ready to Compete</span>';
                            $iconBox = '<div class="w-7 h-7 rounded-full bg-cyan-500/20 text-cyan-400 flex items-center justify-center text-xs"><i class="fa-solid fa-unlock"></i></div>';
                        } else {
                            $cardBorder = 'border-white/5 bg-[#070b16]/60 opacity-60';
                            $statusBadge = '<span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold uppercase bg-white/5 text-slate-500 border border-white/5">Stage Locked</span>';
                            $iconBox = '<div class="w-7 h-7 rounded-full bg-white/5 text-slate-600 flex items-center justify-center text-xs"><i class="fa-solid fa-lock"></i></div>';
                        }
                    ?>
                        <div class="p-4 rounded-2xl border <?= $cardBorder ?> flex flex-col justify-between space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="px-2 py-0.5 rounded text-[10px] font-mono font-extrabold uppercase tracking-wider text-slate-400">
                                    Stage #<?= $pr['round_number'] ?>
                                </span>
                                <?= $iconBox ?>
                            </div>

                            <div>
                                <h4 class="text-xs sm:text-sm font-black text-white line-clamp-1" title="<?= htmlspecialchars($pr['round_name']) ?>">
                                    <?= htmlspecialchars($pr['round_name']) ?>
                                </h4>
                                <p class="text-[11px] text-slate-400 mt-0.5 truncate">
                                    <?= htmlspecialchars($r['venue'] ?? '') ?>
                                </p>
                            </div>

                            <div class="pt-2 border-t border-white/5 space-y-1.5">
                                <div class="flex items-center justify-between">
                                    <?= $statusBadge ?>
                                    <?php if ($pr['score_display'] !== null): ?>
                                        <span class="text-xs font-mono font-bold text-white">
                                            <?= (int)$pr['score_display'] ?> / <?= (int)$pr['max_score'] ?>
                                        </span>
                                    <?php elseif ($st === 'awaited'): ?>
                                        <span class="text-[10px] font-mono text-amber-300 italic">
                                            Under Review
                                        </span>
                                    <?php else: ?>
                                        <span class="text-[10px] font-mono text-slate-400">
                                            Pass: <?= (int)$pr['passing_score'] ?>
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <?php if (!empty($pr['feedback_display'])): ?>
                                    <p class="text-[10px] text-slate-300 italic line-clamp-1 border-t border-white/5 pt-1">
                                        &ldquo;<?= htmlspecialchars($pr['feedback_display']) ?>&rdquo;
                                    </p>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>

                </div>
            </div>

        <?php elseif ($competitionJourney): ?>
            <div class="py-8 text-center space-y-3 relative z-10 border border-white/10 bg-[#070b16]/70 rounded-2xl p-6">
                <div class="w-12 h-12 rounded-2xl bg-cyan-500/15 text-cyan-400 flex items-center justify-center text-xl mx-auto border border-cyan-500/25">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                </div>
                <h4 class="text-base font-black text-white">Round details are not available yet</h4>
                <p class="text-xs text-slate-300 max-w-md mx-auto leading-relaxed">
                    The tournament organizers have not published the round stages and schedule for <strong><?= htmlspecialchars($competitionJourney['event_title']) ?></strong> yet. Please check back soon as stage rounds are published by the jury.
                </p>
            </div>
        <?php else: ?>
            <div class="py-8 text-center space-y-3 relative z-10">
                <div class="w-14 h-14 rounded-2xl bg-amber-500/10 text-amber-400 flex items-center justify-center text-2xl mx-auto border border-amber-500/20 shadow-[0_0_20px_rgba(245,158,11,0.15)]">
                    <i class="fa-solid fa-trophy"></i>
                </div>
                <h4 class="text-base font-black text-white">No Competition Journey Active</h4>
                <p class="text-xs text-slate-400 max-w-md mx-auto leading-relaxed">
                    You haven't participated in any multi-round hackathons or competitive tournaments yet. Test your problem-solving skills and track live round progression, jury marks, and rankings!
                </p>
                <div class="pt-2">
                    <a href="<?= BASE_URL ?>/student/events.php?type=competition" class="px-5 py-2.5 btn-cyan-gradient rounded-xl text-xs font-black uppercase tracking-wider inline-flex items-center gap-2">
                        <i class="fa-solid fa-trophy text-xs"></i>
                        <span>Explore Competitions</span>
                    </a>
                </div>
            </div>
        <?php endif; ?>

    </div>

    <!-- ==========================================
         SECTION 9: CAMPUS LIFE MODULES
         ========================================== -->
    <div class="space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <span class="text-[10px] font-bold uppercase tracking-wider text-cyan-400 font-mono block">Campus Life Services</span>
                <h3 class="text-xl sm:text-2xl font-black text-white font-heading tracking-tight">Campus Life Modules</h3>
            </div>
            <span class="text-xs text-slate-400">Integrated Student Ecosystem</span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            
            <!-- 1. Clubs & Chapters -->
            <a href="<?= BASE_URL ?>/student/clubs.php" class="luxe-card p-6 rounded-3xl border border-purple-500/20 hover:border-purple-500/50 bg-[#0b1224] flex flex-col justify-between space-y-4 group transition-all hover:-translate-y-1">
                <div class="w-12 h-12 rounded-2xl bg-purple-500/15 text-purple-400 flex items-center justify-center text-xl border border-purple-500/30 group-hover:scale-110 transition-transform">
                    <i class="fa-solid fa-people-roof"></i>
                </div>
                <div>
                    <h4 class="text-base font-black text-white group-hover:text-purple-300 transition-colors">Clubs & Chapters</h4>
                    <p class="text-xs text-slate-400 mt-1 leading-relaxed">Discover student societies, technical chapters, and cultural forums.</p>
                </div>
                <div class="pt-2 border-t border-white/5 flex items-center justify-between text-xs font-bold text-purple-400">
                    <span>Explore Clubs</span>
                    <i class="fa-solid fa-arrow-right text-[10px] group-hover:translate-x-1 transition-transform"></i>
                </div>
            </a>

            <!-- 2. Volunteer & OD -->
            <a href="<?= BASE_URL ?>/student/volunteer_od.php" class="luxe-card p-6 rounded-3xl border border-emerald-500/20 hover:border-emerald-500/50 bg-[#0b1224] flex flex-col justify-between space-y-4 group transition-all hover:-translate-y-1">
                <div class="w-12 h-12 rounded-2xl bg-emerald-500/15 text-emerald-400 flex items-center justify-center text-xl border border-emerald-500/30 group-hover:scale-110 transition-transform">
                    <i class="fa-solid fa-handshake-angle"></i>
                </div>
                <div>
                    <h4 class="text-base font-black text-white group-hover:text-emerald-300 transition-colors">Volunteer & OD</h4>
                    <p class="text-xs text-slate-400 mt-1 leading-relaxed">Apply for campus duties, track duty hours, and download signed OD slips.</p>
                </div>
                <div class="pt-2 border-t border-white/5 flex items-center justify-between text-xs font-bold text-emerald-400">
                    <span>Manage OD</span>
                    <i class="fa-solid fa-arrow-right text-[10px] group-hover:translate-x-1 transition-transform"></i>
                </div>
            </a>

            <!-- 3. Lost & Found -->
            <a href="<?= BASE_URL ?>/student/lost_found.php" class="luxe-card p-6 rounded-3xl border border-amber-500/20 hover:border-amber-500/50 bg-[#0b1224] flex flex-col justify-between space-y-4 group transition-all hover:-translate-y-1">
                <div class="w-12 h-12 rounded-2xl bg-amber-500/15 text-amber-400 flex items-center justify-center text-xl border border-amber-500/30 group-hover:scale-110 transition-transform">
                    <i class="fa-solid fa-boxes-packing"></i>
                </div>
                <div>
                    <h4 class="text-base font-black text-white group-hover:text-amber-300 transition-colors">Lost & Found</h4>
                    <p class="text-xs text-slate-400 mt-1 leading-relaxed">Report missing campus items, inspect found belongings, and claim returns.</p>
                </div>
                <div class="pt-2 border-t border-white/5 flex items-center justify-between text-xs font-bold text-amber-400">
                    <span>Search Items</span>
                    <i class="fa-solid fa-arrow-right text-[10px] group-hover:translate-x-1 transition-transform"></i>
                </div>
            </a>

            <!-- 4. Help & Support -->
            <a href="<?= BASE_URL ?>/student/support.php" class="luxe-card p-6 rounded-3xl border border-cyan-500/20 hover:border-cyan-500/50 bg-[#0b1224] flex flex-col justify-between space-y-4 group transition-all hover:-translate-y-1">
                <div class="w-12 h-12 rounded-2xl bg-cyan-500/15 text-cyan-400 flex items-center justify-center text-xl border border-cyan-500/30 group-hover:scale-110 transition-transform">
                    <i class="fa-regular fa-circle-question"></i>
                </div>
                <div>
                    <h4 class="text-base font-black text-white group-hover:text-cyan-300 transition-colors">Help & Support</h4>
                    <p class="text-xs text-slate-400 mt-1 leading-relaxed">Browse campus event FAQs, contact coordinators, or submit support tickets.</p>
                </div>
                <div class="pt-2 border-t border-white/5 flex items-center justify-between text-xs font-bold text-cyan-400">
                    <span>Get Support</span>
                    <i class="fa-solid fa-arrow-right text-[10px] group-hover:translate-x-1 transition-transform"></i>
                </div>
            </a>

        </div>
    </div>

    <!-- ==========================================
         SECTION 10: RELEASED CERTIFICATES
         ========================================== -->
    <div id="my-certificates" class="luxe-card p-6 sm:p-8 rounded-3xl border border-cyan-500/30 shadow-[0_0_35px_rgba(0,210,255,0.12)] relative overflow-hidden bg-gradient-to-br from-[#0c1322] via-[#0d172e] to-[#0a1020] space-y-5">
        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
            <div>
                <span class="inline-flex items-center gap-2 px-3.5 py-1.5 bg-cyan-500/20 text-cyan-300 rounded-xl text-xs font-black uppercase tracking-widest border border-cyan-500/40">
                    <i class="fa-solid fa-award text-cyan-400"></i>
                    <span>Verified Academic Credentials</span>
                </span>
                <h3 class="text-xl sm:text-2xl font-black text-white mt-2 leading-tight">Released Certificates</h3>
                <p class="text-xs text-slate-300 mt-1">Official participation & achievement credentials issued by campus organizers</p>
            </div>
            <div class="flex items-center gap-3">
                <span class="px-3 py-1 bg-black/60 text-cyan-300 font-mono font-bold text-xs rounded-xl border border-cyan-500/30">
                    <?= count($myReleasedCerts) ?> Certificate(s) Available
                </span>
                <a href="<?= BASE_URL ?>/student/certificates.php" class="px-3.5 py-1.5 bg-cyan-950/50 hover:bg-cyan-900/60 text-cyan-300 border border-cyan-500/30 font-bold text-xs rounded-xl transition-all flex items-center gap-1.5 shadow-sm">
                    <span>View All</span>
                    <i class="fa-solid fa-arrow-right text-[10px]"></i>
                </a>
            </div>
        </div>

        <?php if (!empty($myReleasedCerts)): ?>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <?php foreach ($myReleasedCerts as $mrc): 
                    $cType = strtolower($mrc['certificate_type'] ?? 'participation');
                    $viewUrl = !empty($mrc['certificate_code']) 
                        ? BASE_URL . '/student/certificate.php?cert_code=' . urlencode($mrc['certificate_code'])
                        : BASE_URL . '/student/certificate.php?registration_id=' . $mrc['registration_id'];
                    
                    $badgeStyle = 'text-cyan-400 border-cyan-500/30 bg-cyan-500/10';
                    $badgeText = 'PARTICIPATION';
                    if ($cType === 'winner') {
                        $badgeStyle = 'text-amber-300 border-amber-500/40 bg-amber-500/20';
                        $badgeText = '🏆 1ST PLACE WINNER';
                    } elseif ($cType === 'runner_up') {
                        $badgeStyle = 'text-slate-200 border-slate-400/40 bg-slate-500/20';
                        $badgeText = '🥈 2ND PLACE RUNNER-UP';
                    }
                ?>
                    <div class="p-4 rounded-2xl bg-black/50 border border-white/10 flex items-center justify-between gap-4 hover:border-cyan-400/50 transition-all">
                        <div>
                            <span class="text-[10px] font-mono uppercase font-black px-2 py-0.5 rounded-lg border <?= $badgeStyle ?> tracking-wider"><?= $badgeText ?></span>
                            <h4 class="text-sm font-black text-white mt-1"><?= htmlspecialchars($mrc['event_title']) ?></h4>
                            <p class="text-[11px] text-slate-400 mt-0.5"><?= htmlspecialchars($mrc['club_name'] ?? 'Campus Events') ?> &bull; <?= date('d M Y', strtotime($mrc['event_date'] ?? $mrc['issue_date'])) ?></p>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <a href="<?= $viewUrl ?>" 
                               target="_blank" 
                               class="px-4 py-2 rounded-xl btn-cyan-gradient text-slate-950 font-black text-xs transition-all flex items-center gap-1.5 shadow-lg shadow-cyan-500/25 hover:scale-105">
                                <i class="fa-solid fa-graduation-cap text-[12px]"></i>
                                <span>View</span>
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="py-6 text-center text-slate-400 text-xs bg-slate-950/40 rounded-2xl border border-white/5">
                <i class="fa-solid fa-graduation-cap text-2xl text-slate-500 mb-2 block"></i>
                <span>No certificates released yet. Complete and check into your registered events to earn verified credentials!</span>
            </div>
        <?php endif; ?>
    </div>

    <!-- ==========================================
         SECTION 11: QUICK ACCESS
         ========================================== -->
    <div class="space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <span class="text-[10px] font-bold uppercase tracking-wider text-cyan-400 font-mono block">Direct Shortcuts</span>
                <h3 class="text-xl sm:text-2xl font-black text-white font-heading tracking-tight">Quick Access</h3>
            </div>
            <span class="text-xs text-slate-400">Frequently Visited</span>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
            
            <a href="<?= BASE_URL ?>/student/events.php" class="p-4 rounded-2xl bg-[#090d1a] border border-white/10 hover:border-cyan-500/40 text-center space-y-2 group transition-all">
                <div class="w-10 h-10 rounded-xl bg-cyan-500/10 text-cyan-400 flex items-center justify-center mx-auto text-base group-hover:scale-110 transition-transform">
                    <i class="fa-solid fa-compass"></i>
                </div>
                <span class="text-xs font-bold text-white block group-hover:text-cyan-300 transition-colors">Explore Events</span>
            </a>

            <a href="#active-passes" class="p-4 rounded-2xl bg-[#090d1a] border border-white/10 hover:border-cyan-500/40 text-center space-y-2 group transition-all">
                <div class="w-10 h-10 rounded-xl bg-indigo-500/10 text-indigo-400 flex items-center justify-center mx-auto text-base group-hover:scale-110 transition-transform">
                    <i class="fa-solid fa-ticket"></i>
                </div>
                <span class="text-xs font-bold text-white block group-hover:text-cyan-300 transition-colors">My Registrations</span>
            </a>

            <a href="<?= BASE_URL ?>/student/clubs.php" class="p-4 rounded-2xl bg-[#090d1a] border border-white/10 hover:border-cyan-500/40 text-center space-y-2 group transition-all">
                <div class="w-10 h-10 rounded-xl bg-purple-500/10 text-purple-400 flex items-center justify-center mx-auto text-base group-hover:scale-110 transition-transform">
                    <i class="fa-solid fa-people-roof"></i>
                </div>
                <span class="text-xs font-bold text-white block group-hover:text-cyan-300 transition-colors">My Clubs</span>
            </a>

            <a href="<?= BASE_URL ?>/student/certificates.php" class="p-4 rounded-2xl bg-[#090d1a] border border-white/10 hover:border-cyan-500/40 text-center space-y-2 group transition-all">
                <div class="w-10 h-10 rounded-xl bg-emerald-500/10 text-emerald-400 flex items-center justify-center mx-auto text-base group-hover:scale-110 transition-transform">
                    <i class="fa-solid fa-award"></i>
                </div>
                <span class="text-xs font-bold text-white block group-hover:text-cyan-300 transition-colors">My Certificates</span>
            </a>

        </div>
    </div>

</div>

<!-- Chart.js CDN for Campus Analytics Switchable Charts -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {

    // ==========================================
    // 1. INTERACTIVE CAMPUS CALENDAR ("LET'S SEE MY EVENTS")
    // ==========================================
    (function initCalendar() {
        const calendarData = <?= json_encode($calendarDateMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const initialDateStr = <?= json_encode($defaultCalendarDate) ?>;
        const baseUrl = "<?= BASE_URL ?>";

        const monthNames = [
            'January', 'February', 'March', 'April', 'May', 'June',
            'July', 'August', 'September', 'October', 'November', 'December'
        ];

        // Category Styles
        const categoryConfig = {
            workshop: {
                pill: 'bg-purple-900/60 text-purple-200 border-purple-500/40',
                badge: 'bg-purple-500/20 text-purple-300 border-purple-500/40',
                label: 'Workshop'
            },
            competition: {
                pill: 'bg-emerald-900/60 text-emerald-200 border-emerald-500/40',
                badge: 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40',
                label: 'Competition'
            },
            seminar: {
                pill: 'bg-amber-900/60 text-amber-200 border-amber-500/40',
                badge: 'bg-amber-500/20 text-amber-300 border-amber-500/40',
                label: 'Seminar'
            },
            default: {
                pill: 'bg-cyan-900/60 text-cyan-200 border-cyan-500/40',
                badge: 'bg-cyan-500/20 text-cyan-300 border-cyan-500/40',
                label: 'Event'
            }
        };

        function getCatConfig(cat) {
            if (!cat) return categoryConfig.default;
            const key = cat.toLowerCase();
            return categoryConfig[key] || categoryConfig.default;
        }

        let [initY, initM, initD] = initialDateStr.split('-').map(Number);
        let currentYear = initY || 2026;
        let currentMonth = (initM ? initM - 1 : 10);
        let selectedDateStr = initialDateStr;

        function renderCalendar() {
            const monthYearElem = document.getElementById('cal-month-year');
            const gridElem = document.getElementById('cal-days-grid');
            if (!monthYearElem || !gridElem) return;

            monthYearElem.textContent = `${monthNames[currentMonth]} ${currentYear}`;
            gridElem.innerHTML = '';

            const firstDayIndex = new Date(currentYear, currentMonth, 1).getDay();
            const daysInMonth = new Date(currentYear, currentMonth + 1, 0).getDate();

            // Leading empty padding cells
            for (let i = 0; i < firstDayIndex; i++) {
                const emptyCell = document.createElement('div');
                emptyCell.className = 'min-h-[85px] sm:min-h-[105px] rounded-2xl bg-slate-900/20 border border-white/5 opacity-25 pointer-events-none';
                gridElem.appendChild(emptyCell);
            }

            // Days in current month
            for (let day = 1; day <= daysInMonth; day++) {
                const monthStr = String(currentMonth + 1).padStart(2, '0');
                const dayStr = String(day).padStart(2, '0');
                const dateKey = `${currentYear}-${monthStr}-${dayStr}`;

                const eventsOnDate = calendarData[dateKey] || [];
                const hasEvents = eventsOnDate.length > 0;
                const isSelected = dateKey === selectedDateStr;

                const cell = document.createElement('button');
                cell.type = 'button';
                cell.setAttribute('data-date', dateKey);

                let baseClasses = 'min-h-[85px] sm:min-h-[105px] p-2 sm:p-2.5 rounded-2xl text-left flex flex-col justify-between transition-all relative cursor-pointer group ';
                if (isSelected) {
                    baseClasses += 'bg-cyan-500/15 border-2 border-cyan-400 shadow-[0_0_20px_rgba(0,210,255,0.3)] ring-2 ring-cyan-400/50 ';
                } else if (hasEvents) {
                    baseClasses += 'bg-slate-900/90 border border-cyan-500/30 hover:border-cyan-400 hover:bg-slate-800/90 ';
                } else {
                    baseClasses += 'bg-slate-950/40 border border-white/5 hover:border-white/10 hover:bg-slate-900/50 ';
                }

                cell.className = baseClasses;

                // Day Number Top Row
                const topRow = document.createElement('div');
                topRow.className = 'flex items-center justify-between w-full mb-1';

                const numSpan = document.createElement('span');
                numSpan.className = `text-xs sm:text-sm font-bold font-mono ${isSelected ? 'text-cyan-300 font-black' : (hasEvents ? 'text-white' : 'text-slate-400')}`;
                numSpan.textContent = day;
                topRow.appendChild(numSpan);

                if (hasEvents) {
                    const countPill = document.createElement('span');
                    countPill.className = 'w-2 h-2 rounded-full bg-cyan-400 shadow-[0_0_8px_rgba(0,210,255,0.8)]';
                    topRow.appendChild(countPill);
                }
                cell.appendChild(topRow);

                // Event Labels Container (Directly inside cell!)
                const labelsDiv = document.createElement('div');
                labelsDiv.className = 'w-full space-y-1 overflow-hidden';

                if (hasEvents) {
                    // Show up to 2 compact pills with actual event names
                    eventsOnDate.slice(0, 2).forEach(ev => {
                        const cfg = getCatConfig(ev.category);
                        const pill = document.createElement('div');
                        pill.className = `text-[10px] sm:text-[11px] font-semibold px-1.5 py-0.5 rounded-lg truncate border leading-tight ${cfg.pill}`;
                        pill.textContent = ev.title;
                        pill.title = `${ev.title} (${cfg.label})`;
                        labelsDiv.appendChild(pill);
                    });

                    // More badge if > 2 events
                    if (eventsOnDate.length > 2) {
                        const morePill = document.createElement('div');
                        morePill.className = 'text-[9px] font-black text-cyan-300 font-mono leading-none pt-0.5';
                        morePill.textContent = `+${eventsOnDate.length - 2} more`;
                        labelsDiv.appendChild(morePill);
                    }
                }

                cell.appendChild(labelsDiv);

                cell.addEventListener('click', () => {
                    selectedDateStr = dateKey;
                    renderCalendar();
                    displayDateEvents(dateKey);
                });

                gridElem.appendChild(cell);
            }
        }

        function displayDateEvents(dateKey) {
            const headingElem = document.getElementById('cal-selected-date-heading');
            const badgeElem = document.getElementById('cal-event-count-badge');
            const listElem = document.getElementById('cal-date-events-list');
            if (!headingElem || !listElem || !badgeElem) return;

            const [y, m, d] = dateKey.split('-').map(Number);
            const dateObj = new Date(y, m - 1, d);
            const formattedDate = dateObj.toLocaleDateString('en-US', {
                weekday: 'long',
                year: 'numeric',
                month: 'long',
                day: 'numeric'
            });

            headingElem.textContent = formattedDate;

            const events = calendarData[dateKey] || [];
            badgeElem.textContent = `${events.length} Event${events.length === 1 ? '' : 's'}`;
            badgeElem.className = events.length > 0
                ? 'px-3 py-1 rounded-full text-xs font-bold bg-cyan-500/20 text-cyan-300 border border-cyan-500/40 font-mono'
                : 'px-3 py-1 rounded-full text-xs font-bold bg-slate-800 text-slate-400 border border-white/10 font-mono';

            if (events.length === 0) {
                listElem.innerHTML = `
                    <div class="col-span-full p-8 text-center space-y-3 bg-slate-950/60 rounded-3xl border border-white/5">
                        <i class="fa-regular fa-calendar-xmark text-4xl text-slate-600 mx-auto block"></i>
                        <h4 class="text-base font-bold text-slate-300 font-heading">No events scheduled for this date.</h4>
                        <p class="text-xs text-slate-500 max-w-sm mx-auto">Select any date with scheduled event pills on the calendar grid to inspect venues, times, and entry passes.</p>
                    </div>
                `;
            } else {
                listElem.innerHTML = events.map(ev => {
                    const cfg = getCatConfig(ev.category);
                    
                    let statusBadge = '';
                    if (ev.is_registered) {
                        statusBadge = `<span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/20 text-emerald-400 border border-emerald-500/30">Registered Pass</span>`;
                    } else {
                        statusBadge = `<span class="px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-slate-800 text-slate-400 border border-white/10">Open for Entry</span>`;
                    }

                    const passUrl = (ev.category === 'competition')
                        ? `${baseUrl}/student/round_tracking.php?event_id=${ev.id}`
                        : `${baseUrl}/student/event_detail.php?id=${ev.id}`;
                    const detailUrl = `${baseUrl}/student/event_detail.php?id=${ev.id}`;

                    const passBtn = ev.is_registered
                        ? `<a href="${passUrl}" class="py-2 px-3 rounded-xl btn-cyan-gradient text-slate-950 font-black text-xs flex items-center gap-1.5 shadow-md shadow-cyan-500/20 hover:scale-105 transition-all">
                               <i class="fa-solid fa-ticket text-xs"></i>
                                <span>View Pass</span>
                           </a>`
                        : '';

                    const pinBadge = (ev.is_registered && ev.pass_pin)
                        ? `<div class="flex items-center gap-1.5 text-xs bg-slate-950 px-2 py-1 rounded-lg border border-amber-500/30">
                               <span class="text-slate-400 font-mono text-[10px] uppercase font-bold">PIN:</span>
                               <span class="text-amber-400 font-mono font-bold text-xs">${escapeHtml(ev.pass_pin)}</span>
                           </div>`
                        : '';

                    return `
                        <div class="p-5 rounded-2xl bg-slate-950/90 border border-white/10 hover:border-cyan-500/30 transition-all space-y-3 flex flex-col justify-between">
                            <div class="space-y-2.5">
                                <div class="flex items-start justify-between gap-2">
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider border ${cfg.badge}">
                                        ${cfg.label}
                                    </span>
                                    <div class="flex items-center gap-2">
                                        ${pinBadge}
                                        ${statusBadge}
                                    </div>
                                </div>

                                <div>
                                    <h4 class="text-sm sm:text-base font-black text-white leading-snug">${escapeHtml(ev.title)}</h4>
                                    <p class="text-[11px] text-slate-400 mt-0.5">${escapeHtml(ev.club_name)}</p>
                                </div>

                                <div class="space-y-1.5 text-xs text-slate-300 pt-1">
                                    <div class="flex items-center gap-2">
                                        <i class="fa-regular fa-clock text-cyan-400 w-4 text-center"></i>
                                        <span class="text-slate-400">Time:</span>
                                        <strong class="text-white">${escapeHtml(ev.time)}</strong>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <i class="fa-solid fa-location-dot text-rose-400 w-4 text-center"></i>
                                        <span class="text-slate-400">Venue:</span>
                                        <span class="text-white truncate">${escapeHtml(ev.venue)}</span>
                                    </div>
                                </div>
                            </div>

                            <div class="pt-3 border-t border-white/10 flex items-center justify-between gap-2">
                                ${passBtn}
                                <a href="${detailUrl}" class="py-2 px-3 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white font-bold text-xs flex items-center gap-1 transition-colors ml-auto border border-white/10">
                                    <span>View Event</span>
                                    <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i>
                                </a>
                            </div>
                        </div>
                    `;
                }).join('');
            }
        }

        function escapeHtml(text) {
            if (!text) return '';
            const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
            return String(text).replace(/[&<>"']/g, m => map[m]);
        }

        // Navigation handlers
        document.getElementById('cal-prev-btn')?.addEventListener('click', () => {
            currentMonth--;
            if (currentMonth < 0) {
                currentMonth = 11;
                currentYear--;
            }
            renderCalendar();
        });

        document.getElementById('cal-next-btn')?.addEventListener('click', () => {
            currentMonth++;
            if (currentMonth > 11) {
                currentMonth = 0;
                currentYear++;
            }
            renderCalendar();
        });

        document.getElementById('cal-today-btn')?.addEventListener('click', () => {
            const [y, m, d] = initialDateStr.split('-').map(Number);
            currentYear = y;
            currentMonth = m - 1;
            selectedDateStr = initialDateStr;
            renderCalendar();
            displayDateEvents(selectedDateStr);
        });

        // Initialize calendar
        renderCalendar();
        displayDateEvents(selectedDateStr);
    })();

    // ==========================================
    // 2. CAMPUS ANALYTICS (SWITCHABLE CHARTS)
    // ==========================================
    (function initCampusAnalytics() {
        const canvas = document.getElementById('campusAnalyticsChart');
        const tabMonthly = document.getElementById('tabMonthlyEvents');
        const tabParticipation = document.getElementById('tabMyParticipation');
        const centerMetric = document.getElementById('donutCenterMetric');
        const subtext = document.getElementById('chartSubtext');

        if (!canvas || !tabMonthly || !tabParticipation || typeof Chart === 'undefined') return;

        let chartInstance = null;
        let activeTab = 'monthly'; // 'monthly' | 'participation'

        const monthlyLabels = <?= json_encode($monthlyLabels) ?>;
        const monthlyData = <?= json_encode($monthlyCounts) ?>;

        const partUpcoming = <?= (int)$studentUpcomingCount ?>;
        const partAttended = <?= (int)$studentAttendedCount ?>;
        const partCancelled = <?= (int)$studentCancelledCount ?>;
        const partTotal = <?= (int)$studentTotalActivity ?>;

        function renderMonthlyChart() {
            if (chartInstance) chartInstance.destroy();
            centerMetric.classList.add('hidden');
            subtext.textContent = 'Showing month-wise event volume distribution across campus from the database.';

            const ctx = canvas.getContext('2d');
            
            // Create nice gradient for bars
            const gradient = ctx.createLinearGradient(0, 0, 0, 300);
            gradient.addColorStop(0, '#00d2ff');
            gradient.addColorStop(1, '#6366f1');

            chartInstance = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: monthlyLabels.length > 0 ? monthlyLabels : ['No Data'],
                    datasets: [{
                        label: 'Events Count',
                        data: monthlyData.length > 0 ? monthlyData : [0],
                        backgroundColor: gradient,
                        borderColor: '#00d2ff',
                        borderWidth: 1.5,
                        borderRadius: 10,
                        barPercentage: 0.5,
                        maxBarThickness: 50
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: {
                        duration: 600,
                        easing: 'easeOutQuart'
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: 'rgba(7, 11, 22, 0.95)',
                            titleColor: '#ffffff',
                            bodyColor: '#67e8f9',
                            borderColor: 'rgba(0, 210, 255, 0.4)',
                            borderWidth: 1,
                            padding: 12,
                            boxPadding: 4,
                            callbacks: {
                                label: function(context) {
                                    return ` Events Scheduled: ${context.parsed.y}`;
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: { color: 'rgba(255, 255, 255, 0.05)' },
                            ticks: { color: '#94a3b8', font: { weight: 'bold' } }
                        },
                        y: {
                            beginAtZero: true,
                            grid: { color: 'rgba(255, 255, 255, 0.05)' },
                            ticks: {
                                color: '#94a3b8',
                                precision: 0,
                                font: { family: 'monospace' }
                            }
                        }
                    }
                }
            });
        }

        function renderParticipationChart() {
            if (chartInstance) chartInstance.destroy();
            centerMetric.classList.remove('hidden');
            subtext.textContent = 'Showing your personal event journey: Upcoming registrations, Checked-in attendance, and cancellations.';

            const ctx = canvas.getContext('2d');
            chartInstance = new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: ['Upcoming', 'Attended', 'Cancelled'],
                    datasets: [{
                        data: [partUpcoming, partAttended, partCancelled],
                        backgroundColor: [
                            '#00d2ff', // Electric Cyan
                            '#10b981', // Emerald
                            '#f43f5e'  // Rose
                        ],
                        borderColor: '#090d1a',
                        borderWidth: 4,
                        hoverOffset: 8
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    cutout: '72%',
                    animation: {
                        duration: 600,
                        easing: 'easeOutQuart'
                    },
                    plugins: {
                        legend: {
                            display: true,
                            position: 'bottom',
                            labels: {
                                color: '#cbd5e1',
                                font: { weight: 'bold', size: 12 },
                                padding: 18,
                                usePointStyle: true,
                                pointStyle: 'circle'
                            }
                        },
                        tooltip: {
                            backgroundColor: 'rgba(7, 11, 22, 0.95)',
                            titleColor: '#ffffff',
                            bodyColor: '#67e8f9',
                            borderColor: 'rgba(0, 210, 255, 0.3)',
                            borderWidth: 1,
                            padding: 12,
                            boxPadding: 4,
                            callbacks: {
                                label: function(context) {
                                    const val = context.parsed;
                                    const pct = partTotal > 0 ? Math.round((val / partTotal) * 100) : 0;
                                    return ` ${context.label}: ${val} (${pct}%)`;
                                }
                            }
                        }
                    }
                }
            });
        }

        function updateTabStyles() {
            if (activeTab === 'monthly') {
                tabMonthly.className = 'px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider transition-all duration-200 cursor-pointer bg-cyan-500 text-slate-950 shadow-[0_0_15px_rgba(0,210,255,0.4)]';
                tabParticipation.className = 'px-4 py-2 rounded-xl text-xs font-extrabold uppercase tracking-wider transition-all duration-200 cursor-pointer text-slate-400 hover:text-white';
                renderMonthlyChart();
            } else {
                tabParticipation.className = 'px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider transition-all duration-200 cursor-pointer bg-cyan-500 text-slate-950 shadow-[0_0_15px_rgba(0,210,255,0.4)]';
                tabMonthly.className = 'px-4 py-2 rounded-xl text-xs font-extrabold uppercase tracking-wider transition-all duration-200 cursor-pointer text-slate-400 hover:text-white';
                renderParticipationChart();
            }
        }

        tabMonthly.addEventListener('click', () => {
            if (activeTab === 'monthly') return;
            activeTab = 'monthly';
            updateTabStyles();
        });

        tabParticipation.addEventListener('click', () => {
            if (activeTab === 'participation') return;
            activeTab = 'participation';
            updateTabStyles();
        });

        // Initialize with Monthly Events by default
        updateTabStyles();
    })();

});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
