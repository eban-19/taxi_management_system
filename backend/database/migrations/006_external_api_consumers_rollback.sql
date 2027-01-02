-- Rollback for Migration 006 (Only run if no external bookings with customer_id IS NULL exist)

ALTER TABLE `bookings`
  DROP FOREIGN KEY `fk_bookings_api_consumer`,
  DROP INDEX `idx_bookings_consumer_customer`,
  DROP INDEX `uq_bookings_consumer_idempotency`,
  DROP COLUMN `idempotency_key`,
  DROP COLUMN `external_customer_phone`,
  DROP COLUMN `external_customer_name`,
  DROP COLUMN `external_customer_id`,
  DROP COLUMN `api_consumer_id`;

-- Note: Only restore NOT NULL on customer_id if all rows have a non-null customer_id.
-- ALTER TABLE `bookings` MODIFY COLUMN `customer_id` bigint unsigned NOT NULL;

DROP TABLE IF EXISTS `api_consumers`;
