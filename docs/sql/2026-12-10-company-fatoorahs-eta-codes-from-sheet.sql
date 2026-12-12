-- =============================================================================
-- أكواد EGS من شيت الشركات → company_fatoorahs
-- Reviewable SQL only — راجع SELECT قبل/بعد ثم شغّل الـ UPDATE على اللايف.
-- Do NOT use php artisan migrate.
--
-- أعمدة الشيت:
--   صادر بدون قيمة مضافة  → item_code_export_no_vat
--   نقل حاويات (محلي/VAT) → item_code_local_vat
--   ترانزيت بدون ضريبة    → item_code_transit_no_vat
-- خلية فاضية في الشيت = NULL (النوع مش بيتظهر في الديسكتوب لو مفيش كود).
-- =============================================================================

USE `cloudtal_leader`;

-- قبل التعديل
SELECT id, name, company_name, itemCode,
       item_code_local_vat AS local_vat,
       item_code_export_no_vat AS export_no_vat,
       item_code_transit_no_vat AS transit_no_vat
FROM company_fatoorahs
ORDER BY id;

-- ---------------------------------------------------------------------------
-- 1) ليدر فور ترانس — ر.ض 366986090
--    صادر: EG-366986090-111 | حاويات: EG-366986090-101 | ترانزيت: —
-- ---------------------------------------------------------------------------
UPDATE company_fatoorahs
SET
    item_code_export_no_vat  = 'EG-366986090-111',
    item_code_local_vat      = 'EG-366986090-101',
    item_code_transit_no_vat = NULL,
    itemCode                 = 'EG-366986090-111'
WHERE name LIKE '%فور ترانس%'
   OR itemCode LIKE '%366986090%'
   OR company_name LIKE '%366986090%';

-- ---------------------------------------------------------------------------
-- 2) ليدر للنقل الدولي — ر.ض 784500185
--    صادر: EG-784500185-101 | حاويات: — | ترانزيت: EG-784500185-111
-- ---------------------------------------------------------------------------
UPDATE company_fatoorahs
SET
    item_code_export_no_vat  = 'EG-784500185-101',
    item_code_local_vat      = NULL,
    item_code_transit_no_vat = 'EG-784500185-111',
    itemCode                 = 'EG-784500185-101'
WHERE name LIKE '%دولي%'
   OR itemCode LIKE '%784500185%'
   OR company_name LIKE '%784500185%';

-- ---------------------------------------------------------------------------
-- 3) ليدر للنقل — ر.ض 765717972
--    صادر: EG-765717972-111 | حاويات: EG-765717972-101 | ترانزيت: —
-- ---------------------------------------------------------------------------
UPDATE company_fatoorahs
SET
    item_code_export_no_vat  = 'EG-765717972-111',
    item_code_local_vat      = 'EG-765717972-101',
    item_code_transit_no_vat = NULL,
    itemCode                 = 'EG-765717972-111'
WHERE (
        name LIKE '%ليدر للنقل%'
        AND name NOT LIKE '%دولي%'
        AND name NOT LIKE '%ترانسبورت%'
        AND name NOT LIKE '%فور ترانس%'
      )
   OR itemCode LIKE '%765717972%'
   OR company_name LIKE '%765717972%';

-- ---------------------------------------------------------------------------
-- 4) ليدر ترانسبورت — ر.ض 768100798
--    صادر: EG-768100798-101 | حاويات: EG-768100798-102 | ترانزيت: —
-- ---------------------------------------------------------------------------
UPDATE company_fatoorahs
SET
    item_code_export_no_vat  = 'EG-768100798-101',
    item_code_local_vat      = 'EG-768100798-102',
    item_code_transit_no_vat = NULL,
    itemCode                 = 'EG-768100798-101'
WHERE name LIKE '%ترانسبورت%'
   OR itemCode LIKE '%768100798%'
   OR company_name LIKE '%768100798%';

-- بعد التعديل
SELECT id, name, company_name, itemCode,
       item_code_local_vat AS local_vat,
       item_code_export_no_vat AS export_no_vat,
       item_code_transit_no_vat AS transit_no_vat
FROM company_fatoorahs
ORDER BY id;
