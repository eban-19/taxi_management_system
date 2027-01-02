-- Migration 006: External API Consumers & External Customer Mapping (Additive & Reversible)
-- Preserves all existing bookings, users, and foreign key relationships.

CREATE TABLE IF NOT EXISTS `api_consumers` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `bookings`
  MODIFY COLUMN `customer_id` bigint unsigned DEFAULT NULL,
  ADD COLUMN `api_consumer_id` bigint unsigned DEFAULT NULL AFTER `customer_id`,
  ADD COLUMN `external_customer_id` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `api_consumer_id`,
  ADD COLUMN `external_customer_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `external_customer_id`,
  ADD COLUMN `external_customer_phone` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `external_customer_name`,
  ADD COLUMN `idempotency_key` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `booking_reference`,
  ADD UNIQUE KEY `uq_bookings_consumer_idempotency` (`api_consumer_id`, `idempotency_key`),
  ADD KEY `idx_bookings_consumer_customer` (`api_consumer_id`, `external_customer_id`),
  ADD CONSTRAINT `fk_bookings_api_consumer`
    FOREIGN KEY (`api_consumer_id`) REFERENCES `api_consumers` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE;
