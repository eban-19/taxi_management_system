function toggleSidebar(open) {
    document.getElementById('appSidebar')?.classList.toggle('open', open);
    document.getElementById('sidebarOverlay')?.classList.toggle('open', open);
}

function logPageVisit() {
    const pagePath = window.location.pathname;
    fetch(`${APP_CONFIG.API_BASE_URL}/visitor/track.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify({ page_path: pagePath })
    }).catch(() => {});
}

function renderLayout(user, options = {}) {
    const activeNav = options.activeNav || '';
    const pageTitle = options.pageTitle || document.title || 'Taxi Service Management System';
    const year = new Date().getFullYear();
    const bp = APP_CONFIG.BASE_PATH;

    const appRoot = document.getElementById('appRoot');
    const pageContent = document.getElementById('pageContent');
    if (!appRoot || !pageContent) return;

    const contentHtml = pageContent.innerHTML;

    if (user) {
        const isAdminOrManager = user.role === 'ADMIN' || user.role === 'MANAGER';
        const isDriver = user.role === 'DRIVER';

        let navHtml = '';
        if (user.role === 'ADMIN') {
            navHtml = `
                <div class="sidebar-section">Overview</div>
                <a href="${bp}/admin/dashboard.html" class="sidebar-link ${activeNav === 'dashboard' ? 'active' : ''}">Dashboard</a>
                <a href="${bp}/admin/statistics.html" class="sidebar-link ${activeNav === 'statistics' ? 'active' : ''}">Visitor Statistics</a>

                <div class="sidebar-section">User Management</div>
                <a href="${bp}/admin/users.html" class="sidebar-link ${activeNav === 'users' ? 'active' : ''}">Users</a>
                <a href="${bp}/admin/driver-applications.html" class="sidebar-link ${activeNav === 'driver_applications' ? 'active' : ''}">Driver Applications</a>

                <div class="sidebar-section">System Management</div>
                <a href="${bp}/admin/vehicle-types.html" class="sidebar-link ${activeNav === 'vehicle_types' ? 'active' : ''}">Vehicle Types</a>
                <a href="${bp}/admin/overrides.html" class="sidebar-link ${activeNav === 'overrides' ? 'active' : ''}">Override Requests</a>

                <div class="sidebar-section">Monitoring</div>
                <a href="${bp}/admin/bookings.html" class="sidebar-link ${activeNav === 'bookings' ? 'active' : ''}">Bookings</a>
                <a href="${bp}/admin/services.html" class="sidebar-link ${activeNav === 'services' ? 'active' : ''}">Taxi Services</a>
                <a href="${bp}/admin/vehicles.html" class="sidebar-link ${activeNav === 'vehicles' ? 'active' : ''}">Vehicles</a>
                <a href="${bp}/admin/drivers.html" class="sidebar-link ${activeNav === 'drivers' ? 'active' : ''}">Drivers</a>

                <div class="sidebar-section">Account</div>
                <a href="${bp}/profile.html" class="sidebar-link ${activeNav === 'profile_settings' ? 'active' : ''}">Profile Settings</a>
            `;
        } else if (user.role === 'MANAGER') {
            navHtml = `
                <div class="sidebar-section">Overview</div>
                <a href="${bp}/admin/dashboard.html" class="sidebar-link ${activeNav === 'dashboard' ? 'active' : ''}">Dashboard</a>
                <a href="${bp}/admin/statistics.html" class="sidebar-link ${activeNav === 'statistics' ? 'active' : ''}">Visitor Statistics</a>

                <div class="sidebar-section">Operations</div>
                <a href="${bp}/admin/bookings.html" class="sidebar-link ${activeNav === 'bookings' ? 'active' : ''}">Bookings</a>
                <a href="${bp}/admin/services.html" class="sidebar-link ${activeNav === 'services' ? 'active' : ''}">Taxi Services</a>
                <a href="${bp}/admin/vehicles.html" class="sidebar-link ${activeNav === 'vehicles' ? 'active' : ''}">Vehicles</a>
                <a href="${bp}/admin/drivers.html" class="sidebar-link ${activeNav === 'drivers' ? 'active' : ''}">Drivers</a>

                <div class="sidebar-section">Account</div>
                <a href="${bp}/profile.html" class="sidebar-link ${activeNav === 'profile_settings' ? 'active' : ''}">Profile Settings</a>
            `;
        } else if (isDriver) {
            navHtml = `
                <div class="sidebar-section">Driver Portal</div>
                <a href="${bp}/driver/dashboard.html" class="sidebar-link ${activeNav === 'driver_dashboard' ? 'active' : ''}">Dashboard</a>
                <a href="${bp}/driver/bookings.html" class="sidebar-link ${activeNav === 'driver_bookings' ? 'active' : ''}">Assigned Bookings</a>
                <a href="${bp}/driver/profile.html" class="sidebar-link ${activeNav === 'driver_profile' ? 'active' : ''}">My Profile</a>
            `;
        } else {
            navHtml = `
                <div class="sidebar-section">Customer Menu</div>
                <a href="${bp}/tourist/index.html" class="sidebar-link ${activeNav === 'tourist_home' ? 'active' : ''}">Explore Portal</a>
                <a href="${bp}/tourist/services.html" class="sidebar-link ${activeNav === 'tourist_services' ? 'active' : ''}">Taxi Services</a>
                <a href="${bp}/tourist/booking.html" class="sidebar-link ${activeNav === 'tourist_booking' ? 'active' : ''}">Book a Taxi</a>
                <a href="${bp}/tourist/bookings.html" class="sidebar-link ${activeNav === 'tourist_bookings' ? 'active' : ''}">My Bookings</a>
            `;
        }

        appRoot.innerHTML = `
            <div class="app-layout">
                <div id="sidebarOverlay" class="sidebar-overlay" onclick="toggleSidebar(false)"></div>
                <aside id="appSidebar" class="sidebar">
                    <a href="${bp}/index.html" class="sidebar-brand">
                        <img src="${bp}/assets/images/logo.jpg" alt="Taxi Service Logo" class="brand-logo">
                        <span>Taxi Service</span>
                    </a>
                    <nav class="sidebar-nav">${navHtml}</nav>
                    <div class="sidebar-footer">
                        <div>
                            <div class="sidebar-user-name">${escapeHtml(user.full_name)}</div>
                            <div class="sidebar-user-role">${escapeHtml(user.role)}</div>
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
                            <span class="topbar-title">${escapeHtml(pageTitle)}</span>
                        </div>
                        <div class="actions-cell">
                            ${!isAdminOrManager && !isDriver ? `<a href="${bp}/tourist/booking.html" class="btn btn-primary btn-sm">Quick Book</a>` : ''}
                        </div>
                    </header>
                    <main class="content" id="mainContent">${contentHtml}</main>
                    <footer class="footer">&copy; ${year} Taxi Service Management System</footer>
                </div>
            </div>
        `;
    } else {
        appRoot.innerHTML = `
            <header class="navbar">
                <div class="nav-inner">
                    <a href="${bp}/index.html" class="nav-brand">
                        <img src="${bp}/assets/images/logo.jpg" alt="Taxi Service Logo" class="brand-logo">
                        <span>Taxi Service</span>
                    </a>
                    <button class="nav-toggle" type="button" aria-label="Toggle navigation" onclick="document.getElementById('navLinks').classList.toggle('open')">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                    </button>
                    <nav id="navLinks" class="nav-links">
                        <a href="${bp}/tourist/index.html" class="${activeNav === 'tourist_home' ? 'active' : ''}">Tourist Portal</a>
                        <a href="${bp}/driver/register.html" class="${activeNav === 'driver_register' ? 'active' : ''}">Become a Driver</a>
                        <a href="${bp}/login.html" class="${activeNav === 'login' ? 'active' : ''}">Login</a>
                        <a href="${bp}/register.html" class="btn btn-primary btn-sm">Sign Up</a>
                    </nav>
                </div>
            </header>
            <main class="public-main" id="mainContent">${contentHtml}</main>
            <footer class="footer">&copy; ${year} Taxi Service Management System</footer>
        `;
    }

    logPageVisit();
}
