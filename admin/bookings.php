<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = requirePageRole(['ADMIN', 'MANAGER']);
$pageTitle = 'Manage Bookings - Admin';
$activeNav = 'bookings';

require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>Booking Management</h1>
        <p class="page-subtitle">Assign vehicles and drivers, confirm or reject bookings, and update trip status.</p>
    </div>
</div>

<div id="bookingsAlert" class="alert"></div>

<div class="card" id="assignCard" style="display: none;">
    <h2 id="assignTitle">Assign Vehicle &amp; Driver</h2>
    <form id="assignForm" class="form-grid form-grid-2">
        <input type="hidden" id="assign_booking_id">
        <div class="form-group">
            <label for="assign_vehicle_id">Vehicle</label>
            <select id="assign_vehicle_id" required></select>
        </div>
        <div class="form-group">
            <label for="assign_driver_id">Driver</label>
            <select id="assign_driver_id" required></select>
        </div>
        <div class="actions-cell">
            <button type="submit" class="btn btn-primary">Assign Resources</button>
            <button type="button" class="btn btn-secondary" onclick="document.getElementById('assignCard').style.display='none'">Cancel</button>
        </div>
    </form>
</div>

<div class="card">
    <div class="toolbar">
        <input type="text" id="searchInput" placeholder="Search reference, customer, location...">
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
                    <th>Customer</th>
                    <th>Service</th>
                    <th>Pickup &rarr; Dest</th>
                    <th>Pickup Time</th>
                    <th>Pax / Fare</th>
                    <th>Assigned</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="bookingsBody"></tbody>
        </table>
    </div>
    <div class="pagination" id="paginationBar"></div>
</div>

<div class="card" id="historyCard" style="display: none;">
    <div class="page-header" style="margin-bottom: 0.75rem;">
        <h2 id="historyTitle">Booking History</h2>
        <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('historyCard').style.display='none'">Close</button>
    </div>
    <div id="historyContent"></div>
</div>

<script>
const transitionsMap = {
    PENDING: ['CONFIRMED', 'REJECTED', 'CANCELLED'],
    CONFIRMED: ['IN_PROGRESS', 'CANCELLED', 'REJECTED'],
    IN_PROGRESS: ['COMPLETED', 'CANCELLED'],
    COMPLETED: [],
    CANCELLED: [],
    REJECTED: []
};

async function openAssignModal(booking) {
    clearAlert('bookingsAlert');
    try {
        const [vehRes, drvRes] = await Promise.all([
            apiFetch('/api/vehicles/index.php?limit=100'),
            apiFetch('/api/drivers/index.php?limit=100')
        ]);

        const vehicles = vehRes.data.vehicles.filter(v => !['MAINTENANCE', 'INACTIVE'].includes(v.availability_status));
        const drivers = drvRes.data.drivers.filter(d => d.availability_status !== 'INACTIVE');

        document.getElementById('assign_booking_id').value = booking.id;
        document.getElementById('assignTitle').textContent = `Assign Resources for ${booking.booking_reference} (${booking.passenger_count} pax)`;

        document.getElementById('assign_vehicle_id').innerHTML = vehicles.map(v => `
            <option value="${Number(v.id)}" ${Number(booking.vehicle_id) === Number(v.id) ? 'selected' : ''}>
                ${escapeHtml(v.plate_number)} - ${escapeHtml(v.type_name)} (${escapeHtml(v.passenger_capacity)} pax) [${escapeHtml(v.availability_status)}]
            </option>
        `).join('');

        document.getElementById('assign_driver_id').innerHTML = drivers.map(d => `
            <option value="${Number(d.id)}" ${Number(booking.driver_id) === Number(d.id) ? 'selected' : ''}>
                ${escapeHtml(d.full_name)} (${escapeHtml(d.phone)}) [${escapeHtml(d.availability_status)}]
            </option>
        `).join('');

        document.getElementById('assignCard').style.display = 'block';
    } catch (err) {
        showAlert('bookingsAlert', err.message, 'error');
    }
}

document.getElementById('assignForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    clearAlert('bookingsAlert');
    const id = document.getElementById('assign_booking_id').value;

    try {
        await apiFetch(`/api/bookings/assign.php?id=${id}`, {
            method: 'PATCH',
            body: JSON.stringify({
                vehicle_id: Number(document.getElementById('assign_vehicle_id').value),
                driver_id: Number(document.getElementById('assign_driver_id').value)
            })
        });
        document.getElementById('assignCard').style.display = 'none';
        showAlert('bookingsAlert', 'Vehicle and driver assigned successfully.', 'success');
        loadBookings(1);
    } catch (err) {
        showAlert('bookingsAlert', err.message, 'error');
    }
});

async function loadBookings(page = 1) {
    clearAlert('bookingsAlert');
    const params = new URLSearchParams({ page: String(page), limit: '10' });
    const search = document.getElementById('searchInput').value.trim();
    const status = document.getElementById('statusFilter').value;
    if (search) params.set('search', search);
    if (status) params.set('status', status);

    try {
        const res = await apiFetch(`/api/bookings/index.php?${params.toString()}`);
        const { bookings, pagination } = res.data;

        document.getElementById('bookingsBody').innerHTML = bookings.length ? bookings.map(b => {
            const nextStatuses = transitionsMap[b.booking_status] || [];
            return `
                <tr>
                    <td><strong>${escapeHtml(b.booking_reference)}</strong></td>
                    <td>${escapeHtml(b.customer_name)}<br><span class="page-subtitle">${escapeHtml(b.customer_phone || '')}</span></td>
                    <td>${escapeHtml(b.service_name)}</td>
                    <td>${escapeHtml(b.pickup_location)} &rarr; ${escapeHtml(b.destination)}</td>
                    <td>${escapeHtml(b.pickup_datetime)}</td>
                    <td>${escapeHtml(b.passenger_count)} pax<br>$${Number(b.estimated_fare).toFixed(2)}</td>
                    <td>${b.plate_number ? `${escapeHtml(b.plate_number)}<br>${escapeHtml(b.driver_name || '')}` : '<span class="page-subtitle">Unassigned</span>'}</td>
                    <td>${statusBadge(b.booking_status)}</td>
                    <td class="actions-cell">
                        ${['PENDING', 'CONFIRMED'].includes(b.booking_status)
                            ? `<button type="button" class="btn btn-secondary btn-sm" onclick='openAssignModal(${JSON.stringify(b)})'>Assign</button>`
                            : ''}
                        ${nextStatuses.map(ns => `
                            <button type="button" class="btn btn-sm ${['REJECTED', 'CANCELLED'].includes(ns) ? 'btn-danger' : 'btn-primary'}"
                                onclick="updateBookingStatus(${Number(b.id)}, '${ns}')">${escapeHtml(ns)}</button>
                        `).join('')}
                        <button type="button" class="btn btn-secondary btn-sm" onclick="viewHistory(${Number(b.id)})">History</button>
                    </td>
                </tr>
            `;
        }).join('') : '<tr><td colspan="9">No bookings found.</td></tr>';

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

async function updateBookingStatus(id, status) {
    clearAlert('bookingsAlert');
    try {
        await apiFetch(`/api/bookings/status.php?id=${id}`, {
            method: 'PATCH',
            body: JSON.stringify({ status })
        });
        showAlert('bookingsAlert', `Booking status updated to ${status}.`, 'success');
        loadBookings(1);
    } catch (err) {
        showAlert('bookingsAlert', err.message, 'error');
    }
}

async function viewHistory(id) {
    try {
        const res = await apiFetch(`/api/bookings/show.php?id=${id}`);
        const { booking, status_history } = res.data;
        document.getElementById('historyTitle').textContent = `Status History: ${booking.booking_reference}`;
        document.getElementById('historyContent').innerHTML = `
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Previous</th><th>New</th><th>Changed By</th><th>Changed At</th></tr></thead>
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
        document.getElementById('historyCard').style.display = 'block';
    } catch (err) {
        showAlert('bookingsAlert', err.message, 'error');
    }
}

loadBookings(1);
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
