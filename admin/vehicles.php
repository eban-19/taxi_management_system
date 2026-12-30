<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = requirePageRole(['ADMIN', 'MANAGER']);
$pageTitle = 'Manage Vehicles & Types - Admin';
$activeNav = 'vehicles';

require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>Vehicles &amp; Vehicle Types</h1>
        <p class="page-subtitle">Manage vehicle categories, capacities, and fleet availability.</p>
    </div>
</div>

<div id="vehiclesAlert" class="alert"></div>

<div class="grid grid-2">
    <div class="card">
        <h2 id="typeFormTitle">Add Vehicle Type</h2>
        <form id="typeForm" class="form-grid">
            <input type="hidden" id="type_id">
            <div class="form-group">
                <label for="type_name">Type Name</label>
                <input type="text" id="type_name" required maxlength="100">
            </div>
            <div class="form-group">
                <label for="passenger_capacity">Passenger Capacity</label>
                <input type="number" id="passenger_capacity" min="1" max="100" required>
            </div>
            <div class="form-group">
                <label for="type_description">Description</label>
                <input type="text" id="type_description" maxlength="1000">
            </div>
            <div class="actions-cell">
                <button type="submit" class="btn btn-primary" id="saveTypeBtn">Create Type</button>
                <button type="button" class="btn btn-secondary" id="cancelTypeBtn" style="display: none;" onclick="resetTypeForm()">Cancel</button>
            </div>
        </form>

        <div class="table-wrap" style="margin-top: 1rem;">
            <table>
                <thead><tr><th>Type</th><th>Cap.</th><th>Vehicles</th><th>Actions</th></tr></thead>
                <tbody id="typesBody"></tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <h2 id="vehFormTitle">Add Vehicle</h2>
        <form id="vehicleForm" class="form-grid">
            <input type="hidden" id="vehicle_id">
            <div class="form-group">
                <label for="vehicle_type_id">Vehicle Type</label>
                <select id="vehicle_type_id" required></select>
            </div>
            <div class="form-group">
                <label for="plate_number">Plate Number</label>
                <input type="text" id="plate_number" required maxlength="30">
            </div>
            <div class="form-grid form-grid-2">
                <div class="form-group">
                    <label for="brand">Brand</label>
                    <input type="text" id="brand" maxlength="100">
                </div>
                <div class="form-group">
                    <label for="model">Model</label>
                    <input type="text" id="model" maxlength="100">
                </div>
            </div>
            <div class="form-group">
                <label for="manufacture_year">Manufacture Year</label>
                <input type="number" id="manufacture_year" min="1950" max="2030">
            </div>
            <div class="actions-cell">
                <button type="submit" class="btn btn-primary" id="saveVehBtn">Add Vehicle</button>
                <button type="button" class="btn btn-secondary" id="cancelVehBtn" style="display: none;" onclick="resetVehicleForm()">Cancel</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="toolbar">
        <input type="text" id="searchInput" placeholder="Search plate, brand, model...">
        <select id="typeFilter"><option value="">All Types</option></select>
        <select id="statusFilter">
            <option value="">All Statuses</option>
            <option value="AVAILABLE">AVAILABLE</option>
            <option value="ASSIGNED">ASSIGNED</option>
            <option value="MAINTENANCE">MAINTENANCE</option>
            <option value="INACTIVE">INACTIVE</option>
        </select>
        <button type="button" class="btn btn-primary" onclick="loadVehicles(1)">Filter</button>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Plate</th>
                    <th>Type (Cap.)</th>
                    <th>Brand / Model</th>
                    <th>Driver</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="vehiclesBody"></tbody>
        </table>
    </div>
    <div class="pagination" id="paginationBar"></div>
</div>

<script>
const isAdmin = <?= json_encode($currentUser['role'] === 'ADMIN') ?>;

function resetTypeForm() {
    document.getElementById('type_id').value = '';
    document.getElementById('typeForm').reset();
    document.getElementById('typeFormTitle').textContent = 'Add Vehicle Type';
    document.getElementById('saveTypeBtn').textContent = 'Create Type';
    document.getElementById('cancelTypeBtn').style.display = 'none';
}

function editType(t) {
    document.getElementById('type_id').value = t.id;
    document.getElementById('type_name').value = t.type_name;
    document.getElementById('passenger_capacity').value = t.passenger_capacity;
    document.getElementById('type_description').value = t.description || '';
    document.getElementById('typeFormTitle').textContent = `Edit Type #${t.id}`;
    document.getElementById('saveTypeBtn').textContent = 'Update Type';
    document.getElementById('cancelTypeBtn').style.display = 'inline-flex';
}

function resetVehicleForm() {
    document.getElementById('vehicle_id').value = '';
    document.getElementById('vehicleForm').reset();
    document.getElementById('vehFormTitle').textContent = 'Add Vehicle';
    document.getElementById('saveVehBtn').textContent = 'Add Vehicle';
    document.getElementById('cancelVehBtn').style.display = 'none';
}

function editVehicle(v) {
    document.getElementById('vehicle_id').value = v.id;
    document.getElementById('vehicle_type_id').value = v.vehicle_type_id;
    document.getElementById('plate_number').value = v.plate_number;
    document.getElementById('brand').value = v.brand || '';
    document.getElementById('model').value = v.model || '';
    document.getElementById('manufacture_year').value = v.manufacture_year || '';
    document.getElementById('vehFormTitle').textContent = `Edit Vehicle #${v.id}`;
    document.getElementById('saveVehBtn').textContent = 'Update Vehicle';
    document.getElementById('cancelVehBtn').style.display = 'inline-flex';
}

async function loadVehicleTypes() {
    try {
        const res = await apiFetch('/api/vehicle-types/index.php?limit=100');
        const types = res.data.vehicle_types;

        document.getElementById('typesBody').innerHTML = types.map(t => `
            <tr>
                <td>${escapeHtml(t.type_name)}</td>
                <td>${escapeHtml(t.passenger_capacity)}</td>
                <td>${escapeHtml(t.vehicle_count)}</td>
                <td class="actions-cell">
                    <button type="button" class="btn btn-secondary btn-sm" onclick='editType(${JSON.stringify(t)})'>Edit</button>
                    ${isAdmin ? `<button type="button" class="btn btn-danger btn-sm" onclick="deleteType(${Number(t.id)})">Delete</button>` : ''}
                </td>
            </tr>
        `).join('');

        const opts = types.map(t => `<option value="${escapeHtml(t.id)}">${escapeHtml(t.type_name)} (${escapeHtml(t.passenger_capacity)} pax)</option>`).join('');
        document.getElementById('vehicle_type_id').innerHTML = opts;
        document.getElementById('typeFilter').innerHTML = '<option value="">All Types</option>' + opts;
    } catch (err) {
        showAlert('vehiclesAlert', err.message, 'error');
    }
}

async function loadVehicles(page = 1) {
    clearAlert('vehiclesAlert');
    const params = new URLSearchParams({ page: String(page), limit: '10' });
    const search = document.getElementById('searchInput').value.trim();
    const typeId = document.getElementById('typeFilter').value;
    const status = document.getElementById('statusFilter').value;
    if (search) params.set('search', search);
    if (typeId) params.set('vehicle_type_id', typeId);
    if (status) params.set('availability_status', status);

    try {
        const res = await apiFetch(`/api/vehicles/index.php?${params.toString()}`);
        const { vehicles, pagination } = res.data;

        document.getElementById('vehiclesBody').innerHTML = vehicles.length ? vehicles.map(v => `
            <tr>
                <td>${escapeHtml(v.id)}</td>
                <td><strong>${escapeHtml(v.plate_number)}</strong></td>
                <td>${escapeHtml(v.type_name)} (${escapeHtml(v.passenger_capacity)})</td>
                <td>${escapeHtml([v.brand, v.model, v.manufacture_year].filter(Boolean).join(' ') || '-')}</td>
                <td>${escapeHtml(v.driver_name || '-')}</td>
                <td>
                    <select onchange="changeVehicleStatus(${Number(v.id)}, this.value)">
                        <option value="AVAILABLE" ${v.availability_status === 'AVAILABLE' ? 'selected' : ''}>AVAILABLE</option>
                        <option value="ASSIGNED" ${v.availability_status === 'ASSIGNED' ? 'selected' : ''}>ASSIGNED</option>
                        <option value="MAINTENANCE" ${v.availability_status === 'MAINTENANCE' ? 'selected' : ''}>MAINTENANCE</option>
                        <option value="INACTIVE" ${v.availability_status === 'INACTIVE' ? 'selected' : ''}>INACTIVE</option>
                    </select>
                </td>
                <td class="actions-cell">
                    <button type="button" class="btn btn-secondary btn-sm" onclick='editVehicle(${JSON.stringify(v)})'>Edit</button>
                </td>
            </tr>
        `).join('') : '<tr><td colspan="7">No vehicles found.</td></tr>';

        const totalPages = Math.max(1, pagination.total_pages || 1);
        document.getElementById('paginationBar').innerHTML = `
            <span>Page ${pagination.current_page} of ${totalPages} (${pagination.total_vehicles} vehicles)</span>
            <div class="actions-cell">
                <button type="button" class="btn btn-secondary btn-sm" ${pagination.current_page <= 1 ? 'disabled' : ''} onclick="loadVehicles(${pagination.current_page - 1})">Previous</button>
                <button type="button" class="btn btn-secondary btn-sm" ${pagination.current_page >= totalPages ? 'disabled' : ''} onclick="loadVehicles(${pagination.current_page + 1})">Next</button>
            </div>
        `;
    } catch (err) {
        showAlert('vehiclesAlert', err.message, 'error');
    }
}

document.getElementById('typeForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    clearAlert('vehiclesAlert');
    const id = document.getElementById('type_id').value;
    const payload = {
        type_name: document.getElementById('type_name').value.trim(),
        passenger_capacity: Number(document.getElementById('passenger_capacity').value),
        description: document.getElementById('type_description').value.trim()
    };

    try {
        if (id) {
            await apiFetch(`/api/vehicle-types/update.php?id=${id}`, { method: 'PUT', body: JSON.stringify(payload) });
            showAlert('vehiclesAlert', 'Vehicle type updated.', 'success');
        } else {
            await apiFetch('/api/vehicle-types/create.php', { method: 'POST', body: JSON.stringify(payload) });
            showAlert('vehiclesAlert', 'Vehicle type created.', 'success');
        }
        resetTypeForm();
        await loadVehicleTypes();
        loadVehicles(1);
    } catch (err) {
        showAlert('vehiclesAlert', err.message, 'error');
    }
});

async function deleteType(id) {
    if (!confirm('Delete this vehicle type?')) return;
    clearAlert('vehiclesAlert');
    try {
        await apiFetch(`/api/vehicle-types/delete.php?id=${id}`, { method: 'DELETE' });
        showAlert('vehiclesAlert', 'Vehicle type deleted.', 'success');
        loadVehicleTypes();
    } catch (err) {
        showAlert('vehiclesAlert', err.message, 'error');
    }
}

document.getElementById('vehicleForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    clearAlert('vehiclesAlert');
    const id = document.getElementById('vehicle_id').value;
    const yearVal = document.getElementById('manufacture_year').value;
    const payload = {
        vehicle_type_id: Number(document.getElementById('vehicle_type_id').value),
        plate_number: document.getElementById('plate_number').value.trim(),
        brand: document.getElementById('brand').value.trim(),
        model: document.getElementById('model').value.trim(),
        manufacture_year: yearVal ? Number(yearVal) : null
    };

    try {
        if (id) {
            await apiFetch(`/api/vehicles/update.php?id=${id}`, { method: 'PUT', body: JSON.stringify(payload) });
            showAlert('vehiclesAlert', 'Vehicle updated.', 'success');
        } else {
            await apiFetch('/api/vehicles/create.php', { method: 'POST', body: JSON.stringify(payload) });
            showAlert('vehiclesAlert', 'Vehicle added.', 'success');
        }
        resetVehicleForm();
        await loadVehicleTypes();
        loadVehicles(1);
    } catch (err) {
        showAlert('vehiclesAlert', err.message, 'error');
    }
});

async function changeVehicleStatus(id, availability_status) {
    clearAlert('vehiclesAlert');
    try {
        await apiFetch(`/api/vehicles/status.php?id=${id}`, {
            method: 'PATCH',
            body: JSON.stringify({ availability_status })
        });
        showAlert('vehiclesAlert', `Vehicle status updated to ${availability_status}.`, 'success');
        loadVehicles(1);
    } catch (err) {
        showAlert('vehiclesAlert', err.message, 'error');
        loadVehicles(1);
    }
}

loadVehicleTypes().then(() => loadVehicles(1));
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
