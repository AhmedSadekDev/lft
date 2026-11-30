-- =============================================================================
-- Reefer orders merged into bookings
-- Reviewable SQL only — do NOT run via artisan migrate.
--
-- A reefer shipment is a normal booking (bookings.type_of_action = 4).
-- Each reefer truck is a booking_container of that booking.
-- Hi-Freight sheet fields that bookings / booking_containers / delivery_policies
-- do not already hold are stored here, one row per booking container.
--
-- Everything else comes from the existing tables:
--   permit / company / factory / stage  -> bookings, booking_containers
--   driver / car / custody EGP / USD    -> delivery_policies (+ money_transfers)
--   11-stage timeline                   -> reefer_trip_legs (same data the app writes)
--   status log                          -> container_follow_ups.booking_container_id
--
-- The earlier tables reefer_trips / reefer_shipments (2026-11-22 file) are no
-- longer read or written by the application. They are NOT dropped here.
--
-- Safe to re-run (CREATE TABLE IF NOT EXISTS). No information_schema needed.
-- =============================================================================

CREATE TABLE IF NOT EXISTS `booking_container_reefer_details` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `booking_container_id` BIGINT UNSIGNED NOT NULL,
    `permit_number` VARCHAR(191) NULL DEFAULT NULL COMMENT 'رقم إذن الشحن',
    `destination_country` VARCHAR(191) NULL DEFAULT NULL COMMENT 'دولة الوصول',
    `foreign_trailer` VARCHAR(191) NULL DEFAULT NULL COMMENT 'الديل الأجنبي',
    `trailer_number` VARCHAR(191) NULL DEFAULT NULL COMMENT 'رقم المقطورة',
    `driver_passport` VARCHAR(191) NULL DEFAULT NULL COMMENT 'جواز السائق',
    `driver_phone` VARCHAR(64) NULL DEFAULT NULL,
    `data_logger_1` VARCHAR(191) NULL DEFAULT NULL,
    `data_logger_2` VARCHAR(191) NULL DEFAULT NULL,
    `certificate_no` VARCHAR(191) NULL DEFAULT NULL COMMENT 'رقم الشهادة',
    `bol_number` VARCHAR(191) NULL DEFAULT NULL COMMENT 'رقم البوليصة الخارجية',
    `departure_port` VARCHAR(191) NULL DEFAULT NULL COMMENT 'سفاجا / نويبع',
    `disbursed_note` VARCHAR(191) NULL DEFAULT NULL,
    `notes` TEXT NULL,
    `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `bcrd_container_unique` (`booking_container_id`),
    KEY `bcrd_permit_idx` (`permit_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Preflight
-- ---------------------------------------------------------------------------
SELECT COUNT(*) AS booking_container_reefer_details_rows FROM `booking_container_reefer_details`;
SELECT `reefer_trip_legs`.`id` FROM `reefer_trip_legs` LIMIT 1;
SELECT `custody_usd` FROM `delivery_policies` LIMIT 1;
