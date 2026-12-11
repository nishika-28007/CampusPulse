<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/notification_helper.php';

// Sync non-duplicate Today/Tomorrow event reminders for this student (Asia/Kolkata)
syncUpcomingEventReminders($pdo, (int)$currentUser['id']);

// Fetch active registered passes count (aligned with MY PASSES in student/overview.php)
$badgeStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM event_registrations er
    JOIN events e ON er.event_id = e.id
    WHERE er.user_id = ?
      AND er.is_deleted = 0
      AND er.status NOT IN ('cancelled', 'expired')
      AND e.is_deleted = 0
      AND e.status != 'cancelled'
");
$badgeStmt->execute([$currentUser['id']]);
$activePassesCount = (int)$badgeStmt->fetchColumn();

// Fetch Unread Student Notifications Count
$notifCountStmt = $pdo->prepare("SELECT COUNT(*) FROM user_notifications WHERE user_id = ? AND is_read = 0");
$notifCountStmt->execute([$currentUser['id']]);
$unreadNotifCount = (int)$notifCountStmt->fetchColumn();

// Fetch Latest Student Notifications (Certificates, Volunteer Openings, New Events, Club Updates, Schedule Updates, etc.)
$userNotifsStmt = $pdo->prepare("
    SELECT * FROM user_notifications 
    WHERE user_id = ? 
    ORDER BY is_read ASC, id DESC 
    LIMIT 15
");
$userNotifsStmt->execute([$currentUser['id']]);
$userNotifications = $userNotifsStmt->fetchAll();

// Fetch Latest Campus Events, Open Volunteer Calls & Club Announcements for Alerts Drawer
$noticesStmt = $pdo->query("
    SELECT id, title, event_type, event_date, start_time, end_time 
    FROM events 
    WHERE is_deleted = 0 AND status != 'cancelled' AND event_date >= CURDATE() 
    ORDER BY id DESC 
    LIMIT 3
");
$upcomingAlerts = $noticesStmt->fetchAll();

$latestVolunteerAlerts = $pdo->query("
    SELECT vo.id, vo.role_title, vo.reporting_time, e.title AS event_title, e.event_date
    FROM volunteer_openings vo
    JOIN events e ON vo.event_id = e.id
    WHERE vo.status = 'open' AND vo.is_deleted = 0 AND e.is_deleted = 0 AND e.status != 'cancelled' AND e.event_date >= CURDATE()
    ORDER BY vo.id DESC
    LIMIT 2
")->fetchAll();

$latestClubAlerts = $pdo->query("
    SELECT ca.id, ca.title, ca.created_at, c.club_name
    FROM club_announcements ca
    JOIN clubs c ON ca.club_id = c.id
    WHERE ca.is_deleted = 0 AND c.is_deleted = 0
    ORDER BY ca.id DESC
    LIMIT 2
")->fetchAll();

$notificationCount = $unreadNotifCount;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?? 'Student Portal' ?> | CampusPulse</title>
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        cyan: {
                            400: '#00d2ff',
                            500: '#00b4d8',
                        },
                        indigo: {
                            500: '#6366f1',
                            600: '#4f46e5',
                            700: '#4338ca',
                        },
                        purple: {
                            500: '#a855f7',
                            600: '#9333ea',
                            700: '#7e22ce',
                        },
                        dark: {
                            950: '#060911',
                            900: '#070b16',
                            850: '#0c1224',
                            800: '#121a33',
                        }
                    }
                }
            }
        }
    </script>
    <!-- FontAwesome, Google Font & SweetAlert2 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/custom.css">
    <style>
        /* Student Portal Contrast & Typography Enhancements */
        body {
            color: #f1f5f9;
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background-color: #060911;
            letter-spacing: -0.01em;
        }

        /* Crisp headings across all student cards */
        h1, h2, h3, h4, h5, h6,
        .luxe-card h1, .luxe-card h2, .luxe-card h3, .luxe-card h4,
        .glass-card h1, .glass-card h2, .glass-card h3, .glass-card h4,
        .welcome-banner h1, .welcome-banner h2 {
            color: #ffffff !important;
            font-weight: 800 !important;
            letter-spacing: -0.02em;
            overflow-wrap: anywhere;
        }

        /* Student Portal Typography Hierarchy & Readability */
        main h1 {
            font-size: clamp(1.55rem, 2.5vw, 2.25rem) !important;
            line-height: 1.22 !important;
        }
        main h2:not(.text-2xl):not(.text-3xl):not(.text-4xl) {
            font-size: clamp(1.125rem, 1.5vw, 1.4rem) !important;
            line-height: 1.32 !important;
        }
        main h3:not(.text-xl):not(.text-2xl) {
            font-size: 1.05rem !important;
            line-height: 1.38 !important;
        }
        main h4 {
            font-size: 0.96rem !important;
            line-height: 1.4 !important;
            font-weight: 700 !important;
        }

        /* Improved paragraph, description & metadata contrast */
        p, .text-slate-300 {
            color: #e2e8f0 !important;
            line-height: 1.65;
        }
        main p:not(.text-\[10px\]):not(.text-\[11px\]):not(.text-sm):not(.text-base):not(.text-lg):not(.text-xl):not(.text-2xl) {
            font-size: 0.9rem !important;
            line-height: 1.65 !important;
        }
        main p.text-\[10px\], main p.text-\[11px\] {
            font-size: 0.8rem !important;
            line-height: 1.5 !important;
        }
        main .text-\[10px\], main .text-\[11px\] {
            font-size: 0.76rem !important;
            line-height: 1.4 !important;
        }
        main label {
            font-size: 0.85rem !important;
            font-weight: 700 !important;
            color: #e2e8f0 !important;
            margin-bottom: 0.35rem;
        }
        .text-slate-400 {
            color: #cbd5e1 !important;
        }
        .text-slate-500 {
            color: #a8b8cd !important;
        }
        .text-slate-600 {
            color: #94a3b8 !important;
        }

        /* Pill Badges in Student Portal */
        .pill-badge {
            background: rgba(11, 22, 44, 0.95) !important;
            border: 1px solid rgba(0, 210, 255, 0.35) !important;
            color: #f8fafc !important;
            font-size: 0.78rem !important;
            font-weight: 700 !important;
        }
        .pill-badge strong {
            color: #ffffff !important;
            font-weight: 900 !important;
        }

        /* Buttons & Hover animations */
        .btn-cyan-gradient {
            background: linear-gradient(135deg, #00d2ff 0%, #0284c7 100%) !important;
            color: #020617 !important;
            font-weight: 900 !important;
            box-shadow: 0 4px 15px rgba(0, 210, 255, 0.25);
            transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1) !important;
        }
        .btn-cyan-gradient:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 210, 255, 0.4);
            filter: brightness(1.08);
        }

        .btn-purple-gradient {
            background: linear-gradient(135deg, #a855f7 0%, #6366f1 100%) !important;
            color: #ffffff !important;
            font-weight: 900 !important;
            box-shadow: 0 4px 15px rgba(168, 85, 247, 0.25);
            transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1) !important;
        }
        .btn-purple-gradient:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(168, 85, 247, 0.4);
            filter: brightness(1.08);
        }

        .btn-indigo-gradient {
            background: linear-gradient(135deg, #6366f1 0%, #4338ca 100%) !important;
            color: #ffffff !important;
            font-weight: 900 !important;
            box-shadow: 0 4px 15px rgba(99, 102, 241, 0.25);
            transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1) !important;
        }
        .btn-indigo-gradient:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(99, 102, 241, 0.4);
            filter: brightness(1.08);
        }

        /* Glass and Luxe card polish */
        .glass-card, .luxe-card {
            background: rgba(11, 17, 32, 0.88);
            border: 1px solid rgba(255, 255, 255, 0.08);
            transition: all 0.28s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .glass-card:hover, .luxe-card:hover {
            border-color: rgba(0, 210, 255, 0.4);
            box-shadow: 0 15px 35px -8px rgba(0, 0, 0, 0.75), 0 0 25px -5px rgba(0, 210, 255, 0.18);
            transform: translateY(-2px);
        }

        /* Responsive tables with smooth scroll */
        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: thin;
            scrollbar-color: rgba(0, 210, 255, 0.3) rgba(15, 23, 42, 0.6);
        }
        .table-responsive::-webkit-scrollbar {
            height: 6px;
        }
        .table-responsive::-webkit-scrollbar-thumb {
            background: rgba(0, 210, 255, 0.3);
            border-radius: 9999px;
        }

        /* Form Inputs, Selects & Focus states */
        main input:not([type="checkbox"]):not([type="radio"]),
        main select,
        main textarea {
            font-size: 0.875rem !important;
            color: #f8fafc !important;
        }
        main input::placeholder,
        main textarea::placeholder {
            color: #94a3b8 !important;
            opacity: 1 !important;
        }
        select option {
            background-color: #f8fafc !important;
            color: #0f172a !important;
            font-weight: 600;
        }
        input:focus, textarea:focus, select:focus {
            outline: none !important;
            border-color: #00d2ff !important;
            box-shadow: 0 0 0 3px rgba(0, 210, 255, 0.25) !important;
        }
        main button, main .btn-cyan-gradient, main .btn-purple-gradient, main .btn-indigo-gradient {
            letter-spacing: 0.02em;
        }
    </style>
</head>
<body class="bg-[#060911] text-slate-100 antialiased min-h-screen flex">

    <!-- 1. Left Sidebar Navigation (Fixed Full Height w-72) -->
    <?php include_once __DIR__ . '/sidebar.php'; ?>

    <!-- 2. Main Viewport Area (Airy Left Margin for w-72 Sidebar) -->
    <div class="md:ml-72 flex-1 min-w-0 min-h-screen flex flex-col transition-all duration-300 w-full overflow-x-hidden">
        
        <!-- Top App Bar -->
        <header class="bg-[#070b16]/90 backdrop-blur-xl border-b border-white/[0.08] px-6 sm:px-12 py-4 sticky top-0 z-40 flex items-center justify-between">
            
            <div class="flex items-center gap-3">
                <button id="mobileMenuToggle" class="md:hidden text-slate-400 hover:text-white p-2.5 rounded-xl bg-white/5">
                    <i class="fa-solid fa-bars text-lg"></i>
                </button>
                <div class="hidden sm:flex items-center gap-2.5 text-sm font-bold text-slate-400">
                    <span class="text-white font-extrabold text-base">Student Portal</span>
                    <span>&bull;</span>
                    <span class="text-cyan-400 font-extrabold"><?= htmlspecialchars($currentUser['department'] ?? 'BCA') ?> &bull; <?= htmlspecialchars($currentUser['semester'] ?? 'Sem 5') ?></span>
                </div>
            </div>

            <div class="flex items-center gap-3 sm:gap-4">
                
                <!-- Passes Quick Link Chip -->
                <a href="<?= BASE_URL ?>/student/overview.php#active-passes" 
                   class="inline-flex items-center gap-2 px-3.5 py-2 bg-cyan-950/40 hover:bg-cyan-900/50 text-cyan-300 hover:text-cyan-200 rounded-xl text-xs font-bold border border-cyan-500/30 hover:border-cyan-400/60 transition-all duration-200 shadow-sm hover:shadow-[0_0_15px_rgba(0,210,255,0.25)] group">
                    <i class="fa-solid fa-ticket text-cyan-400 text-sm group-hover:scale-110 transition-transform"></i>
                    <span class="font-bold">My Passes</span>
                    <span class="px-1.5 py-0.5 min-w-[20px] text-center bg-cyan-400 text-slate-950 rounded-md text-[11px] font-black"><?= $activePassesCount ?></span>
                </a>

                <!-- Interactive Notification Bell Chip / Dropdown -->
                <div class="relative">
                    <button id="notifDropdownBtn" class="inline-flex items-center gap-2 px-3.5 py-2 bg-slate-900/80 hover:bg-slate-800/90 text-slate-300 hover:text-white rounded-xl text-xs font-bold border <?= $unreadNotifCount > 0 ? 'border-cyan-500/50 shadow-[0_0_15px_rgba(0,210,255,0.25)]' : 'border-white/10' ?> transition-all duration-200">
                        <i class="fa-regular fa-bell text-sm <?= $unreadNotifCount > 0 ? 'text-cyan-400 animate-pulse' : 'text-slate-400' ?>"></i>
                        <span class="hidden sm:inline font-bold">Alerts</span>
                        <?php if ($unreadNotifCount > 0): ?>
                            <span class="px-1.5 py-0.5 min-w-[20px] text-center bg-rose-500 text-white rounded-md text-[11px] font-black"><?= $unreadNotifCount ?></span>
                        <?php else: ?>
                            <span class="px-1.5 py-0.5 min-w-[20px] text-center bg-white/10 text-slate-400 rounded-md text-[11px] font-semibold">0</span>
                        <?php endif; ?>
                    </button>

                    <!-- Dropdown Flyout Panel -->
                    <div id="notifDropdown" class="hidden absolute right-0 mt-3 w-80 sm:w-96 notification-dropdown p-5 z-50 space-y-4">
                        <div class="flex items-center justify-between pb-3 border-b border-white/[0.08]">
                            <h4 class="text-xs font-black text-white uppercase tracking-wider flex items-center gap-2">
                                <i class="fa-solid fa-bell text-cyan-400"></i>
                                <span>Notifications & Alerts</span>
                            </h4>
                            <div class="flex items-center gap-2">
                                <?php if ($unreadNotifCount > 0): ?>
                                    <span class="px-2 py-0.5 bg-rose-500/20 text-rose-300 rounded font-black text-[10px]"><?= $unreadNotifCount ?> New</span>
                                    <a href="<?= BASE_URL ?>/student/read_notif.php?action=mark_all" class="text-[10px] text-cyan-400 hover:text-cyan-300 font-extrabold hover:underline">Mark all read</a>
                                <?php else: ?>
                                    <span class="text-[10px] text-slate-500 font-medium">All caught up</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="space-y-3 max-h-80 overflow-y-auto pr-1">
                            
                            <!-- 1. Real Student & Campus Notifications (Certificates, Volunteer Openings, Events, Clubs, Schedule Updates) -->
                            <?php if (!empty($userNotifications)): ?>
                                <?php foreach ($userNotifications as $un): 
                                    $isUnread = ($un['is_read'] == 0);
                                    $nType = $un['type'] ?? 'notification';
                                    $meta = getNotificationMeta($nType);
                                ?>
                                    <a href="<?= BASE_URL ?>/student/read_notif.php?id=<?= $un['id'] ?>" 
                                       class="block p-3.5 rounded-xl border transition-all <?= $isUnread ? 'bg-cyan-950/40 border-cyan-500/40 shadow-sm hover:border-cyan-400' : 'bg-white/[0.02] border-white/[0.06] hover:bg-white/[0.05] opacity-80' ?>">
                                        <div class="flex items-center justify-between text-[10px] mb-1.5">
                                            <span class="px-2 py-0.5 rounded font-black uppercase flex items-center gap-1.5 <?= $meta['badge_class'] ?>">
                                                <i class="fa-solid <?= $meta['icon'] ?>"></i>
                                                <span><?= htmlspecialchars($meta['label']) ?></span>
                                            </span>
                                            <div class="flex items-center gap-1.5">
                                                <?php if ($isUnread): ?>
                                                    <span class="w-2 h-2 rounded-full bg-cyan-400 animate-ping"></span>
                                                    <span class="text-[9px] font-black uppercase text-cyan-400">Unread</span>
                                                <?php endif; ?>
                                                <span class="text-slate-500 font-mono text-[10px]"><?= date('d M, h:i A', strtotime($un['created_at'])) ?></span>
                                            </div>
                                        </div>
                                        <p class="text-xs font-black text-white"><?= htmlspecialchars($un['title']) ?></p>
                                        <p class="text-[11px] text-slate-300 mt-1 leading-snug"><?= htmlspecialchars($un['message']) ?></p>
                                        <div class="mt-2 text-[10px] font-black text-cyan-400 flex items-center gap-1">
                                            <span><?= htmlspecialchars($meta['action_label']) ?></span>
                                            <i class="fa-solid fa-arrow-right text-[9px]"></i>
                                        </div>
                                    </a>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="py-4 text-center text-slate-500 text-xs">
                                    <i class="fa-solid fa-envelope-open text-2xl mb-1 text-slate-600 block"></i>
                                    <span>No personal alerts yet. Certificates, volunteer openings, events &amp; club updates will appear here!</span>
                                </div>
                            <?php endif; ?>

                            <!-- 2. Campus Event, Volunteer & Club Highlights -->
                            <?php if (!empty($upcomingAlerts) || !empty($latestVolunteerAlerts) || !empty($latestClubAlerts)): ?>
                                <div class="pt-2 border-t border-white/[0.06]">
                                    <div class="text-[10px] font-black uppercase tracking-wider text-slate-500 mb-2">Live Campus Highlights</div>
                                    <?php foreach ($upcomingAlerts as $al): ?>
                                        <a href="<?= BASE_URL ?>/student/event_detail.php?id=<?= $al['id'] ?>" class="block p-2.5 mb-2 bg-white/[0.02] hover:bg-white/[0.05] rounded-xl border border-white/[0.06] transition-colors">
                                            <div class="flex items-center justify-between text-[10px] mb-1">
                                                <span class="px-1.5 py-0.5 bg-cyan-500/20 text-cyan-300 rounded font-black uppercase">Event &bull; <?= htmlspecialchars(str_replace('_', ' ', $al['event_type'])) ?></span>
                                                <span class="text-slate-500 font-mono"><?= date('d M', strtotime($al['event_date'])) ?></span>
                                            </div>
                                            <p class="text-xs font-bold text-white truncate"><?= htmlspecialchars($al['title']) ?></p>
                                        </a>
                                    <?php endforeach; ?>
                                    <?php foreach ($latestVolunteerAlerts as $va): ?>
                                        <a href="<?= BASE_URL ?>/student/volunteer_od.php" class="block p-2.5 mb-2 bg-white/[0.02] hover:bg-white/[0.05] rounded-xl border border-white/[0.06] transition-colors">
                                            <div class="flex items-center justify-between text-[10px] mb-1">
                                                <span class="px-1.5 py-0.5 bg-teal-500/20 text-teal-300 rounded font-black uppercase">Volunteer Call</span>
                                                <span class="text-slate-500 font-mono"><?= date('d M', strtotime($va['event_date'])) ?></span>
                                            </div>
                                            <p class="text-xs font-bold text-white truncate"><?= htmlspecialchars($va['role_title']) ?> &bull; <?= htmlspecialchars($va['event_title']) ?></p>
                                        </a>
                                    <?php endforeach; ?>
                                    <?php foreach ($latestClubAlerts as $ca): ?>
                                        <a href="<?= BASE_URL ?>/student/clubs.php" class="block p-2.5 mb-2 bg-white/[0.02] hover:bg-white/[0.05] rounded-xl border border-white/[0.06] transition-colors">
                                            <div class="flex items-center justify-between text-[10px] mb-1">
                                                <span class="px-1.5 py-0.5 bg-indigo-500/20 text-indigo-300 rounded font-black uppercase"><?= htmlspecialchars($ca['club_name']) ?></span>
                                                <span class="text-slate-500 font-mono"><?= date('d M', strtotime($ca['created_at'])) ?></span>
                                            </div>
                                            <p class="text-xs font-bold text-white truncate"><?= htmlspecialchars($ca['title']) ?></p>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                        </div>
                    </div>
                </div>

            </div>

        </header>

        <!-- Main Content Area with Generous Spacing -->
        <main class="flex-1 p-6 sm:p-12 max-w-7xl w-full mx-auto space-y-8">
            
            <!-- Global Flash Banner -->
            <?php 
            $flash = getFlash();
            if ($flash): 
            ?>
                <div class="p-4 rounded-2xl text-xs font-bold flex items-center gap-3 border shadow-lg <?= $flash['type'] === 'success' ? 'bg-emerald-950/90 text-emerald-300 border-emerald-500/30' : ($flash['type'] === 'error' ? 'bg-rose-950/90 text-rose-300 border-rose-500/30' : 'bg-cyan-950/90 text-cyan-300 border-cyan-500/30') ?>">
                    <i class="fa-solid <?= $flash['type'] === 'success' ? 'fa-circle-check text-emerald-400' : 'fa-circle-info text-cyan-400' ?> text-base"></i>
                    <span><?= htmlspecialchars($flash['message']) ?></span>
                </div>
            <?php endif; ?>
