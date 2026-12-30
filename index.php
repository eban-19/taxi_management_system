<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/page_guard.php';

$currentUser = currentPageUser();
$pageTitle = 'Home - Taxi Service Management System';

require __DIR__ . '/includes/header.php';
?>
<div class="card">
    <div class="page-header">
        <div>
            <h1>Taxi Service Management System</h1>
            <p class="page-subtitle">Group 4 &mdash; Connecting taxi service providers and customers through RESTful PHP services.</p>
        </div>
    </div>

    <div class="grid grid-3" style="margin-top: 1rem;">
        <div class="card" style="margin-bottom: 0;">
            <h3>Tourist &amp; Customer Portal</h3>
            <p class="page-subtitle" style="margin-bottom: 1rem;">Browse active taxi services, estimate fares, place bookings, and track booking status.</p>
            <a href="/taxi_management_system/tourist/index.php" class="btn btn-primary">Open Tourist Portal</a>
        </div>

        <div class="card" style="margin-bottom: 0;">
            <h3>Account Access</h3>
            <p class="page-subtitle" style="margin-bottom: 1rem;">Sign in as a Customer, Manager, or Admin, or register a new Customer account.</p>
            <?php if ($currentUser): ?>
                <a href="<?= in_array($currentUser['role'], ['ADMIN', 'MANAGER'], true) ? '/taxi_management_system/admin/dashboard.php' : '/taxi_management_system/tourist/bookings.php' ?>" class="btn btn-primary">
                    Go to My Workspace
                </a>
            <?php else: ?>
                <div class="actions-cell">
                    <a href="/taxi_management_system/auth/login.php" class="btn btn-primary">Login</a>
                    <a href="/taxi_management_system/auth/register.php" class="btn btn-secondary">Register</a>
                </div>
            <?php endif; ?>
        </div>

        <div class="card" style="margin-bottom: 0;">
            <h3>API Health</h3>
            <p class="page-subtitle" style="margin-bottom: 1rem;">Verify REST API availability and MySQL database connectivity.</p>
            <a href="/taxi_management_system/api/health.php" target="_blank" class="btn btn-secondary">Check /api/health.php</a>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
