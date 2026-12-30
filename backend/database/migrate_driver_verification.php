<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("This script can only run from the command line.\n");
}

require_once __DIR__ . '/../classes/Database.php';

try {
    $db = Database::getConnection();

    // 1. Ensure users.role includes DRIVER
    $roleCol = $db->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch();
    if ($roleCol && strpos($roleCol['Type'], "'DRIVER'") === false) {
        $db->exec(
            "ALTER TABLE users
             MODIFY COLUMN role ENUM('ADMIN', 'MANAGER', 'CUSTOMER', 'DRIVER')
             CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
             NOT NULL DEFAULT 'CUSTOMER'"
        );
        echo "Updated users.role ENUM to include DRIVER.\n";
    } else {
        echo "users.role already includes DRIVER.\n";
    }

    // 2. Ensure drivers.user_id exists
    $userIdCol = $db->query("SHOW COLUMNS FROM drivers LIKE 'user_id'")->fetch();
    if (!$userIdCol) {
        $db->exec("ALTER TABLE drivers ADD COLUMN user_id BIGINT UNSIGNED NULL AFTER id");
        echo "Added drivers.user_id column.\n";
    }

    // 3. Ensure drivers.verification_status exists
    $verCol = $db->query("SHOW COLUMNS FROM drivers LIKE 'verification_status'")->fetch();
    if (!$verCol) {
        $db->exec(
            "ALTER TABLE drivers
             ADD COLUMN verification_status ENUM('PENDING', 'APPROVED', 'REJECTED')
             CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
             NOT NULL DEFAULT 'PENDING' AFTER availability_status"
        );
        $db->exec("UPDATE drivers SET verification_status = 'APPROVED' WHERE user_id IS NULL");
        echo "Added drivers.verification_status column and marked legacy rows APPROVED.\n";
    }

    // 4. Ensure unique index on drivers.user_id
    $idxUser = $db->query("SHOW INDEX FROM drivers WHERE Key_name = 'uq_drivers_user_id'")->fetch();
    if (!$idxUser) {
        $db->exec("ALTER TABLE drivers ADD UNIQUE KEY uq_drivers_user_id (user_id)");
        echo "Added unique index uq_drivers_user_id.\n";
    }

    // 5. Ensure index on drivers.verification_status
    $idxVer = $db->query("SHOW INDEX FROM drivers WHERE Key_name = 'idx_drivers_verification_status'")->fetch();
    if (!$idxVer) {
        $db->exec("ALTER TABLE drivers ADD KEY idx_drivers_verification_status (verification_status)");
        echo "Added index idx_drivers_verification_status.\n";
    }

    // 6. Ensure foreign key fk_drivers_user exists
    $fkStmt = $db->query(
        "SELECT CONSTRAINT_NAME
         FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'drivers'
           AND CONSTRAINT_NAME = 'fk_drivers_user'
           AND CONSTRAINT_TYPE = 'FOREIGN KEY'"
    );
    if (!$fkStmt->fetch()) {
        $db->exec(
            "ALTER TABLE drivers
             ADD CONSTRAINT fk_drivers_user
             FOREIGN KEY (user_id) REFERENCES users (id)
             ON DELETE RESTRICT ON UPDATE CASCADE"
        );
        echo "Added foreign key fk_drivers_user.\n";
    }

    echo "Migration completed successfully.\n";
} catch (Throwable $e) {
    error_log($e->getMessage());
    fwrite(STDERR, "Migration failed: " . $e->getMessage() . "\n");
    exit(1);
}
