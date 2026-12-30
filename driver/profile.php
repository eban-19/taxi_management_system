<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = requirePageRole(['DRIVER']);
$pageTitle = 'My Driver Profile';
$activeNav = 'driver_profile';

require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>Driver Profile</h1>
        <p class="page-subtitle">Update your contact information. License and vehicle assignments are managed by Admins.</p>
    </div>
    <a href="/taxi_management_system/driver/dashboard.php" class="btn btn-secondary btn-sm">Back to Dashboard</a>
</div>

<div id="profileAlert" class="alert"></div>

<div class="grid grid-2">
    <div class="card">
        <h2>Editable Details</h2>
        <form id="profileForm" class="form-grid">
            <div class="form-group">
                <label for="full_name">Full Name</label>
                <input type="text" id="full_name" required maxlength="150">
            </div>
            <div class="form-group">
                <label for="phone">Phone Number</label>
                <input type="text" id="phone" required maxlength="30">
            </div>
            <div>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>

    <div class="card">
        <h2>Verified Account Information</h2>
        <div id="readonlyInfo"><p class="page-subtitle">Loading...</p></div>
    </div>
</div>

<script>
async function loadProfile() {
    clearAlert('profileAlert');
    try {
        const res = await apiFetch('/api/driver/me.php');
        const { profile, vehicle } = res.data;

        document.getElementById('full_name').value = profile.full_name;
        document.getElementById('phone').value = profile.phone;

        document.getElementById('readonlyInfo').innerHTML = `
            <p style="font-size: 0.94rem; line-height: 1.8;">
                <strong>Email:</strong> ${escapeHtml(profile.email)}<br>
                <strong>Driving License:</strong> ${escapeHtml(profile.license_number)}<br>
                <strong>Verification Status:</strong> ${statusBadge(profile.verification_status)}<br>
                <strong>Account Status:</strong> ${statusBadge(profile.account_status)}<br>
                <strong>Availability:</strong> ${statusBadge(profile.availability_status)}<br>
                <strong>Assigned Vehicle:</strong> ${vehicle ? `${escapeHtml(vehicle.plate_number)} (${escapeHtml(vehicle.type_name)})` : 'None assigned'}
            </p>
            <p class="page-subtitle" style="margin-top: 0.75rem;">
                To update your driving license number, please contact an Admin for re-verification.
            </p>
        `;
    } catch (err) {
        showAlert('profileAlert', err.message, 'error');
    }
}

document.getElementById('profileForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    clearAlert('profileAlert');

    try {
        await apiFetch('/api/driver/profile.php', {
            method: 'PUT',
            body: JSON.stringify({
                full_name: document.getElementById('full_name').value.trim(),
                phone: document.getElementById('phone').value.trim()
            })
        });
        showAlert('profileAlert', 'Profile updated successfully.', 'success');
        loadProfile();
    } catch (err) {
        showAlert('profileAlert', err.message, 'error');
    }
});

loadProfile();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
