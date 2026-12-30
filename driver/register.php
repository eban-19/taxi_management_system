<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = currentPageUser();
if ($currentUser !== null) {
    $dest = $currentUser['role'] === 'DRIVER'
        ? '/taxi_management_system/driver/dashboard.php'
        : '/taxi_management_system/index.php';
    header('Location: ' . $dest);
    exit;
}

$pageTitle = 'Driver Registration - Taxi Service Management System';
$activeNav = 'driver_register';

require __DIR__ . '/../includes/header.php';
?>
<div class="auth-wrapper">
    <div class="card auth-box">
        <div class="auth-header">
            <img src="/taxi_management_system/assets/images/logo.jpg" alt="Taxi Service Logo" class="auth-logo">
            <h1>Driver Application</h1>
            <p class="page-subtitle">Apply to join as a verified driver. Applications require Admin approval.</p>
        </div>

        <div id="driverRegAlert" class="alert"></div>

        <form id="driverRegForm" class="form-grid">
            <div class="form-grid form-grid-2">
                <div class="form-group">
                    <label for="full_name">Full Name</label>
                    <input type="text" id="full_name" required maxlength="150" placeholder="John Driver">
                </div>
                <div class="form-group">
                    <label for="phone">Phone Number</label>
                    <input type="text" id="phone" required maxlength="30" placeholder="+1 234 567 8900">
                </div>
            </div>

            <div class="form-grid form-grid-2">
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" required maxlength="150" placeholder="driver@example.com">
                </div>
                <div class="form-group">
                    <label for="license_number">Driving License Number</label>
                    <input type="text" id="license_number" required maxlength="100" placeholder="DL-12345678">
                </div>
            </div>

            <div class="form-grid form-grid-2">
                <div class="form-group">
                    <label for="password">Password (min 8 chars)</label>
                    <input type="password" id="password" required minlength="8" maxlength="72" placeholder="Min 8 characters">
                </div>
                <div class="form-group">
                    <label for="password_confirmation">Confirm Password</label>
                    <input type="password" id="password_confirmation" required minlength="8" maxlength="72" placeholder="Re-enter password">
                </div>
            </div>

            <button type="submit" id="submitBtn" class="btn btn-primary" style="width: 100%; margin-top: 0.25rem;">
                Submit Driver Application
            </button>
        </form>

        <div class="auth-footer">
            Already approved? <a href="/taxi_management_system/auth/login.php">Sign in</a><br>
            Looking for a ride? <a href="/taxi_management_system/auth/register.php">Customer Sign Up</a>
        </div>
    </div>
</div>

<script>
document.getElementById('driverRegForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    clearAlert('driverRegAlert');
    const btn = document.getElementById('submitBtn');
    btn.disabled = true;

    const payload = {
        full_name: document.getElementById('full_name').value.trim(),
        phone: document.getElementById('phone').value.trim(),
        email: document.getElementById('email').value.trim(),
        license_number: document.getElementById('license_number').value.trim(),
        password: document.getElementById('password').value,
        password_confirmation: document.getElementById('password_confirmation').value
    };

    try {
        await apiFetch('/api/driver/register.php', {
            method: 'POST',
            skipCsrf: true,
            body: JSON.stringify(payload)
        });

        window.location.href = `${BASE_PATH}/driver/status.php?status=PENDING&submitted=1`;
    } catch (err) {
        showAlert('driverRegAlert', err.message, 'error');
        btn.disabled = false;
    }
});
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
