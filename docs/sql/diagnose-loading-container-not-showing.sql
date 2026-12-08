-- =============================================================================
-- تشخيص: مندوب تحميل مش شايف رقم الحاوية / الحاوية مش ظاهرة لعمل البوليصة
-- Read-only — شغّل في phpMyAdmin على اللايف.
--
-- الحجز: ZIMUDMT80041620
-- عدّل @booking_number أو @agent_id لو حابب تضيّق على مندوب معيّن.
-- =============================================================================

USE `cloudtal_leader`;

SET @booking_number := 'ZIMUDMT80041620';
SET @agent_id := NULL; -- مثال: 28  | اترك NULL لكل المندوبين على الحجز

-- -----------------------------------------------------------------------------
-- 1) الحجز + هل عليه فاتورة (الفاتورة = اختفاء من قوائم المندوب)
-- -----------------------------------------------------------------------------
SELECT
    b.id AS booking_id,
    b.booking_number,
    b.company_id,
    b.yard_id,
    b.shipping_agent_id,
    b.type_of_action,
    CASE
        WHEN b.type_of_action IS NULL OR b.type_of_action NOT IN ('1','2','3','4') THEN 'EXPORT/legacy'
        WHEN b.type_of_action = '1' THEN 'EXPORT'
        WHEN b.type_of_action = '2' THEN 'CLEARANCE'
        WHEN b.type_of_action = '3' THEN 'INBOUND'
        WHEN b.type_of_action = '4' THEN 'REEFER'
        ELSE CONCAT('other:', b.type_of_action)
    END AS workflow_label,
    inv.id AS invoice_id,
    inv.invoice_number,
    CASE WHEN inv.id IS NULL THEN 'OK — مفيش فاتورة' ELSE 'BLOCK — عليه فاتورة، مش هيظهر للمندوب' END AS invoice_gate
FROM bookings b
LEFT JOIN invoices inv ON inv.booking_id = b.id
WHERE b.booking_number = @booking_number
   OR b.booking_number LIKE CONCAT('%', @booking_number, '%');

-- -----------------------------------------------------------------------------
-- 2) الحاويات + رقم الحاوية + بوابات التحميل
-- -----------------------------------------------------------------------------
SELECT
    bc.id AS booking_container_id,
    bc.container_no,
    CASE
        WHEN bc.container_no IS NULL OR TRIM(bc.container_no) = '' THEN 'EMPTY — الرقم فاضي (التطبيق هيظهر سطر من غير رقم)'
        ELSE 'OK — الرقم موجود'
    END AS container_no_status,
    bc.status,
    bc.is_in_loading,
    bc.moved_to_loading_at,
    bc.superagent_specification_approved,
    bc.specification_approved_at,
    bc.specification_completed_at,
    bc.superagent_loading_approved,
    bc.loading_approved_at,
    bc.loading_completed_at,
    CASE
        WHEN COALESCE(bc.superagent_specification_approved, 0) = 0 THEN 'BLOCK — تحديد مش متعمد'
        WHEN COALESCE(bc.is_in_loading, 0) = 0 THEN 'BLOCK — مش داخلة تحميل (is_in_loading=0)'
        WHEN COALESCE(bc.superagent_loading_approved, 0) = 1 THEN 'BLOCK — التحميل معتمد خلاص (تختفي من قائمة التحميل)'
        ELSE 'OK — بوابات التحميل مفتوحة'
    END AS loading_visibility_gate
FROM booking_containers bc
INNER JOIN bookings b ON b.id = bc.booking_id
WHERE b.booking_number = @booking_number
   OR b.booking_number LIKE CONCAT('%', @booking_number, '%')
ORDER BY bc.id;

-- -----------------------------------------------------------------------------
-- 3) تعيينات المندوبين على الحاويات (مرحلة التحميل = stage_type 1)
-- -----------------------------------------------------------------------------
SELECT
    bca.id AS assignment_id,
    bca.booking_container_id,
    bc.container_no,
    bca.agent_id,
    a.name AS agent_name,
    bca.stage_type,
    bca.booking_container_status,
    CASE
        WHEN bca.stage_type = 1 THEN 'OK — تعيين تحميل'
        WHEN bca.stage_type IS NULL AND COALESCE(bca.superagent_specification_approved, 0) = 1
             AND COALESCE(bca.superagent_loading_approved, 0) = 0 THEN 'LEGACY — يُحسب تحميل'
        WHEN bca.stage_type = 0 THEN 'BLOCK — تعيين تحديد مش تحميل'
        WHEN bca.stage_type = 2 THEN 'BLOCK — تعيين تعتيق مش تحميل'
        ELSE CONCAT('CHECK — stage_type=', IFNULL(bca.stage_type, 'NULL'))
    END AS assignment_gate
FROM booking_container_agents bca
INNER JOIN booking_containers bc ON bc.id = bca.booking_container_id
INNER JOIN bookings b ON b.id = bc.booking_id
LEFT JOIN agents a ON a.id = bca.agent_id
WHERE (b.booking_number = @booking_number OR b.booking_number LIKE CONCAT('%', @booking_number, '%'))
  AND (@agent_id IS NULL OR bca.agent_id = @agent_id)
ORDER BY bca.booking_container_id, bca.stage_type, bca.agent_id;

-- -----------------------------------------------------------------------------
-- 4) مراحل الحاوية + إقفال الإيصالات (لو مقفولة تختفي من المندوب)
-- -----------------------------------------------------------------------------
SELECT
    bcs.id AS stage_row_id,
    bcs.booking_container_id,
    bc.container_no,
    bcs.type_id,
    CASE bcs.type_id
        WHEN 0 THEN 'specification'
        WHEN 1 THEN 'loading'
        WHEN 2 THEN 'unloading'
        ELSE CONCAT('other:', bcs.type_id)
    END AS stage_name,
    bcs.version,
    bcs.receipts_closed_at,
    CASE
        WHEN bcs.type_id = 1 AND bcs.receipts_closed_at IS NOT NULL THEN 'BLOCK — إيصالات التحميل مقفولة'
        ELSE 'OK'
    END AS receipts_gate
FROM booking_container_stages bcs
INNER JOIN booking_containers bc ON bc.id = bcs.booking_container_id
INNER JOIN bookings b ON b.id = bc.booking_id
WHERE b.booking_number = @booking_number
   OR b.booking_number LIKE CONCAT('%', @booking_number, '%')
ORDER BY bcs.booking_container_id, bcs.type_id;

-- -----------------------------------------------------------------------------
-- 5) بوالص مرتبطة بالحاويات (وجود بوليصة = مش هتظهر في fetch_booking_containers)
-- -----------------------------------------------------------------------------
SELECT
    dpc.booking_container_id,
    bc.container_no,
    dpc.delivery_policy_id,
    dp.date AS policy_date,
    dp.car_id,
    dp.driver_id,
    dp.is_settled,
    dp.created_at AS policy_created_at,
    CASE
        WHEN dpc.delivery_policy_id IS NOT NULL THEN 'HAS_POLICY — مش هتظهر في قائمة إنشاء بوليصة جديدة'
        ELSE 'OK — مفيش بوليصة'
    END AS policy_gate
FROM delivery_policy_containers dpc
INNER JOIN booking_containers bc ON bc.id = dpc.booking_container_id
INNER JOIN bookings b ON b.id = bc.booking_id
LEFT JOIN delivery_policies dp ON dp.id = dpc.delivery_policy_id
WHERE b.booking_number = @booking_number
   OR b.booking_number LIKE CONCAT('%', @booking_number, '%')
ORDER BY dpc.booking_container_id, dpc.delivery_policy_id;

-- -----------------------------------------------------------------------------
-- 6) الخلاصة: هل الحاوية هتظهر لمندوب التحميل؟ (نفس شروط visibleContainers type=1)
-- -----------------------------------------------------------------------------
SELECT
    bc.id AS booking_container_id,
    bc.container_no,
    bca.agent_id,
    a.name AS agent_name,
    CASE
        WHEN inv.id IS NOT NULL THEN 'NO — عليه فاتورة'
        WHEN COALESCE(bc.superagent_specification_approved, 0) = 0 THEN 'NO — تحديد مش متعمد'
        WHEN COALESCE(bc.is_in_loading, 0) = 0 THEN 'NO — is_in_loading=0'
        WHEN COALESCE(bc.superagent_loading_approved, 0) = 1 THEN 'NO — تحميل معتمد'
        WHEN EXISTS (
            SELECT 1 FROM booking_container_stages s
            WHERE s.booking_container_id = bc.id
              AND s.type_id = 1
              AND s.receipts_closed_at IS NOT NULL
        ) THEN 'NO — إيصالات تحميل مقفولة'
        WHEN NOT EXISTS (
            SELECT 1 FROM booking_container_agents x
            WHERE x.booking_container_id = bc.id
              AND x.agent_id = bca.agent_id
              AND (
                    x.stage_type = 1
                 OR (
                        x.stage_type IS NULL
                    AND COALESCE(x.superagent_specification_approved, 0) = 1
                    AND COALESCE(x.superagent_loading_approved, 0) = 0
                 )
              )
        ) THEN 'NO — المندوب مش متعيّن على تحميل'
        WHEN bc.container_no IS NULL OR TRIM(bc.container_no) = '' THEN 'VISIBLE_BUT_EMPTY_NUMBER — ظاهرة للمندوب بس الرقم فاضي'
        ELSE 'YES — ظاهرة وفيها رقم'
    END AS would_show_for_loading_agent
FROM booking_containers bc
INNER JOIN bookings b ON b.id = bc.booking_id
LEFT JOIN invoices inv ON inv.booking_id = b.id
INNER JOIN booking_container_agents bca ON bca.booking_container_id = bc.id
LEFT JOIN agents a ON a.id = bca.agent_id
WHERE (b.booking_number = @booking_number OR b.booking_number LIKE CONCAT('%', @booking_number, '%'))
  AND (@agent_id IS NULL OR bca.agent_id = @agent_id)
ORDER BY bc.id, bca.agent_id;

-- -----------------------------------------------------------------------------
-- 7) سيناريو المندوب: سجّل الرقم → راح يعمل بوليصة → مش ظاهرة
--    أ) هل الحاوية لسه تظهر في قائمة إنشاء البوليصة؟ (نفس fetch_booking_containers)
--    ب) هل في بوليصة مربوطة / بوليصة يتيمة من غير حاوية؟
-- -----------------------------------------------------------------------------
SET @agent_id := 152; -- محمد جمال من نتيجة التشخيص السابق

SELECT
    bc.id AS booking_container_id,
    bc.container_no,
    bc.is_in_loading,
    bc.superagent_specification_approved,
    bc.superagent_loading_approved,
    CASE WHEN inv.id IS NOT NULL THEN 1 ELSE 0 END AS has_invoice,
    (SELECT COUNT(*) FROM delivery_policy_containers dpc WHERE dpc.booking_container_id = bc.id) AS policy_links,
    CASE
        WHEN inv.id IS NOT NULL THEN 'HIDDEN — فاتورة'
        WHEN COALESCE(bc.superagent_loading_approved, 0) = 1 THEN 'HIDDEN — تحميل معتمد'
        WHEN COALESCE(bc.superagent_specification_approved, 0) = 0 THEN 'HIDDEN — تحديد مش متعمد'
        WHEN COALESCE(bc.is_in_loading, 0) = 0 THEN 'HIDDEN — مش في التحميل'
        WHEN EXISTS (
            SELECT 1 FROM booking_container_stages s
            WHERE s.booking_container_id = bc.id AND s.type_id = 1 AND s.receipts_closed_at IS NOT NULL
        ) THEN 'HIDDEN — إيصالات مقفولة'
        WHEN NOT EXISTS (
            SELECT 1 FROM booking_container_agents x
            WHERE x.booking_container_id = bc.id
              AND x.agent_id = @agent_id
              AND (
                    x.stage_type = 1
                 OR (
                        x.stage_type IS NULL
                    AND COALESCE(x.superagent_specification_approved, 0) = 1
                    AND COALESCE(x.superagent_loading_approved, 0) = 0
                 )
              )
        ) THEN 'HIDDEN — مش متعيّن تحميل لهذا المندوب'
        WHEN EXISTS (
            SELECT 1 FROM delivery_policy_containers dpc WHERE dpc.booking_container_id = bc.id
        ) THEN 'HIDDEN_FROM_CREATE — عليها بوليصة بالفعل (whereDoesntHave delivery_policies)'
        WHEN bc.container_no IS NULL OR TRIM(bc.container_no) = '' THEN 'IN_CREATE_LIST — ظاهرة لإنشاء بوليصة، الرقم فاضي'
        ELSE 'IN_CREATE_LIST — ظاهرة لإنشاء بوليصة، الرقم موجود'
    END AS fetch_booking_containers_status
FROM booking_containers bc
INNER JOIN bookings b ON b.id = bc.booking_id
LEFT JOIN invoices inv ON inv.booking_id = b.id
WHERE b.booking_number = @booking_number
   OR b.booking_number LIKE CONCAT('%', @booking_number, '%')
ORDER BY bc.id;

-- بوالص المندوب: فيها حاويات؟ وفيها رقم؟
SELECT
    dp.id AS delivery_policy_id,
    dp.date,
    dp.is_settled,
    dp.created_at,
    mt.transferer_id AS agent_id,
    GROUP_CONCAT(DISTINCT dpc.booking_container_id) AS linked_container_ids,
    GROUP_CONCAT(DISTINCT NULLIF(TRIM(bc.container_no), '')) AS linked_container_nos,
    CASE
        WHEN COUNT(dpc.booking_container_id) = 0 THEN 'BUG — بوليصة من غير حاوية مربوطة'
        WHEN COUNT(NULLIF(TRIM(bc.container_no), '')) = 0 THEN 'LINKED_BUT_EMPTY_NO — مربوطة ورقم الحاوية فاضي'
        ELSE 'OK — مربوطة وفيها رقم'
    END AS policy_container_status
FROM delivery_policies dp
INNER JOIN money_transfers mt
    ON mt.delivery_policy_id = dp.id
   AND mt.type = 3
   AND mt.transferer_id = @agent_id
LEFT JOIN delivery_policy_containers dpc ON dpc.delivery_policy_id = dp.id
LEFT JOIN booking_containers bc ON bc.id = dpc.booking_container_id
LEFT JOIN bookings b ON b.id = bc.booking_id
WHERE b.id IS NULL
   OR b.booking_number = @booking_number
   OR b.booking_number LIKE CONCAT('%', @booking_number, '%')
GROUP BY dp.id, dp.date, dp.is_settled, dp.created_at, mt.transferer_id
ORDER BY dp.id DESC
LIMIT 50;
