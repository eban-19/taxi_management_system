<?php

declare(strict_types=1);

require_once __DIR__ . '/../classes/VisitorTracker.php';

$pageTitle = $pageTitle ?? 'Taxi Service Management System';
$currentUser = $currentUser ?? null;
$activeNav = $activeNav ?? '';

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
VisitorTracker::logPageView($requestPath);

$isAdminOrManager = $currentUser && in_array($currentUser['role'], ['ADMIN', 'MANAGER'], true);
$isDriver = $currentUser && $currentUser['role'] === 'DRIVER';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="stylesheet" href="/taxi_management_system/assets/css/styles.css?v=<?= filemtime(__DIR__ . '/../assets/css/styles.css') ?>">
    <script src="/taxi_management_system/assets/js/api.js?v=<?= filemtime(__DIR__ . '/../assets/js/api.js') ?>"></script>
</head>
<body>
<?php if ($currentUser): ?>
<div class="app-layout">
    <div id="sidebarOverlay" class="sidebar-overlay" onclick="toggleSidebar(false)"></div>
    <aside id="appSidebar" class="sidebar">
        <a href="/taxi_management_system/index.php" class="sidebar-brand">
            <img src="/taxi_management_system/assets/images/logo.jpg" alt="Taxi Service Logo" class="brand-logo">
            <span>Taxi Service</span>
        </a>

        <nav class="sidebar-nav">
            <?php if ($isAdminOrManager): ?>
                <div class="sidebar-section">Overview</div>
                <a href="/taxi_management_system/admin/dashboard.php" class="sidebar-link <?= $activeNav === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
                <a href="/taxi_management_system/admin/statistics.php" class="sidebar-link <?= $activeNav === 'statistics' ? 'active' : '' ?>">Visitor Statistics</a>

                <div class="sidebar-section">Operations</div>
                <a href="/taxi_management_system/admin/bookings.php" class="sidebar-link <?= $activeNav === 'bookings' ? 'active' : '' ?>">Bookings</a>
                <a href="/taxi_management_system/admin/services.php" class="sidebar-link <?= $activeNav === 'services' ? 'active' : '' ?>">Taxi Services</a>
                <a href="/taxi_management_system/admin/vehicles.php" class="sidebar-link <?= $activeNav === 'vehicles' ? 'active' : '' ?>">Vehicles &amp; Types</a>
                <a href="/taxi_management_system/admin/drivers.php" class="sidebar-link <?= $activeNav === 'drivers' ? 'active' : '' ?>">Drivers</a>

                <?php if ($currentUser['role'] === 'ADMIN'): ?>
                    <div class="sidebar-section">Administration</div>
                    <a href="/taxi_management_system/admin/users.php" class="sidebar-link <?= $activeNav === 'users' ? 'active' : '' ?>">Users</a>
                    <a href="/taxi_management_system/admin/driver-applications.php" class="sidebar-link <?= $activeNav === 'driver_applications' ? 'active' : '' ?>">Driver Applications</a>
                <?php endif; ?>
            <?php elseif ($isDriver): ?>
                <div class="sidebar-section">Driver Portal</div>
                <a href="/taxi_management_system/driver/dashboard.php" class="sidebar-link <?= $activeNav === 'driver_dashboard' ? 'active' : '' ?>">Dashboard</a>
                <a href="/taxi_management_system/driver/bookings.php" class="sidebar-link <?= $activeNav === 'driver_bookings' ? 'active' : '' ?>">Assigned Bookings</a>
                <a href="/taxi_management_system/driver/profile.php" class="sidebar-link <?= $activeNav === 'driver_profile' ? 'active' : '' ?>">My Profile</a>
            <?php else: ?>
                <div class="sidebar-section">Customer Menu</div>
                <a href="/taxi_management_system/tourist/index.php" class="sidebar-link <?= $activeNav === 'tourist_home' ? 'active' : '' ?>">Explore Portal</a>
                <a href="/taxi_management_system/tourist/services.php" class="sidebar-link <?= $activeNav === 'tourist_services' ? 'active' : '' ?>">Taxi Services</a>
                <a href="/taxi_management_system/tourist/booking.php" class="sidebar-link <?= $activeNav === 'tourist_booking' ? 'active' : '' ?>">Book a Taxi</a>
                <a href="/taxi_management_system/tourist/bookings.php" class="sidebar-link <?= $activeNav === 'tourist_bookings' ? 'active' : '' ?>">My Bookings</a>
            <?php endif; ?>
        </nav>

        <div class="sidebar-footer">
            <div>
                <div class="sidebar-user-name"><?= htmlspecialchars($currentUser['full_name'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="sidebar-user-role"><?= htmlspecialchars($currentUser['role'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <button type="button" class="btn btn-secondary btn-sm" style="width: 100%;" onclick="logoutUser()">Sign Out</button>
        </div>
    </aside>

    <div class="main-wrapper">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="nav-toggle sidebar-toggle" aria-label="Toggle navigation" onclick="toggleSidebar(true)">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                </button>
                <span class="topbar-title"><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="actions-cell">
                <?php if (!$isAdminOrManager && !$isDriver): ?>
                    <a href="/taxi_management_system/tourist/booking.php" class="btn btn-primary btn-sm">Quick Book</a>
                <?php endif; ?>
            </div>
        </header>
        <main class="content">
<?php else: ?>
<header class="navbar">
    <div class="nav-inner">
        <a href="/taxi_management_system/index.php" class="nav-brand">
            <img src="/taxi_management_system/assets/images/logo.jpg" alt="Taxi Service Logo" class="brand-logo">
            <span>Taxi Service</span>
        </a>
        <button class="nav-toggle" type="button" aria-label="Toggle navigation" onclick="document.getElementById('navLinks').classList.toggle('open')">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
        </button>
        <nav id="navLinks" class="nav-links">
            <a href="/taxi_management_system/tourist/index.php" class="<?= $activeNav === 'tourist_home' ? 'active' : '' ?>">Tourist Portal</a>
            <a href="/taxi_management_system/driver/register.php" class="<?= $activeNav === 'driver_register' ? 'active' : '' ?>">Become a Driver</a>
            <a href="/taxi_management_system/auth/login.php" class="<?= $activeNav === 'login' ? 'active' : '' ?>">Login</a>
            <a href="/taxi_management_system/auth/register.php" class="btn btn-primary btn-sm">Sign Up</a>
        </nav>
    </div>
</header>
<main class="public-main">
<?php endif; ?>
