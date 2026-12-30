-- Migration: Add DRIVER role to users and user_id + verification_status to drivers
-- Preserves all existing users and driver records.

ALTER TABLE users
    MODIFY COLUMN role ENUM('ADMIN', 'MANAGER', 'CUSTOMER', 'DRIVER')
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
    NOT NULL DEFAULT 'CUSTOMER';

ALTER TABLE drivers
    ADD COLUMN user_id BIGINT UNSIGNED NULL AFTER id,
    ADD COLUMN verification_status ENUM('PENDING', 'APPROVED', 'REJECTED')
        CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
        NOT NULL DEFAULT 'PENDING' AFTER availability_status,
    ADD UNIQUE KEY uq_drivers_user_id (user_id),
    ADD KEY idx_drivers_verification_status (verification_status),
    ADD CONSTRAINT fk_drivers_user
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE CASCADE;

-- Mark any pre-existing Admin/Manager-created driver records without a user account as APPROVED.
UPDATE drivers
SET verification_status = 'APPROVED'
WHERE user_id IS NULL;
