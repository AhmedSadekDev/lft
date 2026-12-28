-- =============================================================================
-- دمج الحسابات المكررة: البنك القديم يفضل بحركاته ورصيده، وياخد بيانات الحساب
-- الجديد (البنك، صاحب الحساب، رقم الحساب، IBAN، العملة)، والحساب الجديد يتشال.
-- Reviewable SQL only — do NOT run via artisan migrate.
-- Run after docs/sql/2026-12-26-bank-accounts.sql.
-- Safe to re-run: a pair is skipped once the old row is linked or the new row is gone.
--
-- Pairs (old id → new account number):
--   1  ليدر فور ترانس CIB  → CIB ليدر فور ترانس جنيه 100021627229
--   4  ليدر للنقل CIB      → CIB ليدر للنقل LEADER FOR TRANSPORT 100065194494
--   5  منتصر شخصي CIB      → CIB منتصر فاروق عوض عمر 100009701987
--   10 بنك أبو ظبي الإسلامي → ADIB منتصر فاروق عوض عمر 100000869412
--   11 بنك أبو ظبي الأول    → أبو ظبي الأول ليدر فور ترانس 007428790001
-- =============================================================================

-- Preview before running:
-- SELECT id, institution_id, name, account_number, currency, amount, amount_usd
-- FROM banks WHERE id IN (1, 4, 5, 10, 11)
--    OR account_number IN ('100021627229', '100065194494', '100009701987', '100000869412', '007428790001');

SET @db := DATABASE();
SET @has_usd_tx := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'usd_vault_transactions' AND COLUMN_NAME = 'bank_id'
);

START TRANSACTION;

-- ---------------------------------------------------------------------------
-- 1 → 100021627229
-- ---------------------------------------------------------------------------
SET @keep := 1;
SET @acct := '100021627229';
SET @dup := (SELECT id FROM banks WHERE account_number = @acct AND id <> @keep LIMIT 1);
SET @ok := IF(@dup IS NOT NULL AND EXISTS (SELECT 1 FROM banks WHERE id = @keep AND institution_id IS NULL), 1, 0);

UPDATE bank_trnsactions SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
UPDATE bank_trnsactions SET trans_bank_id = @keep WHERE @ok = 1 AND trans_bank_id = @dup;
UPDATE invoice_payments SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
UPDATE booking_services SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
UPDATE vault_transactions SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
SET @sql := IF(@ok = 1 AND @has_usd_tx = 1,
    CONCAT('UPDATE usd_vault_transactions SET bank_id = ', @keep, ' WHERE bank_id = ', @dup),
    'SELECT ''skip usd_vault_transactions'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE banks k JOIN banks d ON d.id = @dup
SET k.institution_id = d.institution_id,
    k.account_holder = d.account_holder,
    k.account_number = d.account_number,
    k.iban = COALESCE(d.iban, k.iban),
    k.currency = d.currency,
    k.name = d.name,
    k.amount = ROUND(COALESCE(k.amount, 0) + COALESCE(d.amount, 0), 2),
    k.amount_usd = ROUND(COALESCE(k.amount_usd, 0) + COALESCE(d.amount_usd, 0), 2),
    k.updated_at = NOW()
WHERE @ok = 1 AND k.id = @keep;

DELETE FROM banks WHERE @ok = 1 AND id = @dup;

-- ---------------------------------------------------------------------------
-- 4 → 100065194494
-- ---------------------------------------------------------------------------
SET @keep := 4;
SET @acct := '100065194494';
SET @dup := (SELECT id FROM banks WHERE account_number = @acct AND id <> @keep LIMIT 1);
SET @ok := IF(@dup IS NOT NULL AND EXISTS (SELECT 1 FROM banks WHERE id = @keep AND institution_id IS NULL), 1, 0);

UPDATE bank_trnsactions SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
UPDATE bank_trnsactions SET trans_bank_id = @keep WHERE @ok = 1 AND trans_bank_id = @dup;
UPDATE invoice_payments SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
UPDATE booking_services SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
UPDATE vault_transactions SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
SET @sql := IF(@ok = 1 AND @has_usd_tx = 1,
    CONCAT('UPDATE usd_vault_transactions SET bank_id = ', @keep, ' WHERE bank_id = ', @dup),
    'SELECT ''skip usd_vault_transactions'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE banks k JOIN banks d ON d.id = @dup
SET k.institution_id = d.institution_id,
    k.account_holder = d.account_holder,
    k.account_number = d.account_number,
    k.iban = COALESCE(d.iban, k.iban),
    k.currency = d.currency,
    k.name = d.name,
    k.amount = ROUND(COALESCE(k.amount, 0) + COALESCE(d.amount, 0), 2),
    k.amount_usd = ROUND(COALESCE(k.amount_usd, 0) + COALESCE(d.amount_usd, 0), 2),
    k.updated_at = NOW()
WHERE @ok = 1 AND k.id = @keep;

DELETE FROM banks WHERE @ok = 1 AND id = @dup;

-- ---------------------------------------------------------------------------
-- 5 → 100009701987
-- ---------------------------------------------------------------------------
SET @keep := 5;
SET @acct := '100009701987';
SET @dup := (SELECT id FROM banks WHERE account_number = @acct AND id <> @keep LIMIT 1);
SET @ok := IF(@dup IS NOT NULL AND EXISTS (SELECT 1 FROM banks WHERE id = @keep AND institution_id IS NULL), 1, 0);

UPDATE bank_trnsactions SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
UPDATE bank_trnsactions SET trans_bank_id = @keep WHERE @ok = 1 AND trans_bank_id = @dup;
UPDATE invoice_payments SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
UPDATE booking_services SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
UPDATE vault_transactions SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
SET @sql := IF(@ok = 1 AND @has_usd_tx = 1,
    CONCAT('UPDATE usd_vault_transactions SET bank_id = ', @keep, ' WHERE bank_id = ', @dup),
    'SELECT ''skip usd_vault_transactions'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE banks k JOIN banks d ON d.id = @dup
SET k.institution_id = d.institution_id,
    k.account_holder = d.account_holder,
    k.account_number = d.account_number,
    k.iban = COALESCE(d.iban, k.iban),
    k.currency = d.currency,
    k.name = d.name,
    k.amount = ROUND(COALESCE(k.amount, 0) + COALESCE(d.amount, 0), 2),
    k.amount_usd = ROUND(COALESCE(k.amount_usd, 0) + COALESCE(d.amount_usd, 0), 2),
    k.updated_at = NOW()
WHERE @ok = 1 AND k.id = @keep;

DELETE FROM banks WHERE @ok = 1 AND id = @dup;

-- ---------------------------------------------------------------------------
-- 10 → 100000869412
-- ---------------------------------------------------------------------------
SET @keep := 10;
SET @acct := '100000869412';
SET @dup := (SELECT id FROM banks WHERE account_number = @acct AND id <> @keep LIMIT 1);
SET @ok := IF(@dup IS NOT NULL AND EXISTS (SELECT 1 FROM banks WHERE id = @keep AND institution_id IS NULL), 1, 0);

UPDATE bank_trnsactions SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
UPDATE bank_trnsactions SET trans_bank_id = @keep WHERE @ok = 1 AND trans_bank_id = @dup;
UPDATE invoice_payments SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
UPDATE booking_services SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
UPDATE vault_transactions SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
SET @sql := IF(@ok = 1 AND @has_usd_tx = 1,
    CONCAT('UPDATE usd_vault_transactions SET bank_id = ', @keep, ' WHERE bank_id = ', @dup),
    'SELECT ''skip usd_vault_transactions'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE banks k JOIN banks d ON d.id = @dup
SET k.institution_id = d.institution_id,
    k.account_holder = d.account_holder,
    k.account_number = d.account_number,
    k.iban = COALESCE(d.iban, k.iban),
    k.currency = d.currency,
    k.name = d.name,
    k.amount = ROUND(COALESCE(k.amount, 0) + COALESCE(d.amount, 0), 2),
    k.amount_usd = ROUND(COALESCE(k.amount_usd, 0) + COALESCE(d.amount_usd, 0), 2),
    k.updated_at = NOW()
WHERE @ok = 1 AND k.id = @keep;

DELETE FROM banks WHERE @ok = 1 AND id = @dup;

-- ---------------------------------------------------------------------------
-- 11 → 007428790001
-- ---------------------------------------------------------------------------
SET @keep := 11;
SET @acct := '007428790001';
SET @dup := (SELECT id FROM banks WHERE account_number = @acct AND id <> @keep LIMIT 1);
SET @ok := IF(@dup IS NOT NULL AND EXISTS (SELECT 1 FROM banks WHERE id = @keep AND institution_id IS NULL), 1, 0);

UPDATE bank_trnsactions SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
UPDATE bank_trnsactions SET trans_bank_id = @keep WHERE @ok = 1 AND trans_bank_id = @dup;
UPDATE invoice_payments SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
UPDATE booking_services SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
UPDATE vault_transactions SET bank_id = @keep WHERE @ok = 1 AND bank_id = @dup;
SET @sql := IF(@ok = 1 AND @has_usd_tx = 1,
    CONCAT('UPDATE usd_vault_transactions SET bank_id = ', @keep, ' WHERE bank_id = ', @dup),
    'SELECT ''skip usd_vault_transactions'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE banks k JOIN banks d ON d.id = @dup
SET k.institution_id = d.institution_id,
    k.account_holder = d.account_holder,
    k.account_number = d.account_number,
    k.iban = COALESCE(d.iban, k.iban),
    k.currency = d.currency,
    k.name = d.name,
    k.amount = ROUND(COALESCE(k.amount, 0) + COALESCE(d.amount, 0), 2),
    k.amount_usd = ROUND(COALESCE(k.amount_usd, 0) + COALESCE(d.amount_usd, 0), 2),
    k.updated_at = NOW()
WHERE @ok = 1 AND k.id = @keep;

DELETE FROM banks WHERE @ok = 1 AND id = @dup;

COMMIT;

-- Check after running:
-- SELECT id, institution_id, name, account_number, currency, amount FROM banks ORDER BY institution_id, id;
