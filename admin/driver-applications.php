<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = requirePageRole(['ADMIN']);
$pageTitle = 'Driver Applications - Admin';
$activeNav = 'driver_applications';

require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>Driver Applications</h1>
        <p class="page-subtitle">Review self-registered driver applications and approve or reject accounts.</p>
    </div>
</div>

<div id="appsAlert" class="alert"></div>

<div class="card">
    <div class="toolbar">
        <input type="text" id="searchInput" placeholder="Search name, email, phone, license...">
        <select id="statusFilter">
            <option value="PENDING">PENDING</option>
            <option value="APPROVED">APPROVED</option>
            <option value="REJECTED">REJECTED</option>
            <option value="ALL">ALL</option>
        </select>
        <button type="button" class="btn btn-primary" onclick="loadApplications(1)">Filter</button>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Full Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>License Number</th>
                    <th>Verification</th>
                    <th>Account</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="appsBody"></tbody>
        </table>
    </div>
    <div class="pagination" id="paginationBar"></div>
</div>

<script>
async function loadApplications(page = 1) {
    clearAlert('appsAlert');
    const params = new URLSearchParams({
        page: String(page),
        limit: '10',
        verification_status: document.getElementById('statusFilter').value
    });
    const search = document.getElementById('searchInput').value.trim();
    if (search) params.set('search', search);

    try {
        const res = await apiFetch(`/api/admin/drivers/pending.php?${params.toString()}`);
        const { drivers, pagination } = res.data;

        document.getElementById('appsBody').innerHTML = drivers.length ? drivers.map(d => `
            <tr>
                <td>${escapeHtml(d.id)}</td>
                <td><strong>${escapeHtml(d.full_name)}</strong></td>
                <td>${escapeHtml(d.email || '-')}</td>
                <td>${escapeHtml(d.phone)}</td>
                <td>${escapeHtml(d.license_number)}</td>
                <td>${statusBadge(d.verification_status)}</td>
                <td>${statusBadge(d.account_status || 'N/A')}</td>
                <td class="actions-cell">
                    <a href="/taxi_management_system/admin/driver-application.php?id=${Number(d.id)}" class="btn btn-secondary btn-sm">Details</a>
                    ${d.verification_status !== 'APPROVED'
                        ? `<button type="button" class="btn btn-success btn-sm" onclick="verifyDriver(${Number(d.id)}, 'APPROVED')">Approve</button>`
                        : ''}
                    ${d.verification_status !== 'REJECTED'
                        ? `<button type="button" class="btn btn-danger btn-sm" onclick="verifyDriver(${Number(d.id)}, 'REJECTED')">Reject</button>`
                        : ''}
                </td>
            </tr>
        `).join('') : '<tr><td colspan="8">No driver applications found.</td></tr>';

        const totalPages = Math.max(1, pagination.total_pages || 1);
        document.getElementById('paginationBar').innerHTML = `
            <span>Page ${pagination.current_page} of ${totalPages} (${pagination.total_drivers} applications)</span>
            <div class="actions-cell">
                <button type="button" class="btn btn-secondary btn-sm" ${pagination.current_page <= 1 ? 'disabled' : ''} onclick="loadApplications(${pagination.current_page - 1})">Previous</button>
                <button type="button" class="btn btn-secondary btn-sm" ${pagination.current_page >= totalPages ? 'disabled' : ''} onclick="loadApplications(${pagination.current_page + 1})">Next</button>
            </div>
        `;
    } catch (err) {
        showAlert('appsAlert', err.message, 'error');
    }
}

async function verifyDriver(driverId, verification_status) {
    clearAlert('appsAlert');
    try {
        await apiFetch(`/api/admin/drivers/verify.php?id=${driverId}`, {
            method: 'PATCH',
            body: JSON.stringify({ verification_status })
        });
        showAlert('appsAlert', `Driver ${verification_status.toLowerCase()} successfully.`, 'success');
        loadApplications(1);
    } catch (err) {
        showAlert('appsAlert', err.message, 'error');
    }
}

loadApplications(1);
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
