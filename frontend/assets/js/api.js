let cachedCsrfToken = null;

async function getCsrfToken() {
    if (cachedCsrfToken) {
        return cachedCsrfToken;
    }

    const response = await fetch(`${APP_CONFIG.API_BASE_URL}/auth/csrf.php`, {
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

    const cleanPath = path.startsWith('/api/') ? path.slice(4) : path;
    const url = `${APP_CONFIG.API_BASE_URL}${cleanPath.startsWith('/') ? cleanPath : '/' + cleanPath}`;

    const response = await fetch(url, {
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

function closeAllDropdowns() {
    document.querySelectorAll('.dropdown-menu.open').forEach(menu => menu.classList.remove('open'));
}

function toggleActionMenu(btn, event) {
    if (event) event.stopPropagation();
    const menu = btn.nextElementSibling;
    const isOpen = menu && menu.classList.contains('open');
    closeAllDropdowns();
    if (!menu || isOpen) return;

    menu.classList.add('open');

    // Position using fixed coordinates so .table-wrap overflow never clips the menu.
    const rect = btn.getBoundingClientRect();
    const menuWidth = menu.offsetWidth || 175;
    const menuHeight = menu.offsetHeight || 140;

    let left = rect.right - menuWidth;
    if (left < 8) left = 8;

    let top = rect.bottom + 4;
    if (top + menuHeight > window.innerHeight - 8) {
        top = Math.max(8, rect.top - menuHeight - 4);
    }

    menu.style.left = `${left}px`;
    menu.style.top = `${top}px`;
}

window.addEventListener('scroll', closeAllDropdowns, true);
window.addEventListener('resize', closeAllDropdowns);

function openModal(id) {
    closeAllDropdowns();
    const el = document.getElementById(id);
    if (el) el.classList.add('open');
}

function closeModal(id) {
    const el = document.getElementById(id);
    if (el) el.classList.remove('open');
}

document.addEventListener('click', (e) => {
    if (!e.target.closest('.dropdown')) {
        closeAllDropdowns();
    }
    if (e.target.classList && e.target.classList.contains('modal-backdrop')) {
        e.target.classList.remove('open');
    }
});

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        closeAllDropdowns();
        document.querySelectorAll('.modal-backdrop.open').forEach(m => m.classList.remove('open'));
    }
});
