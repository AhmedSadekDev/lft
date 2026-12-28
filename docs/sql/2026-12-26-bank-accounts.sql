-- =============================================================================
-- حسابات البنوك: البنك مؤسسة، والحساب هو وحدة التحويل والرصيد
-- Reviewable SQL only — do NOT run via artisan migrate.
-- Safe to re-run. Does not change existing bank balances or transactions.
-- New accounts from the bank sheet are inserted with balance 0.
-- Existing banks rows stay as they are until linked to an institution.
-- If an old bank row is the same real account as a sheet account, use «دمج»
-- on the banks page: the old row keeps its id, movements and balance, takes the
-- account details, and the sheet row is removed.
-- =============================================================================

SET @db := DATABASE();

CREATE TABLE IF NOT EXISTS `bank_institutions` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(191) NOT NULL,
    `swift_code` VARCHAR(32) NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `bank_institutions_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'banks' AND COLUMN_NAME = 'institution_id'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `banks` ADD COLUMN `institution_id` BIGINT UNSIGNED NULL AFTER `id`',
    'SELECT ''skip banks.institution_id'' AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'banks' AND COLUMN_NAME = 'account_holder'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `banks` ADD COLUMN `account_holder` VARCHAR(191) NULL AFTER `name`',
    'SELECT ''skip banks.account_holder'' AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'banks' AND COLUMN_NAME = 'account_number'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `banks` ADD COLUMN `account_number` VARCHAR(64) NULL AFTER `account_holder`',
    'SELECT ''skip banks.account_number'' AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'banks' AND COLUMN_NAME = 'iban'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `banks` ADD COLUMN `iban` VARCHAR(64) NULL AFTER `account_number`',
    'SELECT ''skip banks.iban'' AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'banks' AND COLUMN_NAME = 'currency'
);
SET @sql := IF(@exists = 0,
    'ALTER TABLE `banks` ADD COLUMN `currency` VARCHAR(3) NULL AFTER `iban`',
    'SELECT ''skip banks.currency'' AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT INTO `bank_institutions` (`name`, `swift_code`, `created_at`, `updated_at`)
SELECT 'CIB', NULL, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `bank_institutions` WHERE `name` = 'CIB');

INSERT INTO `bank_institutions` (`name`, `swift_code`, `created_at`, `updated_at`)
SELECT 'بنك مصر', 'BMISEGCXXXX', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `bank_institutions` WHERE `name` = 'بنك مصر');

INSERT INTO `bank_institutions` (`name`, `swift_code`, `created_at`, `updated_at`)
SELECT 'البنك الاهلي المصري', 'NBEGEGCX364', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `bank_institutions` WHERE `name` = 'البنك الاهلي المصري');

INSERT INTO `bank_institutions` (`name`, `swift_code`, `created_at`, `updated_at`)
SELECT 'بنك تنمية الصادرات', NULL, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `bank_institutions` WHERE `name` = 'بنك تنمية الصادرات');

INSERT INTO `bank_institutions` (`name`, `swift_code`, `created_at`, `updated_at`)
SELECT 'QNB', 'QNBAEGCXXXX', NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `bank_institutions` WHERE `name` = 'QNB');

INSERT INTO `bank_institutions` (`name`, `swift_code`, `created_at`, `updated_at`)
SELECT 'ADIB', NULL, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `bank_institutions` WHERE `name` = 'ADIB');

INSERT INTO `bank_institutions` (`name`, `swift_code`, `created_at`, `updated_at`)
SELECT 'أبو ظبي الأول', NULL, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM `bank_institutions` WHERE `name` = 'أبو ظبي الأول');

UPDATE `bank_institutions` SET `swift_code` = 'BMISEGCXXXX', `updated_at` = NOW()
WHERE `name` = 'بنك مصر' AND (`swift_code` IS NULL OR `swift_code` = '');

UPDATE `bank_institutions` SET `swift_code` = 'NBEGEGCX364', `updated_at` = NOW()
WHERE `name` = 'البنك الاهلي المصري' AND (`swift_code` IS NULL OR `swift_code` = '');

UPDATE `bank_institutions` SET `swift_code` = 'QNBAEGCXXXX', `updated_at` = NOW()
WHERE `name` = 'QNB' AND (`swift_code` IS NULL OR `swift_code` = '');

SET @has_usd := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'banks' AND COLUMN_NAME = 'amount_usd'
);

-- Insert sheet accounts only when that account number is not already stored.
-- Balances start at 0. Existing bank rows and their movements are left untouched.

INSERT INTO `banks` (`institution_id`, `name`, `account_holder`, `account_number`, `iban`, `currency`, `amount`, `created_at`, `updated_at`)
SELECT i.id, 'CIB — ليدر فور ترانس — جنيه — 100021627229', 'ليدر فور ترانس', '100021627229', 'EG310010003500000100021627229', 'EGP', '0', NOW(), NOW()
FROM `bank_institutions` i
WHERE i.name = 'CIB' AND NOT EXISTS (SELECT 1 FROM `banks` b WHERE b.account_number = '100021627229');

INSERT INTO `banks` (`institution_id`, `name`, `account_holder`, `account_number`, `iban`, `currency`, `amount`, `created_at`, `updated_at`)
SELECT i.id, 'CIB — ليدر فور ترانس — دولار — 100021627202', 'ليدر فور ترانس', '100021627202', 'EG810010003500000100021627202', 'USD', '0', NOW(), NOW()
FROM `bank_institutions` i
WHERE i.name = 'CIB' AND NOT EXISTS (SELECT 1 FROM `banks` b WHERE b.account_number = '100021627202');

INSERT INTO `banks` (`institution_id`, `name`, `account_holder`, `account_number`, `iban`, `currency`, `amount`, `created_at`, `updated_at`)
SELECT i.id, 'CIB — منتصر فاروق عوض عمر — جنيه — 100009701987', 'منتصر فاروق عوض عمر', '100009701987', 'EG560010003500000100009701987', 'EGP', '0', NOW(), NOW()
FROM `bank_institutions` i
WHERE i.name = 'CIB' AND NOT EXISTS (SELECT 1 FROM `banks` b WHERE b.account_number = '100009701987');

INSERT INTO `banks` (`institution_id`, `name`, `account_holder`, `account_number`, `iban`, `currency`, `amount`, `created_at`, `updated_at`)
SELECT i.id, 'CIB — ليدرفور ترانس ائتماني — جنيه — 100048852119', 'ليدرفور ترانس ائتماني', '100048852119', NULL, 'EGP', '0', NOW(), NOW()
FROM `bank_institutions` i
WHERE i.name = 'CIB' AND NOT EXISTS (SELECT 1 FROM `banks` b WHERE b.account_number = '100048852119');

INSERT INTO `banks` (`institution_id`, `name`, `account_holder`, `account_number`, `iban`, `currency`, `amount`, `created_at`, `updated_at`)
SELECT i.id, 'CIB — باسم عبد الله ربيع محمود شحاتة المر — جنيه — 100048672188', 'باسم عبد الله ربيع محمود شحاتة المر', '100048672188', NULL, 'EGP', '0', NOW(), NOW()
FROM `bank_institutions` i
WHERE i.name = 'CIB' AND NOT EXISTS (SELECT 1 FROM `banks` b WHERE b.account_number = '100048672188');

INSERT INTO `banks` (`institution_id`, `name`, `account_holder`, `account_number`, `iban`, `currency`, `amount`, `created_at`, `updated_at`)
SELECT i.id, 'CIB — ليدر للنقل LEADER FOR TRANSPORT ABDALLAH — جنيه — 100065194494', 'ليدر للنقل LEADER FOR TRANSPORT ABDALLAH', '100065194494', NULL, 'EGP', '0', NOW(), NOW()
FROM `bank_institutions` i
WHERE i.name = 'CIB' AND NOT EXISTS (SELECT 1 FROM `banks` b WHERE b.account_number = '100065194494');

INSERT INTO `banks` (`institution_id`, `name`, `account_holder`, `account_number`, `iban`, `currency`, `amount`, `created_at`, `updated_at`)
SELECT i.id, 'بنك مصر — عبد الله ربيع محمود شحاتة المر — جنيه — 2650001000002530', 'عبد الله ربيع محمود شحاتة المر', '2650001000002530', NULL, 'EGP', '0', NOW(), NOW()
FROM `bank_institutions` i
WHERE i.name = 'بنك مصر' AND NOT EXISTS (SELECT 1 FROM `banks` b WHERE b.account_number = '2650001000002530');

INSERT INTO `banks` (`institution_id`, `name`, `account_holder`, `account_number`, `iban`, `currency`, `amount`, `created_at`, `updated_at`)
SELECT i.id, 'البنك الاهلي المصري — عبد الله ربيع محمود شحاتة المر — جنيه — 4083011041207201014', 'عبد الله ربيع محمود شحاتة المر', '4083011041207201014', 'EG640003040830110412072010140', 'EGP', '0', NOW(), NOW()
FROM `bank_institutions` i
WHERE i.name = 'البنك الاهلي المصري' AND NOT EXISTS (SELECT 1 FROM `banks` b WHERE b.account_number = '4083011041207201014');

INSERT INTO `banks` (`institution_id`, `name`, `account_holder`, `account_number`, `iban`, `currency`, `amount`, `created_at`, `updated_at`)
SELECT i.id, 'البنك الاهلي المصري — عبد الله ربيع محمود شحاتة المر — دولار — 3643011041207200015', 'عبد الله ربيع محمود شحاتة المر', '3643011041207200015', NULL, 'USD', '0', NOW(), NOW()
FROM `bank_institutions` i
WHERE i.name = 'البنك الاهلي المصري' AND NOT EXISTS (SELECT 1 FROM `banks` b WHERE b.account_number = '3643011041207200015');

INSERT INTO `banks` (`institution_id`, `name`, `account_holder`, `account_number`, `iban`, `currency`, `amount`, `created_at`, `updated_at`)
SELECT i.id, 'البنك الاهلي المصري — منتصر فاروق عوض عمر و شريكه ليدر — جنيه — 3643171595121801013', 'منتصر فاروق عوض عمر و شريكه ليدر', '3643171595121801013', 'EG880003036431715951218010130', 'EGP', '0', NOW(), NOW()
FROM `bank_institutions` i
WHERE i.name = 'البنك الاهلي المصري' AND NOT EXISTS (SELECT 1 FROM `banks` b WHERE b.account_number = '3643171595121801013');

INSERT INTO `banks` (`institution_id`, `name`, `account_holder`, `account_number`, `iban`, `currency`, `amount`, `created_at`, `updated_at`)
SELECT i.id, 'بنك تنمية الصادرات — منتصر فاروق عوض عمر — جنيه — 6201108624701013', 'منتصر فاروق عوض عمر', '6201108624701013', NULL, 'EGP', '0', NOW(), NOW()
FROM `bank_institutions` i
WHERE i.name = 'بنك تنمية الصادرات' AND NOT EXISTS (SELECT 1 FROM `banks` b WHERE b.account_number = '6201108624701013');

INSERT INTO `banks` (`institution_id`, `name`, `account_holder`, `account_number`, `iban`, `currency`, `amount`, `created_at`, `updated_at`)
SELECT i.id, 'بنك تنمية الصادرات — ليدر فور ترانس — جنيه — 2020108629201012', 'ليدر فور ترانس', '2020108629201012', NULL, 'EGP', '0', NOW(), NOW()
FROM `bank_institutions` i
WHERE i.name = 'بنك تنمية الصادرات' AND NOT EXISTS (SELECT 1 FROM `banks` b WHERE b.account_number = '2020108629201012');

INSERT INTO `banks` (`institution_id`, `name`, `account_holder`, `account_number`, `iban`, `currency`, `amount`, `created_at`, `updated_at`)
SELECT i.id, 'QNB — ليدر فور ترانس — جنيه — 00206-20313655687-38', 'ليدر فور ترانس', '00206-20313655687-38', 'EG780037020608182031365568738', 'EGP', '0', NOW(), NOW()
FROM `bank_institutions` i
WHERE i.name = 'QNB' AND NOT EXISTS (SELECT 1 FROM `banks` b WHERE b.account_number = '00206-20313655687-38');

INSERT INTO `banks` (`institution_id`, `name`, `account_holder`, `account_number`, `iban`, `currency`, `amount`, `created_at`, `updated_at`)
SELECT i.id, 'QNB — ليدر فور ترانس — دولار — 00206-20310134112-52', 'ليدر فور ترانس', '00206-20310134112-52', NULL, 'USD', '0', NOW(), NOW()
FROM `bank_institutions` i
WHERE i.name = 'QNB' AND NOT EXISTS (SELECT 1 FROM `banks` b WHERE b.account_number = '00206-20310134112-52');

INSERT INTO `banks` (`institution_id`, `name`, `account_holder`, `account_number`, `iban`, `currency`, `amount`, `created_at`, `updated_at`)
SELECT i.id, 'QNB — ليدر للنقل للدولي — جنيه — 2031018691638', 'ليدر للنقل للدولي', '2031018691638', 'EG380037020608182031018691638', 'EGP', '0', NOW(), NOW()
FROM `bank_institutions` i
WHERE i.name = 'QNB' AND NOT EXISTS (SELECT 1 FROM `banks` b WHERE b.account_number = '2031018691638');

INSERT INTO `banks` (`institution_id`, `name`, `account_holder`, `account_number`, `iban`, `currency`, `amount`, `created_at`, `updated_at`)
SELECT i.id, 'QNB — عبد الله ربيع محمود شحاتة المر — جنيه — 10028678485', 'عبد الله ربيع محمود شحاتة المر', '10028678485', 'EG910037020608181002867848538', 'EGP', '0', NOW(), NOW()
FROM `bank_institutions` i
WHERE i.name = 'QNB' AND NOT EXISTS (SELECT 1 FROM `banks` b WHERE b.account_number = '10028678485');

INSERT INTO `banks` (`institution_id`, `name`, `account_holder`, `account_number`, `iban`, `currency`, `amount`, `created_at`, `updated_at`)
SELECT i.id, 'ADIB — منتصر فاروق عوض عمر — جنيه — 100000869412', 'منتصر فاروق عوض عمر', '100000869412', 'EG100030220600000100000869412', 'EGP', '0', NOW(), NOW()
FROM `bank_institutions` i
WHERE i.name = 'ADIB' AND NOT EXISTS (SELECT 1 FROM `banks` b WHERE b.account_number = '100000869412');

INSERT INTO `banks` (`institution_id`, `name`, `account_holder`, `account_number`, `iban`, `currency`, `amount`, `created_at`, `updated_at`)
SELECT i.id, 'أبو ظبي الأول — ليدر فور ترانس — جنيه — 007428790001', 'ليدر فور ترانس', '007428790001', 'EG860019004600000007428790001', 'EGP', '0', NOW(), NOW()
FROM `bank_institutions` i
WHERE i.name = 'أبو ظبي الأول' AND NOT EXISTS (SELECT 1 FROM `banks` b WHERE b.account_number = '007428790001');

SET @sql := IF(@has_usd = 1,
    'UPDATE `banks` SET `amount_usd` = 0 WHERE `currency` = ''USD'' AND (`amount_usd` IS NULL)',
    'SELECT ''skip amount_usd default'' AS info'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
