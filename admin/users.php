<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = requirePageRole(['ADMIN']);
$pageTitle = 'Manage Users - Admin';
$activeNav = 'users';

require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>User Management</h1>
        <p class="page-subtitle">Create Manager accounts, update user details, and manage roles and status.</p>
    </div>
</div>

<div id="usersAlert" class="alert"></div>

<div class="card">
    <h2>Create Manager Account</h2>
    <form id="createManagerForm" class="form-grid form-grid-2">
        <div class="form-group">
            <label for="mgr_name">Full Name</label>
            <input type="text" id="mgr_name" required maxlength="150">
        </div>
        <div class="form-group">
            <label for="mgr_email">Email</label>
            <input type="email" id="mgr_email" required maxlength="150">
        </div>
        <div class="form-group">
            <label for="mgr_phone">Phone</label>
            <input type="text" id="mgr_phone" maxlength="30">
        </div>
        <div class="form-group">
            <label for="mgr_password">Password (min 8 chars)</label>
            <input type="password" id="mgr_password" required minlength="8" maxlength="72">
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Create Manager</button>
        </div>
    </form>
</div>

<div class="card">
    <div class="toolbar">
        <input type="text" id="searchInput" placeholder="Search name, email, phone...">
        <select id="roleFilter">
            <option value="">All Roles</option>
            <option value="ADMIN">ADMIN</option>
            <option value="MANAGER">MANAGER</option>
            <option value="CUSTOMER">CUSTOMER</option>
        </select>
        <select id="statusFilter">
            <option value="">All Statuses</option>
            <option value="ACTIVE">ACTIVE</option>
            <option value="INACTIVE">INACTIVE</option>
        </select>
        <button type="button" class="btn btn-primary" onclick="loadUsers(1)">Filter</button>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="usersBody"></tbody>
        </table>
    </div>
    <div class="pagination" id="paginationBar"></div>
</div>

<div class="card" id="editUserCard" style="display: none;">
    <h2>Edit User</h2>
    <form id="editUserForm" class="form-grid form-grid-2">
        <input type="hidden" id="edit_id">
        <div class="form-group">
            <label for="edit_name">Full Name</label>
            <input type="text" id="edit_name" required maxlength="150">
        </div>
        <div class="form-group">
            <label for="edit_email">Email</label>
            <input type="email" id="edit_email" required maxlength="150">
        </div>
        <div class="form-group">
            <label for="edit_phone">Phone</label>
            <input type="text" id="edit_phone" maxlength="30">
        </div>
        <div class="actions-cell" style="align-items: flex-end;">
            <button type="submit" class="btn btn-primary">Save Changes</button>
            <button type="button" class="btn btn-secondary" onclick="document.getElementById('editUserCard').style.display='none'">Cancel</button>
        </div>
    </form>
</div>

<script>
const currentAdminId = <?= (int) $currentUser['id'] ?>;

async function loadUsers(page = 1) {
    clearAlert('usersAlert');
    const params = new URLSearchParams({ page: String(page), limit: '10' });
    const search = document.getElementById('searchInput').value.trim();
    const role = document.getElementById('roleFilter').value;
    const status = document.getElementById('statusFilter').value;
    if (search) params.set('search', search);
    if (role) params.set('role', role);
    if (status) params.set('status', status);

    try {
        const res = await apiFetch(`/api/admin/users/index.php?${params.toString()}`);
        const { users, pagination } = res.data;
        const tbody = document.getElementById('usersBody');

        tbody.innerHTML = users.length ? users.map(u => {
            const isSelf = Number(u.id) === currentAdminId;
            const nextStatus = u.status === 'ACTIVE' ? 'INACTIVE' : 'ACTIVE';
            return `
                <tr>
                    <td>${escapeHtml(u.id)}</td>
                    <td>${escapeHtml(u.full_name)}</td>
                    <td>${escapeHtml(u.email)}</td>
                    <td>${escapeHtml(u.phone || '-')}</td>
                    <td>
                        <select ${isSelf ? 'disabled' : ''} onchange="changeRole(${Number(u.id)}, this.value)">
                            <option value="ADMIN" ${u.role === 'ADMIN' ? 'selected' : ''}>ADMIN</option>
                            <option value="MANAGER" ${u.role === 'MANAGER' ? 'selected' : ''}>MANAGER</option>
                            <option value="CUSTOMER" ${u.role === 'CUSTOMER' ? 'selected' : ''}>CUSTOMER</option>
                        </select>
                    </td>
                    <td>${statusBadge(u.status)}</td>
                    <td class="actions-cell">
                        <button type="button" class="btn btn-secondary btn-sm" onclick='openEdit(${JSON.stringify(u)})'>Edit</button>
                        <button type="button" class="btn btn-sm ${u.status === 'ACTIVE' ? 'btn-danger' : 'btn-success'}"
                            ${isSelf && nextStatus === 'INACTIVE' ? 'disabled' : ''}
                            onclick="toggleStatus(${Number(u.id)}, '${nextStatus}')">
                            ${u.status === 'ACTIVE' ? 'Deactivate' : 'Activate'}
                        </button>
                    </td>
                </tr>
            `;
        }).join('') : '<tr><td colspan="7">No users found.</td></tr>';

        const totalPages = Math.max(1, pagination.total_pages || 1);
        document.getElementById('paginationBar').innerHTML = `
            <span>Page ${pagination.current_page} of ${totalPages} (${pagination.total_users} users)</span>
            <div class="actions-cell">
                <button type="button" class="btn btn-secondary btn-sm" ${pagination.current_page <= 1 ? 'disabled' : ''} onclick="loadUsers(${pagination.current_page - 1})">Previous</button>
                <button type="button" class="btn btn-secondary btn-sm" ${pagination.current_page >= totalPages ? 'disabled' : ''} onclick="loadUsers(${pagination.current_page + 1})">Next</button>
            </div>
        `;
    } catch (err) {
        showAlert('usersAlert', err.message, 'error');
    }
}

function openEdit(u) {
    document.getElementById('edit_id').value = u.id;
    document.getElementById('edit_name').value = u.full_name;
    document.getElementById('edit_email').value = u.email;
    document.getElementById('edit_phone').value = u.phone || '';
    document.getElementById('editUserCard').style.display = 'block';
}

document.getElementById('createManagerForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    clearAlert('usersAlert');
    try {
        await apiFetch('/api/admin/users/create.php', {
            method: 'POST',
            body: JSON.stringify({
                full_name: document.getElementById('mgr_name').value.trim(),
                email: document.getElementById('mgr_email').value.trim(),
                phone: document.getElementById('mgr_phone').value.trim(),
                password: document.getElementById('mgr_password').value
            })
        });
        e.target.reset();
        showAlert('usersAlert', 'Manager account created successfully.', 'success');
        loadUsers(1);
    } catch (err) {
        showAlert('usersAlert', err.message, 'error');
    }
});

document.getElementById('editUserForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    clearAlert('usersAlert');
    const id = document.getElementById('edit_id').value;
    try {
        await apiFetch(`/api/admin/users/update.php?id=${id}`, {
            method: 'PUT',
            body: JSON.stringify({
                full_name: document.getElementById('edit_name').value.trim(),
                email: document.getElementById('edit_email').value.trim(),
                phone: document.getElementById('edit_phone').value.trim()
            })
        });
        document.getElementById('editUserCard').style.display = 'none';
        showAlert('usersAlert', 'User updated successfully.', 'success');
        loadUsers(1);
    } catch (err) {
        showAlert('usersAlert', err.message, 'error');
    }
});

async function toggleStatus(id, status) {
    clearAlert('usersAlert');
    try {
        await apiFetch(`/api/admin/users/status.php?id=${id}`, {
            method: 'PATCH',
            body: JSON.stringify({ status })
        });
        showAlert('usersAlert', `User status updated to ${status}.`, 'success');
        loadUsers(1);
    } catch (err) {
        showAlert('usersAlert', err.message, 'error');
    }
}

async function changeRole(id, role) {
    clearAlert('usersAlert');
    try {
        await apiFetch(`/api/admin/users/role.php?id=${id}`, {
            method: 'PATCH',
            body: JSON.stringify({ role })
        });
        showAlert('usersAlert', `User role updated to ${role}.`, 'success');
        loadUsers(1);
    } catch (err) {
        showAlert('usersAlert', err.message, 'error');
        loadUsers(1);
    }
}

loadUsers(1);
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
