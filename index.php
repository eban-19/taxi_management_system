<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/page_guard.php';

$currentUser = currentPageUser();
$pageTitle = 'Taxi Service Management System';

require __DIR__ . '/includes/header.php';
?>
<section class="hero">
    <div class="hero-inner">
        <span class="hero-badge">Reliable City &amp; Airport Rides</span>
        <h1>Book Your Taxi Ride in Seconds</h1>
        <p>
            Compare verified taxi services, get instant fare estimates, and manage your bookings effortlessly from any device.
        </p>
        <div class="hero-actions">
            <?php if ($currentUser): ?>
                <?php if (in_array($currentUser['role'], ['ADMIN', 'MANAGER'], true)): ?>
                    <a href="/taxi_management_system/admin/dashboard.php" class="btn btn-accent">Open Dashboard</a>
                    <a href="/taxi_management_system/admin/bookings.php" class="btn btn-outline-light">Manage Bookings</a>
                <?php elseif ($currentUser['role'] === 'DRIVER'): ?>
                    <a href="/taxi_management_system/driver/dashboard.php" class="btn btn-accent">Driver Dashboard</a>
                    <a href="/taxi_management_system/driver/bookings.php" class="btn btn-outline-light">My Trips</a>
                <?php else: ?>
                    <a href="/taxi_management_system/tourist/booking.php" class="btn btn-accent">Book a Taxi</a>
                    <a href="/taxi_management_system/tourist/services.php" class="btn btn-outline-light">Browse Services</a>
                <?php endif; ?>
            <?php else: ?>
                <a href="/taxi_management_system/auth/register.php" class="btn btn-accent">Get Started</a>
                <a href="/taxi_management_system/driver/register.php" class="btn btn-outline-light">Apply as Driver</a>
                <a href="/taxi_management_system/auth/login.php" class="btn btn-outline-light">Sign In</a>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
