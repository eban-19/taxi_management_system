<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = currentPageUser();
if ($currentUser !== null && $currentUser['role'] === 'DRIVER') {
    header('Location: /taxi_management_system/driver/dashboard.php');
    exit;
}

$status = strtoupper(trim($_GET['status'] ?? 'PENDING'));
if (!in_array($status, ['PENDING', 'REJECTED'], true)) {
    $status = 'PENDING';
}
$submitted = isset($_GET['submitted']) && $_GET['submitted'] === '1';

$pageTitle = 'Application Status - Driver Portal';
require __DIR__ . '/../includes/header.php';
?>
<div class="auth-wrapper">
    <div class="card auth-box" style="text-align: center;">
        <div class="auth-header">
            <img src="/taxi_management_system/assets/images/logo.jpg" alt="Taxi Service Logo" class="auth-logo">
            <h1>Driver Application Status</h1>
        </div>

        <?php if ($status === 'REJECTED'): ?>
            <div style="margin-bottom: 1rem;">
                <span class="badge badge-danger">REJECTED</span>
            </div>
            <p class="page-subtitle" style="margin-bottom: 1.25rem;">
                Your driver application was not approved. Please contact the system administrator for further details.
            </p>
        <?php else: ?>
            <div style="margin-bottom: 1rem;">
                <span class="badge badge-warning">PENDING APPROVAL</span>
            </div>
            <p class="page-subtitle" style="margin-bottom: 1.25rem;">
                <?= $submitted
                    ? 'Thank you for applying! Your driver application has been submitted and is awaiting Admin verification.'
                    : 'Your driver application is currently awaiting Admin approval. You will be able to sign in once approved.' ?>
            </p>
        <?php endif; ?>

        <div class="actions-cell" style="justify-content: center;">
            <a href="/taxi_management_system/auth/login.php" class="btn btn-primary btn-sm">Back to Login</a>
            <a href="/taxi_management_system/index.php" class="btn btn-secondary btn-sm">Home</a>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
