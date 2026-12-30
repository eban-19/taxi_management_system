<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = currentPageUser();
if ($currentUser !== null) {
    header('Location: /taxi_management_system/tourist/index.php');
    exit;
}

$pageTitle = 'Register - Taxi Service Management System';

require __DIR__ . '/../includes/header.php';
?>
<div class="card auth-box">
    <h1>Customer Registration</h1>
    <p class="page-subtitle" style="margin-bottom: 1rem;">Create a Customer account to browse and book taxi services.</p>

    <div id="registerAlert" class="alert"></div>

    <form id="registerForm" class="form-grid">
        <div class="form-group">
            <label for="full_name">Full Name</label>
            <input type="text" id="full_name" required maxlength="150">
        </div>

        <div class="form-group">
            <label for="email">Email</label>
            <input type="email" id="email" required maxlength="150">
        </div>

        <div class="form-group">
            <label for="phone">Phone (optional)</label>
            <input type="text" id="phone" maxlength="30">
        </div>

        <div class="form-group">
            <label for="password">Password (min 8 characters)</label>
            <input type="password" id="password" required minlength="8" maxlength="72">
        </div>

        <div class="form-group">
            <label for="password_confirmation">Confirm Password</label>
            <input type="password" id="password_confirmation" required minlength="8" maxlength="72">
        </div>

        <button type="submit" class="btn btn-primary">Create Account</button>
    </form>

    <p class="page-subtitle" style="margin-top: 1rem;">
        Already have an account? <a href="/taxi_management_system/auth/login.php">Sign in</a>
    </p>
</div>

<script>
document.getElementById('registerForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    clearAlert('registerAlert');

    const payload = {
        full_name: document.getElementById('full_name').value.trim(),
        email: document.getElementById('email').value.trim(),
        phone: document.getElementById('phone').value.trim(),
        password: document.getElementById('password').value,
        password_confirmation: document.getElementById('password_confirmation').value
    };

    try {
        await apiFetch('/api/auth/register.php', {
            method: 'POST',
            skipCsrf: true,
            body: JSON.stringify(payload)
        });

        showAlert('registerAlert', 'Account created! Redirecting to login...', 'success');
        setTimeout(() => {
            window.location.href = `${BASE_PATH}/auth/login.php`;
        }, 1200);
    } catch (err) {
        showAlert('registerAlert', err.message, 'error');
    }
});
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
