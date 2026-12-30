<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = requirePageRole(['CUSTOMER', 'ADMIN', 'MANAGER']);
$pageTitle = 'Book a Taxi - Tourist Portal';
$activeNav = 'tourist_booking';

require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>Book a Taxi</h1>
        <p class="page-subtitle">Select an active taxi service and enter your trip details.</p>
    </div>
    <a href="/taxi_management_system/tourist/bookings.php" class="btn btn-secondary">View My Bookings</a>
</div>

<div id="bookingAlert" class="alert"></div>

<div class="grid grid-2">
    <div class="card">
        <h2>Trip Details</h2>
        <form id="bookingForm" class="form-grid">
            <div class="form-group">
                <label for="taxi_service_id">Taxi Service</label>
                <select id="taxi_service_id" required></select>
            </div>

            <div class="form-group">
                <label for="pickup_location">Pickup Location</label>
                <input type="text" id="pickup_location" required maxlength="255" placeholder="e.g. City Airport Terminal 1">
            </div>

            <div class="form-group">
                <label for="destination">Destination</label>
                <input type="text" id="destination" required maxlength="255" placeholder="e.g. Grand Central Hotel">
            </div>

            <div class="form-grid form-grid-2">
                <div class="form-group">
                    <label for="pickup_datetime">Pickup Date &amp; Time</label>
                    <input type="datetime-local" id="pickup_datetime" required>
                </div>

                <div class="form-group">
                    <label for="passenger_count">Passengers</label>
                    <input type="number" id="passenger_count" min="1" max="50" value="1" required>
                </div>
            </div>

            <div class="form-group">
                <label for="distance_km">Estimated Distance (km)</label>
                <input type="number" id="distance_km" min="0" max="10000" step="0.1" value="5">
            </div>

            <div class="stat-card" style="background: var(--bg);">
                <div class="stat-label">Estimated Fare Preview</div>
                <div class="stat-value" id="farePreview">$0.00</div>
            </div>

            <button type="submit" class="btn btn-primary">Confirm Booking Request</button>
        </form>
    </div>

    <div class="card">
        <h2>Vehicle Capacity Guide</h2>
        <p class="page-subtitle" style="margin-bottom: 0.75rem;">Make sure your passenger count fits within available vehicle types.</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Type</th>
                        <th>Max Passengers</th>
                        <th>Description</th>
                    </tr>
                </thead>
                <tbody id="vehicleTypesBody"></tbody>
            </table>
        </div>
    </div>
</div>

<script>
const servicesMap = new Map();

function updateFarePreview() {
    const serviceId = document.getElementById('taxi_service_id').value;
    const distance = parseFloat(document.getElementById('distance_km').value) || 0;
    const service = servicesMap.get(String(serviceId));

    if (!service) {
        document.getElementById('farePreview').textContent = '$0.00';
        return;
    }

    const total = Number(service.base_fare) + (Number(service.price_per_km) * Math.max(0, distance));
    document.getElementById('farePreview').textContent = `$${total.toFixed(2)}`;
}

async function initBookingPage() {
    const urlParams = new URLSearchParams(window.location.search);
    const preselectedId = urlParams.get('service_id');

    // Set default pickup datetime to 1 hour from now in local YYYY-MM-DDTHH:MM format.
    const defaultDt = new Date(Date.now() + 3600000);
    const pad = (n) => String(n).padStart(2, '0');
    document.getElementById('pickup_datetime').value =
        `${defaultDt.getFullYear()}-${pad(defaultDt.getMonth() + 1)}-${pad(defaultDt.getDate())}T${pad(defaultDt.getHours())}:${pad(defaultDt.getMinutes())}`;

    try {
        const [servicesRes, typesRes] = await Promise.all([
            apiFetch('/api/services/index.php?status=ACTIVE&limit=100'),
            apiFetch('/api/vehicle-types/index.php?limit=50')
        ]);

        const select = document.getElementById('taxi_service_id');
        const services = servicesRes.data.services;

        if (!services.length) {
            select.innerHTML = '<option value="">No active services available</option>';
        } else {
            select.innerHTML = services.map(s => {
                servicesMap.set(String(s.id), s);
                const selected = preselectedId && String(s.id) === String(preselectedId) ? 'selected' : '';
                return `<option value="${escapeHtml(s.id)}" ${selected}>${escapeHtml(s.service_name)} (Base $${Number(s.base_fare).toFixed(2)} + $${Number(s.price_per_km).toFixed(2)}/km)</option>`;
            }).join('');
        }

        const types = typesRes.data.vehicle_types;
        document.getElementById('vehicleTypesBody').innerHTML = types.map(t => `
            <tr>
                <td>${escapeHtml(t.type_name)}</td>
                <td>${escapeHtml(t.passenger_capacity)}</td>
                <td>${escapeHtml(t.description || '-')}</td>
            </tr>
        `).join('');

        updateFarePreview();
    } catch (err) {
        showAlert('bookingAlert', err.message, 'error');
    }
}

document.getElementById('taxi_service_id').addEventListener('change', updateFarePreview);
document.getElementById('distance_km').addEventListener('input', updateFarePreview);

document.getElementById('bookingForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    clearAlert('bookingAlert');

    const rawDt = document.getElementById('pickup_datetime').value;
    const formattedDt = rawDt ? `${rawDt.replace('T', ' ')}:00` : '';

    const payload = {
        taxi_service_id: Number(document.getElementById('taxi_service_id').value),
        pickup_location: document.getElementById('pickup_location').value.trim(),
        destination: document.getElementById('destination').value.trim(),
        pickup_datetime: formattedDt,
        passenger_count: Number(document.getElementById('passenger_count').value),
        distance_km: Number(document.getElementById('distance_km').value || 0)
    };

    try {
        const res = await apiFetch('/api/bookings/create.php', {
            method: 'POST',
            body: JSON.stringify(payload)
        });

        const ref = res.data.booking.booking_reference;
        showAlert('bookingAlert', `Booking ${ref} created! Redirecting to My Bookings...`, 'success');
        setTimeout(() => {
            window.location.href = `${BASE_PATH}/tourist/bookings.php`;
        }, 1200);
    } catch (err) {
        showAlert('bookingAlert', err.message, 'error');
    }
});

initBookingPage();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
