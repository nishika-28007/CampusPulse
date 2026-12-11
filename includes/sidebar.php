<?php
$currentPage = basename($_SERVER['PHP_SELF']);
$initials = strtoupper(substr($currentUser['full_name'], 0, 2));
?>
<!-- Full-Height Fixed Left Sidebar (w-72 / 288px width) -->
<aside id="mainSidebar" class="w-72 bg-[#070b16] border-r border-white/[0.08] h-screen fixed top-0 left-0 flex flex-col justify-between p-6 z-50 transition-all duration-300 shadow-2xl">
    
    <!-- Top: Brand Logo & Navigation -->
    <div class="space-y-8">
        
        <!-- Brand Header -->
        <div class="flex items-center justify-between px-2 gap-2">
            <a href="<?= BASE_URL ?>/student/overview.php" class="flex items-center gap-3 group min-w-0">
                <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-cyan-400 via-indigo-600 to-purple-600 flex items-center justify-center text-white text-lg shadow-xl shadow-cyan-500/25 group-hover:scale-105 transition-transform border border-white/20 shrink-0">
                    <i class="fa-solid fa-graduation-cap"></i>
                </div>
                <div class="truncate">
                    <span class="text-lg font-black text-white leading-none block tracking-tight">CampusPulse</span>
                    <span class="text-[10px] font-extrabold text-cyan-400 tracking-wider uppercase mt-1 block">Student Portal</span>
                </div>
            </a>
        </div>

        <!-- Main Nav Section -->
        <div class="space-y-3">
            <p class="px-3 text-[11px] font-black text-slate-400 uppercase tracking-widest">Main Navigation</p>

            <nav class="space-y-2">
                
                <!-- 1. Overview -->
                <a href="<?= BASE_URL ?>/student/overview.php" 
                   class="flex items-center gap-4 px-4 py-3.5 rounded-2xl text-sm font-extrabold transition-all duration-200 <?= ($currentPage === 'overview.php') ? 'nav-item-active' : 'nav-item-inactive' ?>">
                    <i class="fa-solid fa-table-cells-large text-base w-6 text-center <?= ($currentPage === 'overview.php') ? 'text-cyan-400' : 'text-slate-400' ?>"></i>
                    <span>Overview</span>
                </a>

                <!-- 2. Events & Activities -->
                <a href="<?= BASE_URL ?>/student/events.php" 
                   class="flex items-center justify-between px-4 py-3.5 rounded-2xl text-sm font-extrabold transition-all duration-200 <?= ($currentPage === 'events.php' || $currentPage === 'event_detail.php') ? 'nav-item-active' : 'nav-item-inactive' ?>">
                    <div class="flex items-center gap-4">
                        <i class="fa-regular fa-calendar-days text-base w-6 text-center <?= ($currentPage === 'events.php' || $currentPage === 'event_detail.php') ? 'text-cyan-400' : 'text-slate-400' ?>"></i>
                        <span>Events</span>
                    </div>
                    <span class="px-2.5 py-0.5 text-[10px] rounded-full uppercase tracking-wider font-black <?= ($currentPage === 'events.php' || $currentPage === 'event_detail.php') ? 'bg-cyan-500/20 text-cyan-300 border border-cyan-400/40' : 'bg-white/5 text-slate-400' ?>">Core</span>
                </a>

                <!-- 3. Clubs & Chapters -->
                <a href="<?= BASE_URL ?>/student/clubs.php" 
                   class="flex items-center gap-4 px-4 py-3.5 rounded-2xl text-sm font-extrabold transition-all duration-200 <?= ($currentPage === 'clubs.php') ? 'nav-item-active' : 'nav-item-inactive' ?>">
                    <i class="fa-solid fa-people-roof text-base w-6 text-center <?= ($currentPage === 'clubs.php') ? 'text-cyan-400' : 'text-slate-400' ?>"></i>
                    <span>Clubs & Chapters</span>
                </a>

                <!-- 4. Volunteer & OD -->
                <a href="<?= BASE_URL ?>/student/volunteer_od.php" 
                   class="flex items-center justify-between px-4 py-3.5 rounded-2xl text-sm font-extrabold transition-all duration-200 <?= ($currentPage === 'volunteer_od.php') ? 'nav-item-active' : 'nav-item-inactive' ?>">
                    <div class="flex items-center gap-4">
                        <i class="fa-solid fa-handshake-angle text-base w-6 text-center <?= ($currentPage === 'volunteer_od.php') ? 'text-cyan-400' : 'text-slate-400' ?>"></i>
                        <span>Volunteer & OD</span>
                    </div>
                    <span class="px-2.5 py-0.5 text-[10px] rounded-full font-black <?= ($currentPage === 'volunteer_od.php') ? 'bg-cyan-500/20 text-cyan-300 border border-cyan-400/40' : 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20' ?>">OD Slip</span>
                </a>

                <!-- 5. Lost & Found (New Interactive Module) -->
                <a href="<?= BASE_URL ?>/student/lost_found.php" 
                   class="flex items-center justify-between px-4 py-3.5 rounded-2xl text-sm font-extrabold transition-all duration-200 <?= ($currentPage === 'lost_found.php') ? 'nav-item-active' : 'nav-item-inactive' ?>">
                    <div class="flex items-center gap-4">
                        <i class="fa-solid fa-boxes-packing text-base w-6 text-center <?= ($currentPage === 'lost_found.php') ? 'text-cyan-400' : 'text-slate-400' ?>"></i>
                        <span>Lost & Found</span>
                    </div>
                    <span class="px-2.5 py-0.5 text-[10px] rounded-full font-black <?= ($currentPage === 'lost_found.php') ? 'bg-cyan-500/20 text-cyan-300 border border-cyan-400/40' : 'bg-amber-500/10 text-amber-300 border border-amber-500/20' ?>">Resolver</span>
                </a>

                <!-- 6. Help & Support -->
                <a href="<?= BASE_URL ?>/student/support.php" 
                   class="flex items-center gap-4 px-4 py-3.5 rounded-2xl text-sm font-extrabold transition-all duration-200 <?= ($currentPage === 'support.php') ? 'nav-item-active' : 'nav-item-inactive' ?>">
                    <i class="fa-regular fa-circle-question text-base w-6 text-center <?= ($currentPage === 'support.php') ? 'text-cyan-400' : 'text-slate-400' ?>"></i>
                    <span>Help & Support</span>
                </a>

            </nav>
        </div>

    </div>

    <!-- Bottom: User Profile Card (Reference UI Style) -->
    <div class="pt-4 border-t border-white/[0.08] flex items-center justify-between gap-3 bg-[#0d1426]/70 p-4 rounded-2xl border border-white/[0.06]">
        <div class="flex items-center gap-3 overflow-hidden">
            <div class="w-11 h-11 rounded-2xl bg-gradient-to-tr from-cyan-400 to-indigo-600 text-slate-950 font-black flex items-center justify-center text-sm shadow-md shrink-0 border border-white/20">
                <?= $initials ?>
            </div>
            <div class="truncate">
                <p class="text-sm font-black text-white truncate leading-tight"><?= htmlspecialchars($currentUser['full_name']) ?></p>
                <p class="text-xs text-slate-400 truncate mt-0.5 font-mono"><?= htmlspecialchars($currentUser['roll_number'] ?? 'Student') ?></p>
            </div>
        </div>
        <a href="<?= BASE_URL ?>/auth/logout.php?role=student" title="Sign out" class="text-slate-400 hover:text-rose-400 p-2.5 rounded-xl hover:bg-rose-500/10 transition-colors shrink-0">
            <i class="fa-solid fa-arrow-right-from-bracket text-sm"></i>
        </a>
    </div>

</aside>
