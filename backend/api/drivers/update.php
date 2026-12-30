<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';
require_once __DIR__ . '/../../classes/Csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
    header('Allow: PUT');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

Auth::requireRole(['ADMIN', 'MANAGER']);

if (!Csrf::validate()) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid or missing CSRF token.'
    ], 403);
}

$driverId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$driverId || $driverId < 1) {
    ApiResponse::send([
        'success' => false,
        'message' => 'A valid driver ID is required.'
    ], 400);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid JSON request body.'
    ], 400);
}

$fullName = $input['full_name'] ?? '';
$phone = $input['phone'] ?? '';
$licenseNumber = $input['license_number'] ?? '';

if (!is_string($fullName) || !is_string($phone) || !is_string($licenseNumber)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Full name, phone, and license number must be strings.'
    ], 400);
}

$fullName = trim($fullName);
$phone = trim($phone);
$licenseNumber = strtoupper(trim($licenseNumber));

if ($fullName === '' || strlen($fullName) > 150) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Full name is required and must not exceed 150 characters.'
    ], 422);
}

if ($phone === '' || strlen($phone) > 30) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Phone number is required and must not exceed 30 characters.'
    ], 422);
}

if ($licenseNumber === '' || strlen($licenseNumber) > 100) {
    ApiResponse::send([
        'success' => false,
        'message' => 'License number is required and must not exceed 100 characters.'
    ], 422);
}

try {
    $db = Database::getConnection();

    $existingStmt = $db->prepare('SELECT id FROM drivers WHERE id = :id LIMIT 1');
    $existingStmt->execute(['id' => $driverId]);

    if (!$existingStmt->fetch()) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Driver not found.'
        ], 404);
    }

    $updateStmt = $db->prepare(
        'UPDATE drivers
         SET full_name = :full_name,
             phone = :phone,
             license_number = :license_number
         WHERE id = :id'
    );
    $updateStmt->execute([
        'full_name' => $fullName,
        'phone' => $phone,
        'license_number' => $licenseNumber,
        'id' => $driverId,
    ]);

    $fetchStmt = $db->prepare(
        'SELECT
            d.id,
            d.vehicle_id,
            v.plate_number,
            d.full_name,
            d.phone,
            d.license_number,
            d.availability_status,
            d.created_at,
            d.updated_at
         FROM drivers d
         LEFT JOIN vehicles v ON d.vehicle_id = v.id
         WHERE d.id = :id
         LIMIT 1'
    );
    $fetchStmt->execute(['id' => $driverId]);

    ApiResponse::send([
        'success' => true,
        'message' => 'Driver details updated successfully.',
        'data' => [
            'driver' => $fetchStmt->fetch()
        ]
    ]);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        ApiResponse::send([
            'success' => false,
            'message' => 'A driver with this license number already exists.'
        ], 409);
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to update driver details.'
    ], 500);
}
