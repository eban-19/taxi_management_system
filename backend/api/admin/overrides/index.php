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

$user = Auth::requireRole(['ADMIN', 'MANAGER']);
$db = Database::getConnection();

$status = strtoupper(trim($_GET['status'] ?? ''));
$conditions = [];
$params = [];

if ($user['role'] === 'MANAGER') {
    $conditions[] = 'r.requested_by = :requested_by';
    $params['requested_by'] = (int) $user['id'];
}

if ($status !== '' && $status !== 'ALL') {
    if (!in_array($status, ['PENDING', 'APPROVED', 'REJECTED'], true)) {
        ApiResponse::send(['success' => false, 'message' => 'Invalid status filter.'], 400);
    }
    $conditions[] = 'r.status = :status';
    $params['status'] = $status;
}

$where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

try {
    $stmt = $db->prepare(
        "SELECT
            r.id,
            r.booking_id,
            b.booking_reference,
            b.booking_status AS current_booking_status,
            r.requested_by,
            req.full_name AS requested_by_name,
            r.requested_role,
            r.target_status,
            r.reason,
            r.explanation,
            r.evidence_note,
            r.status,
            r.reviewed_by,
            rev.full_name AS reviewed_by_name,
            r.reviewed_at,
            r.review_note,
            r.created_at
         FROM booking_override_requests r
         INNER JOIN bookings b ON r.booking_id = b.id
         INNER JOIN users req ON r.requested_by = req.id
         LEFT JOIN users rev ON r.reviewed_by = rev.id
         $where
         ORDER BY FIELD(r.status, 'PENDING', 'APPROVED', 'REJECTED'), r.created_at DESC"
    );
    $stmt->execute($params);

    ApiResponse::send([
        'success' => true,
        'message' => 'Override requests retrieved successfully.',
        'data' => [
            'override_requests' => $stmt->fetchAll()
        ]
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to retrieve override requests.'
    ], 500);
}
