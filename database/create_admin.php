<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("This script can only run from the command line.\n");
}

require_once __DIR__ . '/../classes/Database.php';

try {
    $db = Database::getConnection();

    $check = $db->query(
        "SELECT COUNT(*) FROM users WHERE role = 'ADMIN'"
    );

    if ((int) $check->fetchColumn() > 0) {
        exit("An Admin account already exists. Setup stopped.\n");
    }

    echo "INITIAL ADMIN ACCOUNT SETUP\n";
    echo "Full name: ";
    $fullName = trim(fgets(STDIN));

    echo "Email: ";
    $email = strtolower(trim(fgets(STDIN)));

    echo "Phone: ";
    $phone = trim(fgets(STDIN));

    echo "Password (input will be visible): ";
    $password = trim(fgets(STDIN));

    if (
        $fullName === '' ||
        strlen($fullName) > 150 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 150 ||
        strlen($phone) > 30 ||
        strlen($password) < 8 ||
        strlen($password) > 72
    ) {
        exit("Invalid details. Setup stopped.\n");
    }

    $stmt = $db->prepare(
        "INSERT INTO users
        (full_name, email, phone, password_hash, role, status)
        VALUES
        (:name, :email, :phone, :password, 'ADMIN', 'ACTIVE')"
    );

    $stmt->execute([
        'name' => $fullName,
        'email' => $email,
        'phone' => $phone !== '' ? $phone : null,
        'password' => password_hash($password, PASSWORD_DEFAULT)
    ]);

    echo "\nAdmin account created successfully.\n";

} catch (PDOException $e) {
    error_log($e->getMessage());
    exit("Admin account creation failed.\n");
}
