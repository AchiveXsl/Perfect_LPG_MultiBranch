-- Datafix CHECK (read only) for 20261207_refresh_attock_colony.sql
-- Run this first in phpMyAdmin on the production database. It changes nothing.
-- It shows what the refresh of Attock Colony Branch (code ATK1) would remove or reopen.
-- Expected on the 07-Dec 11:00 backup: sales 121, cylinders_to_reopen 58 in 10 transfers, customers_deleted 27.

SET @loc := (SELECT id FROM locations WHERE code = 'ATK1');

SELECT
  @loc AS attock_location_id,
  (SELECT name FROM locations WHERE id = @loc) AS branch_name,
  (SELECT purchase_mode FROM shop_settings WHERE location_id = (SELECT id FROM locations WHERE is_head_office = 1 ORDER BY id LIMIT 1)) AS purchase_mode_must_be_split,
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_transfer_items' AND COLUMN_NAME = 'reopened') AS migration_058_applied_must_be_1,
  (SELECT COUNT(*) FROM purchase_items pi JOIN purchases p ON p.id = pi.purchase_id
     WHERE p.status = 'posted' AND ((p.location_id <> @loc AND pi.receive_location_id = @loc) OR (p.location_id = @loc AND pi.receive_location_id IS NOT NULL AND pi.receive_location_id <> @loc))) AS linked_purchase_lines_must_be_0;

SELECT
  (SELECT COUNT(*) FROM sales WHERE location_id = @loc) AS sales,
  (SELECT COUNT(*) FROM customer_receipts WHERE location_id = @loc) AS receipts,
  (SELECT COUNT(*) FROM purchases WHERE location_id = @loc) AS purchases,
  (SELECT COUNT(*) FROM supplier_payments WHERE location_id = @loc) AS supplier_payments,
  (SELECT COUNT(*) FROM expenses WHERE location_id = @loc) AS expenses,
  (SELECT COUNT(*) FROM cash_transactions ct JOIN cash_sessions cs ON cs.id = ct.cash_session_id JOIN cash_registers cr ON cr.id = cs.register_id WHERE cr.location_id = @loc) AS cash_entries,
  (SELECT COUNT(*) FROM inventory_movements WHERE location_id = @loc) AS stock_movements,
  (SELECT COUNT(*) FROM cylinder_units WHERE location_id = @loc AND status <> 'in_transit') AS cylinders_at_branch,
  (SELECT COUNT(*) FROM stock_transfers WHERE from_location_id = @loc AND status = 'in_transit') AS sent_transfers_staying_in_transit;

-- Cylinders that go back to In Transit (latest received transfer line into Attock of each cylinder now at Attock).
SELECT COUNT(*) AS cylinders_to_reopen, COUNT(DISTINCT i.transfer_id) AS transfers_to_reopen, ROUND(SUM(i.sent_gas_weight_kg), 3) AS gas_kg_sent
FROM cylinder_units u
JOIN stock_transfer_items i ON i.id = (SELECT MAX(i2.id) FROM stock_transfer_items i2 JOIN stock_transfers t2 ON t2.id = i2.transfer_id WHERE i2.cylinder_unit_id = u.id AND t2.to_location_id = @loc)
WHERE u.location_id = @loc AND u.status <> 'in_transit' AND i.receive_status = 'received';

-- Customers whose home branch is Attock: deleted when no other branch used them, else opening balance cleared.
SELECT
  COUNT(*) AS customers_home_attock,
  SUM(NOT (EXISTS (SELECT 1 FROM sales x WHERE x.customer_id = c.id AND x.location_id <> @loc)
        OR EXISTS (SELECT 1 FROM customer_receipts x WHERE x.customer_id = c.id AND x.location_id <> @loc)
        OR EXISTS (SELECT 1 FROM cylinder_custody x WHERE x.customer_id = c.id AND x.location_id <> @loc)
        OR EXISTS (SELECT 1 FROM customer_security_deposits x WHERE x.customer_id = c.id AND x.location_id <> @loc)
        OR EXISTS (SELECT 1 FROM cylinder_units x WHERE x.custody_customer_id = c.id AND x.location_id <> @loc)
        OR EXISTS (SELECT 1 FROM old_issued_cylinders x WHERE x.customer_id = c.id AND x.location_id <> @loc)
        OR EXISTS (SELECT 1 FROM customer_rates x WHERE x.customer_id = c.id AND x.location_id <> @loc))) AS customers_deleted,
  SUM(opening_balance) AS opening_balance_total
FROM customers c WHERE c.home_location_id = @loc;
