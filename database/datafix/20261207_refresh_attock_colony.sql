-- DATAFIX 2026-12-07: refresh Attock Colony Branch (code ATK1) only. Same steps as
-- Database Backup -> Refresh This Branch (App\Services\BranchDataRefreshService::refresh).
--
-- NOT a migration: run by hand, once, in phpMyAdmin on the production database.
-- 1. Download a full backup first.
-- 2. Run 20261207_refresh_attock_colony_check.sql and compare its numbers.
-- 3. Run this whole file in one go (SQL tab, paste all, Go).
--
-- Everything is in one transaction. The guards at the top stop the script before any change when
-- the branch is not found, purchasing is not Split, migration 058 is missing or a purchase links Attock
-- with another branch. Any error later stops the script and the open transaction is rolled back.
-- Other branches: nothing is deleted. Transfers the Godam sent that Attock received go back to In Transit
-- for the cylinders still at Attock. Transfers Attock sent that are still in transit stay in transit.

SET @loc := (SELECT id FROM locations WHERE code = 'ATK1');
SET @uid := (SELECT id FROM users WHERE username = 'admin' ORDER BY id LIMIT 1);
SET @ho := (SELECT id FROM locations WHERE is_head_office = 1 ORDER BY id LIMIT 1);

-- ---------- Guards (a failed CHECK names the problem and nothing is changed) ----------
DROP TEMPORARY TABLE IF EXISTS tmp_refresh_guard;
CREATE TEMPORARY TABLE tmp_refresh_guard (
  branch_found TINYINT NOT NULL,
  split_mode TINYINT NOT NULL,
  migration_058 TINYINT NOT NULL,
  no_linked_purchases TINYINT NOT NULL,
  CONSTRAINT guard_attock_branch_not_found CHECK (branch_found = 1),
  CONSTRAINT guard_purchase_mode_not_split CHECK (split_mode = 1),
  CONSTRAINT guard_run_migration_058_first CHECK (migration_058 = 1),
  CONSTRAINT guard_purchases_link_attock_with_another_branch CHECK (no_linked_purchases = 1)
);
INSERT INTO tmp_refresh_guard VALUES (
  IF(@loc IS NOT NULL, 1, 0),
  IF((SELECT purchase_mode FROM shop_settings WHERE location_id = @ho) = 'split', 1, 0),
  IF((SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfer_items' AND COLUMN_NAME = 'reopened') = 1, 1, 0),
  IF((SELECT COUNT(*) FROM purchase_items pi JOIN purchases p ON p.id = pi.purchase_id
      WHERE p.status = 'posted' AND ((p.location_id <> @loc AND pi.receive_location_id = @loc) OR (p.location_id = @loc AND pi.receive_location_id IS NOT NULL AND pi.receive_location_id <> @loc))) = 0, 1, 0)
);

START TRANSACTION;

-- ---------- 1. Received transfers: cylinders still at Attock go back to In Transit ----------
DROP TEMPORARY TABLE IF EXISTS tmp_reopen;
CREATE TEMPORARY TABLE tmp_reopen AS
SELECT i.id AS item_id, i.transfer_id, i.cylinder_unit_id, i.sent_status, i.sent_gas_weight_kg, t.from_location_id
FROM cylinder_units u
JOIN stock_transfer_items i ON i.id = (SELECT MAX(i2.id) FROM stock_transfer_items i2 JOIN stock_transfers t2 ON t2.id = i2.transfer_id WHERE i2.cylinder_unit_id = u.id AND t2.to_location_id = @loc)
JOIN stock_transfers t ON t.id = i.transfer_id
WHERE u.location_id = @loc AND u.status <> 'in_transit' AND i.receive_status = 'received';

DROP TEMPORARY TABLE IF EXISTS tmp_reopen_transfers;
CREATE TEMPORARY TABLE tmp_reopen_transfers AS SELECT DISTINCT transfer_id FROM tmp_reopen;

UPDATE cylinder_units u JOIN tmp_reopen r ON r.cylinder_unit_id = u.id
SET u.location_id = r.from_location_id, u.status = 'in_transit',
    u.gas_weight_kg = IF(r.sent_status = 'filled', r.sent_gas_weight_kg, 0),
    u.custody_customer_id = NULL, u.filled_purchase_id = NULL;

UPDATE stock_transfer_items i JOIN tmp_reopen r ON r.item_id = i.id
SET i.receive_status = 'pending', i.received_gas_weight_kg = NULL, i.reopened = 1;

INSERT INTO audit_logs (user_id, location_id, action, entity_type, entity_id, old_values, new_values, created_at)
SELECT @uid, @loc, 'REOPEN', 'stock_transfer', t.id,
       JSON_OBJECT('status', t.status, 'received_at', t.received_at, 'received_by', t.received_by, 'receive_notes', t.receive_notes),
       JSON_OBJECT('status', 'in_transit', 'reason', 'branch refresh datafix'), NOW()
FROM stock_transfers t JOIN tmp_reopen_transfers r ON r.transfer_id = t.id;

UPDATE stock_transfers t JOIN tmp_reopen_transfers r ON r.transfer_id = t.id
SET t.status = 'in_transit', t.received_at = NULL, t.received_by = NULL, t.receive_notes = NULL,
    t.reopened_at = NOW(), t.reopened_by = @uid,
    t.reopen_note = LEFT(CONCAT('Reopened by the data refresh of ', (SELECT name FROM locations WHERE id = @loc), ' on ', DATE_FORMAT(NOW(), '%d %b %Y %H:%i')), 255);

-- ---------- 2. Sales, custody, deposits, profit cost, receipts ----------
DELETE FROM customer_security_deposits WHERE location_id = @loc;
DELETE FROM cylinder_custody WHERE location_id = @loc;
DELETE FROM cost_layer_usage WHERE sale_id IN (SELECT id FROM sales WHERE location_id = @loc);
DELETE FROM sale_payments WHERE sale_id IN (SELECT id FROM sales WHERE location_id = @loc);
DELETE FROM sale_items WHERE sale_id IN (SELECT id FROM sales WHERE location_id = @loc);
DELETE FROM sales WHERE location_id = @loc;
DELETE FROM customer_receipts WHERE location_id = @loc;

-- ---------- 3. Purchases and supplier payments (Attock's own) ----------
UPDATE cylinder_units SET filled_purchase_id = NULL WHERE filled_purchase_id IN (SELECT id FROM purchases WHERE location_id = @loc);
DELETE FROM purchase_rate_changes WHERE purchase_id IN (SELECT id FROM purchases WHERE location_id = @loc);
DELETE FROM purchase_payments WHERE purchase_id IN (SELECT id FROM purchases WHERE location_id = @loc);
DELETE FROM purchase_items WHERE purchase_id IN (SELECT id FROM purchases WHERE location_id = @loc);
DELETE FROM purchases WHERE location_id = @loc;
DELETE FROM supplier_payments WHERE location_id = @loc;

-- ---------- 4. Stock history ----------
DELETE FROM gas_decant_sources WHERE decant_id IN (SELECT id FROM gas_decants WHERE location_id = @loc);
DELETE FROM gas_decant_items WHERE decant_id IN (SELECT id FROM gas_decants WHERE location_id = @loc);
DELETE FROM gas_decants WHERE location_id = @loc;
DELETE FROM inventory_wastage_logs WHERE location_id = @loc;
DELETE FROM inventory_adjustments WHERE location_id = @loc;
DELETE FROM cylinder_fills WHERE location_id = @loc;
DELETE FROM old_issued_cylinders WHERE location_id = @loc;
DELETE FROM inventory_movements WHERE location_id = @loc;
DELETE FROM inventory_opening_balances WHERE location_id = @loc;
DELETE FROM cost_layers WHERE location_id = @loc;
DELETE FROM cost_layer_state WHERE location_id = @loc;

-- ---------- 5. Counter cash (the counter stays), expenses, loans ----------
DELETE ct FROM cash_transactions ct JOIN cash_sessions cs ON cs.id = ct.cash_session_id JOIN cash_registers cr ON cr.id = cs.register_id WHERE cr.location_id = @loc;
DELETE cs FROM cash_sessions cs JOIN cash_registers cr ON cr.id = cs.register_id WHERE cr.location_id = @loc;
DELETE FROM expenses WHERE location_id = @loc;
DELETE FROM loan_entries WHERE location_id = @loc;
DELETE FROM lenders WHERE location_id = @loc;

-- ---------- 6. Transfers Attock sent whose cylinders came back to it (missing / cancelled) ----------
DELETE i FROM stock_transfer_items i JOIN stock_transfers t ON t.id = i.transfer_id WHERE t.from_location_id = @loc AND i.receive_status IN ('missing', 'returned');
DELETE t FROM stock_transfers t LEFT JOIN stock_transfer_items i ON i.transfer_id = t.id WHERE t.from_location_id = @loc AND i.id IS NULL;

-- ---------- 7. Attock's cylinders (not in transit, not named on any transfer) ----------
DELETE u FROM cylinder_units u
WHERE u.location_id = @loc AND u.status <> 'in_transit'
  AND NOT EXISTS (SELECT 1 FROM stock_transfer_items i WHERE i.cylinder_unit_id = u.id);

-- ---------- 8. Customers with home branch Attock ----------
DROP TEMPORARY TABLE IF EXISTS tmp_del_customers;
CREATE TEMPORARY TABLE tmp_del_customers AS
SELECT c.id FROM customers c
WHERE c.home_location_id = @loc AND NOT (
     EXISTS (SELECT 1 FROM sales x WHERE x.customer_id = c.id AND x.location_id <> @loc)
  OR EXISTS (SELECT 1 FROM customer_receipts x WHERE x.customer_id = c.id AND x.location_id <> @loc)
  OR EXISTS (SELECT 1 FROM cylinder_custody x WHERE x.customer_id = c.id AND x.location_id <> @loc)
  OR EXISTS (SELECT 1 FROM customer_security_deposits x WHERE x.customer_id = c.id AND x.location_id <> @loc)
  OR EXISTS (SELECT 1 FROM cylinder_units x WHERE x.custody_customer_id = c.id)
  OR EXISTS (SELECT 1 FROM old_issued_cylinders x WHERE x.customer_id = c.id AND x.location_id <> @loc)
  OR EXISTS (SELECT 1 FROM customer_rates x WHERE x.customer_id = c.id AND x.location_id <> @loc));
DELETE FROM rate_change_log WHERE customer_id IN (SELECT id FROM tmp_del_customers);
DELETE FROM customer_rates WHERE customer_id IN (SELECT id FROM tmp_del_customers);
DELETE FROM customers WHERE id IN (SELECT id FROM tmp_del_customers);
UPDATE customers SET opening_balance = 0 WHERE home_location_id = @loc AND opening_balance <> 0;

-- ---------- 9. Attock follows today again ----------
UPDATE locations SET system_date = NULL WHERE id = @loc;

INSERT INTO audit_logs (user_id, location_id, action, entity_type, entity_id, old_values, new_values, created_at)
VALUES (@uid, @loc, 'BRANCH_REFRESH', 'location', @loc, NULL,
        JSON_OBJECT('branch', (SELECT name FROM locations WHERE id = @loc), 'via', 'datafix 20261207_refresh_attock_colony.sql',
                    'transfers_reopened', (SELECT COUNT(*) FROM tmp_reopen_transfers), 'cylinders_reopened', (SELECT COUNT(*) FROM tmp_reopen)), NOW());

COMMIT;

-- Result
SELECT (SELECT COUNT(*) FROM tmp_reopen) AS cylinders_reopened, (SELECT COUNT(*) FROM tmp_reopen_transfers) AS transfers_reopened,
       (SELECT COUNT(*) FROM sales WHERE location_id = @loc) AS attock_sales_left,
       (SELECT COUNT(*) FROM cylinder_units WHERE location_id = @loc AND status <> 'in_transit') AS attock_cylinders_left,
       (SELECT COUNT(*) FROM customers WHERE home_location_id = @loc) AS attock_customers_left;
