<?php

namespace App\Services;

use Config\Database;
use RuntimeException;

/**
 * Refresh one branch (owner decision 2026-12-07): a branch that entered test data restarts from zero.
 *
 * Only in Split purchasing mode. Deletes the branch's transactions, stock, cash, expenses and loans. Users,
 * Shop Settings, cash counters, rates, customer special rates and every other branch stay.
 * - Cylinders the branch received on a transfer go back to In Transit (the transfer is reopened), so the
 *   receiver can receive them again or the sender can cancel. A cylinder that later moved on to another
 *   branch keeps its received line.
 * - Cylinders the branch sent to another branch stay there; transfers it sent that are still in transit stay in
 *   transit (the other branch receives them, or a cancel brings them back into this branch).
 * - Customers whose home branch is this one are deleted when no other branch used them, else their opening
 *   balance is cleared.
 * Everything runs in one transaction with foreign keys checked, so a missed reference rolls it all back.
 */
class BranchDataRefreshService
{
    protected $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    /** What stops a refresh of this branch, as messages for the user. Empty = allowed. */
    public function blockers(int $locationId): array
    {
        $out = [];
        if (BranchContext::purchaseMode() !== 'split') {
            $out[] = 'Purchasing mode is Central. A single branch can be refreshed only in Split mode (Shop Settings of the Head Office).';
        }
        // Transfers this branch sent that are still in transit do not block (owner decision 2026-12-07): they stay in
        // transit, the other branch can still receive them, and a cancel brings the cylinders back into this branch.
        // Purchases from the Central period that link this branch with another one.
        $linked = $this->db->query(
            "SELECT DISTINCT p.purchase_no FROM purchase_items pi JOIN purchases p ON p.id=pi.purchase_id
             WHERE p.status='posted' AND ((p.location_id<>? AND pi.receive_location_id=?) OR (p.location_id=? AND pi.receive_location_id IS NOT NULL AND pi.receive_location_id<>?))
             ORDER BY p.purchase_no LIMIT 10",
            [$locationId, $locationId, $locationId, $locationId]
        )->getResultArray();
        if ($linked) {
            $out[] = 'Purchases link this branch with another branch (bought by one, received by the other): '
                . implode(', ', array_column($linked, 'purchase_no')) . '. Void them first.';
        }
        return $out;
    }

    /** Counts shown before the refresh. */
    public function preview(int $locationId): array
    {
        $c = fn(string $sql) => (int) ($this->db->query($sql, [$locationId])->getRowArray()['n'] ?? 0);
        return [
            'sales' => $c('SELECT COUNT(*) n FROM sales WHERE location_id=?'),
            'purchases' => $c('SELECT COUNT(*) n FROM purchases WHERE location_id=?'),
            'receipts' => $c('SELECT COUNT(*) n FROM customer_receipts WHERE location_id=?'),
            'supplier_payments' => $c('SELECT COUNT(*) n FROM supplier_payments WHERE location_id=?'),
            'expenses' => $c('SELECT COUNT(*) n FROM expenses WHERE location_id=?'),
            'cash_entries' => $c('SELECT COUNT(*) n FROM cash_transactions ct JOIN cash_sessions cs ON cs.id=ct.cash_session_id JOIN cash_registers cr ON cr.id=cs.register_id WHERE cr.location_id=?'),
            'cylinders' => $c("SELECT COUNT(*) n FROM cylinder_units WHERE location_id=? AND status<>'in_transit'"),
            'transfers_to_reopen' => count(array_unique(array_column($this->reopenLines($locationId), 'transfer_id'))),
            'cylinders_to_reopen' => count($this->reopenLines($locationId)),
            'sent_in_transit' => $c("SELECT COUNT(*) n FROM stock_transfers WHERE from_location_id=? AND status='in_transit'"),
            'customers_home' => $c('SELECT COUNT(*) n FROM customers WHERE home_location_id=?'),
        ];
    }

    /**
     * Received transfer lines to reopen: for every cylinder now at this branch, its latest transfer line into
     * this branch, when that line was received.
     */
    protected function reopenLines(int $locationId): array
    {
        return $this->db->query(
            "SELECT i.*, t.from_location_id, t.transfer_no FROM cylinder_units u
             JOIN stock_transfer_items i ON i.id=(SELECT MAX(i2.id) FROM stock_transfer_items i2 JOIN stock_transfers t2 ON t2.id=i2.transfer_id WHERE i2.cylinder_unit_id=u.id AND t2.to_location_id=?)
             JOIN stock_transfers t ON t.id=i.transfer_id
             WHERE u.location_id=? AND u.status<>'in_transit' AND i.receive_status='received'",
            [$locationId, $locationId]
        )->getResultArray();
    }

    public function refresh(int $locationId, int $userId): array
    {
        $branch = $this->db->table('locations')->where('id', $locationId)->get()->getRowArray();
        if (!$branch) throw new RuntimeException('Branch not found.');
        if ($blockers = $this->blockers($locationId)) throw new RuntimeException(implode(' ', $blockers));

        $now = BranchContext::realNow();
        $done = [];
        $run = function (string $label, string $sql, array $binds = []) use (&$done) {
            $this->db->query($sql, $binds);
            $n = $this->db->affectedRows();
            if ($n > 0) $done[$label] = ($done[$label] ?? 0) + $n;
        };
        $has = fn(string $table) => $this->db->tableExists($table);
        $L = [$locationId];

        $this->db->transBegin();
        try {
            // 1. Reopen received transfers: the cylinders go back to In Transit, as the sender dispatched them.
            $reopened = [];
            foreach ($this->reopenLines($locationId) as $it) {
                $gas = $it['sent_status'] === 'filled' ? (float) $it['sent_gas_weight_kg'] : 0.0;
                $this->db->table('cylinder_units')->where('id', (int) $it['cylinder_unit_id'])->update([
                    'location_id' => (int) $it['from_location_id'], 'status' => 'in_transit', 'gas_weight_kg' => $gas,
                    'custody_customer_id' => null, 'filled_purchase_id' => null,
                ]);
                $this->db->table('stock_transfer_items')->where('id', (int) $it['id'])
                    ->update(['receive_status' => 'pending', 'received_gas_weight_kg' => null, 'reopened' => 1]);
                $reopened[(int) $it['transfer_id']] = (string) $it['transfer_no'];
            }
            foreach ($reopened as $transferId => $no) {
                $old = $this->db->table('stock_transfers')->select('status, received_at, received_by, receive_notes')->where('id', $transferId)->get()->getRowArray();
                $this->db->table('stock_transfers')->where('id', $transferId)->update([
                    'status' => 'in_transit', 'received_at' => null, 'received_by' => null, 'receive_notes' => null,
                    'reopened_at' => $now, 'reopened_by' => $userId,
                    'reopen_note' => mb_substr('Reopened by the data refresh of ' . $branch['name'] . ' on ' . date('d M Y H:i', strtotime($now)), 0, 255),
                ]);
                AuditService::log('REOPEN', 'stock_transfer', $transferId, $old, ['status' => 'in_transit', 'reason' => 'branch refresh'], $userId, $locationId);
            }
            $done['transfers reopened'] = count($reopened);

            // 2. Sales, custody, deposits, profit cost.
            $run('security deposits', 'DELETE FROM customer_security_deposits WHERE location_id=?', $L);
            $run('custody', 'DELETE FROM cylinder_custody WHERE location_id=?', $L);
            if ($has('cost_layer_usage')) $run('cost usage', 'DELETE FROM cost_layer_usage WHERE sale_id IN (SELECT id FROM sales WHERE location_id=?)', $L);
            $run('sale payments', 'DELETE FROM sale_payments WHERE sale_id IN (SELECT id FROM sales WHERE location_id=?)', $L);
            $run('sale lines', 'DELETE FROM sale_items WHERE sale_id IN (SELECT id FROM sales WHERE location_id=?)', $L);
            $run('sales', 'DELETE FROM sales WHERE location_id=?', $L);
            $run('customer receipts', 'DELETE FROM customer_receipts WHERE location_id=?', $L);

            // 3. Purchases and supplier payments (Split: the branch's own).
            $run('cylinders unlinked from purchases', 'UPDATE cylinder_units SET filled_purchase_id=NULL WHERE filled_purchase_id IN (SELECT id FROM purchases WHERE location_id=?)', $L);
            if ($has('purchase_rate_changes')) $run('purchase rate changes', 'DELETE FROM purchase_rate_changes WHERE purchase_id IN (SELECT id FROM purchases WHERE location_id=?)', $L);
            $run('purchase payments', 'DELETE FROM purchase_payments WHERE purchase_id IN (SELECT id FROM purchases WHERE location_id=?)', $L);
            $run('purchase lines', 'DELETE FROM purchase_items WHERE purchase_id IN (SELECT id FROM purchases WHERE location_id=?)', $L);
            $run('purchases', 'DELETE FROM purchases WHERE location_id=?', $L);
            $run('supplier payments', 'DELETE FROM supplier_payments WHERE location_id=?', $L);

            // 4. Stock history.
            if ($has('gas_decants')) {
                if ($has('gas_decant_sources')) $run('decant sources', 'DELETE FROM gas_decant_sources WHERE decant_id IN (SELECT id FROM gas_decants WHERE location_id=?)', $L);
                $run('decant targets', 'DELETE FROM gas_decant_items WHERE decant_id IN (SELECT id FROM gas_decants WHERE location_id=?)', $L);
                $run('gas decantings', 'DELETE FROM gas_decants WHERE location_id=?', $L);
            }
            $run('wastage', 'DELETE FROM inventory_wastage_logs WHERE location_id=?', $L);
            if ($has('inventory_adjustments')) $run('stock adjustments', 'DELETE FROM inventory_adjustments WHERE location_id=?', $L);
            if ($has('cylinder_fills')) $run('fill / empty', 'DELETE FROM cylinder_fills WHERE location_id=?', $L);
            if ($has('old_issued_cylinders')) $run('old issued cylinders', 'DELETE FROM old_issued_cylinders WHERE location_id=?', $L);
            $run('stock movements', 'DELETE FROM inventory_movements WHERE location_id=?', $L);
            $run('opening stock', 'DELETE FROM inventory_opening_balances WHERE location_id=?', $L);
            if ($has('cost_layers')) $run('cost lots', 'DELETE FROM cost_layers WHERE location_id=?', $L);
            if ($has('cost_layer_state')) $run('cost state', 'DELETE FROM cost_layer_state WHERE location_id=?', $L);
            foreach (['daily_filled_stock', 'daily_empty_stock', 'daily_summaries'] as $t) {
                if ($has($t) && $this->db->fieldExists('location_id', $t)) $run($t, "DELETE FROM `{$t}` WHERE location_id=?", $L);
            }

            // 5. Counter cash (the counters stay), expenses, loans.
            $run('cash entries', 'DELETE ct FROM cash_transactions ct JOIN cash_sessions cs ON cs.id=ct.cash_session_id JOIN cash_registers cr ON cr.id=cs.register_id WHERE cr.location_id=?', $L);
            $run('cash sessions', 'DELETE cs FROM cash_sessions cs JOIN cash_registers cr ON cr.id=cs.register_id WHERE cr.location_id=?', $L);
            $run('expenses', 'DELETE FROM expenses WHERE location_id=?', $L);
            if ($has('loan_entries')) $run('loan entries', 'DELETE FROM loan_entries WHERE location_id=?', $L);
            if ($has('lenders')) $run('lenders', 'DELETE FROM lenders WHERE location_id=?', $L);

            // 6. Transfers this branch sent whose cylinders came back to it (missing / cancelled): its own history.
            $run('own transfer lines', "DELETE i FROM stock_transfer_items i JOIN stock_transfers t ON t.id=i.transfer_id WHERE t.from_location_id=? AND i.receive_status IN ('missing','returned')", $L);
            $run('own transfers', 'DELETE t FROM stock_transfers t LEFT JOIN stock_transfer_items i ON i.transfer_id=t.id WHERE t.from_location_id=? AND i.id IS NULL', $L);

            // 7. The branch's cylinders. Cylinders still named on another branch's transfer (written off here) stay as records.
            $run('cylinders', "DELETE u FROM cylinder_units u WHERE u.location_id=? AND u.status<>'in_transit'
                AND NOT EXISTS (SELECT 1 FROM stock_transfer_items i WHERE i.cylinder_unit_id=u.id)", $L);

            // 8. Customers of this home branch: delete when no other branch used them, else clear the opening balance.
            $usedElsewhere = "EXISTS (SELECT 1 FROM sales x WHERE x.customer_id=c.id AND x.location_id<>?)
                OR EXISTS (SELECT 1 FROM customer_receipts x WHERE x.customer_id=c.id AND x.location_id<>?)
                OR EXISTS (SELECT 1 FROM cylinder_custody x WHERE x.customer_id=c.id AND x.location_id<>?)
                OR EXISTS (SELECT 1 FROM customer_security_deposits x WHERE x.customer_id=c.id AND x.location_id<>?)
                OR EXISTS (SELECT 1 FROM cylinder_units x WHERE x.custody_customer_id=c.id)"
                . ($has('old_issued_cylinders') ? " OR EXISTS (SELECT 1 FROM old_issued_cylinders x WHERE x.customer_id=c.id AND x.location_id<>?)" : '')
                . ($has('customer_rates') ? " OR EXISTS (SELECT 1 FROM customer_rates x WHERE x.customer_id=c.id AND x.location_id<>?)" : '');
            $nUsed = substr_count($usedElsewhere, '<>?');
            $ids = array_map('intval', array_column($this->db->query(
                "SELECT c.id FROM customers c WHERE c.home_location_id=? AND NOT ({$usedElsewhere})",
                array_merge($L, array_fill(0, $nUsed, $locationId))
            )->getResultArray(), 'id'));
            if ($ids) {
                $in = implode(',', $ids);
                // Rate history first: its rows point at the customer special rates.
                if ($this->db->fieldExists('customer_id', 'rate_change_log')) $run('rate history of deleted customers', "DELETE FROM rate_change_log WHERE customer_id IN ({$in})");
                if ($has('customer_rates')) $run('customer special rates of deleted customers', "DELETE FROM customer_rates WHERE customer_id IN ({$in})");
                $run('customers deleted', "DELETE FROM customers WHERE id IN ({$in})");
            }
            $run('customer opening balances cleared', 'UPDATE customers SET opening_balance=0 WHERE home_location_id=? AND opening_balance<>0', $L);

            // 9. The Head Office keeps supplier opening balances: its refresh clears them.
            if ((int) ($branch['is_head_office'] ?? 0) === 1) {
                $run('supplier opening balances cleared', 'UPDATE suppliers SET opening_balance=0 WHERE opening_balance<>0');
            }

            // 10. The branch follows today again.
            if ($this->db->fieldExists('system_date', 'locations')) {
                $this->db->table('locations')->where('id', $locationId)->update(['system_date' => null]);
            }

            if (!$this->db->transStatus()) throw new RuntimeException('The branch data could not be refreshed.');
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
        AuditService::log('BRANCH_REFRESH', 'location', $locationId, null, ['branch' => $branch['name'], 'removed' => $done], $userId, $locationId);
        log_message('critical', 'Branch data refresh of location {loc} by user {user}: {done}', ['loc' => $locationId, 'user' => $userId, 'done' => json_encode($done)]);
        return $done;
    }
}
