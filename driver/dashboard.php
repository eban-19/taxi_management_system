<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = requirePageRole(['DRIVER']);
$pageTitle = 'Driver Dashboard';
$activeNav = 'driver_dashboard';

require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>Driver Dashboard</h1>
        <p class="page-subtitle">Live overview of your availability, assigned vehicle, and trips.</p>
    </div>
    <div class="actions-cell">
        <a href="/taxi_management_system/driver/bookings.php" class="btn btn-primary btn-sm">Manage Trips</a>
        <a href="/taxi_management_system/driver/profile.php" class="btn btn-secondary btn-sm">My Profile</a>
    </div>
</div>

<div id="driverDashAlert" class="alert"></div>

<div class="grid grid-4" id="driverSummaryCards"></div>

<div class="grid grid-2" style="margin-top: 1.25rem;">
    <div class="card">
        <h2>Driver Profile &amp; Availability</h2>
        <div id="profileBox"><p class="page-subtitle">Loading profile...</p></div>
        <div style="margin-top: 1rem; padding-top: 1rem; border-top: 1px solid var(--border); display: flex; flex-wrap: wrap; gap: 0.65rem; align-items: center;">
            <label for="availabilitySelect" style="margin: 0;">Availability:</label>
            <select id="availabilitySelect" style="width: auto; min-width: 150px;">
                <option value="AVAILABLE">AVAILABLE</option>
                <option value="BUSY">BUSY</option>
            </select>
            <button type="button" class="btn btn-primary btn-sm" onclick="updateAvailability()">Update</button>
        </div>
    </div>

    <div class="card">
        <h2>Assigned Vehicle</h2>
        <div id="vehicleBox"><p class="page-subtitle">Loading vehicle...</p></div>
    </div>
</div>

<div class="card">
    <div class="page-header" style="margin-bottom: 0.75rem;">
        <h2>Active &amp; Upcoming Bookings</h2>
        <a href="/taxi_management_system/driver/bookings.php" class="btn btn-secondary btn-sm">View All</a>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Customer</th>
                    <th>Route</th>
                    <th>Pickup Time</th>
                    <th>Passengers</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody id="recentBookingsBody"></tbody>
        </table>
    </div>
</div>

<script>
async function loadDashboard() {
    clearAlert('driverDashAlert');
    try {
        const [meRes, bookingsRes] = await Promise.all([
            apiFetch('/api/driver/me.php'),
            apiFetch('/api/driver/bookings.php?limit=50')
        ]);

        const { profile, vehicle } = meRes.data;
        const allBookings = bookingsRes.data.bookings || [];
        const activeCount = allBookings.filter(b => ['CONFIRMED', 'IN_PROGRESS'].includes(b.booking_status)).length;
        const completedCount = allBookings.filter(b => b.booking_status === 'COMPLETED').length;

        document.getElementById('driverSummaryCards').innerHTML = `
            <div class="stat-card">
                <div class="stat-label">Availability</div>
                <div class="stat-value" style="font-size: 1.3rem;">${statusBadge(profile.availability_status)}</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Assigned Vehicle</div>
                <div class="stat-value" style="font-size: 1.3rem;">${vehicle ? escapeHtml(vehicle.plate_number) : 'Unassigned'}</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Active / Upcoming Trips</div>
                <div class="stat-value">${activeCount}</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Completed Trips</div>
                <div class="stat-value">${completedCount}</div>
            </div>
        `;

        document.getElementById('profileBox').innerHTML = `
            <div class="table-wrap">
                <table>
                    <tbody>
                        <tr><th>Full Name</th><td>${escapeHtml(profile.full_name)}</td></tr>
                        <tr><th>Email</th><td>${escapeHtml(profile.email)}</td></tr>
                        <tr><th>Phone</th><td>${escapeHtml(profile.phone)}</td></tr>
                        <tr><th>License No.</th><td>${escapeHtml(profile.license_number)}</td></tr>
                        <tr><th>Verification</th><td>${statusBadge(profile.verification_status)}</td></tr>
                    </tbody>
                </table>
            </div>
        `;

        document.getElementById('availabilitySelect').value =
            profile.availability_status === 'BUSY' ? 'BUSY' : 'AVAILABLE';

        document.getElementById('vehicleBox').innerHTML = vehicle ? `
            <div class="table-wrap">
                <table>
                    <tbody>
                        <tr><th>Plate Number</th><td><strong>${escapeHtml(vehicle.plate_number)}</strong></td></tr>
                        <tr><th>Vehicle Type</th><td>${escapeHtml(vehicle.type_name)} (${escapeHtml(vehicle.passenger_capacity)} passengers)</td></tr>
                        <tr><th>Brand / Model</th><td>${escapeHtml([vehicle.brand, vehicle.model, vehicle.manufacture_year].filter(Boolean).join(' ') || '-')}</td></tr>
                        <tr><th>Status</th><td>${statusBadge(vehicle.availability_status)}</td></tr>
                    </tbody>
                </table>
            </div>
        ` : '<p class="page-subtitle">No vehicle assigned yet. An Admin or Manager will assign one to you.</p>';

        const recentBookings = allBookings.slice(0, 6);
        document.getElementById('recentBookingsBody').innerHTML = recentBookings.length ? recentBookings.map(b => {
            let actionBtn = '<span class="page-subtitle">-</span>';
            if (b.booking_status === 'CONFIRMED') {
                actionBtn = `<button type="button" class="btn btn-primary btn-sm" onclick="updateTripStatus(${Number(b.id)}, 'IN_PROGRESS')">Start Trip</button>`;
            } else if (b.booking_status === 'IN_PROGRESS') {
                actionBtn = `<button type="button" class="btn btn-success btn-sm" onclick="updateTripStatus(${Number(b.id)}, 'COMPLETED')">Complete Trip</button>`;
            }

            return `
                <tr>
                    <td><strong>${escapeHtml(b.booking_reference)}</strong></td>
                    <td>${escapeHtml(b.customer_name)}<br><span class="page-subtitle">${escapeHtml(b.customer_phone || '')}</span></td>
                    <td>${escapeHtml(b.pickup_location)} &rarr; ${escapeHtml(b.destination)}</td>
                    <td>${escapeHtml(b.pickup_datetime)}</td>
                    <td>${escapeHtml(b.passenger_count)}</td>
                    <td>${statusBadge(b.booking_status)}</td>
                    <td>${actionBtn}</td>
                </tr>
            `;
        }).join('') : '<tr><td colspan="7">No bookings assigned yet.</td></tr>';
    } catch (err) {
        showAlert('driverDashAlert', err.message, 'error');
    }
}

async function updateAvailability() {
    clearAlert('driverDashAlert');
    const availability_status = document.getElementById('availabilitySelect').value;

    try {
        await apiFetch('/api/driver/availability.php', {
            method: 'PATCH',
            body: JSON.stringify({ availability_status })
        });
        showAlert('driverDashAlert', `Availability updated to ${availability_status}.`, 'success');
        loadDashboard();
    } catch (err) {
        showAlert('driverDashAlert', err.message, 'error');
        loadDashboard();
    }
}

async function updateTripStatus(bookingId, status) {
    clearAlert('driverDashAlert');
    try {
        await apiFetch(`/api/driver/booking-status.php?id=${bookingId}`, {
            method: 'PATCH',
            body: JSON.stringify({ status })
        });
        showAlert('driverDashAlert', `Trip status updated to ${status}.`, 'success');
        loadDashboard();
    } catch (err) {
        showAlert('driverDashAlert', err.message, 'error');
    }
}

loadDashboard();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
