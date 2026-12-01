-- Perfect LPG - gas decanting by type and count, gas loss and void (owner decision 2026-12-01)
-- gas_decants gets loss_kg, loss_reason, loss_cost_layers (the gas cost lots the loss used, restored on void),
-- status and void details. gas_decant_sources holds one row per source cylinder, because a decanting may now
-- take gas from several cylinders of several types. Decantings saved before this migration get their single
-- source cylinder copied into gas_decant_sources.
-- Idempotent: safe to run more than once.
-- Note for editors: the migration runner splits on semicolons and tracks quotes, so comments must not contain either.

SET @sql = (
  SELECT IF(COUNT(*) = 0,
    "ALTER TABLE gas_decants ADD COLUMN loss_kg DECIMAL(14,3) NOT NULL DEFAULT 0",
    "SELECT 1")
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gas_decants' AND COLUMN_NAME = 'loss_kg'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
  SELECT IF(COUNT(*) = 0,
    "ALTER TABLE gas_decants ADD COLUMN loss_reason VARCHAR(255) NULL",
    "SELECT 1")
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gas_decants' AND COLUMN_NAME = 'loss_reason'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
  SELECT IF(COUNT(*) = 0,
    "ALTER TABLE gas_decants ADD COLUMN loss_cost_layers TEXT NULL",
    "SELECT 1")
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gas_decants' AND COLUMN_NAME = 'loss_cost_layers'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
  SELECT IF(COUNT(*) = 0,
    "ALTER TABLE gas_decants ADD COLUMN status VARCHAR(10) NOT NULL DEFAULT 'posted'",
    "SELECT 1")
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gas_decants' AND COLUMN_NAME = 'status'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
  SELECT IF(COUNT(*) = 0,
    "ALTER TABLE gas_decants ADD COLUMN void_reason VARCHAR(255) NULL",
    "SELECT 1")
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gas_decants' AND COLUMN_NAME = 'void_reason'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
  SELECT IF(COUNT(*) = 0,
    "ALTER TABLE gas_decants ADD COLUMN voided_by BIGINT UNSIGNED NULL",
    "SELECT 1")
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gas_decants' AND COLUMN_NAME = 'voided_by'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql = (
  SELECT IF(COUNT(*) = 0,
    "ALTER TABLE gas_decants ADD COLUMN voided_at DATETIME NULL",
    "SELECT 1")
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gas_decants' AND COLUMN_NAME = 'voided_at'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS gas_decant_sources(
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  decant_id BIGINT UNSIGNED NOT NULL,
  source_unit_id BIGINT UNSIGNED NOT NULL,
  kg DECIMAL(14,3) NOT NULL,
  before_kg DECIMAL(14,3) NOT NULL,
  after_kg DECIMAL(14,3) NOT NULL,
  KEY idx_gas_decant_source_decant(decant_id),
  KEY idx_gas_decant_source_unit(source_unit_id),
  CONSTRAINT fk_gas_decant_source_decant FOREIGN KEY(decant_id) REFERENCES gas_decants(id) ON DELETE RESTRICT,
  CONSTRAINT fk_gas_decant_source_unit FOREIGN KEY(source_unit_id) REFERENCES cylinder_units(id) ON DELETE RESTRICT
)ENGINE=InnoDB;

INSERT INTO gas_decant_sources(decant_id, source_unit_id, kg, before_kg, after_kg)
SELECT d.id, d.source_unit_id, d.total_kg, d.source_before_kg, d.source_after_kg
FROM gas_decants d
WHERE NOT EXISTS (SELECT 1 FROM gas_decant_sources s WHERE s.decant_id = d.id);
