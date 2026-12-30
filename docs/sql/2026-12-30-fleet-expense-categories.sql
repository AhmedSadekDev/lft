-- =============================================================================
-- بنود مصاريف إضافية يسجلها المستخدم لحركات السواقين
-- Reviewable SQL only — do NOT run via artisan migrate.
-- Safe to re-run: the table is created only when missing.
-- The new fixed items (كارتة، مخالفة، ميناء، مرور، تصريح، طريق، بياتة)
-- live in the code and do not need this file.
-- =============================================================================

USE `cloudtal_leader`;

CREATE TABLE IF NOT EXISTS `fleet_expense_categories` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(50) NOT NULL,
    `created_by` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `fleet_expense_categories_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
