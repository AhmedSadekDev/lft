-- =============================================================================
-- نوع السواق: سواق شركة / سواق غريب (زي نوع السيارة)
-- Reviewable SQL only — do NOT run via artisan migrate.
-- Safe to re-run: the column is skipped when it already exists.
-- New drivers default to غريب. Drivers who already have fleet movements
-- (trips, maintenance or manual driver entries) are marked سواق شركة so their
-- accounts stay visible in «حسابات السواقين».
-- =============================================================================

USE `cloudtal_leader`;

SET @db := DATABASE();

SET @exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'drivers' AND COLUMN_NAME = 'ownership'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `drivers` ADD COLUMN `ownership` VARCHAR(20) NOT NULL DEFAULT ''external'' COMMENT ''company = سواق شركة, external = سواق غريب'' AFTER `phone`',
    'SELECT ''skip drivers.ownership'' AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Preview (read-only): drivers that will be marked سواق شركة
-- SELECT d.id, d.name, d.phone FROM drivers d
-- WHERE d.ownership <> 'company' AND (
--     EXISTS (SELECT 1 FROM fleet_trips t WHERE t.driver_id = d.id)
--  OR EXISTS (SELECT 1 FROM fleet_driver_entries e WHERE e.driver_id = d.id)
--  OR EXISTS (SELECT 1 FROM fleet_maintenances m WHERE m.driver_id = d.id)
-- );

-- Run once, right after adding the column.
UPDATE `drivers` d
SET d.`ownership` = 'company'
WHERE d.`ownership` <> 'company' AND (
    EXISTS (SELECT 1 FROM `fleet_trips` t WHERE t.`driver_id` = d.`id`)
 OR EXISTS (SELECT 1 FROM `fleet_driver_entries` e WHERE e.`driver_id` = d.`id`)
 OR EXISTS (SELECT 1 FROM `fleet_maintenances` m WHERE m.`driver_id` = d.`id`)
);

-- Check
-- SELECT ownership, COUNT(*) FROM drivers GROUP BY ownership;
