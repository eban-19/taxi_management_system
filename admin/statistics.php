<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = requirePageRole(['ADMIN', 'MANAGER']);
$pageTitle = 'Visitor & System Statistics - Admin';
$activeNav = 'statistics';

require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>Visitor &amp; Booking Statistics</h1>
        <p class="page-subtitle">Page-view analytics (deduplicated per session) and booking performance.</p>
    </div>
    <button type="button" class="btn btn-secondary btn-sm" onclick="loadStatistics()">Refresh</button>
</div>

<div id="statsAlert" class="alert"></div>

<div class="grid grid-4" id="visitorCards"></div>

<div class="grid grid-2" style="margin-top: 1.25rem;">
    <div class="card">
        <h2>Daily Visits (Last 14 Days)</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Visits</th><th>Unique Sessions</th></tr></thead>
                <tbody id="dailyVisitsBody"></tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <h2>Top Visited Pages</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Page Path</th><th>Visits</th><th>Unique Sessions</th></tr></thead>
                <tbody id="topPagesBody"></tbody>
            </table>
        </div>
    </div>
</div>

<script>
async function loadStatistics() {
    clearAlert('statsAlert');
    try {
        const res = await apiFetch('/api/admin/statistics.php');
        const { visitors, bookings } = res.data;

        document.getElementById('visitorCards').innerHTML = `
            <div class="stat-card"><div class="stat-label">Total Page Visits</div><div class="stat-value">${visitors.total_visits}</div></div>
            <div class="stat-card"><div class="stat-label">Unique Sessions</div><div class="stat-value">${visitors.unique_sessions}</div></div>
            <div class="stat-card"><div class="stat-label">Visits Today</div><div class="stat-value">${visitors.visits_today}</div></div>
            <div class="stat-card"><div class="stat-label">Visits (Last 7 Days)</div><div class="stat-value">${visitors.visits_last_7_days}</div></div>
        `;

        document.getElementById('dailyVisitsBody').innerHTML = visitors.daily_visits.length
            ? visitors.daily_visits.map(d => `
                <tr>
                    <td>${escapeHtml(d.visit_date)}</td>
                    <td>${escapeHtml(d.visit_count)}</td>
                    <td>${escapeHtml(d.unique_visitors)}</td>
                </tr>
            `).join('')
            : '<tr><td colspan="3">No daily visit records yet.</td></tr>';

        document.getElementById('topPagesBody').innerHTML = visitors.top_pages.length
            ? visitors.top_pages.map(p => `
                <tr>
                    <td>${escapeHtml(p.page_path)}</td>
                    <td>${escapeHtml(p.visit_count)}</td>
                    <td>${escapeHtml(p.unique_visitors)}</td>
                </tr>
            `).join('')
            : '<tr><td colspan="3">No page visits recorded yet.</td></tr>';
    } catch (err) {
        showAlert('statsAlert', err.message, 'error');
    }
}

loadStatistics();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
