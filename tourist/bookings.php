<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = requirePageRole(['CUSTOMER', 'ADMIN', 'MANAGER']);
$pageTitle = 'My Bookings - Tourist Portal';
$activeNav = 'tourist_bookings';

require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>My Taxi Bookings</h1>
        <p class="page-subtitle">Track your bookings, view status history, or cancel eligible bookings.</p>
    </div>
    <a href="/taxi_management_system/tourist/booking.php" class="btn btn-primary">New Booking</a>
</div>

<div id="bookingsAlert" class="alert"></div>

<div class="card">
    <div class="toolbar">
        <input type="text" id="searchInput" placeholder="Search reference, pickup, destination...">
        <select id="statusFilter">
            <option value="">All Statuses</option>
            <option value="PENDING">PENDING</option>
            <option value="CONFIRMED">CONFIRMED</option>
            <option value="IN_PROGRESS">IN_PROGRESS</option>
            <option value="COMPLETED">COMPLETED</option>
            <option value="CANCELLED">CANCELLED</option>
            <option value="REJECTED">REJECTED</option>
        </select>
        <button type="button" class="btn btn-primary" onclick="loadBookings(1)">Filter</button>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Service</th>
                    <th>Route</th>
                    <th>Pickup Time</th>
                    <th>Passengers</th>
                    <th>Est. Fare</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="bookingsBody"></tbody>
        </table>
    </div>

    <div class="pagination" id="paginationBar"></div>
</div>

<div class="card" id="detailsCard" style="display: none;">
    <div class="page-header" style="margin-bottom: 0.75rem;">
        <h2 id="detailsTitle">Booking Details</h2>
        <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('detailsCard').style.display='none'">Close</button>
    </div>
    <div id="detailsContent"></div>
</div>

<script>
async function loadBookings(page = 1) {
    clearAlert('bookingsAlert');
    const search = document.getElementById('searchInput').value.trim();
    const status = document.getElementById('statusFilter').value;

    const params = new URLSearchParams({ page: String(page), limit: '10' });
    if (search) params.set('search', search);
    if (status) params.set('status', status);

    try {
        const res = await apiFetch(`/api/bookings/index.php?${params.toString()}`);
        const { bookings, pagination } = res.data;
        const tbody = document.getElementById('bookingsBody');

        if (!bookings.length) {
            tbody.innerHTML = '<tr><td colspan="8">No bookings found.</td></tr>';
        } else {
            tbody.innerHTML = bookings.map(b => `
                <tr>
                    <td><strong>${escapeHtml(b.booking_reference)}</strong></td>
                    <td>${escapeHtml(b.service_name)}</td>
                    <td>${escapeHtml(b.pickup_location)} &rarr; ${escapeHtml(b.destination)}</td>
                    <td>${escapeHtml(b.pickup_datetime)}</td>
                    <td>${escapeHtml(b.passenger_count)}</td>
                    <td>$${Number(b.estimated_fare).toFixed(2)}</td>
                    <td>${statusBadge(b.booking_status)}</td>
                    <td class="actions-cell">
                        <button type="button" class="btn btn-secondary btn-sm" onclick="viewBooking(${Number(b.id)})">Details</button>
                        ${['PENDING', 'CONFIRMED'].includes(b.booking_status)
                            ? `<button type="button" class="btn btn-danger btn-sm" onclick="cancelBooking(${Number(b.id)})">Cancel</button>`
                            : ''}
                    </td>
                </tr>
            `).join('');
        }

        const totalPages = Math.max(1, pagination.total_pages || 1);
        document.getElementById('paginationBar').innerHTML = `
            <span>Page ${pagination.current_page} of ${totalPages} (${pagination.total_bookings} bookings)</span>
            <div class="actions-cell">
                <button type="button" class="btn btn-secondary btn-sm" ${pagination.current_page <= 1 ? 'disabled' : ''} onclick="loadBookings(${pagination.current_page - 1})">Previous</button>
                <button type="button" class="btn btn-secondary btn-sm" ${pagination.current_page >= totalPages ? 'disabled' : ''} onclick="loadBookings(${pagination.current_page + 1})">Next</button>
            </div>
        `;
    } catch (err) {
        showAlert('bookingsAlert', err.message, 'error');
    }
}

async function viewBooking(id) {
    try {
        const res = await apiFetch(`/api/bookings/show.php?id=${id}`);
        const { booking, status_history } = res.data;

        document.getElementById('detailsTitle').textContent = `Booking ${booking.booking_reference}`;
        document.getElementById('detailsContent').innerHTML = `
            <p style="margin-bottom: 0.75rem;">
                <strong>Service:</strong> ${escapeHtml(booking.service_name)} |
                <strong>Status:</strong> ${statusBadge(booking.booking_status)} |
                <strong>Fare:</strong> $${Number(booking.estimated_fare).toFixed(2)}<br>
                <strong>Vehicle:</strong> ${escapeHtml(booking.plate_number ? `${booking.plate_number} (${booking.vehicle_type || ''})` : 'Not assigned yet')} |
                <strong>Driver:</strong> ${escapeHtml(booking.driver_name || 'Not assigned yet')}
            </p>
            <h3>Status History</h3>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>Previous</th><th>New</th><th>Changed By</th><th>Changed At</th></tr>
                    </thead>
                    <tbody>
                        ${status_history.map(h => `
                            <tr>
                                <td>${escapeHtml(h.previous_status || '-')}</td>
                                <td>${statusBadge(h.new_status)}</td>
                                <td>${escapeHtml(h.changed_by_name || 'System')}</td>
                                <td>${escapeHtml(h.changed_at)}</td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            </div>
        `;
        document.getElementById('detailsCard').style.display = 'block';
    } catch (err) {
        showAlert('bookingsAlert', err.message, 'error');
    }
}

async function cancelBooking(id) {
    if (!confirm('Are you sure you want to cancel this booking?')) return;
    clearAlert('bookingsAlert');

    try {
        await apiFetch(`/api/bookings/cancel.php?id=${id}`, { method: 'PATCH' });
        showAlert('bookingsAlert', 'Booking cancelled successfully.', 'success');
        loadBookings(1);
    } catch (err) {
        showAlert('bookingsAlert', err.message, 'error');
    }
}

loadBookings(1);
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
