<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = currentPageUser();
if ($currentUser !== null) {
    $dest = in_array($currentUser['role'], ['ADMIN', 'MANAGER'], true)
        ? '/taxi_management_system/admin/dashboard.php'
        : '/taxi_management_system/tourist/index.php';
    header('Location: ' . $dest);
    exit;
}

$pageTitle = 'Login - Taxi Service Management System';
$activeNav = 'login';

require __DIR__ . '/../includes/header.php';
?>
<div class="card auth-box">
    <h1>Sign In</h1>
    <p class="page-subtitle" style="margin-bottom: 1rem;">Sign in with your Customer, Manager, or Admin account.</p>

    <div id="loginAlert" class="alert"></div>

    <form id="loginForm" class="form-grid">
        <div class="form-group">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" required autocomplete="email">
        </div>

        <div class="form-group">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" required autocomplete="current-password">
        </div>

        <button type="submit" class="btn btn-primary">Login</button>
    </form>

    <p class="page-subtitle" style="margin-top: 1rem;">
        New customer? <a href="/taxi_management_system/auth/register.php">Create an account</a>
    </p>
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
        } else {
            window.location.href = `${BASE_PATH}/tourist/index.php`;
        }
    } catch (err) {
        showAlert('loginAlert', err.message, 'error');
    }
});
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
