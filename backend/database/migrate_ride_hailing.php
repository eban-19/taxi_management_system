<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("This script can only run from the command line.\n");
}

require_once __DIR__ . '/../classes/Database.php';

function columnExists004(PDO $db, string $table, string $column): bool
{
    $stmt = $db->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column'
    );
    $stmt->execute(['table' => $table, 'column' => $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function indexExists004(PDO $db, string $table, string $indexName): bool
{
    $stmt = $db->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :index_name'
    );
    $stmt->execute(['table' => $table, 'index_name' => $indexName]);
    return (int) $stmt->fetchColumn() > 0;
}

try {
    $db = Database::getConnection();

    $bookingColumns = [
        'accepted_at' => "ALTER TABLE `bookings` ADD COLUMN `accepted_at` datetime DEFAULT NULL AFTER `booking_status`",
        'rejected_at' => "ALTER TABLE `bookings` ADD COLUMN `rejected_at` datetime DEFAULT NULL AFTER `accepted_at`",
        'cancelled_at' => "ALTER TABLE `bookings` ADD COLUMN `cancelled_at` datetime DEFAULT NULL AFTER `completed_at`",
        'final_distance_km' => "ALTER TABLE `bookings` ADD COLUMN `final_distance_km` decimal(10,2) DEFAULT NULL AFTER `estimated_fare`",
        'final_fare' => "ALTER TABLE `bookings` ADD COLUMN `final_fare` decimal(10,2) DEFAULT NULL AFTER `final_distance_km`",
        'active_driver_id' => "ALTER TABLE `bookings` ADD COLUMN `active_driver_id` bigint unsigned GENERATED ALWAYS AS (CASE WHEN `booking_status` IN ('CONFIRMED', 'IN_PROGRESS') THEN `driver_id` ELSE NULL END) VIRTUAL",
    ];

    foreach ($bookingColumns as $col => $sql) {
        if (!columnExists004($db, 'bookings', $col)) {
            $db->exec($sql);
            echo "Added bookings.$col.\n";
        }
    }

    if (!indexExists004($db, 'bookings', 'idx_bookings_driver_status')) {
        $db->exec("ALTER TABLE `bookings` ADD KEY `idx_bookings_driver_status` (`driver_id`, `booking_status`)");
        echo "Added index idx_bookings_driver_status.\n";
    }

    if (!indexExists004($db, 'bookings', 'uq_bookings_active_driver')) {
        $dupCheck = $db->query(
            "SELECT active_driver_id, COUNT(*) AS cnt
             FROM bookings
             WHERE active_driver_id IS NOT NULL
             GROUP BY active_driver_id
             HAVING cnt > 1
             LIMIT 1"
        )->fetch();

        if ($dupCheck) {
            fwrite(
                STDERR,
                "WARNING: Driver ID {$dupCheck['active_driver_id']} already has multiple CONFIRMED/IN_PROGRESS bookings. Resolve duplicates before adding uq_bookings_active_driver.\n"
            );
        } else {
            $db->exec("ALTER TABLE `bookings` ADD UNIQUE KEY `uq_bookings_active_driver` (`active_driver_id`)");
            echo "Added unique index uq_bookings_active_driver.\n";
        }
    }

    echo "Migration 004 completed successfully.\n";
} catch (Throwable $e) {
    error_log($e->getMessage());
    fwrite(STDERR, "Migration 004 failed: " . $e->getMessage() . "\n");
    exit(1);
}
