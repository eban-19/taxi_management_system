<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Database.php';
require_once __DIR__ . '/../../classes/ApiResponse.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid JSON request.'
    ], 400);
}

$fullName = $input['full_name'] ?? '';
$email = $input['email'] ?? '';
$phone = $input['phone'] ?? '';
$password = $input['password'] ?? '';
$confirmation = $input['password_confirmation'] ?? '';
$licenseNumber = $input['license_number'] ?? '';

if (
    !is_string($fullName) ||
    !is_string($email) ||
    !is_string($phone) ||
    !is_string($password) ||
    !is_string($confirmation) ||
    !is_string($licenseNumber)
) {
    ApiResponse::send([
        'success' => false,
        'message' => 'All registration fields must be valid strings.'
    ], 400);
}

$fullName = trim($fullName);
$email = strtolower(trim($email));
$phone = trim($phone);
$licenseNumber = strtoupper(trim($licenseNumber));

if (
    $fullName === '' ||
    strlen($fullName) > 150 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    strlen($email) > 150 ||
    $phone === '' ||
    strlen($phone) > 30 ||
    $licenseNumber === '' ||
    strlen($licenseNumber) > 100 ||
    strlen($password) < 8 ||
    strlen($password) > 72 ||
    $password !== $confirmation
) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Please provide valid full name, email, phone, driving license number, and matching password (8–72 characters).'
    ], 422);
}

try {
    $db = Database::getConnection();

    // Check duplicate email or license number before inserting.
    $emailCheck = $db->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $emailCheck->execute(['email' => $email]);
    if ($emailCheck->fetch()) {
        ApiResponse::send([
            'success' => false,
            'message' => 'An account with this email already exists.'
        ], 409);
    }

    $licenseCheck = $db->prepare('SELECT id FROM drivers WHERE license_number = :license_number LIMIT 1');
    $licenseCheck->execute(['license_number' => $licenseNumber]);
    if ($licenseCheck->fetch()) {
        ApiResponse::send([
            'success' => false,
            'message' => 'A driver with this driving license number already exists.'
        ], 409);
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $db->beginTransaction();

    $userStmt = $db->prepare(
        "INSERT INTO users (full_name, email, phone, password_hash, role, status)
         VALUES (:full_name, :email, :phone, :password_hash, 'DRIVER', 'INACTIVE')"
    );
    $userStmt->execute([
        'full_name' => $fullName,
        'email' => $email,
        'phone' => $phone,
        'password_hash' => $passwordHash,
    ]);

    $userId = (int) $db->lastInsertId();

    $driverStmt = $db->prepare(
        "INSERT INTO drivers (user_id, vehicle_id, full_name, phone, license_number, availability_status, verification_status)
         VALUES (:user_id, NULL, :full_name, :phone, :license_number, 'AVAILABLE', 'PENDING')"
    );
    $driverStmt->execute([
        'user_id' => $userId,
        'full_name' => $fullName,
        'phone' => $phone,
        'license_number' => $licenseNumber,
    ]);

    $driverId = (int) $db->lastInsertId();

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => 'Driver registration submitted successfully. Your application is awaiting Admin approval.',
        'data' => [
            'user_id' => $userId,
            'driver_id' => $driverId,
            'full_name' => $fullName,
            'email' => $email,
            'phone' => $phone,
            'license_number' => $licenseNumber,
            'role' => 'DRIVER',
            'account_status' => 'INACTIVE',
            'verification_status' => 'PENDING',
        ]
    ], 201);
} catch (PDOException $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    if ($e->getCode() === '23000') {
        ApiResponse::send([
            'success' => false,
            'message' => 'An account with this email or driving license number already exists.'
        ], 409);
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Driver registration failed.'
    ], 500);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Driver registration failed.'
    ], 500);
}
