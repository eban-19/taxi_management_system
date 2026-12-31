-- Migration 003: Driver Online/Offline State and Live Driver Locations
-- Preserves all existing tables and records.

ALTER TABLE `drivers`
  ADD COLUMN `is_online` tinyint(1) NOT NULL DEFAULT '0' AFTER `verification_status`,
  ADD COLUMN `last_online_at` datetime DEFAULT NULL AFTER `is_online`,
  ADD KEY `idx_drivers_is_online` (`is_online`);

CREATE TABLE IF NOT EXISTS `driver_locations` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
