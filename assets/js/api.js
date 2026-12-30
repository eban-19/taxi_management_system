const BASE_PATH = '/taxi_management_system';
let cachedCsrfToken = null;

async function getCsrfToken() {
    if (cachedCsrfToken) {
        return cachedCsrfToken;
    }

    const response = await fetch(`${BASE_PATH}/api/auth/csrf.php`, {
        method: 'GET',
        credentials: 'same-origin'
    });

    const json = await response.json();
    if (!response.ok || !json.success) {
        throw new Error(json.message || 'Failed to obtain CSRF token.');
    }

    cachedCsrfToken = json.data.csrf_token;
    return cachedCsrfToken;
}

async function apiFetch(path, options = {}) {
    const method = (options.method || 'GET').toUpperCase();
    const headers = { ...(options.headers || {}) };

    if (options.body && !headers['Content-Type']) {
        headers['Content-Type'] = 'application/json';
    }

    if (['POST', 'PUT', 'PATCH', 'DELETE'].includes(method) && !options.skipCsrf) {
        headers['X-CSRF-Token'] = await getCsrfToken();
    }

    const response = await fetch(`${BASE_PATH}${path}`, {
        ...options,
        method,
        headers,
        credentials: 'same-origin'
    });

    const data = await response.json().catch(() => ({
        success: false,
        message: 'Unexpected server response.'
    }));

    if (!response.ok || !data.success) {
        const error = new Error(data.message || `Request failed (${response.status})`);
        error.status = response.status;
        error.payload = data;
        throw error;
    }

    return data;
}

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function showAlert(elementId, message, type = 'info') {
    const el = document.getElementById(elementId);
    if (!el) return;
    el.className = `alert alert-${type} show`;
    el.textContent = message;
}

function clearAlert(elementId) {
    const el = document.getElementById(elementId);
    if (!el) return;
    el.className = 'alert';
    el.textContent = '';
}

function statusBadge(status) {
    const s = String(status || '').toUpperCase();
    let cls = 'badge-info';

    if (['ACTIVE', 'AVAILABLE', 'APPROVED', 'COMPLETED', 'CONFIRMED'].includes(s)) {
        cls = 'badge-success';
    } else if (['PENDING', 'BUSY', 'ASSIGNED', 'IN_PROGRESS', 'MAINTENANCE'].includes(s)) {
        cls = 'badge-warning';
    } else if (['INACTIVE', 'CANCELLED', 'REJECTED'].includes(s)) {
        cls = 'badge-danger';
    }

    return `<span class="badge ${cls}">${escapeHtml(s)}</span>`;
}

async function logoutUser() {
    try {
        await apiFetch('/api/auth/logout.php', { method: 'POST', skipCsrf: true });
    } catch (_) {
        // Redirect even if session already expired.
    }
    window.location.href = `${BASE_PATH}/auth/login.php`;
}
