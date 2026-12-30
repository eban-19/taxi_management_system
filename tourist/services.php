<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/page_guard.php';

$currentUser = requirePageRole(['CUSTOMER', 'ADMIN', 'MANAGER']);
$pageTitle = 'Taxi Services - Tourist Portal';
$activeNav = 'tourist_services';

require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h1>Available Taxi Services</h1>
        <p class="page-subtitle">Search active taxi providers and compare base fares and per-km rates.</p>
    </div>
    <a href="/taxi_management_system/tourist/booking.php" class="btn btn-primary">Book a Taxi</a>
</div>

<div id="servicesAlert" class="alert"></div>

<div class="card">
    <div class="toolbar">
        <input type="text" id="searchInput" placeholder="Search by service name, description, or provider...">
        <button type="button" class="btn btn-primary" onclick="loadServices(1)">Search</button>
    </div>

    <div id="servicesGrid" class="grid grid-3"></div>

    <div class="pagination" id="paginationBar"></div>
</div>

<script>
let currentPage = 1;

async function loadServices(page = 1) {
    currentPage = page;
    clearAlert('servicesAlert');
    const search = document.getElementById('searchInput').value.trim();

    const params = new URLSearchParams({
        page: String(page),
        limit: '9',
        status: 'ACTIVE'
    });
    if (search) params.set('search', search);

    try {
        const res = await apiFetch(`/api/services/index.php?${params.toString()}`);
        const { services, pagination } = res.data;
        const grid = document.getElementById('servicesGrid');

        if (!services.length) {
            grid.innerHTML = '<p class="page-subtitle">No active taxi services found.</p>';
        } else {
            grid.innerHTML = services.map(s => `
                <div class="card" style="margin-bottom: 0;">
                    <h3>${escapeHtml(s.service_name)}</h3>
                    <p class="page-subtitle" style="margin-bottom: 0.5rem;">Provider: ${escapeHtml(s.provider_name)}</p>
                    <p style="font-size: 0.9rem; margin-bottom: 0.75rem;">${escapeHtml(s.description || 'No description provided.')}</p>
                    <p style="font-size: 0.9rem; margin-bottom: 0.9rem;">
                        <strong>Base Fare:</strong> $${Number(s.base_fare).toFixed(2)}<br>
                        <strong>Per km:</strong> $${Number(s.price_per_km).toFixed(2)}
                    </p>
                    <a href="${BASE_PATH}/tourist/booking.php?service_id=${encodeURIComponent(s.id)}" class="btn btn-primary btn-sm">Book This Service</a>
                </div>
            `).join('');
        }

        renderPagination(pagination);
    } catch (err) {
        showAlert('servicesAlert', err.message, 'error');
    }
}

function renderPagination(p) {
    const bar = document.getElementById('paginationBar');
    const totalPages = Math.max(1, p.total_pages || 1);
    bar.innerHTML = `
        <span>Page ${p.current_page} of ${totalPages} (${p.total_services} services)</span>
        <div class="actions-cell">
            <button type="button" class="btn btn-secondary btn-sm" ${p.current_page <= 1 ? 'disabled' : ''} onclick="loadServices(${p.current_page - 1})">Previous</button>
            <button type="button" class="btn btn-secondary btn-sm" ${p.current_page >= totalPages ? 'disabled' : ''} onclick="loadServices(${p.current_page + 1})">Next</button>
        </div>
    `;
}

document.getElementById('searchInput').addEventListener('keydown', (e) => {
    if (e.key === 'Enter') loadServices(1);
});

loadServices(1);
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
