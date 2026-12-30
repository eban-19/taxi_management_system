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
        <p class="page-subtitle">Plan your trip, order a taxi, and explore local travel services.</p>
    </div>
</div>

<div class="grid grid-3">
    <div class="portal-card portal-card-featured">
        <div>
            <div class="portal-card-top">
                <span class="portal-icon portal-icon-amber">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/></svg>
                </span>
                <span class="badge badge-success">Available Now</span>
            </div>
            <h3>Order a Taxi</h3>
            <p class="page-subtitle">
                Browse active taxi services, compare transparent fares, book rides, and track booking status in real time.
            </p>
        </div>
        <div class="actions-cell">
            <?php if ($currentUser): ?>
                <a href="/taxi_management_system/tourist/services.php" class="btn btn-primary btn-sm">Browse Services</a>
                <a href="/taxi_management_system/tourist/booking.php" class="btn btn-secondary btn-sm">Book Now</a>
                <a href="/taxi_management_system/tourist/bookings.php" class="btn btn-secondary btn-sm">My Bookings</a>
            <?php else: ?>
                <a href="/taxi_management_system/auth/login.php" class="btn btn-primary btn-sm">Sign In to Book</a>
                <a href="/taxi_management_system/auth/register.php" class="btn btn-secondary btn-sm">Sign Up</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="portal-card">
        <div>
            <div class="portal-card-top">
                <span class="portal-icon portal-icon-emerald">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                </span>
                <span class="badge badge-info">Coming Soon</span>
            </div>
            <h3>Tourist Places</h3>
            <p class="page-subtitle">
                Discover landmarks, scenic parks, museums, and cultural attractions around the city.
            </p>
        </div>
    </div>

    <div class="portal-card">
        <div>
            <div class="portal-card-top">
                <span class="portal-icon portal-icon-purple">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/><path d="M13 5v2"/><path d="M13 17v2"/><path d="M13 11v2"/></svg>
                </span>
                <span class="badge badge-info">Coming Soon</span>
            </div>
            <h3>Book Tickets</h3>
            <p class="page-subtitle">
                Purchase entry tickets for guided tours, events, and popular local attractions.
            </p>
        </div>
    </div>

    <div class="portal-card">
        <div>
            <div class="portal-card-top">
                <span class="portal-icon portal-icon-blue">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"/><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"/><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"/><path d="M10 6h4"/><path d="M10 10h4"/><path d="M10 14h4"/><path d="M10 18h4"/></svg>
                </span>
                <span class="badge badge-info">Coming Soon</span>
            </div>
            <h3>Reserve Hotels</h3>
            <p class="page-subtitle">
                Compare rooms and reserve comfortable hotel stays near your destination.
            </p>
        </div>
    </div>

    <div class="portal-card">
        <div>
            <div class="portal-card-top">
                <span class="portal-icon portal-icon-rose">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path d="M7 2v20"/><path d="M21 15V2v0a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"/></svg>
                </span>
                <span class="badge badge-info">Coming Soon</span>
            </div>
            <h3>Reserve Restaurant Seats</h3>
            <p class="page-subtitle">
                Book tables in advance at top-rated local restaurants and cafes.
            </p>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
