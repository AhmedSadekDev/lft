-- Reviewable SQL for ETA invoice type item codes on company_fatoorahs.
-- MySQL-compatible (no ADD COLUMN IF NOT EXISTS — not supported on this server).
-- Apply manually on live/local. Do NOT use php artisan migrate for this environment.
--
-- Safe to re-run: adds a column only when it is missing.

USE `cloudtal_leader`;

SET @db := DATABASE();

-- item_code_local_vat
SET @exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'company_fatoorahs' AND COLUMN_NAME = 'item_code_local_vat'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `company_fatoorahs` ADD COLUMN `item_code_local_vat` VARCHAR(255) NULL AFTER `itemCode`',
    'SELECT ''skip item_code_local_vat'' AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- item_code_export_no_vat
SET @exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'company_fatoorahs' AND COLUMN_NAME = 'item_code_export_no_vat'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `company_fatoorahs` ADD COLUMN `item_code_export_no_vat` VARCHAR(255) NULL AFTER `item_code_local_vat`',
    'SELECT ''skip item_code_export_no_vat'' AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- item_code_transit_no_vat
SET @exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'company_fatoorahs' AND COLUMN_NAME = 'item_code_transit_no_vat'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `company_fatoorahs` ADD COLUMN `item_code_transit_no_vat` VARCHAR(255) NULL AFTER `item_code_export_no_vat`',
    'SELECT ''skip item_code_transit_no_vat'' AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Backfill from legacy itemCode when the new columns are still null
UPDATE `company_fatoorahs`
SET
    `item_code_local_vat` = COALESCE(`item_code_local_vat`, `itemCode`),
    `item_code_export_no_vat` = COALESCE(`item_code_export_no_vat`, `itemCode`),
    `item_code_transit_no_vat` = COALESCE(`item_code_transit_no_vat`, `itemCode`);
