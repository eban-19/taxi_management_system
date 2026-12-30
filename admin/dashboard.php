<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = requirePageRole(['ADMIN', 'MANAGER']);
$pageTitle = 'Admin Dashboard - Taxi Service Management System';
$activeNav = 'dashboard';

require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>Dashboard</h1>
        <p class="page-subtitle">Live fleet, booking, and visitor overview.</p>
    </div>
    <div class="actions-cell">
        <a href="/taxi_management_system/admin/bookings.php" class="btn btn-primary btn-sm">Manage Bookings</a>
        <a href="/taxi_management_system/admin/services.php" class="btn btn-secondary btn-sm">Manage Services</a>
    </div>
</div>

<div id="dashAlert" class="alert"></div>

<div class="grid grid-4" id="summaryCards"></div>

<div class="grid grid-2" style="margin-top: 1.25rem;">
    <div class="card">
        <h2>Bookings by Status</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Status</th><th>Count</th></tr></thead>
                <tbody id="bookingStatusBody"></tbody>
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
async function loadDashboard() {
    try {
        const res = await apiFetch('/api/admin/statistics.php');
        const { visitors, bookings, fleet } = res.data;

        document.getElementById('summaryCards').innerHTML = `
            <div class="stat-card">
                <div class="stat-label">Active Taxi Services</div>
                <div class="stat-value">${fleet.active_services} / ${fleet.total_services}</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Available Vehicles</div>
                <div class="stat-value">${fleet.available_vehicles} / ${fleet.total_vehicles}</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Available Drivers</div>
                <div class="stat-value">${fleet.available_drivers} / ${fleet.total_drivers}</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Completed Revenue</div>
                <div class="stat-value">$${Number(bookings.completed_revenue).toFixed(2)}</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Total Bookings</div>
                <div class="stat-value">${bookings.total_bookings}</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Pending Bookings</div>
                <div class="stat-value">${bookings.by_status.PENDING}</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Total Page Visits</div>
                <div class="stat-value">${visitors.total_visits}</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Visits Today</div>
                <div class="stat-value">${visitors.visits_today}</div>
            </div>
        `;

        document.getElementById('bookingStatusBody').innerHTML = Object.entries(bookings.by_status)
            .map(([status, count]) => `<tr><td>${statusBadge(status)}</td><td>${count}</td></tr>`)
            .join('');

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
        showAlert('dashAlert', err.message, 'error');
    }
}

loadDashboard();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
