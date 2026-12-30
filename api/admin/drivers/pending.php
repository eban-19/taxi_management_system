<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../classes/Auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

Auth::requireRole(['ADMIN']);
$db = Database::getConnection();

$page = max(1, (int) ($_GET['page'] ?? 1));
$limit = (int) ($_GET['limit'] ?? 10);
$limit = max(1, min($limit, 100));
$offset = ($page - 1) * $limit;

$search = trim($_GET['search'] ?? '');
$verificationStatus = strtoupper(trim($_GET['verification_status'] ?? 'PENDING'));

$conditions = [];
$params = [];

if ($verificationStatus !== '' && $verificationStatus !== 'ALL') {
    if (!in_array($verificationStatus, ['PENDING', 'APPROVED', 'REJECTED'], true)) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Invalid verification_status filter. Allowed: PENDING, APPROVED, REJECTED, ALL.'
        ], 400);
    }

    $conditions[] = 'd.verification_status = :verification_status';
    $params['verification_status'] = $verificationStatus;
}

if ($search !== '') {
    $conditions[] = '(
        d.full_name LIKE :search_name
        OR d.phone LIKE :search_phone
        OR d.license_number LIKE :search_license
        OR u.email LIKE :search_email
    )';

    $searchValue = '%' . $search . '%';
    $params['search_name'] = $searchValue;
    $params['search_phone'] = $searchValue;
    $params['search_license'] = $searchValue;
    $params['search_email'] = $searchValue;
}

$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

try {
    $countStmt = $db->prepare(
        "SELECT COUNT(*)
         FROM drivers d
         LEFT JOIN users u ON d.user_id = u.id
         $where"
    );
    $countStmt->execute($params);
    $totalApplications = (int) $countStmt->fetchColumn();

    $sql = "
        SELECT
            d.id,
            d.user_id,
            d.full_name,
            u.email,
            d.phone,
            d.license_number,
            d.availability_status,
            d.verification_status,
            u.status AS account_status,
            d.vehicle_id,
            v.plate_number,
            d.created_at,
            d.updated_at
        FROM drivers d
        LEFT JOIN users u ON d.user_id = u.id
        LEFT JOIN vehicles v ON d.vehicle_id = v.id
        $where
        ORDER BY d.created_at DESC, d.id DESC
        LIMIT $limit OFFSET $offset
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $applications = $stmt->fetchAll();

    ApiResponse::send([
        'success' => true,
        'message' => 'Driver applications retrieved successfully.',
        'data' => [
            'drivers' => $applications,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total_drivers' => $totalApplications,
                'total_pages' => (int) ceil($totalApplications / $limit)
            ]
        ]
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to retrieve driver applications.'
    ], 500);
}
