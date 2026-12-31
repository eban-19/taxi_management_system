<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("This script can only run from the command line.\n");
}

require_once __DIR__ . '/../classes/Database.php';

function colExists(PDO $db, string $table, string $column): bool
{
    $stmt = $db->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column'
    );
    $stmt->execute(['table' => $table, 'column' => $column]);
    return (int) $stmt->fetchColumn() > 0;
}

try {
    $db = Database::getConnection();

    if (!colExists($db, 'drivers', 'is_online')) {
        $db->exec("ALTER TABLE `drivers` ADD COLUMN `is_online` tinyint(1) NOT NULL DEFAULT '0' AFTER `verification_status`");
        echo "Added drivers.is_online.\n";
    }
    if (!colExists($db, 'drivers', 'last_online_at')) {
        $db->exec("ALTER TABLE `drivers` ADD COLUMN `last_online_at` datetime DEFAULT NULL AFTER `is_online`");
        echo "Added drivers.last_online_at.\n";
    }
    $idx = $db->query("SHOW INDEX FROM drivers WHERE Key_name = 'idx_drivers_is_online'")->fetch();
    if (!$idx) {
        $db->exec("ALTER TABLE `drivers` ADD KEY `idx_drivers_is_online` (`is_online`)");
        echo "Added index idx_drivers_is_online.\n";
    }

    $db->exec(
        "CREATE TABLE IF NOT EXISTS `driver_locations` (
          `id` bigint unsigned NOT NULL AUTO_INCREMENT,
          `driver_id` bigint unsigned NOT NULL,
          `latitude` decimal(10,7) NOT NULL,
          `longitude` decimal(10,7) NOT NULL,
          `accuracy` decimal(8,2) DEFAULT NULL,
          `is_sharing` tinyint(1) NOT NULL DEFAULT '0',
          `client_timestamp` datetime DEFAULT NULL,
          `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_driver_locations_driver` (`driver_id`),
          KEY `idx_dl_sharing_updated` (`is_sharing`, `updated_at`),
          CONSTRAINT `fk_dl_driver` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    echo "Ensured table driver_locations.\n";
    echo "Migration 003 completed successfully.\n";
} catch (Throwable $e) {
    error_log($e->getMessage());
    fwrite(STDERR, "Migration 003 failed: " . $e->getMessage() . "\n");
    exit(1);
}
