<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = currentPageUser();
if ($currentUser !== null) {
    header('Location: /taxi_management_system/tourist/index.php');
    exit;
}

$pageTitle = 'Sign Up - Taxi Service Management System';

require __DIR__ . '/../includes/header.php';
?>
<div class="auth-wrapper">
    <div class="card auth-box">
        <div class="auth-header">
            <img src="/taxi_management_system/assets/images/logo.jpg" alt="Taxi Service Logo" class="auth-logo">
            <h1>Create Your Account</h1>
            <p class="page-subtitle">Sign up to browse taxi services and book rides.</p>
        </div>

        <div id="registerAlert" class="alert"></div>

        <form id="registerForm" class="form-grid">
            <div class="form-grid form-grid-2">
                <div class="form-group">
                    <label for="full_name">Full Name</label>
                    <input type="text" id="full_name" required maxlength="150" placeholder="John Doe">
                </div>

                <div class="form-group">
                    <label for="phone">Phone (optional)</label>
                    <input type="text" id="phone" maxlength="30" placeholder="+1 234 567 8900">
                </div>
            </div>

            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" required maxlength="150" placeholder="you@example.com">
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

            <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 0.25rem;">Create Account</button>
        </form>

        <div class="auth-footer">
            Already have an account? <a href="/taxi_management_system/auth/login.php">Sign in</a>
        </div>
    </div>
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
