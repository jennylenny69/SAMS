// File: /assets/js/script.js
// SAMS - Main JavaScript

document.addEventListener('DOMContentLoaded', function () {

    // =========================================
    // SIDEBAR TOGGLE (mobile)
    // =========================================
    const menuBtn    = document.querySelector('.topbar-menu-btn');
    const sidebar    = document.querySelector('.sidebar');
    const overlay    = document.querySelector('.sidebar-overlay');

    if (menuBtn && sidebar) {
        menuBtn.addEventListener('click', () => {
            sidebar.classList.toggle('open');
            if (overlay) overlay.classList.toggle('active');
        });
        if (overlay) {
            overlay.addEventListener('click', () => {
                sidebar.classList.remove('open');
                overlay.classList.remove('active');
            });
        }
    }

    // =========================================
    // ACTIVE NAV LINK HIGHLIGHTING
    // =========================================
    const currentPath = window.location.pathname;
    document.querySelectorAll('.nav-link').forEach(link => {
        if (link.getAttribute('href') && currentPath.includes(link.getAttribute('href').split('/').pop().replace('.php', ''))) {
            link.classList.add('active');
        }
    });

    // =========================================
    // MODALS
    // =========================================
    function openModal(id) {
        const m = document.getElementById(id);
        if (m) m.classList.add('active');
    }
    function closeModal(id) {
        const m = document.getElementById(id);
        if (m) m.classList.remove('active');
    }
    window.openModal  = openModal;
    window.closeModal = closeModal;

    document.querySelectorAll('[data-modal]').forEach(btn => {
        btn.addEventListener('click', () => openModal(btn.dataset.modal));
    });
    document.querySelectorAll('.modal-close').forEach(btn => {
        btn.addEventListener('click', () => {
            const modal = btn.closest('.modal-overlay');
            if (modal) modal.classList.remove('active');
        });
    });
    document.querySelectorAll('.modal-overlay').forEach(overlay => {
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) overlay.classList.remove('active');
        });
    });

    // =========================================
    // TABLE SEARCH (client-side quick filter)
    // =========================================
    document.querySelectorAll('[data-search-table]').forEach(input => {
        const tableId = input.dataset.searchTable;
        const table   = document.getElementById(tableId);
        if (!table) return;
        input.addEventListener('input', function () {
            const q = this.value.toLowerCase();
            table.querySelectorAll('tbody tr').forEach(row => {
                row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
            });
        });
    });

    // =========================================
    // TABLE SORT
    // =========================================
    document.querySelectorAll('.table th[data-sort]').forEach(th => {
        th.style.cursor = 'pointer';
        th.addEventListener('click', function () {
            const table = this.closest('table');
            const col   = Array.from(this.parentElement.children).indexOf(this);
            const asc   = this.dataset.order !== 'asc';
            this.dataset.order = asc ? 'asc' : 'desc';
            const rows  = Array.from(table.querySelectorAll('tbody tr'));
            rows.sort((a, b) => {
                const aVal = a.cells[col]?.textContent.trim() || '';
                const bVal = b.cells[col]?.textContent.trim() || '';
                return asc ? aVal.localeCompare(bVal) : bVal.localeCompare(aVal);
            });
            const tbody = table.querySelector('tbody');
            rows.forEach(r => tbody.appendChild(r));
        });
    });

    // =========================================
    // CONFIRM DELETE / ACTIONS
    // =========================================
    document.querySelectorAll('[data-confirm]').forEach(el => {
        el.addEventListener('click', function (e) {
            if (!confirm(this.dataset.confirm || 'Are you sure you want to continue?')) {
                e.preventDefault();
            }
        });
    });

    // Generic form-submit confirm (data-confirm-submit on form)
    document.querySelectorAll('form[data-confirm-submit]').forEach(form => {
        form.addEventListener('submit', function(e) {
            if (!confirm(this.dataset.confirmSubmit || 'Are you sure?')) {
                e.preventDefault();
            }
        });
    });

    // =========================================
    // STAR RATINGS
    // =========================================
    document.querySelectorAll('.star-rating').forEach(container => {
        const stars  = container.querySelectorAll('.star');
        const input  = container.querySelector('input[type=hidden]');
        stars.forEach((star, i) => {
            star.addEventListener('click', () => {
                if (input) input.value = i + 1;
                stars.forEach((s, j) => s.classList.toggle('active', j <= i));
            });
            star.addEventListener('mouseenter', () => {
                stars.forEach((s, j) => s.classList.toggle('active', j <= i));
            });
        });
        container.addEventListener('mouseleave', () => {
            const val = parseInt(input?.value || 0);
            stars.forEach((s, j) => s.classList.toggle('active', j < val));
        });
    });

    // =========================================
    // AUTO-DISMISS ALERTS
    // =========================================
    document.querySelectorAll('.alert[data-autohide]').forEach(alert => {
        setTimeout(() => {
            alert.style.opacity = '0';
            alert.style.transition = 'opacity .5s';
            setTimeout(() => alert.remove(), 500);
        }, 4000);
    });

    // =========================================
    // TIME TRACKER (staff task timer)
    // =========================================
    const timerDisplay = document.getElementById('task-timer');
    if (timerDisplay) {
        const startTime = parseInt(timerDisplay.dataset.start || 0);
        if (startTime) {
            setInterval(() => {
                const elapsed = Math.floor(Date.now() / 1000) - startTime;
                const h = Math.floor(elapsed / 3600);
                const m = Math.floor((elapsed % 3600) / 60);
                const s = elapsed % 60;
                timerDisplay.textContent = `${String(h).padStart(2,'0')}:${String(m).padStart(2,'0')}:${String(s).padStart(2,'0')}`;
            }, 1000);
        }
    }

    // =========================================
    // IMAGE PREVIEW ON FILE INPUT
    // =========================================
    document.querySelectorAll('input[type=file][data-preview]').forEach(input => {
        input.addEventListener('change', function () {
            const preview = document.getElementById(this.dataset.preview);
            if (!preview || !this.files[0]) return;
            const reader = new FileReader();
            reader.onload = e => {
                preview.src = e.target.result;
                preview.style.display = 'block';
            };
            reader.readAsDataURL(this.files[0]);
        });
    });

    // =========================================
    // PRINT BUTTON
    // =========================================
    document.querySelectorAll('[data-print]').forEach(btn => {
        btn.addEventListener('click', () => window.print());
    });

    // =========================================
    // TOGGLE PASSWORD VISIBILITY
    // =========================================
    document.querySelectorAll('[data-toggle-password]').forEach(btn => {
        btn.addEventListener('click', function () {
            const target = document.getElementById(this.dataset.togglePassword);
            if (!target) return;
            target.type = target.type === 'password' ? 'text' : 'password';
            this.textContent = target.type === 'password' ? '👁' : '🙈';
        });
    });

    // =========================================
    // DYNAMIC FILTER FORM (auto-submit on change)
    // =========================================
    document.querySelectorAll('[data-auto-submit]').forEach(el => {
        el.addEventListener('change', function () {
            this.closest('form')?.submit();
        });
    });

    // =========================================
    // CHART.JS WRAPPERS (for admin reports)
    // =========================================
    // Charts are initialized inline per-page using data attributes
    window.initBarChart = function(canvasId, labels, data, label = 'Count') {
        const canvas = document.getElementById(canvasId);
        if (!canvas || typeof Chart === 'undefined') return;
        new Chart(canvas, {
            type: 'bar',
            data: {
                labels,
                datasets: [{
                    label,
                    data,
                    backgroundColor: 'rgba(26,86,219,0.7)',
                    borderRadius: 6,
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
            }
        });
    };

    window.initDoughnutChart = function(canvasId, labels, data) {
        const canvas = document.getElementById(canvasId);
        if (!canvas || typeof Chart === 'undefined') return;
        new Chart(canvas, {
            type: 'doughnut',
            data: {
                labels,
                datasets: [{
                    data,
                    backgroundColor: ['#1a56db','#16a34a','#d97706','#dc2626','#0891b2','#7c3aed'],
                    borderWidth: 2,
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { position: 'bottom' } }
            }
        });
    };

});
