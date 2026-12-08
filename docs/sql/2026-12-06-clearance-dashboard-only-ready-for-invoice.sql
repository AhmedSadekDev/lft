-- =============================================================================
-- Clearance (تخليص) is dashboard-only: no agent/superagent stages.
-- New clearance bookings are marked ready-for-invoice in app code.
-- This script backfills existing clearance containers that still look "in ops".
--
-- Reviewable SQL only — do NOT run via artisan migrate.
-- Read-only preview first; UPDATE only after reviewing the SELECT.
-- =============================================================================

-- Preview: clearance bookings without invoice whose containers are not yet ops-complete.
SELECT
    b.id AS booking_id,
    b.booking_number,
    b.type_of_action,
    b.created_at,
    bc.id AS booking_container_id,
    bc.status,
    bc.superagent_specification_approved,
    bc.superagent_loading_approved,
    bc.superagent_unloading_approved,
    bc.is_in_loading
FROM bookings b
INNER JOIN booking_containers bc ON bc.booking_id = b.id
LEFT JOIN invoices i ON i.booking_id = b.id
WHERE b.type_of_action = '2'
  AND i.id IS NULL
  AND (
        bc.superagent_unloading_approved IS NULL
     OR bc.superagent_unloading_approved = 0
     OR bc.status IS NULL
     OR bc.status < 3
  )
ORDER BY b.id DESC, bc.id;

-- Apply: mark those containers ops-complete so the booking sits in «بانتظار الفاتورة».
UPDATE booking_containers bc
INNER JOIN bookings b ON b.id = bc.booking_id
LEFT JOIN invoices i ON i.booking_id = b.id
SET
    bc.status = 3,
    bc.superagent_specification_approved = 1,
    bc.superagent_loading_approved = 1,
    bc.superagent_unloading_approved = 1,
    bc.is_in_loading = 1,
    bc.specification_approved_at = COALESCE(bc.specification_approved_at, NOW()),
    bc.loading_approved_at = COALESCE(bc.loading_approved_at, NOW()),
    bc.unloading_approved_at = COALESCE(bc.unloading_approved_at, NOW()),
    bc.specification_completed_at = COALESCE(bc.specification_completed_at, NOW()),
    bc.loading_completed_at = COALESCE(bc.loading_completed_at, NOW()),
    bc.unloading_completed_at = COALESCE(bc.unloading_completed_at, NOW()),
    bc.moved_to_loading_at = COALESCE(bc.moved_to_loading_at, NOW())
WHERE b.type_of_action = '2'
  AND i.id IS NULL
  AND (
        bc.superagent_unloading_approved IS NULL
     OR bc.superagent_unloading_approved = 0
     OR bc.status IS NULL
     OR bc.status < 3
  );
