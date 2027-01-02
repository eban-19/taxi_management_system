<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("This script can only run from the command line.\n");
}

require_once __DIR__ . '/../classes/Database.php';

function columnExists006(PDO $db, string $table, string $column): bool
{
    $stmt = $db->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column'
    );
    $stmt->execute(['table' => $table, 'column' => $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function indexExists006(PDO $db, string $table, string $indexName): bool
{
    $stmt = $db->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :index_name'
    );
    $stmt->execute(['table' => $table, 'index_name' => $indexName]);
    return (int) $stmt->fetchColumn() > 0;
}

function fkExists006(PDO $db, string $table, string $constraintName): bool
{
    $stmt = $db->prepare(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = :table
           AND CONSTRAINT_NAME = :constraint_name
           AND CONSTRAINT_TYPE = 'FOREIGN KEY'"
    );
    $stmt->execute(['table' => $table, 'constraint_name' => $constraintName]);
    return (int) $stmt->fetchColumn() > 0;
}

try {
    $db = Database::getConnection();

    // 1. Create api_consumers table
    $db->exec(
        "CREATE TABLE IF NOT EXISTS `api_consumers` (
          `id` bigint unsigned NOT NULL AUTO_INCREMENT,
          `consumer_code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
          `consumer_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
          `api_key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
          `api_secret_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
          `status` enum('ACTIVE','INACTIVE') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'ACTIVE',
          `last_used_at` datetime DEFAULT NULL,
          `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_api_consumers_code` (`consumer_code`),
          UNIQUE KEY `uq_api_consumers_key` (`api_key`),
          KEY `idx_api_consumers_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    echo "Ensured table api_consumers.\n";

    // 2. Allow bookings.customer_id to be NULL for external-group bookings while preserving existing FK and rows
    $colStmt = $db->query("SHOW COLUMNS FROM `bookings` LIKE 'customer_id'")->fetch();
    if ($colStmt && strtoupper((string) $colStmt['Null']) !== 'YES') {
        $db->exec("ALTER TABLE `bookings` MODIFY COLUMN `customer_id` bigint unsigned DEFAULT NULL");
        echo "Updated bookings.customer_id to allow NULL.\n";
    }

    // 3. Add external identity & idempotency columns to bookings
    $bookingCols = [
        'api_consumer_id' => "ALTER TABLE `bookings` ADD COLUMN `api_consumer_id` bigint unsigned DEFAULT NULL AFTER `customer_id`",
        'external_customer_id' => "ALTER TABLE `bookings` ADD COLUMN `external_customer_id` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `api_consumer_id`",
        'external_customer_name' => "ALTER TABLE `bookings` ADD COLUMN `external_customer_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `external_customer_id`",
        'external_customer_phone' => "ALTER TABLE `bookings` ADD COLUMN `external_customer_phone` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `external_customer_name`",
        'idempotency_key' => "ALTER TABLE `bookings` ADD COLUMN `idempotency_key` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `booking_reference`",
    ];

    foreach ($bookingCols as $col => $sql) {
        if (!columnExists006($db, 'bookings', $col)) {
            $db->exec($sql);
            echo "Added bookings.$col.\n";
        }
    }

    // 4. Add indexes and foreign key
    if (!indexExists006($db, 'bookings', 'uq_bookings_consumer_idempotency')) {
        $db->exec("ALTER TABLE `bookings` ADD UNIQUE KEY `uq_bookings_consumer_idempotency` (`api_consumer_id`, `idempotency_key`)");
        echo "Added unique index uq_bookings_consumer_idempotency.\n";
    }

    if (!indexExists006($db, 'bookings', 'idx_bookings_consumer_customer')) {
        $db->exec("ALTER TABLE `bookings` ADD KEY `idx_bookings_consumer_customer` (`api_consumer_id`, `external_customer_id`)");
        echo "Added index idx_bookings_consumer_customer.\n";
    }

    if (!fkExists006($db, 'bookings', 'fk_bookings_api_consumer')) {
        $db->exec(
            "ALTER TABLE `bookings`
             ADD CONSTRAINT `fk_bookings_api_consumer`
             FOREIGN KEY (`api_consumer_id`) REFERENCES `api_consumers` (`id`)
             ON DELETE RESTRICT ON UPDATE CASCADE"
        );
        echo "Added foreign key fk_bookings_api_consumer.\n";
    }

    echo "Migration 006 completed successfully.\n";
} catch (Throwable $e) {
    error_log('Migration 006 failed: ' . $e->getMessage());
    fwrite(STDERR, "Migration 006 failed: " . $e->getMessage() . "\n");
    exit(1);
}
