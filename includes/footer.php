        </main>

        <!-- Luxe Footer -->
        <footer class="mt-auto border-t border-white/[0.08] py-6 px-6 sm:px-10 text-center text-xs text-slate-400">
            <div class="flex flex-col sm:flex-row items-center justify-between gap-3 max-w-7xl mx-auto">
                <div class="font-bold text-slate-300">CampusPulse &bull; Campus Events & Activities Portal</div>
                <div class="text-cyan-400 font-mono text-[11px] tracking-wide">Discover. Participate. Connect.</div>
                <div class="text-slate-500">&copy; 2026 CampusPulse</div>
            </div>
        </footer>

    </div>

    <!-- Mobile Drawer & Notification Dropdown Scripts -->
    <script>
        // Mobile sidebar toggle
        const mobileToggle = document.getElementById('mobileMenuToggle');
        const mainSidebar  = document.getElementById('mainSidebar');
        if (mobileToggle && mainSidebar) {
            mobileToggle.addEventListener('click', () => {
                mainSidebar.classList.toggle('-translate-x-full');
            });
        }

        // Notification dropdown toggle
        const notifBtn      = document.getElementById('notifDropdownBtn');
        const notifDropdown = document.getElementById('notifDropdown');
        if (notifBtn && notifDropdown) {
            notifBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                notifDropdown.classList.toggle('hidden');
            });

            document.addEventListener('click', (e) => {
                if (!notifDropdown.contains(e.target) && !notifBtn.contains(e.target)) {
                    notifDropdown.classList.add('hidden');
                }
            });
        }
    </script>
</body>
</html>
