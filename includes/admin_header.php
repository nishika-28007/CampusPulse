<?php
// includes/admin_header.php - Admin Panel Top Header & Layout Shell
require_once __DIR__ . '/../config/db.php';
checkAdminAuth();

$currentUser = getCurrentUser();
$currentPage = basename($_SERVER['PHP_SELF']);

// Fetch Dynamic Admin Notifications
$notifRegs = (int)$pdo->query("SELECT COUNT(*) FROM event_registrations WHERE registered_at >= NOW() - INTERVAL 24 HOUR AND is_deleted = 0 AND status NOT IN ('cancelled', 'expired')")->fetchColumn();
$notifVols = (int)$pdo->query("SELECT COUNT(*) FROM volunteer_applications WHERE status = 'pending'")->fetchColumn();
$notifTickets = (int)$pdo->query("SELECT COUNT(*) FROM support_tickets WHERE status = 'open'")->fetchColumn();
$notifLost = (int)$pdo->query("SELECT COUNT(*) FROM lost_found_items WHERE status IN ('reported', 'under_verification')")->fetchColumn();
$notifDuties = (int)$pdo->query("SELECT COUNT(*) FROM volunteer_applications WHERE duty_status = 'checked_in'")->fetchColumn();

$totalAdminNotifs = $notifRegs + $notifVols + $notifTickets + $notifLost + $notifDuties;
?>
<!DOCTYPE html>
<html lang="en" class="dark scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?? 'Admin Operations Control Center' ?> | CampusPulse</title>
    
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        dark: {
                            950: '#080916',
                            900: '#090a1c',
                            850: '#12132e',
                            800: '#17193b'
                        },
                        purple: {
                            50: '#faf5ff',
                            100: '#f3e8ff',
                            200: '#e9d5ff',
                            300: '#d8b4fe',
                            400: '#c084fc',
                            500: '#a855f7',
                            600: '#9333ea',
                            700: '#7e22ce',
                            800: '#6b21a8',
                            900: '#581c87',
                            950: '#3b0764'
                        },
                        indigo: {
                            950: '#080916',
                            900: '#0d0f26',
                            850: '#131432',
                            800: '#1b1d47'
                        }
                    },
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                        heading: ['Plus Jakarta Sans', 'sans-serif']
                    }
                }
            }
        }
    </script>
    
    <!-- FontAwesome & Google Fonts -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/custom.css">

    <style>
        /* CampusPulse Premium Admin Global Purple Theme */
        :root {
            --cp-bg-main: #080916;
            --cp-indigo-950: #080916;
            --cp-indigo-900: #0d0f26;
            --cp-purple-card: #131432;
            --cp-purple-border: rgba(168, 85, 247, 0.22);
            --cp-purple-border-hover: rgba(216, 180, 254, 0.55);
            --cp-purple-glow: rgba(147, 51, 234, 0.2);
            --cp-accent-purple: #a855f7;
            --cp-accent-violet: #c084fc;
            --cp-accent-indigo: #818cf8;
        }

        body {
            background-color: #080916 !important;
            background-image: 
                radial-gradient(circle at 12% 10%, rgba(147, 51, 234, 0.14) 0%, transparent 45%),
                radial-gradient(circle at 88% 18%, rgba(99, 102, 241, 0.12) 0%, transparent 42%),
                radial-gradient(circle at 50% 80%, rgba(168, 85, 247, 0.09) 0%, transparent 50%),
                radial-gradient(circle at 80% 75%, rgba(124, 58, 237, 0.08) 0%, transparent 45%),
                linear-gradient(180deg, #080916 0%, #0d0f26 40%, #090b1c 70%, #060712 100%) !important;
            background-attachment: fixed !important;
            color: #f1f5f9;
        }

        /* Custom Modern Scrollbars */
        ::-webkit-scrollbar { width: 8px; height: 8px; }
        ::-webkit-scrollbar-track { background: #080916; }
        ::-webkit-scrollbar-thumb { background: rgba(168, 85, 247, 0.35); border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: rgba(168, 85, 247, 0.65); }

        /* Universal Dark-Purple Surfaces */
        .bg-\[\#0c1224\] {
            background: linear-gradient(145deg, rgba(20, 22, 48, 0.92) 0%, rgba(13, 15, 34, 0.96) 100%) !important;
            border-color: rgba(168, 85, 247, 0.22) !important;
            box-shadow: 0 10px 30px -8px rgba(0, 0, 0, 0.5), 0 0 20px -3px rgba(147, 51, 234, 0.15) !important;
        }
        .bg-\[\#070b16\] {
            background-color: #0b0c20 !important;
            border-color: rgba(168, 85, 247, 0.2) !important;
        }
        .border-white\/10 {
            border-color: rgba(168, 85, 247, 0.2) !important;
        }
        .border-white\/15, .border-white\/20, .border-white\/\[0\.08\] {
            border-color: rgba(168, 85, 247, 0.25) !important;
        }

        /* Standard Cards */
        .ops-card {
            background: linear-gradient(145deg, rgba(20, 22, 48, 0.92) 0%, rgba(13, 15, 34, 0.96) 100%);
            border: 1px solid var(--cp-purple-border);
            border-radius: 1.5rem;
            box-shadow: 0 10px 30px -8px rgba(0, 0, 0, 0.5), 0 0 20px -3px var(--cp-purple-glow);
            transition: transform 0.28s cubic-bezier(0.16, 1, 0.3, 1), 
                        box-shadow 0.28s cubic-bezier(0.16, 1, 0.3, 1), 
                        border-color 0.28s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .ops-card:hover {
            transform: translateY(-3px);
            border-color: var(--cp-purple-border-hover);
            box-shadow: 0 18px 45px -10px rgba(0, 0, 0, 0.65), 0 0 30px 2px rgba(168, 85, 247, 0.28);
        }

        /* Action Buttons */
        .ops-btn-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            font-weight: 800;
            font-size: 0.75rem;
            letter-spacing: 0.025em;
            cursor: pointer;
            border-radius: 0.75rem;
            padding: 0.55rem 1.15rem;
            transition: all 0.22s cubic-bezier(0.16, 1, 0.3, 1);
            outline: none;
            user-select: none;
            border: 1px solid transparent;
        }
        .ops-btn-action:focus-visible {
            box-shadow: 0 0 0 3px rgba(192, 132, 252, 0.6), 0 0 20px rgba(168, 85, 247, 0.5);
        }
        .ops-btn-purple {
            background: linear-gradient(135deg, #a855f7 0%, #6366f1 100%);
            color: #ffffff;
            border: 1px solid rgba(216, 180, 254, 0.4);
            box-shadow: 0 4px 18px rgba(168, 85, 247, 0.35);
        }
        .ops-btn-purple:hover {
            background: linear-gradient(135deg, #b76eff 0%, #7579f6 100%);
            border-color: rgba(233, 213, 255, 0.8);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(168, 85, 247, 0.5);
        }
        .ops-btn-purple:active {
            transform: translateY(0);
        }

        .ops-btn-catalog {
            background: linear-gradient(135deg, rgba(168, 85, 247, 0.22) 0%, rgba(124, 58, 237, 0.35) 100%);
            border: 1px solid rgba(168, 85, 247, 0.5);
            color: #f5f3ff;
            box-shadow: 0 4px 15px rgba(147, 51, 234, 0.2);
        }
        .ops-btn-catalog:hover {
            background: linear-gradient(135deg, rgba(168, 85, 247, 0.42) 0%, rgba(124, 58, 237, 0.58) 100%);
            border-color: rgba(216, 180, 254, 0.75);
            color: #ffffff;
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(168, 85, 247, 0.38);
        }

        /* =======================================================
           ADMIN PANEL — REFERENCE GRID TABLE DESIGN & ARCHITECTURE
           (Matching CampusPulse Reference Mockup with Violet Grid & Neon Accents)
           ======================================================= */

        /* Outer Table Card with Purple Border Glow */
        .admin-table-card, .admin-grid-card {
            border-radius: 1rem;
            border: 1.5px solid #8b5cf6;
            background: #090a1e;
            box-shadow: 0 0 20px rgba(139, 92, 246, 0.28), 0 12px 35px -8px rgba(0, 0, 0, 0.75);
            overflow: hidden;
            margin-bottom: 1.75rem;
        }

        .admin-table-header-bar {
            padding: 0.85rem 1.25rem;
            border-bottom: 1.5px solid rgba(139, 92, 246, 0.45);
            background: linear-gradient(90deg, #16143b 0%, #10122e 100%);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
        }

        /* Responsive Horizontal Scroll Wrapper with Styled Purple Scrollbar */
        .admin-table-wrapper {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
        .admin-table-wrapper::-webkit-scrollbar {
            height: 9px;
        }
        .admin-table-wrapper::-webkit-scrollbar-track {
            background: #070817;
            border-radius: 4px;
        }
        .admin-table-wrapper::-webkit-scrollbar-thumb {
            background: #8b5cf6;
            border-radius: 4px;
            box-shadow: 0 0 8px rgba(139, 92, 246, 0.5);
        }
        .admin-table-wrapper::-webkit-scrollbar-thumb:hover {
            background: #a855f7;
        }

        /* 1. VISIBLE GRID ARCHITECTURE — Every Row & Column Clearly Bordered */
        .admin-table, table.admin-table, table {
            width: 100% !important;
            border-collapse: collapse !important;
            text-align: left;
            font-size: 0.8125rem;
            border: 1.5px solid rgba(139, 92, 246, 0.45) !important;
        }

        /* Distinct Header Background & Crisp Grid Borders */
        .admin-table thead, table thead {
            background: linear-gradient(180deg, #1b1746 0%, #131235 100%) !important;
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .admin-table thead th, table thead th {
            color: #ffffff !important;
            font-size: 0.75rem !important;
            font-weight: 700 !important;
            letter-spacing: 0.04em !important;
            padding: 0.9rem 1rem !important;
            border: 1px solid rgba(139, 92, 246, 0.45) !important;
            white-space: nowrap;
            vertical-align: middle;
        }

        /* Table Body: Alternating Rows with Clearly Visible Vertical & Horizontal Borders */
        .admin-table tbody tr, table tbody tr {
            background-color: #0b0c22 !important;
            transition: background-color 0.18s ease, box-shadow 0.18s ease !important;
        }
        .admin-table tbody tr:nth-child(even), table tbody tr:nth-child(even) {
            background-color: #0e102d !important;
        }

        /* Elegant Row Hover Highlight with Soft Purple Glow */
        .admin-table tbody tr:hover, table tbody tr:hover {
            background-color: #1a1748 !important;
            box-shadow: inset 0 0 14px rgba(168, 85, 247, 0.3) !important;
        }

        /* Table Data Cells with Visible Grid Borders */
        .admin-table tbody td, table tbody td {
            padding: 0.85rem 1rem !important;
            vertical-align: middle !important;
            font-size: 0.8rem;
            line-height: 1.45;
            color: #e2e8f0;
            border: 1px solid rgba(139, 92, 246, 0.38) !important;
        }

        /* Cell Typography Hierarchy */
        .admin-table tbody td strong, table tbody td strong {
            color: #ffffff !important;
            font-weight: 700 !important;
        }
        .admin-table tbody td .text-slate-400, table tbody td .text-slate-400 {
            color: #cbd5e1 !important;
        }

        /* 2. EDIT AND DELETE BUTTONS — COMPACT ICON ONLY (Matching Reference) */
        .admin-table-actions, table td .inline-flex {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            white-space: nowrap;
        }

        /* Violet / Purple Edit Button (Square Rounded, Icon Only) */
        .admin-btn-edit {
            width: 2.1rem !important;
            height: 2.1rem !important;
            padding: 0 !important;
            border-radius: 0.55rem !important;
            background: #581c87 !important;
            border: 1.5px solid #a855f7 !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            color: #ffffff !important;
            font-size: 0.78rem !important;
            transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1) !important;
            box-shadow: 0 0 8px rgba(168, 85, 247, 0.35) !important;
            cursor: pointer !important;
        }
        .admin-btn-edit:hover {
            background: #7e22ce !important;
            border-color: #d8b4fe !important;
            transform: translateY(-1.5px) !important;
            box-shadow: 0 0 14px rgba(168, 85, 247, 0.65) !important;
        }

        /* Vibrant Red / Crimson Delete Button (Square Rounded, Icon Only) */
        .admin-btn-delete {
            width: 2.1rem !important;
            height: 2.1rem !important;
            padding: 0 !important;
            border-radius: 0.55rem !important;
            background: #7f1d1d !important;
            border: 1.5px solid #ef4444 !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            color: #ffffff !important;
            font-size: 0.78rem !important;
            transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1) !important;
            box-shadow: 0 0 8px rgba(239, 68, 68, 0.35) !important;
            cursor: pointer !important;
        }
        .admin-btn-delete:hover {
            background: #b91c1c !important;
            border-color: #fca5a5 !important;
            transform: translateY(-1.5px) !important;
            box-shadow: 0 0 14px rgba(239, 68, 68, 0.65) !important;
        }

        /* Green Restore Action Button (Icon Only) */
        .admin-btn-restore {
            width: 2.1rem !important;
            height: 2.1rem !important;
            padding: 0 !important;
            border-radius: 0.55rem !important;
            background: #064e3b !important;
            border: 1.5px solid #10b981 !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            color: #ffffff !important;
            font-size: 0.78rem !important;
            transition: all 0.2s ease !important;
            box-shadow: 0 0 8px rgba(16, 185, 129, 0.35) !important;
            cursor: pointer !important;
        }
        .admin-btn-restore:hover {
            background: #047857 !important;
            border-color: #6ee7b7 !important;
            transform: translateY(-1.5px) !important;
            box-shadow: 0 0 14px rgba(16, 185, 129, 0.65) !important;
        }

        /* Indigo Workspace / View Button (Icon Only) */
        .admin-btn-workspace {
            width: 2.1rem !important;
            height: 2.1rem !important;
            padding: 0 !important;
            border-radius: 0.55rem !important;
            background: #1e1b4b !important;
            border: 1.5px solid #6366f1 !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            color: #ffffff !important;
            font-size: 0.78rem !important;
            transition: all 0.2s ease !important;
            cursor: pointer !important;
        }
        .admin-btn-workspace:hover {
            background: #3730a3 !important;
            border-color: #a5b4fc !important;
            transform: translateY(-1.5px) !important;
            box-shadow: 0 0 12px rgba(99, 102, 241, 0.6) !important;
        }

        /* 3. PROPER STATUS DROPDOWN CSS */
        .admin-status-dropdown, table td select.admin-status-dropdown {
            height: 2rem !important;
            padding: 0 1.75rem 0 0.75rem !important;
            border-radius: 9999px !important;
            background-color: #0b0c24 !important;
            border: 1.5px solid #8b5cf6 !important;
            color: #ffffff !important;
            font-size: 0.72rem !important;
            font-weight: 800 !important;
            letter-spacing: 0.03em !important;
            text-transform: uppercase !important;
            cursor: pointer !important;
            outline: none !important;
            box-shadow: 0 0 10px rgba(139, 92, 246, 0.3) !important;
            appearance: none !important;
            -webkit-appearance: none !important;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%23c084fc'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2.5' d='M19 9l-7 7-7-7'%3E%3C/path%3E%3C/svg%3E") !important;
            background-repeat: no-repeat !important;
            background-position: right 0.5rem center !important;
            background-size: 0.85rem !important;
            transition: all 0.2s ease !important;
        }
        .admin-status-dropdown:hover, .admin-status-dropdown:focus {
            border-color: #c084fc !important;
            box-shadow: 0 0 14px rgba(168, 85, 247, 0.55) !important;
        }
        .admin-status-dropdown option {
            background-color: #0d0f28 !important;
            color: #ffffff !important;
            font-weight: 600 !important;
            padding: 0.4rem !important;
        }

        /* Neon Glowing Pill Status Badges (Matching Reference) */
        .status-badge-found, .status-badge-approved, .status-badge-completed {
            display: inline-flex !important;
            align-items: center !important;
            gap: 0.35rem !important;
            padding: 0.32rem 0.85rem !important;
            border-radius: 9999px !important;
            background: rgba(16, 185, 129, 0.18) !important;
            border: 1.5px solid #10b981 !important;
            color: #34d399 !important;
            font-size: 0.72rem !important;
            font-weight: 800 !important;
            letter-spacing: 0.03em !important;
            text-transform: uppercase !important;
            box-shadow: 0 0 10px rgba(16, 185, 129, 0.3) !important;
            white-space: nowrap !important;
        }

        .status-badge-lost, .status-badge-verifying {
            display: inline-flex !important;
            align-items: center !important;
            gap: 0.35rem !important;
            padding: 0.32rem 0.85rem !important;
            border-radius: 9999px !important;
            background: rgba(168, 85, 247, 0.18) !important;
            border: 1.5px solid #a855f7 !important;
            color: #d8b4fe !important;
            font-size: 0.72rem !important;
            font-weight: 800 !important;
            letter-spacing: 0.03em !important;
            text-transform: uppercase !important;
            box-shadow: 0 0 10px rgba(168, 85, 247, 0.3) !important;
            white-space: nowrap !important;
        }

        .status-badge-pending, .status-badge-waitlist {
            display: inline-flex !important;
            align-items: center !important;
            gap: 0.35rem !important;
            padding: 0.32rem 0.85rem !important;
            border-radius: 9999px !important;
            background: rgba(245, 158, 11, 0.18) !important;
            border: 1.5px solid #f59e0b !important;
            color: #fbbf24 !important;
            font-size: 0.72rem !important;
            font-weight: 800 !important;
            letter-spacing: 0.03em !important;
            text-transform: uppercase !important;
            box-shadow: 0 0 10px rgba(245, 158, 11, 0.3) !important;
            white-space: nowrap !important;
        }

        .status-badge-cancelled, .status-badge-rejected {
            display: inline-flex !important;
            align-items: center !important;
            gap: 0.35rem !important;
            padding: 0.32rem 0.85rem !important;
            border-radius: 9999px !important;
            background: rgba(244, 63, 94, 0.18) !important;
            border: 1.5px solid #f43f5e !important;
            color: #fb7185 !important;
            font-size: 0.72rem !important;
            font-weight: 800 !important;
            letter-spacing: 0.03em !important;
            text-transform: uppercase !important;
            box-shadow: 0 0 10px rgba(244, 63, 94, 0.3) !important;
            white-space: nowrap !important;
        }

        /* 4. BOTTOM TABLE CONTROLS & PAGINATION BAR */
        .admin-table-footer-bar {
            padding: 0.85rem 1.25rem;
            border-top: 1.5px solid rgba(139, 92, 246, 0.35);
            background: linear-gradient(90deg, #10122e 0%, #16143b 100%);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            font-size: 0.75rem;
            color: #cbd5e1;
        }

        .admin-pagination-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 1.9rem;
            height: 1.9rem;
            padding: 0 0.55rem;
            border-radius: 0.5rem;
            font-size: 0.75rem;
            font-weight: 700;
            color: #cbd5e1;
            background: #090a1e;
            border: 1px solid rgba(139, 92, 246, 0.3);
            transition: all 0.18s ease;
        }
        .admin-pagination-btn:hover {
            color: #ffffff;
            border-color: #a855f7;
            background: #1e1b4b;
        }
        .admin-pagination-btn.active {
            color: #ffffff;
            background: #7c3aed;
            border-color: #a855f7;
            box-shadow: 0 0 10px rgba(168, 85, 247, 0.55);
        }
        .admin-pagination-btn:disabled,
        .admin-pagination-btn[disabled],
        .admin-pagination-btn.disabled {
            opacity: 0.35 !important;
            cursor: not-allowed !important;
            pointer-events: none !important;
            border-color: rgba(139, 92, 246, 0.15) !important;
            background: #070817 !important;
            color: #64748b !important;
            box-shadow: none !important;
            transform: none !important;
        }

        /* Inputs and Selects */
        input[type="text"], input[type="email"], input[type="number"], input[type="date"], input[type="time"], input[type="datetime-local"], select, textarea {
            background-color: #0b0c20 !important;
            border: 1px solid rgba(168, 85, 247, 0.25) !important;
            color: #ffffff !important;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }
        select:not(.admin-status-dropdown) option {
            background-color: #f8fafc !important;
            color: #0f172a !important;
            font-weight: 600 !important;
        }
        select:not(.admin-status-dropdown) option:checked,
        select:not(.admin-status-dropdown) option:hover,
        select:not(.admin-status-dropdown) option:focus {
            background-color: #4f46e5 !important;
            color: #ffffff !important;
        }
        select.cp-eligibility-select {
            background-color: #0c1224 !important;
            color: #f8fafc !important;
            border: 1px solid rgba(34, 211, 238, 0.35) !important;
        }
        select.cp-eligibility-select:hover {
            border-color: rgba(34, 211, 238, 0.65) !important;
        }
        select.cp-eligibility-select:focus {
            border-color: #22d3ee !important;
            box-shadow: 0 0 0 3px rgba(34, 211, 238, 0.25) !important;
        }
        input:focus, select:focus, textarea:focus {
            border-color: #a855f7 !important;
            box-shadow: 0 0 0 3px rgba(168, 85, 247, 0.25) !important;
            outline: none !important;
        }
    </style>
</head>
<body class="bg-[#080916] text-slate-100 font-sans antialiased min-h-screen flex selection:bg-purple-600 selection:text-white">

    <!-- 1. Left Sidebar Navigation -->
    <?php include_once __DIR__ . '/admin_sidebar.php'; ?>

    <!-- 2. Main Viewport Area -->
    <div class="md:ml-72 flex-1 min-h-screen flex flex-col transition-all duration-300 w-full overflow-x-hidden">
        
        <!-- Top Operations App Bar -->
        <header class="bg-[#090a1c]/90 backdrop-blur-xl border-b border-purple-500/20 px-6 sm:px-12 py-4 sticky top-0 z-40 flex items-center justify-between shadow-lg shadow-purple-950/40">
            <div class="flex items-center gap-3">
                <div class="flex items-center gap-2 text-sm font-bold text-purple-300">
                    <span class="w-2.5 h-2.5 rounded-full bg-purple-500 shadow-[0_0_10px_#a855f7] inline-block animate-pulse"></span>
                    <span class="text-white font-black text-base font-heading">Event Operations Control Center</span>
                    <span class="hidden sm:inline-block text-xs text-purple-300 font-mono px-2 py-0.5 rounded-md bg-purple-500/15 border border-purple-500/30">Live</span>
                </div>
            </div>

            <div class="flex items-center gap-4">
                <!-- 🔔 Interactive Dynamic Alerts / Notifications Area -->
                <div class="relative">
                    <button id="adminNotifBtn" class="inline-flex items-center gap-2 px-3.5 py-2 bg-purple-950/40 hover:bg-purple-900/50 text-purple-200 hover:text-white rounded-xl text-xs font-bold border border-purple-500/30 hover:border-purple-400/60 transition-all duration-200 shadow-sm hover:shadow-[0_0_15px_rgba(168,85,247,0.3)] cursor-pointer">
                        <i class="fa-solid fa-bell text-sm text-purple-400"></i>
                        <span class="hidden sm:inline font-bold">Alerts</span>
                        <span class="px-1.5 py-0.5 min-w-[20px] text-center bg-rose-500 text-white rounded-md text-[11px] font-black"><?= $totalAdminNotifs ?></span>
                    </button>

                    <!-- Dropdown Flyout Panel -->
                    <div id="adminNotifDropdown" class="hidden absolute right-0 mt-3 w-80 sm:w-96 p-5 rounded-2xl bg-[#12132e] border border-purple-500/30 shadow-[0_20px_50px_rgba(0,0,0,0.7),0_0_30px_rgba(168,85,247,0.2)] z-50 space-y-4">
                        <div class="flex items-center justify-between pb-3 border-b border-purple-500/20">
                            <h4 class="text-xs font-black text-white uppercase tracking-wider flex items-center gap-2 font-heading">
                                <i class="fa-solid fa-bell text-purple-400"></i>
                                <span>Operations Alerts & Action Center</span>
                            </h4>
                            <span class="px-2.5 py-0.5 bg-purple-500/20 text-purple-300 rounded-md text-[10px] font-extrabold font-mono border border-purple-500/30"><?= $totalAdminNotifs ?> Active</span>
                        </div>

                        <div class="space-y-2.5 text-xs">
                            <a href="<?= BASE_URL ?>/admin/participants.php" class="flex items-center justify-between p-3 rounded-xl bg-purple-950/30 hover:bg-purple-600/20 border border-purple-500/15 hover:border-purple-400/40 transition-all group">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-lg bg-indigo-500/20 text-indigo-300 flex items-center justify-center font-bold">
                                        <i class="fa-solid fa-user-plus text-xs"></i>
                                    </div>
                                    <div>
                                        <div class="font-bold text-white group-hover:text-purple-300 transition-colors">New Registrations</div>
                                        <div class="text-[10px] text-slate-400">Past 24 Hours</div>
                                    </div>
                                </div>
                                <span class="px-2 py-0.5 rounded bg-indigo-500/20 text-indigo-300 font-mono font-bold text-xs"><?= $notifRegs ?></span>
                            </a>

                            <a href="<?= BASE_URL ?>/admin/volunteers.php" class="flex items-center justify-between p-3 rounded-xl bg-purple-950/30 hover:bg-purple-600/20 border border-purple-500/15 hover:border-purple-400/40 transition-all group">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-lg bg-amber-500/20 text-amber-300 flex items-center justify-center font-bold">
                                        <i class="fa-solid fa-hand text-xs"></i>
                                    </div>
                                    <div>
                                        <div class="font-bold text-white group-hover:text-purple-300 transition-colors">Volunteer Applications</div>
                                        <div class="text-[10px] text-slate-400">Awaiting Approval</div>
                                    </div>
                                </div>
                                <span class="px-2 py-0.5 rounded bg-amber-500/20 text-amber-300 font-mono font-bold text-xs"><?= $notifVols ?></span>
                            </a>

                            <a href="<?= BASE_URL ?>/admin/volunteers.php" class="flex items-center justify-between p-3 rounded-xl bg-purple-950/30 hover:bg-purple-600/20 border border-purple-500/15 hover:border-purple-400/40 transition-all group">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-lg bg-emerald-500/20 text-emerald-300 flex items-center justify-center font-bold">
                                        <i class="fa-solid fa-clipboard-check text-xs"></i>
                                    </div>
                                    <div>
                                        <div class="font-bold text-white group-hover:text-purple-300 transition-colors">Duty Verification</div>
                                        <div class="text-[10px] text-slate-400">Awaiting OD Clearance</div>
                                    </div>
                                </div>
                                <span class="px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-300 font-mono font-bold text-xs"><?= $notifDuties ?></span>
                            </a>

                            <a href="<?= BASE_URL ?>/admin/support.php" class="flex items-center justify-between p-3 rounded-xl bg-purple-950/30 hover:bg-purple-600/20 border border-purple-500/15 hover:border-purple-400/40 transition-all group">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-lg bg-purple-500/20 text-purple-300 flex items-center justify-center font-bold">
                                        <i class="fa-solid fa-headset text-xs"></i>
                                    </div>
                                    <div>
                                        <div class="font-bold text-white group-hover:text-purple-300 transition-colors">Pending Support Tickets</div>
                                        <div class="text-[10px] text-slate-400">Open Queries</div>
                                    </div>
                                </div>
                                <span class="px-2 py-0.5 rounded bg-purple-500/20 text-purple-300 font-mono font-bold text-xs"><?= $notifTickets ?></span>
                            </a>

                            <a href="<?= BASE_URL ?>/admin/lost_found.php" class="flex items-center justify-between p-3 rounded-xl bg-purple-950/30 hover:bg-purple-600/20 border border-purple-500/15 hover:border-purple-400/40 transition-all group">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-lg bg-rose-500/20 text-rose-300 flex items-center justify-center font-bold">
                                        <i class="fa-solid fa-box-open text-xs"></i>
                                    </div>
                                    <div>
                                        <div class="font-bold text-white group-hover:text-purple-300 transition-colors">Lost & Found Reports</div>
                                        <div class="text-[10px] text-slate-400">Reported Items</div>
                                    </div>
                                </div>
                                <span class="px-2 py-0.5 rounded bg-rose-500/20 text-rose-300 font-mono font-bold text-xs"><?= $notifLost ?></span>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Admin Profile Pill -->
                <div class="flex items-center gap-3 pl-3 border-l border-purple-500/20">
                    <div class="w-8 h-8 rounded-full bg-gradient-to-tr from-purple-600 via-indigo-600 to-violet-400 text-white font-black text-xs flex items-center justify-center font-heading shadow-md shadow-purple-500/30">
                        <?= strtoupper(substr($currentUser['full_name'] ?? 'A', 0, 1)) ?>
                    </div>
                    <div class="hidden md:block text-left">
                        <div class="text-xs font-bold text-white leading-none"><?= htmlspecialchars($currentUser['full_name'] ?? 'Administrator') ?></div>
                        <div class="text-[10px] text-purple-300 font-mono uppercase mt-0.5"><?= htmlspecialchars($currentUser['role'] ?? 'admin') ?></div>
                    </div>
                    <a href="<?= BASE_URL ?>/auth/logout.php?role=admin" title="Sign Out" class="p-2 rounded-lg text-slate-400 hover:text-rose-400 hover:bg-rose-500/10 transition-colors">
                        <i class="fa-solid fa-right-from-bracket text-sm"></i>
                    </a>
                </div>
            </div>
        </header>

        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const btn = document.getElementById('adminNotifBtn');
                const menu = document.getElementById('adminNotifDropdown');
                if (btn && menu) {
                    btn.addEventListener('click', (e) => {
                        e.stopPropagation();
                        menu.classList.toggle('hidden');
                    });
                    document.addEventListener('click', (e) => {
                        if (!menu.contains(e.target) && !btn.contains(e.target)) {
                            menu.classList.add('hidden');
                        }
                    });
                }
            });
        </script>

        <!-- Main Content Wrapper -->
        <main class="flex-1 p-6 sm:p-10 max-w-7xl w-full mx-auto space-y-8">
            
            <!-- Global Flash Alert -->
            <?php 
            $flash = getFlash();
            if ($flash): 
            ?>
                <div class="p-4 rounded-2xl text-xs font-bold flex items-center gap-3 border shadow-lg <?= $flash['type'] === 'success' ? 'bg-emerald-950/90 text-emerald-300 border-emerald-500/30' : ($flash['type'] === 'error' ? 'bg-rose-950/90 text-rose-300 border-rose-500/30' : 'bg-purple-950/90 text-purple-300 border-purple-500/30') ?>">
                    <i class="fa-solid <?= $flash['type'] === 'success' ? 'fa-circle-check text-emerald-400' : 'fa-circle-info text-purple-400' ?> text-base"></i>
                    <span><?= htmlspecialchars($flash['message']) ?></span>
                </div>
            <?php endif; ?>