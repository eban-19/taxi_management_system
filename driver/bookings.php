<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = requirePageRole(['DRIVER']);
$pageTitle = 'Assigned Bookings - Driver';
$activeNav = 'driver_bookings';

require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>Assigned Bookings</h1>
        <p class="page-subtitle">Manage trips assigned to you and update trip progress.</p>
    </div>
</div>

<div id="driverBookingsAlert" class="alert"></div>

<div class="card">
    <div class="toolbar">
        <select id="statusFilter">
            <option value="">All Statuses</option>
            <option value="CONFIRMED">CONFIRMED</option>
            <option value="IN_PROGRESS">IN_PROGRESS</option>
            <option value="COMPLETED">COMPLETED</option>
            <option value="CANCELLED">CANCELLED</option>
        </select>
        <button type="button" class="btn btn-primary" onclick="loadBookings(1)">Filter</button>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Service</th>
                    <th>Customer</th>
                    <th>Route</th>
                    <th>Pickup Time</th>
                    <th>Passengers</th>
                    <th>Vehicle</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody id="bookingsBody"></tbody>
        </table>
    </div>
    <div class="pagination" id="paginationBar"></div>
</div>

<script>
async function loadBookings(page = 1) {
    clearAlert('driverBookingsAlert');
    const params = new URLSearchParams({ page: String(page), limit: '10' });
    const status = document.getElementById('statusFilter').value;
    if (status) params.set('status', status);

    try {
        const res = await apiFetch(`/api/driver/bookings.php?${params.toString()}`);
        const { bookings, pagination } = res.data;

        document.getElementById('bookingsBody').innerHTML = bookings.length ? bookings.map(b => {
            let actionHtml = '<span class="page-subtitle">No action</span>';
            if (b.booking_status === 'CONFIRMED') {
                actionHtml = `<button type="button" class="btn btn-primary btn-sm" onclick="updateStatus(${Number(b.id)}, 'IN_PROGRESS')">Start Trip</button>`;
            } else if (b.booking_status === 'IN_PROGRESS') {
                actionHtml = `<button type="button" class="btn btn-success btn-sm" onclick="updateStatus(${Number(b.id)}, 'COMPLETED')">Complete Trip</button>`;
            }

            return `
                <tr>
                    <td><strong>${escapeHtml(b.booking_reference)}</strong></td>
                    <td>${escapeHtml(b.service_name)}</td>
                    <td>${escapeHtml(b.customer_name)}<br><span class="page-subtitle">${escapeHtml(b.customer_phone || '')}</span></td>
                    <td>${escapeHtml(b.pickup_location)} &rarr; ${escapeHtml(b.destination)}</td>
                    <td>${escapeHtml(b.pickup_datetime)}</td>
                    <td>${escapeHtml(b.passenger_count)}</td>
                    <td>${escapeHtml(b.plate_number || '-')}</td>
                    <td>${statusBadge(b.booking_status)}</td>
                    <td>${actionHtml}</td>
                </tr>
            `;
        }).join('') : '<tr><td colspan="9">No assigned bookings found.</td></tr>';

        const totalPages = Math.max(1, pagination.total_pages || 1);
        document.getElementById('paginationBar').innerHTML = `
            <span>Page ${pagination.current_page} of ${totalPages} (${pagination.total_bookings} bookings)</span>
            <div class="actions-cell">
                <button type="button" class="btn btn-secondary btn-sm" ${pagination.current_page <= 1 ? 'disabled' : ''} onclick="loadBookings(${pagination.current_page - 1})">Previous</button>
                <button type="button" class="btn btn-secondary btn-sm" ${pagination.current_page >= totalPages ? 'disabled' : ''} onclick="loadBookings(${pagination.current_page + 1})">Next</button>
            </div>
        `;
    } catch (err) {
        showAlert('driverBookingsAlert', err.message, 'error');
    }
}

async function updateStatus(id, status) {
    clearAlert('driverBookingsAlert');
    try {
        await apiFetch(`/api/driver/booking-status.php?id=${id}`, {
            method: 'PATCH',
            body: JSON.stringify({ status })
        });
        showAlert('driverBookingsAlert', `Trip status updated to ${status}.`, 'success');
        loadBookings(1);
    } catch (err) {
        showAlert('driverBookingsAlert', err.message, 'error');
    }
}

loadBookings(1);
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
