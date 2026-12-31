<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("This script can only run from the command line.\n");
}

require_once __DIR__ . '/../classes/Database.php';

function columnExists(PDO $db, string $table, string $column): bool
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

    // 1. service_vehicle_types
    $db->exec(
        "CREATE TABLE IF NOT EXISTS `service_vehicle_types` (
          `id` bigint unsigned NOT NULL AUTO_INCREMENT,
          `service_id` bigint unsigned NOT NULL,
          `vehicle_type_id` bigint unsigned NOT NULL,
          `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_service_vehicle_type` (`service_id`, `vehicle_type_id`),
          KEY `idx_svt_vehicle_type` (`vehicle_type_id`),
          CONSTRAINT `fk_svt_service` FOREIGN KEY (`service_id`) REFERENCES `taxi_services` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `fk_svt_vehicle_type` FOREIGN KEY (`vehicle_type_id`) REFERENCES `vehicle_types` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    echo "Ensured table service_vehicle_types.\n";

    // 2. Extend bookings
    $bookingColumns = [
        'pickup_latitude' => "ALTER TABLE `bookings` ADD COLUMN `pickup_latitude` decimal(10,7) DEFAULT NULL AFTER `pickup_location`",
        'pickup_longitude' => "ALTER TABLE `bookings` ADD COLUMN `pickup_longitude` decimal(10,7) DEFAULT NULL AFTER `pickup_latitude`",
        'destination_latitude' => "ALTER TABLE `bookings` ADD COLUMN `destination_latitude` decimal(10,7) DEFAULT NULL AFTER `destination`",
        'destination_longitude' => "ALTER TABLE `bookings` ADD COLUMN `destination_longitude` decimal(10,7) DEFAULT NULL AFTER `destination_latitude`",
        'estimated_distance_km' => "ALTER TABLE `bookings` ADD COLUMN `estimated_distance_km` decimal(10,2) DEFAULT NULL AFTER `passenger_count`",
        'base_fare_snapshot' => "ALTER TABLE `bookings` ADD COLUMN `base_fare_snapshot` decimal(10,2) DEFAULT NULL AFTER `estimated_distance_km`",
        'price_per_km_snapshot' => "ALTER TABLE `bookings` ADD COLUMN `price_per_km_snapshot` decimal(10,2) DEFAULT NULL AFTER `base_fare_snapshot`",
        'pickup_arrived_at' => "ALTER TABLE `bookings` ADD COLUMN `pickup_arrived_at` datetime DEFAULT NULL AFTER `booking_status`",
        'pickup_verified_at' => "ALTER TABLE `bookings` ADD COLUMN `pickup_verified_at` datetime DEFAULT NULL AFTER `pickup_arrived_at`",
        'started_at' => "ALTER TABLE `bookings` ADD COLUMN `started_at` datetime DEFAULT NULL AFTER `pickup_verified_at`",
        'destination_arrived_at' => "ALTER TABLE `bookings` ADD COLUMN `destination_arrived_at` datetime DEFAULT NULL AFTER `started_at`",
        'completion_verified_at' => "ALTER TABLE `bookings` ADD COLUMN `completion_verified_at` datetime DEFAULT NULL AFTER `destination_arrived_at`",
        'completed_at' => "ALTER TABLE `bookings` ADD COLUMN `completed_at` datetime DEFAULT NULL AFTER `completion_verified_at`",
    ];

    foreach ($bookingColumns as $col => $sql) {
        if (!columnExists($db, 'bookings', $col)) {
            $db->exec($sql);
            echo "Added bookings.$col.\n";
        }
    }

    // 3. booking_verifications
    $db->exec(
        "CREATE TABLE IF NOT EXISTS `booking_verifications` (
          `id` bigint unsigned NOT NULL AUTO_INCREMENT,
          `booking_id` bigint unsigned NOT NULL,
          `verification_type` enum('PICKUP','COMPLETION') COLLATE utf8mb4_unicode_ci NOT NULL,
          `otp_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
          `otp_encrypted` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
          `expires_at` datetime NOT NULL,
          `attempt_count` int unsigned NOT NULL DEFAULT '0',
          `verified_at` datetime DEFAULT NULL,
          `invalidated_at` datetime DEFAULT NULL,
          `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_bv_booking_type` (`booking_id`, `verification_type`),
          CONSTRAINT `fk_bv_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    echo "Ensured table booking_verifications.\n";

    // 4. booking_trip_events
    $db->exec(
        "CREATE TABLE IF NOT EXISTS `booking_trip_events` (
          `id` bigint unsigned NOT NULL AUTO_INCREMENT,
          `booking_id` bigint unsigned NOT NULL,
          `driver_id` bigint unsigned DEFAULT NULL,
          `event_type` enum('ARRIVED_PICKUP','TRIP_STARTED','ARRIVED_DESTINATION','TRIP_COMPLETED') COLLATE utf8mb4_unicode_ci NOT NULL,
          `latitude` decimal(10,7) DEFAULT NULL,
          `longitude` decimal(10,7) DEFAULT NULL,
          `recorded_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_bte_booking` (`booking_id`),
          KEY `idx_bte_driver` (`driver_id`),
          CONSTRAINT `fk_bte_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `fk_bte_driver` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    echo "Ensured table booking_trip_events.\n";

    // 5. booking_override_requests
    $db->exec(
        "CREATE TABLE IF NOT EXISTS `booking_override_requests` (
          `id` bigint unsigned NOT NULL AUTO_INCREMENT,
          `booking_id` bigint unsigned NOT NULL,
          `requested_by` bigint unsigned NOT NULL,
          `requested_role` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
          `target_status` enum('COMPLETED','CANCELLED') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'COMPLETED',
          `reason` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
          `explanation` text COLLATE utf8mb4_unicode_ci NOT NULL,
          `evidence_note` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
          `status` enum('PENDING','APPROVED','REJECTED') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'PENDING',
          `reviewed_by` bigint unsigned DEFAULT NULL,
          `reviewed_at` datetime DEFAULT NULL,
          `review_note` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
          `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_bor_booking` (`booking_id`),
          KEY `idx_bor_status` (`status`),
          CONSTRAINT `fk_bor_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
          CONSTRAINT `fk_bor_requester` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
          CONSTRAINT `fk_bor_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    echo "Ensured table booking_override_requests.\n";

    // 6. Extend booking_status_history
    $historyCols = [
        'changed_role' => "ALTER TABLE `booking_status_history` ADD COLUMN `changed_role` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `changed_by`",
        'action_type' => "ALTER TABLE `booking_status_history` ADD COLUMN `action_type` enum('NORMAL','OVERRIDE') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'NORMAL' AFTER `changed_role`",
        'reason' => "ALTER TABLE `booking_status_history` ADD COLUMN `reason` text COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `action_type`",
    ];

    foreach ($historyCols as $col => $sql) {
        if (!columnExists($db, 'booking_status_history', $col)) {
            $db->exec($sql);
            echo "Added booking_status_history.$col.\n";
        }
    }

    echo "Migration 002 completed successfully.\n";
} catch (Throwable $e) {
    error_log($e->getMessage());
    fwrite(STDERR, "Migration 002 failed: " . $e->getMessage() . "\n");
    exit(1);
}
