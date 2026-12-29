-- =============================================================================
-- أرقام هاتف إضافية للسائق
-- Reviewable SQL only — do NOT run via artisan migrate.
-- Safe to re-run: the column is skipped when it already exists.
-- drivers.phone stays the main number. extra_phones holds a JSON list of the
-- other numbers, e.g. ["01000000000","01111111111"].
-- =============================================================================

USE `cloudtal_leader`;

SET @db := DATABASE();

SET @exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'drivers' AND COLUMN_NAME = 'extra_phones'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `drivers` ADD COLUMN `extra_phones` TEXT NULL COMMENT ''أرقام هاتف إضافية (JSON)'' AFTER `phone`',
    'SELECT ''skip drivers.extra_phones'' AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
