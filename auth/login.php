<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = currentPageUser();
if ($currentUser !== null) {
    if (in_array($currentUser['role'], ['ADMIN', 'MANAGER'], true)) {
        $dest = '/taxi_management_system/admin/dashboard.php';
    } elseif ($currentUser['role'] === 'DRIVER') {
        $dest = '/taxi_management_system/driver/dashboard.php';
    } else {
        $dest = '/taxi_management_system/tourist/index.php';
    }
    header('Location: ' . $dest);
    exit;
}

$pageTitle = 'Login - Taxi Service Management System';
$activeNav = 'login';

require __DIR__ . '/../includes/header.php';
?>
<div class="auth-wrapper">
    <div class="card auth-box">
        <div class="auth-header">
            <img src="/taxi_management_system/assets/images/logo.jpg" alt="Taxi Service Logo" class="auth-logo">
            <h1>Welcome Back</h1>
            <p class="page-subtitle">Sign in to manage bookings or order a taxi.</p>
        </div>

        <div id="loginAlert" class="alert"></div>

        <form id="loginForm" class="form-grid">
            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" required autocomplete="email" placeholder="you@example.com">
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required autocomplete="current-password" placeholder="Enter your password">
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 0.25rem;">Sign In</button>
        </form>

        <div class="auth-footer">
            New customer? <a href="/taxi_management_system/auth/register.php">Create an account</a><br>
            Want to drive with us? <a href="/taxi_management_system/driver/register.php">Apply as a Driver</a>
        </div>
    </div>
</div>

<script>
document.getElementById('loginForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    clearAlert('loginAlert');

    const email = document.getElementById('email').value.trim();
    const password = document.getElementById('password').value;

    try {
        const res = await apiFetch('/api/auth/login.php', {
            method: 'POST',
            skipCsrf: true,
            body: JSON.stringify({ email, password })
        });

        const role = res.data?.role;
        if (role === 'ADMIN' || role === 'MANAGER') {
            window.location.href = `${BASE_PATH}/admin/dashboard.php`;
        } else if (role === 'DRIVER') {
            window.location.href = `${BASE_PATH}/driver/dashboard.php`;
        } else {
            window.location.href = `${BASE_PATH}/tourist/index.php`;
        }
    } catch (err) {
        const verStatus = err.payload?.data?.verification_status;
        if (verStatus === 'PENDING' || verStatus === 'REJECTED') {
            window.location.href = `${BASE_PATH}/driver/status.php?status=${encodeURIComponent(verStatus)}`;
            return;
        }
        showAlert('loginAlert', err.message, 'error');
    }
});
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
