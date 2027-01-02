-- Migration 004: Direct Customer-to-Driver Ride-Hailing Support
-- Adds acceptance/rejection/cancellation timestamps, final distance/fare columns,
-- and database-level single-active-ride-per-driver enforcement while preserving all existing data.

ALTER TABLE `bookings`
  ADD COLUMN `accepted_at` datetime DEFAULT NULL AFTER `booking_status`,
  ADD COLUMN `rejected_at` datetime DEFAULT NULL AFTER `accepted_at`,
  ADD COLUMN `cancelled_at` datetime DEFAULT NULL AFTER `completed_at`,
  ADD COLUMN `final_distance_km` decimal(10,2) DEFAULT NULL AFTER `estimated_fare`,
  ADD COLUMN `final_fare` decimal(10,2) DEFAULT NULL AFTER `final_distance_km`,
  ADD COLUMN `active_driver_id` bigint unsigned GENERATED ALWAYS AS (
    CASE WHEN `booking_status` IN ('CONFIRMED', 'IN_PROGRESS') THEN `driver_id` ELSE NULL END
  ) VIRTUAL,
  ADD UNIQUE KEY `uq_bookings_active_driver` (`active_driver_id`),
  ADD KEY `idx_bookings_driver_status` (`driver_id`, `booking_status`);
