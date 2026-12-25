-- =============================================================================
-- Fleet settlement fixes. Reviewable SQL only — do NOT run via artisan migrate.
-- Safe to re-run. Adds columns required by the settlement fixes.
-- Run this if docs/sql/2026-12-25-fleet-assets-module.sql was already applied.
-- =============================================================================

USE `cloudtal_leader`;

SET @db := DATABASE();

SET @exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'fleet_maintenances' AND COLUMN_NAME = 'driver_id'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `fleet_maintenances` ADD COLUMN `driver_id` BIGINT UNSIGNED NULL AFTER `paid_from_custody`',
    'SELECT ''skip fleet_maintenances.driver_id'' AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'fleet_maintenances' AND COLUMN_NAME = 'driver_entry_id'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `fleet_maintenances` ADD COLUMN `driver_entry_id` BIGINT UNSIGNED NULL AFTER `driver_id`',
    'SELECT ''skip fleet_maintenances.driver_entry_id'' AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'fleet_driver_entries' AND COLUMN_NAME = 'fleet_maintenance_id'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `fleet_driver_entries` ADD COLUMN `fleet_maintenance_id` BIGINT UNSIGNED NULL AFTER `fleet_trip_id`',
    'SELECT ''skip fleet_driver_entries.fleet_maintenance_id'' AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'fleet_driver_entries' AND COLUMN_NAME = 'source'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `fleet_driver_entries` ADD COLUMN `source` VARCHAR(20) NOT NULL DEFAULT ''manual'' AFTER `fleet_maintenance_id`',
    'SELECT ''skip fleet_driver_entries.source'' AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
