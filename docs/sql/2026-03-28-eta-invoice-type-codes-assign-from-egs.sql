-- =============================================================================
-- تعيين أكواد EGS لأنواع فاتورة الديسكتوب على company_fatoorahs
-- Read/Write — راجع ثم شغّل على اللايف (phpMyAdmin).
--
-- من بوابة ETA (Usage) لشركة شحاته المر / ليدر ترانسبورت — ر.ض 768100798:
--   EG-768100798-101 = Transportation Services without VAT  → صادر + ترانزيت
--   EG-768100798-102 = Transportation Services              → محلي (قيمة مضافة)
--
-- نفس القاعدة لر.ض 765717972 (لو الكود -102 مسجّل على البوابة لنفس الممول):
--   -101 = بدون ضريبة | -102 = بضريبة
-- =============================================================================

USE `cloudtal_leader`;

-- قبل التعديل
SELECT id, name, itemCode,
       item_code_local_vat, item_code_export_no_vat, item_code_transit_no_vat
FROM company_fatoorahs
ORDER BY id;

-- ر.ض 768100798 — ليدر ترانسبورت / ليدر للنقل (عبدالله ربيع…)
UPDATE company_fatoorahs
SET
    item_code_local_vat      = 'EG-768100798-102',
    item_code_export_no_vat  = 'EG-768100798-101',
    item_code_transit_no_vat = 'EG-768100798-101',
    itemCode                 = COALESCE(NULLIF(TRIM(itemCode), ''), 'EG-768100798-101')
WHERE itemCode LIKE '%768100798%'
   OR name LIKE '%ترانسبورت%'
   OR name LIKE '%ليدر للنقل%'
   OR company_name LIKE '%شحاته المر%';

-- ر.ض 765717972 — ليدر فور ترانس / النقل الدولى (منتصر فاروق…)
-- ملاحظة: تأكد أن EG-765717972-102 مسجّل في بوابة ETA قبل الاستخدام الفعلي.
UPDATE company_fatoorahs
SET
    item_code_local_vat      = 'EG-765717972-102',
    item_code_export_no_vat  = 'EG-765717972-101',
    item_code_transit_no_vat = 'EG-765717972-101',
    itemCode                 = COALESCE(NULLIF(TRIM(itemCode), ''), 'EG-765717972-101')
WHERE itemCode LIKE '%765717972%'
   OR name LIKE '%فور ترانس%'
   OR company_name LIKE '%منتصر فاروق%';

-- بعد التعديل
SELECT id, name, itemCode,
       item_code_local_vat AS local_vat,
       item_code_export_no_vat AS export_no_vat,
       item_code_transit_no_vat AS transit_no_vat
FROM company_fatoorahs
ORDER BY id;
