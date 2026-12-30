<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = requirePageRole(['ADMIN']);
$driverId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$driverId || $driverId < 1) {
    header('Location: /taxi_management_system/admin/driver-applications.php');
    exit;
}

$pageTitle = 'Driver Application Details - Admin';
$activeNav = 'driver_applications';

require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>Driver Application #<?= (int) $driverId ?></h1>
        <p class="page-subtitle">Inspect submitted driver information and approve or reject the application.</p>
    </div>
    <a href="/taxi_management_system/admin/driver-applications.php" class="btn btn-secondary btn-sm">Back to Applications</a>
</div>

<div id="detailAlert" class="alert"></div>

<div class="card" id="detailCard">
    <p class="page-subtitle">Loading application details...</p>
</div>

<script>
const driverId = <?= (int) $driverId ?>;

async function loadDetails() {
    clearAlert('detailAlert');
    try {
        const res = await apiFetch(`/api/admin/drivers/show.php?id=${driverId}`);
        const d = res.data.driver;

        document.getElementById('detailCard').innerHTML = `
            <h2>${escapeHtml(d.full_name)}</h2>
            <p style="font-size: 0.95rem; line-height: 1.85; margin-bottom: 1.25rem;">
                <strong>Email:</strong> ${escapeHtml(d.email || '-')}<br>
                <strong>Phone:</strong> ${escapeHtml(d.phone)}<br>
                <strong>Driving License Number:</strong> ${escapeHtml(d.license_number)}<br>
                <strong>Verification Status:</strong> ${statusBadge(d.verification_status)}<br>
                <strong>Account Status:</strong> ${statusBadge(d.account_status || 'N/A')}<br>
                <strong>Availability Status:</strong> ${statusBadge(d.availability_status)}<br>
                <strong>Assigned Vehicle:</strong> ${d.plate_number ? `${escapeHtml(d.plate_number)} (${escapeHtml(d.vehicle_type || '')})` : 'None'}<br>
                <strong>Applied On:</strong> ${escapeHtml(d.created_at)}
            </p>
            <div class="actions-cell">
                ${d.verification_status !== 'APPROVED'
                    ? `<button type="button" class="btn btn-success" onclick="verify('APPROVED')">Approve Driver</button>`
                    : ''}
                ${d.verification_status !== 'REJECTED'
                    ? `<button type="button" class="btn btn-danger" onclick="verify('REJECTED')">Reject Application</button>`
                    : ''}
            </div>
        `;
    } catch (err) {
        showAlert('detailAlert', err.message, 'error');
        document.getElementById('detailCard').innerHTML = '';
    }
}

async function verify(verification_status) {
    clearAlert('detailAlert');
    try {
        await apiFetch(`/api/admin/drivers/verify.php?id=${driverId}`, {
            method: 'PATCH',
            body: JSON.stringify({ verification_status })
        });
        showAlert('detailAlert', `Driver ${verification_status.toLowerCase()} successfully.`, 'success');
        loadDetails();
    } catch (err) {
        showAlert('detailAlert', err.message, 'error');
    }
}

loadDetails();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
