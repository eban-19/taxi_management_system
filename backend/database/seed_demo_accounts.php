<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("This script can only run from the command line.\n");
}

require_once __DIR__ . '/../classes/Database.php';

$demoAccounts = [
    [
        'full_name' => 'Demo Admin',
        'email' => 'admin@taxi.com',
        'phone' => '+10000000001',
        'password' => 'Admin@1234',
        'role' => 'ADMIN',
        'status' => 'ACTIVE',
    ],
    [
        'full_name' => 'Demo Manager',
        'email' => 'manager@taxi.com',
        'phone' => '+10000000002',
        'password' => 'Manager@1234',
        'role' => 'MANAGER',
        'status' => 'ACTIVE',
    ],
    [
        'full_name' => 'Demo Driver',
        'email' => 'driver@taxi.com',
        'phone' => '+10000000003',
        'password' => 'Driver@1234',
        'role' => 'DRIVER',
        'status' => 'ACTIVE',
        'license_number' => 'DL-DEMO-1001',
    ],
    [
        'full_name' => 'Demo Tourist',
        'email' => 'tourist@taxi.com',
        'phone' => '+10000000004',
        'password' => 'Tourist@1234',
        'role' => 'CUSTOMER',
        'status' => 'ACTIVE',
    ],
];

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    $findUserStmt = $db->prepare(
        'SELECT id FROM users WHERE email = :email LIMIT 1'
    );

    $userStmt = $db->prepare(
        'INSERT INTO users (full_name, email, phone, password_hash, role, status)
         VALUES (:full_name, :email, :phone, :password_hash, :role, :status)'
    );

    $findDriverStmt = $db->prepare(
        'SELECT id FROM drivers WHERE user_id = :user_id OR license_number = :license_number LIMIT 1'
    );

    $driverStmt = $db->prepare(
        "INSERT INTO drivers
            (user_id, vehicle_id, full_name, phone, license_number, availability_status, verification_status)
         VALUES
            (:user_id, NULL, :full_name, :phone, :license_number, 'AVAILABLE', 'APPROVED')"
    );

    $results = [];

    foreach ($demoAccounts as $acc) {
        $findUserStmt->execute(['email' => $acc['email']]);
        $existingUser = $findUserStmt->fetch();

        if ($existingUser) {
            $userId = (int) $existingUser['id'];
            $userStatus = 'skipped (already exists)';
        } else {
            $userStmt->execute([
                'full_name' => $acc['full_name'],
                'email' => $acc['email'],
                'phone' => $acc['phone'],
                'password_hash' => password_hash($acc['password'], PASSWORD_DEFAULT),
                'role' => $acc['role'],
                'status' => $acc['status'],
            ]);
            $userId = (int) $db->lastInsertId();
            $userStatus = 'created';
        }

        if ($acc['role'] === 'DRIVER') {
            $findDriverStmt->execute([
                'user_id' => $userId,
                'license_number' => $acc['license_number'],
            ]);
            $existingDriver = $findDriverStmt->fetch();

            if (!$existingDriver) {
                $driverStmt->execute([
                    'user_id' => $userId,
                    'full_name' => $acc['full_name'],
                    'phone' => $acc['phone'],
                    'license_number' => $acc['license_number'],
                ]);
                if ($userStatus !== 'created') {
                    $userStatus = 'user existed, driver profile created';
                }
            }
        }

        $results[] = [
            'role' => $acc['role'],
            'email' => $acc['email'],
            'password' => $acc['password'],
            'result' => $userStatus,
        ];
    }

    $db->commit();

    echo "Demo accounts seed completed:\n";
    foreach ($results as $row) {
        echo sprintf("  %-8s | %-18s | %-12s | %s\n", $row['role'], $row['email'], $row['password'], $row['result']);
    }
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log($e->getMessage());
    fwrite(STDERR, "Seeding failed: " . $e->getMessage() . "\n");
    exit(1);
}
