<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';
require_once __DIR__ . '/../../classes/Csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');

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
$availabilityStatus = strtoupper(trim((string) ($input['availability_status'] ?? 'AVAILABLE')));
$vehicleIdParam = $input['vehicle_id'] ?? null;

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

if (!in_array($availabilityStatus, ['AVAILABLE', 'BUSY', 'INACTIVE'], true)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid availability_status. Allowed values: AVAILABLE, BUSY, INACTIVE.'
    ], 422);
}

$vehicleId = null;
if ($vehicleIdParam !== null && $vehicleIdParam !== '') {
    $vehicleId = filter_var($vehicleIdParam, FILTER_VALIDATE_INT);
    if (!$vehicleId || $vehicleId < 1) {
        ApiResponse::send([
            'success' => false,
            'message' => 'Invalid vehicle_id.'
        ], 422);
    }

    if ($availabilityStatus === 'INACTIVE') {
        ApiResponse::send([
            'success' => false,
            'message' => 'Cannot assign a vehicle to an INACTIVE driver.'
        ], 422);
    }
}

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    if ($vehicleId !== null) {
        $vehicleStmt = $db->prepare(
            'SELECT id, availability_status FROM vehicles WHERE id = :id FOR UPDATE'
        );
        $vehicleStmt->execute(['id' => $vehicleId]);
        $vehicle = $vehicleStmt->fetch();

        if (!$vehicle) {
            $db->rollBack();

            ApiResponse::send([
                'success' => false,
                'message' => 'Selected vehicle does not exist.'
            ], 422);
        }

        if (in_array($vehicle['availability_status'], ['MAINTENANCE', 'INACTIVE'], true)) {
            $db->rollBack();

            ApiResponse::send([
                'success' => false,
                'message' => 'Cannot assign a vehicle that is in MAINTENANCE or INACTIVE status.'
            ], 409);
        }

        $driverCheckStmt = $db->prepare(
            'SELECT id FROM drivers WHERE vehicle_id = :vehicle_id LIMIT 1'
        );
        $driverCheckStmt->execute(['vehicle_id' => $vehicleId]);

        if ($driverCheckStmt->fetch()) {
            $db->rollBack();

            ApiResponse::send([
                'success' => false,
                'message' => 'This vehicle is already assigned to another driver.'
            ], 409);
        }
    }

    $stmt = $db->prepare(
        "INSERT INTO drivers
            (vehicle_id, full_name, phone, license_number, availability_status, verification_status)
         VALUES
            (:vehicle_id, :full_name, :phone, :license_number, :availability_status, 'APPROVED')"
    );
    $stmt->execute([
        'vehicle_id' => $vehicleId,
        'full_name' => $fullName,
        'phone' => $phone,
        'license_number' => $licenseNumber,
        'availability_status' => $availabilityStatus,
    ]);

    $driverId = (int) $db->lastInsertId();
    $db->commit();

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
        'message' => 'Driver registered successfully.',
        'data' => [
            'driver' => $fetchStmt->fetch()
        ]
    ], 201);
} catch (PDOException $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    if ($e->getCode() === '23000') {
        ApiResponse::send([
            'success' => false,
            'message' => 'A driver with this license number already exists.'
        ], 409);
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to register driver.'
    ], 500);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to register driver.'
    ], 500);
}
