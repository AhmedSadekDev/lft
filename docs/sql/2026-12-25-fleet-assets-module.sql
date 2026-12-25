-- =============================================================================
-- متابعة أصول السيارات والصيانة
-- Reviewable SQL only — do NOT run via artisan migrate.
-- Safe to re-run: existing columns are skipped, CREATE TABLE IF NOT EXISTS.
-- Existing cars stay خارج الأسطول until marked سيارة شركة.
-- =============================================================================

USE `cloudtal_leader`;

SET @db := DATABASE();

SET @exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cars' AND COLUMN_NAME = 'ownership'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `cars` ADD COLUMN `ownership` VARCHAR(20) NOT NULL DEFAULT ''external'' COMMENT ''company = سيارة شركة, external = سيارة غريبة'' AFTER `car_number`',
    'SELECT ''skip cars.ownership'' AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cars' AND COLUMN_NAME = 'fleet_name'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `cars` ADD COLUMN `fleet_name` VARCHAR(191) NULL COMMENT ''اسم العربية في الأسطول'' AFTER `ownership`',
    'SELECT ''skip cars.fleet_name'' AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'cars' AND COLUMN_NAME = 'odometer'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `cars` ADD COLUMN `odometer` INT UNSIGNED NULL COMMENT ''آخر عداد مسجّل'' AFTER `fleet_name`',
    'SELECT ''skip cars.odometer'' AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS `fleet_stock_batches` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `part_name` VARCHAR(191) NOT NULL,
    `quantity` DECIMAL(14,3) NOT NULL,
    `remaining_qty` DECIMAL(14,3) NOT NULL,
    `unit_cost` DECIMAL(14,2) NOT NULL,
    `purchased_at` DATE NOT NULL,
    `notes` TEXT NULL,
    `created_by` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `fleet_stock_batches_part_remaining` (`part_name`, `remaining_qty`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fleet_stock_issues` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `batch_id` BIGINT UNSIGNED NOT NULL,
    `car_id` BIGINT UNSIGNED NOT NULL,
    `part_name` VARCHAR(191) NOT NULL,
    `quantity` DECIMAL(14,3) NOT NULL,
    `unit_cost` DECIMAL(14,2) NOT NULL,
    `total_cost` DECIMAL(14,2) NOT NULL,
    `issued_at` DATE NOT NULL,
    `odometer` INT UNSIGNED NULL,
    `notes` TEXT NULL,
    `created_by` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `fleet_stock_issues_car_date` (`car_id`, `issued_at`),
    KEY `fleet_stock_issues_batch` (`batch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fleet_maintenances` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `car_id` BIGINT UNSIGNED NOT NULL,
    `maintained_at` DATE NOT NULL,
    `odometer` INT UNSIGNED NULL,
    `title` VARCHAR(191) NOT NULL,
    `cost` DECIMAL(14,2) NOT NULL DEFAULT 0,
    `paid_from_custody` TINYINT(1) NOT NULL DEFAULT 0,
    `driver_id` BIGINT UNSIGNED NULL,
    `driver_entry_id` BIGINT UNSIGNED NULL,
    `notes` TEXT NULL,
    `created_by` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `fleet_maintenances_car_date` (`car_id`, `maintained_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fleet_trips` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `car_id` BIGINT UNSIGNED NOT NULL,
    `driver_id` BIGINT UNSIGNED NULL,
    `trip_date` DATE NOT NULL,
    `odometer` INT UNSIGNED NULL,
    `kind` VARCHAR(30) NOT NULL DEFAULT 'other',
    `destination` VARCHAR(191) NULL,
    `counterparty` VARCHAR(191) NULL,
    `trip_amount` DECIMAL(14,2) NOT NULL DEFAULT 0,
    `delivery_policy_id` BIGINT UNSIGNED NULL,
    `notes` TEXT NULL,
    `created_by` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `fleet_trips_car_date` (`car_id`, `trip_date`),
    KEY `fleet_trips_driver_date` (`driver_id`, `trip_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fleet_driver_entries` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `driver_id` BIGINT UNSIGNED NOT NULL,
    `car_id` BIGINT UNSIGNED NULL,
    `fleet_trip_id` BIGINT UNSIGNED NULL,
    `fleet_maintenance_id` BIGINT UNSIGNED NULL,
    `source` VARCHAR(20) NOT NULL DEFAULT 'manual',
    `entry_date` DATE NOT NULL,
    `kind` VARCHAR(20) NOT NULL,
    `category` VARCHAR(50) NULL,
    `amount` DECIMAL(14,2) NOT NULL,
    `notes` TEXT NULL,
    `created_by` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `fleet_driver_entries_driver_date` (`driver_id`, `entry_date`),
    KEY `fleet_driver_entries_car_date` (`car_id`, `entry_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Permissions. legacy permissions.id is NOT auto-increment.
-- After running: php artisan permission:cache-reset
-- ---------------------------------------------------------------------------

INSERT INTO `permissions` (`id`, `name`, `guard_name`, `created_at`, `updated_at`)
SELECT
    (SELECT IFNULL(MAX(id), 0) + 1 FROM `permissions` p),
    'fleet.index',
    'web',
    NOW(),
    NOW()
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `permissions` WHERE `name` = 'fleet.index' AND `guard_name` = 'web'
);

INSERT INTO `permissions` (`id`, `name`, `guard_name`, `created_at`, `updated_at`)
SELECT
    (SELECT IFNULL(MAX(id), 0) + 1 FROM `permissions` p),
    'fleet.manage',
    'web',
    NOW(),
    NOW()
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM `permissions` WHERE `name` = 'fleet.manage' AND `guard_name` = 'web'
);

INSERT INTO `role_has_permissions` (`permission_id`, `role_id`)
SELECT p.id, r.id
FROM `permissions` p
INNER JOIN `roles` r ON r.name = 'Admin' AND r.guard_name = 'web'
WHERE p.name IN ('fleet.index', 'fleet.manage')
  AND p.guard_name = 'web'
  AND NOT EXISTS (
      SELECT 1
      FROM `role_has_permissions` rp
      WHERE rp.permission_id = p.id AND rp.role_id = r.id
  );

-- Columns added after the first fleet tables. Safe to re-run.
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
