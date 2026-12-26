-- =============================================================================
-- Settings: public company address for the website (AR/EN JSON).
-- Reviewable SQL only — do NOT run via artisan migrate.
-- Safe to re-run. Does not change phone, email, or WhatsApp.
-- =============================================================================

SET NAMES utf8mb4;
SET @db := DATABASE();

SET @exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'settings' AND COLUMN_NAME = 'address'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `settings` ADD COLUMN `address` TEXT NULL AFTER `email`',
    'SELECT ''skip settings.address'' AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE `settings`
SET `address` = JSON_OBJECT(
    'ar', 'ميناء دمياط - المبني الاستثماري - وحدة ٣٠٣',
    'en', 'Damietta Port - Investment Building - Unit 303'
)
WHERE `address` IS NULL
   OR TRIM(`address`) = ''
   OR `address` = 'null';
