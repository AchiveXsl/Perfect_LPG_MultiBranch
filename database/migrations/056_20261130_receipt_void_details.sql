-- Perfect LPG - void details on customer receipts (client request 2026-11-30)
-- customer_receipts.void_reason / voided_by / voided_at record why, who and when a receipt was voided,
-- like sales and purchases. Receipts voided earlier get them from their VOID audit entry.
-- Idempotent: safe to run more than once.
-- Note for editors: the migration runner splits on semicolons and tracks quotes, so comments must not contain either.

SET @sql = (
  SELECT IF(COUNT(*) = 0,
    "ALTER TABLE customer_receipts ADD COLUMN void_reason VARCHAR(255) NULL",
    "SELECT 1")
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_receipts' AND COLUMN_NAME = 'void_reason'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
  SELECT IF(COUNT(*) = 0,
    "ALTER TABLE customer_receipts ADD COLUMN voided_by BIGINT UNSIGNED NULL",
    "SELECT 1")
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_receipts' AND COLUMN_NAME = 'voided_by'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
  SELECT IF(COUNT(*) = 0,
    "ALTER TABLE customer_receipts ADD COLUMN voided_at DATETIME NULL",
    "SELECT 1")
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customer_receipts' AND COLUMN_NAME = 'voided_at'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Backfill from the latest VOID audit entry of each voided receipt that has no void details yet.
UPDATE customer_receipts cr
JOIN audit_logs a ON a.id = (
  SELECT MAX(a2.id) FROM audit_logs a2
  WHERE a2.entity_type = 'customer_receipt' AND a2.action = 'VOID' AND a2.entity_id = cr.id
)
SET cr.void_reason = LEFT(JSON_UNQUOTE(JSON_EXTRACT(a.new_values, '$.reason')), 255),
    cr.voided_by = a.user_id,
    cr.voided_at = a.created_at
WHERE cr.status = 'voided' AND cr.voided_at IS NULL;
