        </main>

        <!-- Admin Footer -->
        <footer class="bg-[#070b16]/60 border-t border-white/[0.08] py-5 px-6 sm:px-12 text-center text-xs text-slate-400 font-sans">
            <div class="flex flex-col sm:flex-row items-center justify-between gap-2 max-w-7xl mx-auto">
                <div class="font-bold text-slate-300">CampusPulse &bull; Campus Events & Activities Portal</div>
                <div class="text-purple-400 font-mono text-[11px] tracking-wide">Admin Operations Control Center</div>
                <div class="text-slate-500">&copy; 2026 CampusPulse</div>
            </div>
        </footer>

    </div>

    <!-- Universal Admin Table Pagination Engine -->
    <script>
    (function() {
        function initAdminPagination() {
            const tableCards = document.querySelectorAll('.admin-table-card, .admin-grid-card');
            
            tableCards.forEach(function(card) {
                const table = card.querySelector('table.admin-table, table');
                const footer = card.querySelector('.admin-table-footer-bar');
                if (!table || !footer) return;

                const tbody = table.querySelector('tbody');
                if (!tbody) return;

                // Page size: strictly default to 8 records per page
                let pageSize = parseInt(card.dataset.pageSize || table.dataset.pageSize || 8, 10);
                if (isNaN(pageSize) || pageSize < 1) pageSize = 8;

                const urlParams = new URLSearchParams(window.location.search);
                const initialPage = parseInt(urlParams.get('page') || '1', 10);
                let currentPage = (!isNaN(initialPage) && initialPage >= 1) ? initialPage : 1;

                function getAllDataRows() {
                    return Array.from(tbody.querySelectorAll('tr')).filter(function(tr) {
                        return !tr.querySelector('td[colspan]');
                    });
                }

                function getVisibleFilterRows() {
                    return getAllDataRows().filter(function(row) {
                        return row.getAttribute('data-search-hidden') !== 'true';
                    });
                }

                function updateFooterRange(start, end, total) {
                    const textDiv = footer.querySelector('div:first-child');
                    if (!textDiv) return;

                    let unit = 'entries';
                    const orig = textDiv.textContent || '';
                    if (/duty entries/i.test(orig)) unit = 'duty entries';
                    else if (/items/i.test(orig)) unit = 'items';
                    else if (/credentials/i.test(orig)) unit = 'credentials';
                    else if (/events/i.test(orig)) unit = 'events';
                    else if (/clubs/i.test(orig)) unit = 'clubs';
                    else if (/registrations/i.test(orig)) unit = 'registrations';
                    else if (/volunteers/i.test(orig)) unit = 'volunteers';
                    else if (/candidates/i.test(orig)) unit = 'candidates';
                    else if (/participants/i.test(orig)) unit = 'participants';

                    textDiv.innerHTML = `Showing <strong class="text-white font-bold">${total === 0 ? 0 : start}</strong> to <strong class="text-white font-bold">${end}</strong> of <strong class="text-purple-300 font-bold">${total}</strong> ${unit}`;
                }

                function renderButtons(totalRecords, totalPages) {
                    let btnContainer = footer.querySelector('.admin-pagination-container') || footer.querySelector('.flex.items-center.gap-1\.5') || footer.querySelector('div:last-child');
                    if (!btnContainer) return;

                    btnContainer.innerHTML = '';

                    // Previous Button (‹)
                    const prevBtn = document.createElement('button');
                    prevBtn.type = 'button';
                    prevBtn.className = 'admin-pagination-btn';
                    prevBtn.title = 'Previous Page';
                    prevBtn.setAttribute('aria-label', 'Previous Page');
                    prevBtn.innerHTML = '&lsaquo;';
                    if (currentPage <= 1 || totalPages <= 1) {
                        prevBtn.disabled = true;
                        prevBtn.classList.add('disabled');
                    } else {
                        prevBtn.addEventListener('click', function(e) {
                            e.preventDefault();
                            if (currentPage > 1) {
                                goToPage(currentPage - 1);
                            }
                        });
                    }
                    btnContainer.appendChild(prevBtn);

                    // Page Numbers
                    if (totalPages <= 1) {
                        const singleBtn = document.createElement('button');
                        singleBtn.type = 'button';
                        singleBtn.className = 'admin-pagination-btn active';
                        singleBtn.textContent = '1';
                        singleBtn.title = 'Page 1';
                        singleBtn.setAttribute('aria-label', 'Page 1');
                        if (totalRecords === 0) singleBtn.disabled = true;
                        btnContainer.appendChild(singleBtn);

                        const page2Btn = document.createElement('button');
                        page2Btn.type = 'button';
                        page2Btn.className = 'admin-pagination-btn disabled';
                        page2Btn.textContent = '2';
                        page2Btn.title = 'Page 2';
                        page2Btn.setAttribute('aria-label', 'Page 2');
                        page2Btn.disabled = true;
                        btnContainer.appendChild(page2Btn);
                    } else {
                        let pageList = [];
                        if (totalPages <= 7) {
                            for (let i = 1; i <= totalPages; i++) pageList.push(i);
                        } else {
                            pageList.push(1);
                            let left = Math.max(2, currentPage - 1);
                            let right = Math.min(totalPages - 1, currentPage + 1);
                            if (left > 2) pageList.push('...');
                            for (let i = left; i <= right; i++) pageList.push(i);
                            if (right < totalPages - 1) pageList.push('...');
                            pageList.push(totalPages);
                        }

                        pageList.forEach(function(item) {
                            if (item === '...') {
                                const span = document.createElement('span');
                                span.className = 'px-1 text-slate-500 font-bold text-xs select-none';
                                span.textContent = '...';
                                btnContainer.appendChild(span);
                            } else {
                                const numBtn = document.createElement('button');
                                numBtn.type = 'button';
                                numBtn.className = 'admin-pagination-btn' + (item === currentPage ? ' active' : '');
                                numBtn.textContent = String(item);
                                numBtn.title = 'Page ' + item;
                                numBtn.setAttribute('aria-label', 'Page ' + item);
                                if (item === currentPage) {
                                    numBtn.setAttribute('aria-current', 'page');
                                } else {
                                    numBtn.addEventListener('click', function(e) {
                                        e.preventDefault();
                                        goToPage(item);
                                    });
                                }
                                btnContainer.appendChild(numBtn);
                            }
                        });
                    }

                    // Next Button (›)
                    const nextBtn = document.createElement('button');
                    nextBtn.type = 'button';
                    nextBtn.className = 'admin-pagination-btn';
                    nextBtn.title = 'Next Page';
                    nextBtn.setAttribute('aria-label', 'Next Page');
                    nextBtn.innerHTML = '&rsaquo;';
                    if (currentPage >= totalPages || totalPages <= 1) {
                        nextBtn.disabled = true;
                        nextBtn.classList.add('disabled');
                    } else {
                        nextBtn.addEventListener('click', function(e) {
                            e.preventDefault();
                            if (currentPage < totalPages) {
                                goToPage(currentPage + 1);
                            }
                        });
                    }
                    btnContainer.appendChild(nextBtn);
                }

                function goToPage(page) {
                    const visibleRows = getVisibleFilterRows();
                    const total = visibleRows.length;
                    const totalPages = Math.max(1, Math.ceil(total / pageSize));

                    if (page < 1) page = 1;
                    if (page > totalPages) page = totalPages;
                    currentPage = page;

                    const start = (currentPage - 1) * pageSize;
                    const end = Math.min(start + pageSize, total);

                    getAllDataRows().forEach(function(r) {
                        r.style.display = 'none';
                    });

                    // Check if table has a # index column
                    const firstTh = table.querySelector('thead th:first-child');
                    const hasIndexCol = firstTh && firstTh.textContent.trim().startsWith('#');

                    for (let i = start; i < end; i++) {
                        if (visibleRows[i]) {
                            visibleRows[i].style.display = '';
                            if (hasIndexCol) {
                                const firstTd = visibleRows[i].querySelector('td:first-child');
                                if (firstTd && (/^\d+$/.test(String(firstTd.textContent).trim()) || firstTd.classList.contains('font-mono'))) {
                                    firstTd.textContent = String(i + 1);
                                }
                            }
                        }
                    }

                    updateFooterRange(total === 0 ? 0 : (start + 1), end, total);
                    renderButtons(total, totalPages);

                    if (window.history && window.history.replaceState) {
                        const u = new URL(window.location.href);
                        if (currentPage > 1) {
                            u.searchParams.set('page', currentPage);
                        } else {
                            u.searchParams.delete('page');
                        }
                        window.history.replaceState({}, '', u.toString());
                    }
                }

                // Attach controller to the card element
                card._paginationCtrl = {
                    goToPage: goToPage,
                    reset: function() { goToPage(1); },
                    setPageSize: function(sz) { pageSize = sz; goToPage(1); },
                    getCurrentPage: function() { return currentPage; }
                };

                // Perform initial render
                goToPage(currentPage);
            });
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initAdminPagination);
        } else {
            initAdminPagination();
        }
    })();
    </script>
</body>
</html>
