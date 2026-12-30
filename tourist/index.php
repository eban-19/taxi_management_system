<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = currentPageUser();
$pageTitle = 'Tourist Portal - Taxi Service Management System';
$activeNav = 'tourist_home';

require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>Tourist Portal</h1>
        <p class="page-subtitle">Explore tourist services and order taxis powered by Group 4's REST API.</p>
    </div>
</div>

<div class="grid grid-3">
    <div class="card">
        <h3>Order a Taxi (Group 4)</h3>
        <p class="page-subtitle" style="margin-bottom: 1rem;">
            Browse active taxi services, view transparent fares, book rides, and track booking status in real time.
        </p>
        <?php if ($currentUser): ?>
            <div class="actions-cell">
                <a href="/taxi_management_system/tourist/services.php" class="btn btn-primary btn-sm">Browse Taxi Services</a>
                <a href="/taxi_management_system/tourist/booking.php" class="btn btn-secondary btn-sm">Book Now</a>
                <a href="/taxi_management_system/tourist/bookings.php" class="btn btn-secondary btn-sm">My Bookings</a>
            </div>
        <?php else: ?>
            <div class="actions-cell">
                <a href="/taxi_management_system/auth/login.php" class="btn btn-primary btn-sm">Sign In to Book</a>
                <a href="/taxi_management_system/auth/register.php" class="btn btn-secondary btn-sm">Sign Up</a>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <h3>Tourist Places</h3>
        <p class="page-subtitle" style="margin-bottom: 0.75rem;">
            Browse landmarks, parks, and cultural attractions.
        </p>
        <span class="badge badge-info">External Group Module (Integration Pending)</span>
    </div>

    <div class="card">
        <h3>Book Tickets</h3>
        <p class="page-subtitle" style="margin-bottom: 0.75rem;">
            Purchase entry tickets for events and attractions.
        </p>
        <span class="badge badge-info">External Group Module (Integration Pending)</span>
    </div>

    <div class="card">
        <h3>Reserve Hotels</h3>
        <p class="page-subtitle" style="margin-bottom: 0.75rem;">
            Find and reserve hotel rooms for your stay.
        </p>
        <span class="badge badge-info">External Group Module (Integration Pending)</span>
    </div>

    <div class="card">
        <h3>Reserve Restaurant Seats</h3>
        <p class="page-subtitle" style="margin-bottom: 0.75rem;">
            Book tables at partner restaurants.
        </p>
        <span class="badge badge-info">External Group Module (Integration Pending)</span>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
