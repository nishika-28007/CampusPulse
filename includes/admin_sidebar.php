<?php
// includes/admin_sidebar.php - Admin Navigation Sidebar (Operations Purple Theme)
$currentPage = basename($_SERVER['PHP_SELF']);

$isDashboard    = in_array($currentPage, ['dashboard.php', 'overview.php', 'index.php']);
$isEvents       = in_array($currentPage, ['events.php', 'event_workspace.php', 'manage_events.php', 'manage_venues.php']);
$isParticipants = in_array($currentPage, ['participants.php', 'checkin_desk.php']);
$isResults      = ($currentPage === 'results.php');
$isVolunteers   = in_array($currentPage, ['volunteers.php', 'volunteer_desk.php']);
$isCertificates = ($currentPage === 'certificates.php');
$isClubs        = in_array($currentPage, ['clubs.php', 'manage_clubs.php']);
$isLostFound    = ($currentPage === 'lost_found.php');
$isSupport      = in_array($currentPage, ['support.php', 'support_desk.php']);
?>
<aside class="w-72 bg-[#090a1c] border-r border-purple-500/20 p-6 flex flex-col justify-between shrink-0 hidden md:flex min-h-screen fixed left-0 top-0 bottom-0 z-50 shadow-2xl shadow-purple-950/50">
    <div class="space-y-7">
        
        <!-- Brand Logo -->
        <a href="<?= BASE_URL ?>/admin/dashboard.php" class="flex items-center gap-3 text-white font-black text-xl tracking-tight font-heading group">
            <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-purple-600 via-indigo-600 to-violet-400 flex items-center justify-center text-white shadow-lg shadow-purple-600/30 group-hover:scale-105 transition-transform">
                <i class="fa-solid fa-shield-halved text-lg"></i>
            </div>
            <div>
                <span>Campus<span class="text-purple-400">Pulse</span></span>
                <span class="block text-[10px] uppercase font-mono text-purple-300 tracking-widest font-semibold">Ops Admin Control</span>
            </div>
        </a>

        <!-- Operations Navigation Links -->
        <nav class="space-y-6">
            
            <!-- Section 1: Operations -->
            <div class="space-y-1.5">
                <div class="px-3 text-[10px] font-black uppercase tracking-widest text-purple-300/60 font-mono mb-2">Control Center</div>
                
                <a href="<?= BASE_URL ?>/admin/dashboard.php" 
                   class="flex items-center gap-3 px-4 py-3 rounded-xl text-xs font-bold transition-all <?= $isDashboard ? 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-lg shadow-purple-600/30 font-black border border-purple-400/30' : 'text-slate-300 hover:text-white hover:bg-purple-900/30 hover:border hover:border-purple-500/20' ?>">
                    <i class="fa-solid fa-chart-line text-sm w-4 <?= $isDashboard ? 'text-white' : 'text-purple-400' ?>"></i>
                    <span>Operations Dashboard</span>
                </a>

                <a href="<?= BASE_URL ?>/admin/events.php" 
                   class="flex items-center gap-3 px-4 py-3 rounded-xl text-xs font-bold transition-all <?= $isEvents ? 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-lg shadow-purple-600/30 font-black border border-purple-400/30' : 'text-slate-300 hover:text-white hover:bg-purple-900/30 hover:border hover:border-purple-500/20' ?>">
                    <i class="fa-solid fa-calendar-days text-sm w-4 <?= $isEvents ? 'text-white' : 'text-purple-400' ?>"></i>
                    <span>Events & Workspace</span>
                </a>
            </div>

            <!-- Section 2: Lifecycle & Volunteers -->
            <div class="space-y-1.5">
                <div class="px-3 text-[10px] font-black uppercase tracking-widest text-purple-300/60 font-mono mb-2">Lifecycle & Engagement</div>
                
                <a href="<?= BASE_URL ?>/admin/participants.php" 
                   class="flex items-center gap-3 px-4 py-3 rounded-xl text-xs font-bold transition-all <?= $isParticipants ? 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-lg shadow-purple-600/30 font-black border border-purple-400/30' : 'text-slate-300 hover:text-white hover:bg-purple-900/30 hover:border hover:border-purple-500/20' ?>">
                    <i class="fa-solid fa-users text-sm w-4 <?= $isParticipants ? 'text-white' : 'text-purple-400' ?>"></i>
                    <span>Participants & Waitlist</span>
                </a>

                <a href="<?= BASE_URL ?>/admin/results.php" 
                   class="flex items-center gap-3 px-4 py-3 rounded-xl text-xs font-bold transition-all <?= $isResults ? 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-lg shadow-purple-600/30 font-black border border-purple-400/30' : 'text-slate-300 hover:text-white hover:bg-purple-900/30 hover:border hover:border-purple-500/20' ?>">
                    <i class="fa-solid fa-trophy text-sm w-4 <?= $isResults ? 'text-white' : 'text-purple-400' ?>"></i>
                    <span>Multi-Round Results</span>
                </a>

                <a href="<?= BASE_URL ?>/admin/volunteers.php" 
                   class="flex items-center gap-3 px-4 py-3 rounded-xl text-xs font-bold transition-all <?= $isVolunteers ? 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-lg shadow-purple-600/30 font-black border border-purple-400/30' : 'text-slate-300 hover:text-white hover:bg-purple-900/30 hover:border hover:border-purple-500/20' ?>">
                    <i class="fa-solid fa-user-gear text-sm w-4 <?= $isVolunteers ? 'text-white' : 'text-purple-400' ?>"></i>
                    <span>Volunteer & OD Slips</span>
                </a>

                <a href="<?= BASE_URL ?>/admin/certificates.php" 
                   class="flex items-center gap-3 px-4 py-3 rounded-xl text-xs font-bold transition-all <?= $isCertificates ? 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-lg shadow-purple-600/30 font-black border border-purple-400/30' : 'text-slate-300 hover:text-white hover:bg-purple-900/30 hover:border hover:border-purple-500/20' ?>">
                    <i class="fa-solid fa-award text-sm w-4 <?= $isCertificates ? 'text-white' : 'text-purple-400' ?>"></i>
                    <span>Certificates</span>
                </a>
            </div>

            <!-- Section 3: Campus Support & Utilities -->
            <div class="space-y-1.5">
                <div class="px-3 text-[10px] font-black uppercase tracking-widest text-purple-300/60 font-mono mb-2">Campus Modules</div>
                
                <a href="<?= BASE_URL ?>/admin/clubs.php" 
                   class="flex items-center gap-3 px-4 py-3 rounded-xl text-xs font-bold transition-all <?= $isClubs ? 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-lg shadow-purple-600/30 font-black border border-purple-400/30' : 'text-slate-300 hover:text-white hover:bg-purple-900/30 hover:border hover:border-purple-500/20' ?>">
                    <i class="fa-solid fa-people-group text-sm w-4 <?= $isClubs ? 'text-white' : 'text-purple-400' ?>"></i>
                    <span>Clubs & Societies</span>
                </a>

                <a href="<?= BASE_URL ?>/admin/lost_found.php" 
                   class="flex items-center gap-3 px-4 py-3 rounded-xl text-xs font-bold transition-all <?= $isLostFound ? 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-lg shadow-purple-600/30 font-black border border-purple-400/30' : 'text-slate-300 hover:text-white hover:bg-purple-900/30 hover:border hover:border-purple-500/20' ?>">
                    <i class="fa-solid fa-box-open text-sm w-4 <?= $isLostFound ? 'text-white' : 'text-purple-400' ?>"></i>
                    <span>Lost & Found Items</span>
                </a>

                <a href="<?= BASE_URL ?>/admin/support.php" 
                   class="flex items-center gap-3 px-4 py-3 rounded-xl text-xs font-bold transition-all <?= $isSupport ? 'bg-gradient-to-r from-purple-600 to-indigo-600 text-white shadow-lg shadow-purple-600/30 font-black border border-purple-400/30' : 'text-slate-300 hover:text-white hover:bg-purple-900/30 hover:border hover:border-purple-500/20' ?>">
                    <i class="fa-solid fa-headset text-sm w-4 <?= $isSupport ? 'text-white' : 'text-purple-400' ?>"></i>
                    <span>Help & Support Tickets</span>
                </a>
            </div>

        </nav>
    </div>

    <!-- Admin Profile Quick Card -->
    <div class="pt-5 border-t border-purple-500/20 space-y-3">
        <div class="flex items-center justify-between pt-1">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-full bg-gradient-to-tr from-purple-600 via-indigo-600 to-violet-400 text-white font-black text-xs flex items-center justify-center shadow-md shadow-purple-500/30">
                    <?= strtoupper(substr($currentUser['full_name'] ?? 'A', 0, 1)) ?>
                </div>
                <div class="text-left">
                    <div class="text-xs font-bold text-white leading-tight truncate max-w-[120px]"><?= htmlspecialchars($currentUser['full_name'] ?? 'Admin') ?></div>
                    <div class="text-[10px] text-purple-300 font-mono uppercase font-semibold">Super Admin</div>
                </div>
            </div>
            <a href="<?= BASE_URL ?>/auth/logout.php?role=admin" title="Sign Out" class="p-2 rounded-lg text-slate-400 hover:text-rose-400 hover:bg-rose-500/10 transition-colors">
                <i class="fa-solid fa-right-from-bracket text-sm"></i>
            </a>
        </div>
    </div>
</aside>
