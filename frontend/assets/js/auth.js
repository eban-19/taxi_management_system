let cachedCurrentUser = null;

async function getCurrentUser(forceRefresh = false) {
    if (!forceRefresh && cachedCurrentUser) {
        return cachedCurrentUser;
    }
    try {
        const res = await apiFetch('/auth/me.php');
        cachedCurrentUser = res.data || null;
        return cachedCurrentUser;
    } catch (_) {
        cachedCurrentUser = null;
        return null;
    }
}

function getRoleHomeUrl(role) {
    if (role === 'ADMIN' || role === 'MANAGER') {
        return `${APP_CONFIG.BASE_PATH}/admin/dashboard.html`;
    }
    if (role === 'DRIVER') {
        return `${APP_CONFIG.BASE_PATH}/driver/dashboard.html`;
    }
    return `${APP_CONFIG.BASE_PATH}/tourist/index.html`;
}

async function requireAuth(allowedRoles = null) {
    const user = await getCurrentUser();
    if (!user) {
        window.location.href = `${APP_CONFIG.BASE_PATH}/login.html`;
        return null;
    }

    if (Array.isArray(allowedRoles) && !allowedRoles.includes(user.role)) {
        window.location.href = getRoleHomeUrl(user.role);
        return null;
    }

    return user;
}

async function redirectIfAuthenticated() {
    const user = await getCurrentUser();
    if (user) {
        window.location.href = getRoleHomeUrl(user.role);
        return true;
    }
    return false;
}

async function logoutUser() {
    try {
        await apiFetch('/auth/logout.php', { method: 'POST', skipCsrf: true });
    } catch (_) {
        // Redirect even if session already expired.
    }
    cachedCsrfToken = null;
    cachedCurrentUser = null;
    window.location.href = `${APP_CONFIG.BASE_PATH}/login.html`;
}
