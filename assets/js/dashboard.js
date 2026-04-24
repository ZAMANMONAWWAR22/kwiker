/* ============================================================
   Kwiker Admin Dashboard – Chart.js Initialisation
   Data is passed from PHP via window.KWIKER_DATA
   ============================================================ */

'use strict';

// Chart.js global defaults
Chart.defaults.font.family = "'Inter', -apple-system, sans-serif";
Chart.defaults.font.size   = 12;
Chart.defaults.color       = '#64748b';

const D = window.KWIKER_DATA || {};

/* ---- helpers ---- */
const fmt = v => '₹' + Number(v).toLocaleString('en-IN');

function makeGradient(ctx, color1, color2) {
    const g = ctx.createLinearGradient(0, 0, 0, 260);
    g.addColorStop(0,   color1);
    g.addColorStop(1,   color2);
    return g;
}

/* ============================================================
   1. Bookings Trend  (line)
   ============================================================ */
(function () {
    const el = document.getElementById('bookingsTrendChart');
    if (!el) return;
    const ctx = el.getContext('2d');
    const grad = makeGradient(ctx, 'rgba(37,99,235,0.25)', 'rgba(37,99,235,0.01)');

    new Chart(ctx, {
        type: 'line',
        data: {
            labels:   D.trendLabels || [],
            datasets: [{
                label: 'Bookings',
                data:  D.trendData  || [],
                borderColor:     '#2563eb',
                backgroundColor: grad,
                borderWidth: 2.5,
                pointBackgroundColor: '#2563eb',
                pointRadius: 3,
                pointHoverRadius: 6,
                fill: true,
                tension: 0.4,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { legend: { display: false }, tooltip: {
                callbacks: { label: ctx => ' ' + ctx.parsed.y + ' bookings' }
            }},
            scales: {
                x: { grid: { display: false }, ticks: { maxTicksLimit: 8 } },
                y: { grid: { color: '#f1f5f9' }, beginAtZero: true, ticks: { stepSize: 100 } }
            }
        }
    });
})();

/* ============================================================
   2. Revenue Bar Chart
   ============================================================ */
(function () {
    const el = document.getElementById('revenueChart');
    if (!el) return;
    const ctx = el.getContext('2d');

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels:   D.revLabels || [],
            datasets: [{
                label: 'Revenue',
                data:  D.revData   || [],
                backgroundColor: '#2563eb',
                borderRadius:    5,
                borderSkipped:   false,
                hoverBackgroundColor: '#1d4ed8',
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { legend: { display: false }, tooltip: {
                callbacks: { label: ctx => ' ' + fmt(ctx.parsed.y) }
            }},
            scales: {
                x: { grid: { display: false } },
                y: { grid: { color: '#f1f5f9' }, beginAtZero: true,
                     ticks: { callback: v => '₹' + (v >= 1000 ? (v/1000)+'K' : v) } }
            }
        }
    });
})();

/* ============================================================
   3. Payment Mode Donut
   ============================================================ */
(function () {
    const el = document.getElementById('paymentModeChart');
    if (!el) return;
    const ctx = el.getContext('2d');

    new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels:   ['UPI', 'Cash', 'Card'],
            datasets: [{
                data:            D.paymentData || [60, 30, 10],
                backgroundColor: ['#2563eb', '#22c55e', '#f97316'],
                borderWidth: 3,
                borderColor: '#ffffff',
                hoverOffset: 6,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            cutout: '72%',
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: ctx => ' ' + ctx.label + ': ' + ctx.parsed + '%' } }
            }
        }
    });
})();

/* ============================================================
   4. Service Category Donut
   ============================================================ */
(function () {
    const el = document.getElementById('categoryChart');
    if (!el) return;
    const ctx = el.getContext('2d');

    new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels:   D.catLabels || [],
            datasets: [{
                data:            D.catData || [],
                backgroundColor: ['#2563eb','#22c55e','#f97316','#8b5cf6','#06b6d4','#ef4444'],
                borderWidth: 3,
                borderColor: '#ffffff',
                hoverOffset: 6,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            cutout: '72%',
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: ctx => ' ' + ctx.label + ': ' + ctx.parsed + '%' } }
            }
        }
    });
})();

/* ============================================================
   5. Booking Status Donut
   ============================================================ */
(function () {
    const el = document.getElementById('statusChart');
    if (!el) return;
    const ctx = el.getContext('2d');

    new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels:   ['Completed', 'Pending', 'Cancelled'],
            datasets: [{
                data:            D.statusData || [72, 18, 10],
                backgroundColor: ['#22c55e', '#f97316', '#ef4444'],
                borderWidth: 3,
                borderColor: '#ffffff',
                hoverOffset: 6,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            cutout: '72%',
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: ctx => ' ' + ctx.label + ': ' + ctx.parsed + '%' } }
            }
        }
    });
})();

/* ============================================================
   6. User Overview Bar
   ============================================================ */
(function () {
    const el = document.getElementById('userChart');
    if (!el) return;
    const ctx = el.getContext('2d');

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels:   D.userLabels || [],
            datasets: [{
                label: 'New Users',
                data:  D.userData  || [],
                backgroundColor: '#22c55e',
                borderRadius:    4,
                hoverBackgroundColor: '#16a34a',
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { legend: { display: false } },
            scales: {
                x: { grid: { display: false }, ticks: { maxTicksLimit: 8 } },
                y: { grid: { color: '#f1f5f9' }, beginAtZero: true }
            }
        }
    });
})();

/* ============================================================
   7. Earnings Area Chart
   ============================================================ */
(function () {
    const el = document.getElementById('earningsChart');
    if (!el) return;
    const ctx = el.getContext('2d');
    const grad = makeGradient(ctx, 'rgba(139,92,246,0.3)', 'rgba(139,92,246,0.02)');

    new Chart(ctx, {
        type: 'line',
        data: {
            labels:   D.earnLabels || [],
            datasets: [{
                label: 'Earnings',
                data:  D.earnData  || [],
                borderColor:     '#8b5cf6',
                backgroundColor: grad,
                borderWidth: 2.5,
                pointBackgroundColor: '#8b5cf6',
                pointRadius: 3,
                pointHoverRadius: 6,
                fill: true,
                tension: 0.45,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: { legend: { display: false }, tooltip: {
                callbacks: { label: ctx => ' ' + fmt(ctx.parsed.y) }
            }},
            scales: {
                x: { grid: { display: false }, ticks: { maxTicksLimit: 8 } },
                y: { grid: { color: '#f1f5f9' }, beginAtZero: true,
                     ticks: { callback: v => '₹' + (v >= 1000 ? (v/1000)+'K' : v) } }
            }
        }
    });
})();

/* ============================================================
   Sidebar toggle (mobile)
   ============================================================ */
(function () {
    const hamburger = document.getElementById('hamburger');
    const sidebar   = document.getElementById('sidebar');
    const overlay   = document.getElementById('sidebarOverlay');

    function open()  { sidebar.classList.add('open'); overlay.classList.add('active'); document.body.style.overflow = 'hidden'; }
    function close() { sidebar.classList.remove('open'); overlay.classList.remove('active'); document.body.style.overflow = ''; }

    if (hamburger) hamburger.addEventListener('click', open);
    if (overlay)   overlay.addEventListener('click', close);
})();

/* ============================================================
   Animate city bars on load
   ============================================================ */
window.addEventListener('load', () => {
    document.querySelectorAll('.city-bar').forEach(bar => {
        const w = bar.dataset.width;
        bar.style.width = w + '%';
    });
});
