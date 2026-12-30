<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = requirePageRole(['ADMIN', 'MANAGER']);
$pageTitle = 'Manage Drivers - Admin';
$activeNav = 'drivers';

require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>Driver Management</h1>
        <p class="page-subtitle">Register drivers, assign or unassign vehicles, and manage availability.</p>
    </div>
</div>

<div id="driversAlert" class="alert"></div>

<div class="card">
    <h2 id="driverFormTitle">Register Driver</h2>
    <form id="driverForm" class="form-grid form-grid-2">
        <input type="hidden" id="driver_id">
        <div class="form-group">
            <label for="full_name">Full Name</label>
            <input type="text" id="full_name" required maxlength="150">
        </div>
        <div class="form-group">
            <label for="phone">Phone</label>
            <input type="text" id="phone" required maxlength="30">
        </div>
        <div class="form-group">
            <label for="license_number">License Number</label>
            <input type="text" id="license_number" required maxlength="100">
        </div>
        <div class="actions-cell" style="align-items: flex-end;">
            <button type="submit" class="btn btn-primary" id="saveDriverBtn">Register Driver</button>
            <button type="button" class="btn btn-secondary" id="cancelDriverBtn" style="display: none;" onclick="resetDriverForm()">Cancel</button>
        </div>
    </form>
</div>

<div class="card">
    <div class="toolbar">
        <input type="text" id="searchInput" placeholder="Search name, phone, license, plate...">
        <select id="statusFilter">
            <option value="">All Statuses</option>
            <option value="AVAILABLE">AVAILABLE</option>
            <option value="BUSY">BUSY</option>
            <option value="INACTIVE">INACTIVE</option>
        </select>
        <button type="button" class="btn btn-primary" onclick="loadDrivers(1)">Filter</button>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Phone</th>
                    <th>License</th>
                    <th>Assigned Vehicle</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="driversBody"></tbody>
        </table>
    </div>
    <div class="pagination" id="paginationBar"></div>
</div>

<script>
let availableVehicles = [];

function resetDriverForm() {
    document.getElementById('driver_id').value = '';
    document.getElementById('driverForm').reset();
    document.getElementById('driverFormTitle').textContent = 'Register Driver';
    document.getElementById('saveDriverBtn').textContent = 'Register Driver';
    document.getElementById('cancelDriverBtn').style.display = 'none';
}

function editDriver(d) {
    document.getElementById('driver_id').value = d.id;
    document.getElementById('full_name').value = d.full_name;
    document.getElementById('phone').value = d.phone;
    document.getElementById('license_number').value = d.license_number;
    document.getElementById('driverFormTitle').textContent = `Edit Driver #${d.id}`;
    document.getElementById('saveDriverBtn').textContent = 'Update Driver';
    document.getElementById('cancelDriverBtn').style.display = 'inline-flex';
}

async function loadVehicleOptions() {
    const res = await apiFetch('/api/vehicles/index.php?limit=100');
    availableVehicles = res.data.vehicles;
}

async function loadDrivers(page = 1) {
    clearAlert('driversAlert');
    const params = new URLSearchParams({ page: String(page), limit: '10' });
    const search = document.getElementById('searchInput').value.trim();
    const status = document.getElementById('statusFilter').value;
    if (search) params.set('search', search);
    if (status) params.set('availability_status', status);

    try {
        await loadVehicleOptions();
        const res = await apiFetch(`/api/drivers/index.php?${params.toString()}`);
        const { drivers, pagination } = res.data;

        document.getElementById('driversBody').innerHTML = drivers.length ? drivers.map(d => {
            const vehOpts = availableVehicles
                .filter(v => !['MAINTENANCE', 'INACTIVE'].includes(v.availability_status))
                .map(v => `<option value="${Number(v.id)}" ${Number(d.vehicle_id) === Number(v.id) ? 'selected' : ''}>${escapeHtml(v.plate_number)} (${escapeHtml(v.type_name)})</option>`)
                .join('');

            return `
                <tr>
                    <td>${escapeHtml(d.id)}</td>
                    <td><strong>${escapeHtml(d.full_name)}</strong></td>
                    <td>${escapeHtml(d.phone)}</td>
                    <td>${escapeHtml(d.license_number)}</td>
                    <td>
                        <div class="actions-cell">
                            <select id="vehSelect_${Number(d.id)}" style="width: auto; min-width: 140px;">
                                <option value="">-- None --</option>
                                ${vehOpts}
                            </select>
                            <button type="button" class="btn btn-secondary btn-sm" onclick="assignVehicle(${Number(d.id)})">Save</button>
                            ${d.vehicle_id ? `<button type="button" class="btn btn-danger btn-sm" onclick="unassignVehicle(${Number(d.id)})">Unassign</button>` : ''}
                        </div>
                    </td>
                    <td>
                        <select onchange="changeDriverStatus(${Number(d.id)}, this.value)">
                            <option value="AVAILABLE" ${d.availability_status === 'AVAILABLE' ? 'selected' : ''}>AVAILABLE</option>
                            <option value="BUSY" ${d.availability_status === 'BUSY' ? 'selected' : ''}>BUSY</option>
                            <option value="INACTIVE" ${d.availability_status === 'INACTIVE' ? 'selected' : ''}>INACTIVE</option>
                        </select>
                    </td>
                    <td class="actions-cell">
                        <button type="button" class="btn btn-secondary btn-sm" onclick='editDriver(${JSON.stringify(d)})'>Edit</button>
                    </td>
                </tr>
            `;
        }).join('') : '<tr><td colspan="7">No drivers found.</td></tr>';

        const totalPages = Math.max(1, pagination.total_pages || 1);
        document.getElementById('paginationBar').innerHTML = `
            <span>Page ${pagination.current_page} of ${totalPages} (${pagination.total_drivers} drivers)</span>
            <div class="actions-cell">
                <button type="button" class="btn btn-secondary btn-sm" ${pagination.current_page <= 1 ? 'disabled' : ''} onclick="loadDrivers(${pagination.current_page - 1})">Previous</button>
                <button type="button" class="btn btn-secondary btn-sm" ${pagination.current_page >= totalPages ? 'disabled' : ''} onclick="loadDrivers(${pagination.current_page + 1})">Next</button>
            </div>
        `;
    } catch (err) {
        showAlert('driversAlert', err.message, 'error');
    }
}

document.getElementById('driverForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    clearAlert('driversAlert');
    const id = document.getElementById('driver_id').value;
    const payload = {
        full_name: document.getElementById('full_name').value.trim(),
        phone: document.getElementById('phone').value.trim(),
        license_number: document.getElementById('license_number').value.trim()
    };

    try {
        if (id) {
            await apiFetch(`/api/drivers/update.php?id=${id}`, { method: 'PUT', body: JSON.stringify(payload) });
            showAlert('driversAlert', 'Driver updated successfully.', 'success');
        } else {
            await apiFetch('/api/drivers/create.php', { method: 'POST', body: JSON.stringify(payload) });
            showAlert('driversAlert', 'Driver registered successfully.', 'success');
        }
        resetDriverForm();
        loadDrivers(1);
    } catch (err) {
        showAlert('driversAlert', err.message, 'error');
    }
});

async function assignVehicle(driverId) {
    clearAlert('driversAlert');
    const vehicleId = document.getElementById(`vehSelect_${driverId}`).value;
    if (!vehicleId) {
        await unassignVehicle(driverId);
        return;
    }

    try {
        await apiFetch(`/api/drivers/assign-vehicle.php?id=${driverId}`, {
            method: 'PATCH',
            body: JSON.stringify({ vehicle_id: Number(vehicleId) })
        });
        showAlert('driversAlert', 'Vehicle assigned successfully.', 'success');
        loadDrivers(1);
    } catch (err) {
        showAlert('driversAlert', err.message, 'error');
    }
}

async function unassignVehicle(driverId) {
    clearAlert('driversAlert');
    try {
        await apiFetch(`/api/drivers/unassign-vehicle.php?id=${driverId}`, { method: 'PATCH' });
        showAlert('driversAlert', 'Vehicle unassigned.', 'success');
        loadDrivers(1);
    } catch (err) {
        showAlert('driversAlert', err.message, 'error');
    }
}

async function changeDriverStatus(driverId, availability_status) {
    clearAlert('driversAlert');
    try {
        await apiFetch(`/api/drivers/status.php?id=${driverId}`, {
            method: 'PATCH',
            body: JSON.stringify({ availability_status })
        });
        showAlert('driversAlert', `Driver status updated to ${availability_status}.`, 'success');
        loadDrivers(1);
    } catch (err) {
        showAlert('driversAlert', err.message, 'error');
        loadDrivers(1);
    }
}

loadDrivers(1);
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
