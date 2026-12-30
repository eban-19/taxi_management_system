<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = requirePageRole(['ADMIN', 'MANAGER']);
$pageTitle = 'Manage Taxi Services - Admin';
$activeNav = 'services';

require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>Taxi Services</h1>
        <p class="page-subtitle">Create, update, and activate or deactivate taxi service offerings.</p>
    </div>
</div>

<div id="servicesAlert" class="alert"></div>

<div class="card">
    <h2 id="formTitle">Add Taxi Service</h2>
    <form id="serviceForm" class="form-grid form-grid-2">
        <input type="hidden" id="service_id">
        <div class="form-group">
            <label for="service_name">Service Name</label>
            <input type="text" id="service_name" required maxlength="150">
        </div>
        <div class="form-group">
            <label for="base_fare">Base Fare ($)</label>
            <input type="number" id="base_fare" step="0.01" min="0" required>
        </div>
        <div class="form-group">
            <label for="price_per_km">Price Per km ($)</label>
            <input type="number" id="price_per_km" step="0.01" min="0" required>
        </div>
        <div class="form-group">
            <label for="description">Description</label>
            <input type="text" id="description" maxlength="2000">
        </div>
        <div class="actions-cell">
            <button type="submit" class="btn btn-primary" id="saveBtn">Create Service</button>
            <button type="button" class="btn btn-secondary" id="cancelEditBtn" style="display: none;" onclick="resetServiceForm()">Cancel Edit</button>
        </div>
    </form>
</div>

<div class="card">
    <div class="toolbar">
        <input type="text" id="searchInput" placeholder="Search service name or provider...">
        <select id="statusFilter">
            <option value="">All Statuses</option>
            <option value="ACTIVE">ACTIVE</option>
            <option value="INACTIVE">INACTIVE</option>
        </select>
        <button type="button" class="btn btn-primary" onclick="loadServices(1)">Filter</button>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Service Name</th>
                    <th>Provider</th>
                    <th>Base Fare</th>
                    <th>Per km</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="servicesBody"></tbody>
        </table>
    </div>
    <div class="pagination" id="paginationBar"></div>
</div>

<script>
const currentUserId = <?= (int) $currentUser['id'] ?>;
const currentUserRole = <?= json_encode($currentUser['role']) ?>;

function resetServiceForm() {
    document.getElementById('service_id').value = '';
    document.getElementById('serviceForm').reset();
    document.getElementById('formTitle').textContent = 'Add Taxi Service';
    document.getElementById('saveBtn').textContent = 'Create Service';
    document.getElementById('cancelEditBtn').style.display = 'none';
}

function editService(s) {
    document.getElementById('service_id').value = s.id;
    document.getElementById('service_name').value = s.service_name;
    document.getElementById('base_fare').value = s.base_fare;
    document.getElementById('price_per_km').value = s.price_per_km;
    document.getElementById('description').value = s.description || '';
    document.getElementById('formTitle').textContent = `Edit Taxi Service #${s.id}`;
    document.getElementById('saveBtn').textContent = 'Update Service';
    document.getElementById('cancelEditBtn').style.display = 'inline-flex';
}

async function loadServices(page = 1) {
    clearAlert('servicesAlert');
    const params = new URLSearchParams({ page: String(page), limit: '10' });
    const search = document.getElementById('searchInput').value.trim();
    const status = document.getElementById('statusFilter').value;
    if (search) params.set('search', search);
    if (status) params.set('status', status);

    try {
        const res = await apiFetch(`/api/services/index.php?${params.toString()}`);
        const { services, pagination } = res.data;
        const tbody = document.getElementById('servicesBody');

        tbody.innerHTML = services.length ? services.map(s => {
            const canModify = currentUserRole === 'ADMIN' || Number(s.provider_id) === currentUserId;
            const nextStatus = s.status === 'ACTIVE' ? 'INACTIVE' : 'ACTIVE';
            return `
                <tr>
                    <td>${escapeHtml(s.id)}</td>
                    <td><strong>${escapeHtml(s.service_name)}</strong><br><span class="page-subtitle">${escapeHtml(s.description || '')}</span></td>
                    <td>${escapeHtml(s.provider_name)}</td>
                    <td>$${Number(s.base_fare).toFixed(2)}</td>
                    <td>$${Number(s.price_per_km).toFixed(2)}</td>
                    <td>${statusBadge(s.status)}</td>
                    <td class="actions-cell">
                        ${canModify ? `
                            <button type="button" class="btn btn-secondary btn-sm" onclick='editService(${JSON.stringify(s)})'>Edit</button>
                            <button type="button" class="btn btn-sm ${s.status === 'ACTIVE' ? 'btn-danger' : 'btn-success'}"
                                onclick="toggleServiceStatus(${Number(s.id)}, '${nextStatus}')">
                                ${s.status === 'ACTIVE' ? 'Deactivate' : 'Activate'}
                            </button>
                        ` : '<span class="page-subtitle">Read-only</span>'}
                    </td>
                </tr>
            `;
        }).join('') : '<tr><td colspan="7">No taxi services found.</td></tr>';

        const totalPages = Math.max(1, pagination.total_pages || 1);
        document.getElementById('paginationBar').innerHTML = `
            <span>Page ${pagination.current_page} of ${totalPages} (${pagination.total_services} services)</span>
            <div class="actions-cell">
                <button type="button" class="btn btn-secondary btn-sm" ${pagination.current_page <= 1 ? 'disabled' : ''} onclick="loadServices(${pagination.current_page - 1})">Previous</button>
                <button type="button" class="btn btn-secondary btn-sm" ${pagination.current_page >= totalPages ? 'disabled' : ''} onclick="loadServices(${pagination.current_page + 1})">Next</button>
            </div>
        `;
    } catch (err) {
        showAlert('servicesAlert', err.message, 'error');
    }
}

document.getElementById('serviceForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    clearAlert('servicesAlert');
    const id = document.getElementById('service_id').value;
    const payload = {
        service_name: document.getElementById('service_name').value.trim(),
        base_fare: Number(document.getElementById('base_fare').value),
        price_per_km: Number(document.getElementById('price_per_km').value),
        description: document.getElementById('description').value.trim()
    };

    try {
        if (id) {
            await apiFetch(`/api/services/update.php?id=${id}`, { method: 'PUT', body: JSON.stringify(payload) });
            showAlert('servicesAlert', 'Taxi service updated successfully.', 'success');
        } else {
            await apiFetch('/api/services/create.php', { method: 'POST', body: JSON.stringify(payload) });
            showAlert('servicesAlert', 'Taxi service created successfully.', 'success');
        }
        resetServiceForm();
        loadServices(1);
    } catch (err) {
        showAlert('servicesAlert', err.message, 'error');
    }
});

async function toggleServiceStatus(id, status) {
    clearAlert('servicesAlert');
    try {
        await apiFetch(`/api/services/status.php?id=${id}`, {
            method: 'PATCH',
            body: JSON.stringify({ status })
        });
        showAlert('servicesAlert', `Service status updated to ${status}.`, 'success');
        loadServices(1);
    } catch (err) {
        showAlert('servicesAlert', err.message, 'error');
    }
}

loadServices(1);
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
