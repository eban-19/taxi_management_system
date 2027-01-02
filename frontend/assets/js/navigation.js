const pageCleanupCallbacks = [];
let pjaxAbortController = null;

window.registerPageCleanup = function (fn) {
    if (typeof fn === 'function') {
        pageCleanupCallbacks.push(fn);
    }
};

function runPageCleanups() {
    while (pageCleanupCallbacks.length > 0) {
        const fn = pageCleanupCallbacks.pop();
        try {
            fn();
        } catch (_) {
            // Ignore cleanup errors during navigation.
        }
    }
}

function updateActiveSidebarLink(activeNav) {
    const links = document.querySelectorAll('#appSidebar .sidebar-link');
    links.forEach((link) => {
        const navKey = link.getAttribute('data-nav') || '';
        const isMatch = activeNav
            ? navKey === activeNav
            : link.pathname === window.location.pathname;
        link.classList.toggle('active', isMatch);
    });
}

function ensureExternalStylesheets(parsedDoc, baseUrl) {
    const existingHrefs = new Set(
        Array.from(document.head.querySelectorAll('link[rel="stylesheet"]'))
            .map((el) => {
                try {
                    return new URL(el.getAttribute('href'), window.location.href).href;
                } catch (_) {
                    return el.getAttribute('href') || '';
                }
            })
    );

    parsedDoc.head.querySelectorAll('link[rel="stylesheet"]').forEach((linkEl) => {
        const rawHref = linkEl.getAttribute('href');
        if (!rawHref) return;
        let absHref = rawHref;
        try {
            absHref = new URL(rawHref, baseUrl).href;
        } catch (_) {}
        if (!existingHrefs.has(absHref)) {
            const newLink = document.createElement('link');
            newLink.rel = 'stylesheet';
            newLink.href = absHref;
            document.head.appendChild(newLink);
            existingHrefs.add(absHref);
        }
    });
}

async function ensureExternalScripts(parsedDoc, baseUrl) {
    const coreScripts = ['/assets/js/config.js', '/assets/js/api.js', '/assets/js/auth.js', '/assets/js/navigation.js'];
    const loadedSrcs = new Set(
        Array.from(document.querySelectorAll('script[src]'))
            .map((el) => {
                try {
                    return new URL(el.getAttribute('src'), window.location.href).href;
                } catch (_) {
                    return el.getAttribute('src') || '';
                }
            })
    );

    const scriptEls = Array.from(parsedDoc.querySelectorAll('script[src]'));
    for (const scriptEl of scriptEls) {
        const rawSrc = scriptEl.getAttribute('src');
        if (!rawSrc) continue;

        let absUrl;
        try {
            absUrl = new URL(rawSrc, baseUrl);
        } catch (_) {
            continue;
        }

        if (coreScripts.some((core) => absUrl.pathname.endsWith(core))) {
            continue;
        }

        if (!loadedSrcs.has(absUrl.href)) {
            await new Promise((resolve, reject) => {
                const s = document.createElement('script');
                s.src = absUrl.href;
                s.onload = resolve;
                s.onerror = () => reject(new Error(`Failed to load script: ${absUrl.href}`));
                document.body.appendChild(s);
            });
            loadedSrcs.add(absUrl.href);
        }
    }
}

async function navigateTo(targetUrl, { pushState = true } = {}) {
    const mainContent = document.getElementById('mainContent');
    const sidebar = document.getElementById('appSidebar');
    if (!mainContent || !sidebar) {
        window.location.href = targetUrl;
        return;
    }

    if (pjaxAbortController) {
        pjaxAbortController.abort();
    }
    pjaxAbortController = new AbortController();

    toggleSidebar(false);
    mainContent.classList.add('is-loading');

    try {
        const response = await fetch(targetUrl, {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            signal: pjaxAbortController.signal
        });

        if (!response.ok || (response.redirected && !response.url.endsWith('.html'))) {
            window.location.href = targetUrl;
            return;
        }

        const html = await response.text();
        const parsedDoc = new DOMParser().parseFromString(html, 'text/html');
        const nextPageContent = parsedDoc.getElementById('pageContent');
        if (!nextPageContent) {
            window.location.href = targetUrl;
            return;
        }

        runPageCleanups();

        const finalUrl = response.url || targetUrl;
        ensureExternalStylesheets(parsedDoc, finalUrl);
        await ensureExternalScripts(parsedDoc, finalUrl);

        document.title = parsedDoc.title || document.title;
        mainContent.innerHTML = nextPageContent.innerHTML;

        if (pushState) {
            history.pushState({ url: finalUrl }, '', finalUrl);
        }

        window.scrollTo(0, 0);

        const inlineScripts = Array.from(parsedDoc.querySelectorAll('script:not([src])'));
        for (const scriptEl of inlineScripts) {
            const code = scriptEl.textContent || '';
            if (code.trim() !== '') {
                (0, eval)(`{\n${code}\n}`);
            }
        }
    } catch (err) {
        if (err && err.name === 'AbortError') {
            return;
        }
        window.location.href = targetUrl;
    } finally {
        mainContent.classList.remove('is-loading');
    }
}

function bindPjaxNavigation() {
    if (window.__pjaxNavBound) return;
    window.__pjaxNavBound = true;

    if (!history.state || !history.state.url) {
        history.replaceState({ url: window.location.href }, '', window.location.href);
    }

    document.addEventListener('click', (e) => {
        const link = e.target.closest('a.sidebar-link, a[data-pjax]');
        if (!link) return;

        if (
            e.defaultPrevented ||
            e.button !== 0 ||
            e.metaKey ||
            e.ctrlKey ||
            e.shiftKey ||
            e.altKey ||
            (link.target && link.target !== '_self')
        ) {
            return;
        }

        const href = link.getAttribute('href');
        if (!href || href.startsWith('#')) return;

        let targetUrl;
        try {
            targetUrl = new URL(link.href, window.location.href);
        } catch (_) {
            return;
        }

        if (targetUrl.origin !== window.location.origin) return;
        if (!document.getElementById('appSidebar') || !document.getElementById('mainContent')) return;

        e.preventDefault();
        if (targetUrl.href === window.location.href) {
            toggleSidebar(false);
            return;
        }
        navigateTo(targetUrl.href, { pushState: true });
    });

    window.addEventListener('popstate', () => {
        if (document.getElementById('appSidebar') && document.getElementById('mainContent')) {
            navigateTo(window.location.href, { pushState: false });
        }
    });
}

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

    const existingSidebar = document.getElementById('appSidebar');
    const existingMainContent = document.getElementById('mainContent');
    if (user && existingSidebar && existingMainContent) {
        const topbarTitle = document.querySelector('.topbar-title');
        if (topbarTitle) {
            topbarTitle.textContent = pageTitle;
        }
        updateActiveSidebarLink(activeNav);
        logPageVisit();
        return;
    }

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
                <a href="${bp}/admin/dashboard.html" data-nav="dashboard" class="sidebar-link ${activeNav === 'dashboard' ? 'active' : ''}">Dashboard</a>
                <a href="${bp}/admin/statistics.html" data-nav="statistics" class="sidebar-link ${activeNav === 'statistics' ? 'active' : ''}">Visitor Statistics</a>

                <div class="sidebar-section">User Management</div>
                <a href="${bp}/admin/users.html" data-nav="users" class="sidebar-link ${activeNav === 'users' ? 'active' : ''}">Users</a>
                <a href="${bp}/admin/driver-applications.html" data-nav="driver_applications" class="sidebar-link ${activeNav === 'driver_applications' ? 'active' : ''}">Driver Applications</a>

                <div class="sidebar-section">System Management</div>
                <a href="${bp}/admin/vehicle-types.html" data-nav="vehicle_types" class="sidebar-link ${activeNav === 'vehicle_types' ? 'active' : ''}">Vehicle Types</a>
                <a href="${bp}/admin/overrides.html" data-nav="overrides" class="sidebar-link ${activeNav === 'overrides' ? 'active' : ''}">Override Requests</a>

                <div class="sidebar-section">Monitoring</div>
                <a href="${bp}/admin/bookings.html" data-nav="bookings" class="sidebar-link ${activeNav === 'bookings' ? 'active' : ''}">Bookings</a>
                <a href="${bp}/admin/services.html" data-nav="services" class="sidebar-link ${activeNav === 'services' ? 'active' : ''}">Taxi Services</a>
                <a href="${bp}/admin/vehicles.html" data-nav="vehicles" class="sidebar-link ${activeNav === 'vehicles' ? 'active' : ''}">Vehicles</a>
                <a href="${bp}/admin/drivers.html" data-nav="drivers" class="sidebar-link ${activeNav === 'drivers' ? 'active' : ''}">Drivers</a>

                <div class="sidebar-section">Account</div>
                <a href="${bp}/profile.html" data-nav="profile_settings" class="sidebar-link ${activeNav === 'profile_settings' ? 'active' : ''}">Profile Settings</a>
            `;
        } else if (user.role === 'MANAGER') {
            navHtml = `
                <div class="sidebar-section">Overview</div>
                <a href="${bp}/admin/dashboard.html" data-nav="dashboard" class="sidebar-link ${activeNav === 'dashboard' ? 'active' : ''}">Dashboard</a>
                <a href="${bp}/admin/statistics.html" data-nav="statistics" class="sidebar-link ${activeNav === 'statistics' ? 'active' : ''}">Visitor Statistics</a>

                <div class="sidebar-section">Operations</div>
                <a href="${bp}/admin/bookings.html" data-nav="bookings" class="sidebar-link ${activeNav === 'bookings' ? 'active' : ''}">Bookings</a>
                <a href="${bp}/admin/services.html" data-nav="services" class="sidebar-link ${activeNav === 'services' ? 'active' : ''}">Taxi Services</a>
                <a href="${bp}/admin/vehicles.html" data-nav="vehicles" class="sidebar-link ${activeNav === 'vehicles' ? 'active' : ''}">Vehicles</a>
                <a href="${bp}/admin/drivers.html" data-nav="drivers" class="sidebar-link ${activeNav === 'drivers' ? 'active' : ''}">Drivers</a>

                <div class="sidebar-section">Account</div>
                <a href="${bp}/profile.html" data-nav="profile_settings" class="sidebar-link ${activeNav === 'profile_settings' ? 'active' : ''}">Profile Settings</a>
            `;
        } else if (isDriver) {
            navHtml = `
                <div class="sidebar-section">Driver Portal</div>
                <a href="${bp}/driver/dashboard.html" data-nav="driver_dashboard" class="sidebar-link ${activeNav === 'driver_dashboard' ? 'active' : ''}">Dashboard</a>
                <a href="${bp}/driver/bookings.html" data-nav="driver_bookings" class="sidebar-link ${activeNav === 'driver_bookings' ? 'active' : ''}">Assigned Bookings</a>
                <a href="${bp}/driver/profile.html" data-nav="driver_profile" class="sidebar-link ${activeNav === 'driver_profile' ? 'active' : ''}">My Profile</a>
            `;
        } else {
            navHtml = `
                <div class="sidebar-section">Customer Menu</div>
                <a href="${bp}/tourist/index.html" data-nav="tourist_home" class="sidebar-link ${activeNav === 'tourist_home' ? 'active' : ''}">Explore Portal</a>
                <a href="${bp}/tourist/services.html" data-nav="tourist_services" class="sidebar-link ${activeNav === 'tourist_services' ? 'active' : ''}">Taxi Services</a>
                <a href="${bp}/tourist/booking.html" data-nav="tourist_booking" class="sidebar-link ${activeNav === 'tourist_booking' ? 'active' : ''}">Book a Taxi</a>
                <a href="${bp}/tourist/bookings.html" data-nav="tourist_bookings" class="sidebar-link ${activeNav === 'tourist_bookings' ? 'active' : ''}">My Bookings</a>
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

        bindPjaxNavigation();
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
