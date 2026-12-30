<?php

declare(strict_types=1);

require_once __DIR__ . '/../classes/VisitorTracker.php';

$pageTitle = $pageTitle ?? 'Taxi Service Management System';
$currentUser = $currentUser ?? null;
$activeNav = $activeNav ?? '';

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
VisitorTracker::logPageView($requestPath);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="/taxi_management_system/assets/css/styles.css">
    <script src="/taxi_management_system/assets/js/api.js"></script>
</head>
<body>
<header class="navbar">
    <div class="nav-inner">
        <a href="/taxi_management_system/index.php" class="nav-brand">Taxi Service System (Group 4)</a>
        <button class="nav-toggle" type="button" onclick="document.getElementById('navLinks').classList.toggle('open')">Menu</button>
        <nav id="navLinks" class="nav-links">
            <?php if ($currentUser && in_array($currentUser['role'], ['ADMIN', 'MANAGER'], true)): ?>
                <a href="/taxi_management_system/admin/dashboard.php" class="<?= $activeNav === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
                <?php if ($currentUser['role'] === 'ADMIN'): ?>
                    <a href="/taxi_management_system/admin/users.php" class="<?= $activeNav === 'users' ? 'active' : '' ?>">Users</a>
                <?php endif; ?>
                <a href="/taxi_management_system/admin/services.php" class="<?= $activeNav === 'services' ? 'active' : '' ?>">Services</a>
                <a href="/taxi_management_system/admin/vehicles.php" class="<?= $activeNav === 'vehicles' ? 'active' : '' ?>">Vehicles</a>
                <a href="/taxi_management_system/admin/drivers.php" class="<?= $activeNav === 'drivers' ? 'active' : '' ?>">Drivers</a>
                <a href="/taxi_management_system/admin/bookings.php" class="<?= $activeNav === 'bookings' ? 'active' : '' ?>">Bookings</a>
                <a href="/taxi_management_system/admin/statistics.php" class="<?= $activeNav === 'statistics' ? 'active' : '' ?>">Statistics</a>
            <?php else: ?>
                <a href="/taxi_management_system/tourist/index.php" class="<?= $activeNav === 'tourist_home' ? 'active' : '' ?>">Tourist Portal</a>
                <a href="/taxi_management_system/tourist/services.php" class="<?= $activeNav === 'tourist_services' ? 'active' : '' ?>">Taxi Services</a>
                <?php if ($currentUser): ?>
                    <a href="/taxi_management_system/tourist/booking.php" class="<?= $activeNav === 'tourist_booking' ? 'active' : '' ?>">Book Taxi</a>
                    <a href="/taxi_management_system/tourist/bookings.php" class="<?= $activeNav === 'tourist_bookings' ? 'active' : '' ?>">My Bookings</a>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($currentUser): ?>
                <span class="nav-user"><?= htmlspecialchars($currentUser['full_name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($currentUser['role'], ENT_QUOTES, 'UTF-8') ?>)</span>
                <button type="button" class="btn btn-secondary btn-sm" onclick="logoutUser()">Logout</button>
            <?php else: ?>
                <a href="/taxi_management_system/auth/login.php" class="<?= $activeNav === 'login' ? 'active' : '' ?>">Login</a>
                <a href="/taxi_management_system/auth/register.php" class="btn btn-primary btn-sm">Sign Up</a>
            <?php endif; ?>
        </nav>
    </div>
</header>
<main class="container">
