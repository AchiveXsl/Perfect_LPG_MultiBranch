-- Datafix 2026-12-11 : Attock Colony (location 2), sale S20261108-00004 (id 408)
--
-- Problem
--   Sale S20261108-00004 (08-Nov 14:54, walk-in, 10 KG from PC-002340, cash 3500)
--   was voided on 11-Dec while the branch System Date was 11-Nov.
--   The void put the stock and cash back dated 11-Nov 09:47:42, so on
--   08-Nov .. 10-Nov the system still sees the cylinder as sold and the
--   sale cannot be entered again on 08-Nov.
--
-- Fix
--   Re-date the rows the void wrote to the original sale time
--   (2026-11-08 14:54:28), as if the sale never happened:
--     inventory_movements 7970, 7971, 7972  (sale_void 408, cylinder PC-002340)
--     cash_transactions   574               (cash reversal 3500, session 9)
--   Nothing else changes. Quantities, cylinder state, cost layers,
--   the void reason and sales.voided_at (real audit time) stay as they are.
--
-- Result
--   PC-002340 at the end of 08-Nov: filled, 10 KG (same as today).
--   Counter cash of session 9: net 0 for this sale from 08-Nov onwards.
--   Every daily total from 11-Nov onwards is unchanged.
--
-- How to run
--   1. Take a full database backup first.
--   2. Run section A. Every check must show the expected value.
--   3. Run section B. Both UPDATEs must report 3 rows / 1 row.
--      If not, run ROLLBACK instead of COMMIT and send the output.
--   4. Run section C.
--   5. In the app: Attock Colony, System Date 08-Nov-2026, POS, enter the sale
--      again with the correct rate. Then set the System Date back.

-- ===================== A. Pre-checks (read only) =====================

-- A1: expect 1 row: location_id 2, status voided, transaction_at 2026-11-08 14:54:28
SELECT id, sale_no, location_id, status, transaction_at, total_amount, voided_at
FROM sales WHERE id = 408 AND sale_no = 'S20261108-00004';

-- A2: expect 3 rows, all unit 2340, movement_at 2026-11-11 09:47:42
SELECT id, inventory_type, direction, quantity, movement_at, cylinder_unit_id
FROM inventory_movements
WHERE source_type = 'sale_void' AND source_id = 408 ORDER BY id;

-- A3: expect 1 row: id 574, session 9, out 3500, 2026-11-11 09:47:42
SELECT id, cash_session_id, direction, amount, transaction_at
FROM cash_transactions
WHERE reference_type = 'sale_void' AND reference_id = 408;

-- A4: expect 3 rows only (7970, 7971, 7972). Any other row means the cylinder
--     moved again after 08-Nov: STOP and send the output.
SELECT id, source_type, source_id, inventory_type, direction, quantity, movement_at
FROM inventory_movements
WHERE cylinder_unit_id = 2340 AND movement_at > '2026-11-08 23:59:59'
ORDER BY movement_at, id;

-- A5: expect status open (the session the cash goes back into)
SELECT id, status, opened_at, closed_at FROM cash_sessions WHERE id = 9;

-- ===================== B. Fix =====================

START TRANSACTION;

-- expect: 3 rows affected
UPDATE inventory_movements
SET movement_at = '2026-11-08 14:54:28'
WHERE id IN (7970, 7971, 7972)
  AND source_type = 'sale_void' AND source_id = 408
  AND cylinder_unit_id = 2340
  AND movement_at = '2026-11-11 09:47:42';

-- expect: 1 row affected
UPDATE cash_transactions
SET transaction_at = '2026-11-08 14:54:28'
WHERE id = 574
  AND reference_type = 'sale_void' AND reference_id = 408
  AND cash_session_id = 9
  AND transaction_at = '2026-11-11 09:47:42';

COMMIT;

-- ===================== C. After-checks =====================

-- C1: expect 3 rows at 2026-11-08 14:54:28
SELECT id, inventory_type, direction, quantity, movement_at
FROM inventory_movements WHERE source_type = 'sale_void' AND source_id = 408 ORDER BY id;

-- C2: expect 0 rows (PC-002340 free for any date from 08-Nov)
SELECT id FROM inventory_movements
WHERE cylinder_unit_id = 2340 AND movement_at > '2026-11-08 23:59:59';

-- C3: expect 1 row at 2026-11-08 14:54:28
SELECT id, direction, amount, transaction_at
FROM cash_transactions WHERE reference_type = 'sale_void' AND reference_id = 408;

-- C4: expect gas 10.000 (35 in - 10 sale + 10 void - 25 decant), cylinder filled
SELECT SUM(CASE WHEN direction = 'in' THEN quantity ELSE -quantity END) AS gas_kg
FROM inventory_movements WHERE cylinder_unit_id = 2340 AND inventory_type = 'gas_kg';
SELECT unit_code, status, gas_weight_kg FROM cylinder_units WHERE id = 2340;
