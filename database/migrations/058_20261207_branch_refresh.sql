-- Perfect LPG - refresh one branch (owner decision 2026-12-07)
-- A branch that entered test data restarts from zero. Transfers the branch had received go back to In Transit
-- so the cylinders do not disappear. The receiver can receive them again or the sender can cancel them.
-- stock_transfers.reopened_at / reopened_by / reopen_note record that a refresh reopened the transfer.
-- stock_transfer_items.reopened marks the reopened lines. A reopened line that is not ticked on the new receipt
-- is written off at the receiver (receive_status written_off) instead of going back to the sender.
-- Idempotent: safe to run more than once.
-- Note for editors: the migration runner splits on semicolons and tracks quotes, so comments must not contain either.

SET @sql = (
  SELECT IF(COUNT(*) = 0,
    "ALTER TABLE stock_transfers ADD COLUMN reopened_at DATETIME NULL AFTER receive_notes, ADD COLUMN reopened_by BIGINT UNSIGNED NULL AFTER reopened_at, ADD COLUMN reopen_note VARCHAR(255) NULL AFTER reopened_by",
    "SELECT 1")
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfers' AND COLUMN_NAME = 'reopened_at'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
  SELECT IF(COUNT(*) = 0,
    "ALTER TABLE stock_transfer_items ADD COLUMN reopened TINYINT(1) NOT NULL DEFAULT 0 AFTER received_gas_weight_kg",
    "SELECT 1")
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfer_items' AND COLUMN_NAME = 'reopened'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

ALTER TABLE stock_transfer_items MODIFY COLUMN receive_status ENUM('pending','received','missing','returned','written_off') NOT NULL DEFAULT 'pending';
