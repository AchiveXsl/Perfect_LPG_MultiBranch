<?php

namespace App\Services;

use Config\Database;

/**
 * Stock Ledger and Stock Loss reports for one branch (owner request 2026-12-08).
 *
 * Stock Ledger: every event that changed the branch stock, in date order, with the change and the balance
 * after it for filled cylinders, empty cylinders and gas KG, per cylinder type. Built from inventory_movements
 * (direction in / out). Cylinders entered on the Opening Inventory screen get one filled or empty cylinder IN at
 * their opening date, because that screen writes no cylinder IN movement (same rule as AsOfStock), so the
 * closing balance at the end of the System Date matches the Dashboard and Inventory screens.
 *
 * Stock Loss: gas and cylinders that left the stock without a sale: gas wastage, decanting loss, cylinders
 * written off on a transfer receipt, and Stock Adjustments that reduced the stock. Values are estimated at the
 * branch average cost (cost_layers).
 */
class StockLedgerService
{
    /** Order and wording of the summary lines; each movement source belongs to one. */
    public const CATEGORIES = [
        'opening_entry' => 'Opening stock entered',
        'purchase' => 'Purchased',
        'refill_out' => 'Empty cylinders sent to the plant for refill',
        'purchase_void' => 'Purchases voided',
        'transfer_in' => 'Received from other branches',
        'transfer_out' => 'Sent to other branches',
        'transfer_back' => 'Transfers cancelled (back in stock)',
        'sale' => 'Sold (Gas Sale / Cylinder Sale)',
        'issue' => 'Issued to customers (Security Deposit)',
        'return' => 'Returned by customers (Cylinder Return)',
        'sale_void' => 'Sales voided',
        'decant' => 'Gas Decanting',
        'fill' => 'Fill / Empty Cylinders',
        'adjustment' => 'Stock Adjustments',
        'wastage' => 'Gas wastage',
        'other' => 'Other',
    ];

    protected $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    public static function category(string $sourceType, float $filled, float $empty): string
    {
        switch ($sourceType) {
            case 'opening': case 'opening_cylinder': case 'opening_excel': return 'opening_entry';
            case 'purchase': return ($filled <= 0 && $empty < 0) ? 'refill_out' : 'purchase';
            case 'purchase_void': return 'purchase_void';
            case 'transfer_in': return 'transfer_in';
            case 'transfer_out': return 'transfer_out';
            case 'transfer_back': return 'transfer_back';
            case 'sale': return 'sale';
            case 'security_deposit': return 'issue';
            case 'cylinder_return': return 'return';
            case 'sale_void': return 'sale_void';
            case 'gas_decant': case 'gas_decant_void': return 'decant';
            case 'cylinder_fill': return 'fill';
            case 'adjustment': return 'adjustment';
            case 'wastage': return 'wastage';
        }
        return 'other';
    }

    /**
     * @return array{types:array,opening:array,rows:array,summary:array,closing:array}
     *   opening / closing: [typeId => ['f'=>,'e'=>,'g'=>]]; summary: [category => ['f'=>,'e'=>,'g'=>]]
     */
    public function ledger(int $locationId, string $from, string $to, ?int $typeId = null): array
    {
        $start = $from . ' 00:00:00';
        $end = $to . ' 23:59:59';
        $types = [];
        foreach ($this->db->table('cylinder_types')->orderBy('sort_order')->orderBy('code')->get()->getResultArray() as $t) {
            $types[(int) $t['id']] = $t;
        }

        // Every change, one row per event (source document, time and cylinder type).
        $typeFilter = $typeId ? ' AND COALESCE(m.cylinder_type_id, cu.cylinder_type_id) = ' . (int) $typeId : '';
        $rows = $this->db->query(
            "SELECT m.source_type, m.source_id, m.movement_at, COALESCE(m.cylinder_type_id, cu.cylinder_type_id) tid,
                    SUM(CASE WHEN m.inventory_type='filled_cylinder' THEN IF(m.direction='in', m.quantity, -m.quantity) ELSE 0 END) f,
                    SUM(CASE WHEN m.inventory_type='empty_cylinder' THEN IF(m.direction='in', m.quantity, -m.quantity) ELSE 0 END) e,
                    SUM(CASE WHEN m.inventory_type='gas_kg' THEN IF(m.direction='in', m.quantity, -m.quantity) ELSE 0 END) g,
                    GROUP_CONCAT(DISTINCT cu.unit_code ORDER BY cu.unit_code SEPARATOR ', ') units,
                    MAX(m.notes) note, MAX(m.created_by) uid, MIN(m.id) first_id
               FROM inventory_movements m
               LEFT JOIN cylinder_units cu ON cu.id = m.cylinder_unit_id
              WHERE m.location_id = ? AND m.direction IN ('in','out') AND m.movement_at <= ?" . $typeFilter . "
              GROUP BY m.source_type, m.source_id, m.movement_at, tid",
            [$locationId, $end]
        )->getResultArray();

        // Opening Inventory screen cylinders: one cylinder IN at the opening date (filled when its gas IN exists).
        $openingTypeFilter = $typeId ? ' AND u.cylinder_type_id = ' . (int) $typeId : '';
        $openingUnits = $this->db->query(
            "SELECT o.id source_id, CONCAT(o.inventory_date, ' 00:00:00') movement_at, u.cylinder_type_id tid,
                    SUM(IF(g.id IS NULL, 0, 1)) f, SUM(IF(g.id IS NULL, 1, 0)) e,
                    GROUP_CONCAT(u.unit_code ORDER BY u.unit_code SEPARATOR ', ') units, MAX(o.created_by) uid
               FROM cylinder_units u
               JOIN inventory_opening_balances o ON o.id = u.source_id
               LEFT JOIN inventory_movements g ON g.id = (SELECT MIN(x.id) FROM inventory_movements x WHERE x.cylinder_unit_id = u.id AND x.source_type = 'opening_cylinder' AND x.inventory_type = 'gas_kg')
              WHERE u.source_type = 'opening' AND o.location_id = ? AND o.inventory_date <= ?" . $openingTypeFilter . "
                AND NOT EXISTS (SELECT 1 FROM inventory_movements ox WHERE ox.cylinder_unit_id = u.id AND ox.source_type = 'opening_excel')
              GROUP BY o.id, o.inventory_date, u.cylinder_type_id",
            [$locationId, $to]
        )->getResultArray();

        // Merge the opening cylinders into the matching opening gas row (same opening, date and type).
        $byKey = [];
        foreach ($rows as $i => $r) {
            if ($r['source_type'] === 'opening_cylinder') $byKey[$r['source_id'] . '|' . $r['movement_at'] . '|' . $r['tid']] = $i;
        }
        foreach ($openingUnits as $o) {
            $k = $o['source_id'] . '|' . $o['movement_at'] . '|' . $o['tid'];
            if (isset($byKey[$k])) {
                $rows[$byKey[$k]]['f'] = (float) $rows[$byKey[$k]]['f'] + (float) $o['f'];
                $rows[$byKey[$k]]['e'] = (float) $rows[$byKey[$k]]['e'] + (float) $o['e'];
            } else {
                $rows[] = ['source_type' => 'opening_cylinder', 'source_id' => $o['source_id'], 'movement_at' => $o['movement_at'], 'tid' => $o['tid'],
                    'f' => $o['f'], 'e' => $o['e'], 'g' => 0, 'units' => $o['units'], 'note' => null, 'uid' => $o['uid'], 'first_id' => 0];
            }
        }
        usort($rows, static fn($a, $b) => [$a['movement_at'], (int) $a['first_id']] <=> [$b['movement_at'], (int) $b['first_id']]);

        $zero = ['f' => 0.0, 'e' => 0.0, 'g' => 0.0];
        $opening = [];
        $balance = [];
        $summary = [];
        foreach (array_keys(self::CATEGORIES) as $c) $summary[$c] = $zero;
        $period = [];
        foreach ($rows as $r) {
            $tid = (int) $r['tid'];
            if ($tid <= 0) continue;
            $r['f'] = (float) $r['f'];
            $r['e'] = (float) $r['e'];
            $r['g'] = (float) $r['g'];
            if (abs($r['f']) < 0.0005 && abs($r['e']) < 0.0005 && abs($r['g']) < 0.0005) continue;
            $balance[$tid] = $balance[$tid] ?? $zero;
            if ($r['movement_at'] < $start) {
                foreach (['f', 'e', 'g'] as $k) $balance[$tid][$k] += $r[$k];
                continue;
            }
            if (!isset($opening[$tid])) $opening[$tid] = $balance[$tid];
            foreach (['f', 'e', 'g'] as $k) $balance[$tid][$k] += $r[$k];
            $r['category'] = self::category((string) $r['source_type'], $r['f'], $r['e']);
            foreach (['f', 'e', 'g'] as $k) $summary[$r['category']][$k] += $r[$k];
            $r['after'] = $balance[$tid];
            $period[] = $r;
        }
        // Types with stock but no event in the period open and close on the same balance.
        foreach ($balance as $tid => $b) if (!isset($opening[$tid])) $opening[$tid] = $b;

        $this->describe($period);
        $closing = $balance;
        $sortByType = static function (array $list) use ($types): array {
            uksort($list, static fn($a, $b) => [(int) ($types[$a]['sort_order'] ?? 0), $types[$a]['code'] ?? ''] <=> [(int) ($types[$b]['sort_order'] ?? 0), $types[$b]['code'] ?? '']);
            return $list;
        };
        return [
            'types' => $types,
            'opening' => $sortByType($opening),
            'closing' => $sortByType($closing),
            'rows' => $period,
            'summary' => array_filter($summary, static fn($s) => abs($s['f']) >= 0.0005 || abs($s['e']) >= 0.0005 || abs($s['g']) >= 0.0005),
        ];
    }

    /** Adds 'event' (plain words) and 'reference' to each ledger row. */
    protected function describe(array &$rows): void
    {
        $ids = [];
        foreach ($rows as $r) $ids[(string) $r['source_type']][] = (int) $r['source_id'];
        $fetch = function (string $sql, array $list): array {
            $list = array_values(array_unique(array_filter($list)));
            if (!$list) return [];
            $out = [];
            foreach ($this->db->query(sprintf($sql, implode(',', array_map('intval', $list))))->getResultArray() as $row) $out[(int) $row['id']] = $row;
            return $out;
        };
        $sales = $fetch("SELECT s.id, s.sale_no, s.transaction_type, c.name customer FROM sales s LEFT JOIN customers c ON c.id = s.customer_id WHERE s.id IN (%s)",
            array_merge($ids['sale'] ?? [], $ids['sale_void'] ?? [], $ids['security_deposit'] ?? [], $ids['cylinder_return'] ?? []));
        $purchases = $fetch("SELECT p.id, p.purchase_no, sp.name supplier FROM purchases p LEFT JOIN suppliers sp ON sp.id = p.supplier_id WHERE p.id IN (%s)",
            array_merge($ids['purchase'] ?? [], $ids['purchase_void'] ?? []));
        $transfers = $fetch("SELECT t.id, t.transfer_no, lf.name from_name, lt.name to_name FROM stock_transfers t JOIN locations lf ON lf.id = t.from_location_id JOIN locations lt ON lt.id = t.to_location_id WHERE t.id IN (%s)",
            array_merge($ids['transfer_in'] ?? [], $ids['transfer_out'] ?? [], $ids['transfer_back'] ?? []));
        $decants = $fetch("SELECT id, decant_no FROM gas_decants WHERE id IN (%s)", array_merge($ids['gas_decant'] ?? [], $ids['gas_decant_void'] ?? []));
        $adjustments = $fetch("SELECT id, adjustment_no, reason FROM inventory_adjustments WHERE id IN (%s)", $ids['adjustment'] ?? []);
        $fills = $fetch("SELECT id, direction FROM cylinder_fills WHERE id IN (%s)", $ids['cylinder_fill'] ?? []);
        $users = $fetch("SELECT id, full_name FROM users WHERE id IN (%s)", array_column($rows, 'uid'));
        $saleType = ['gas_sale' => 'Gas Sale', 'cylinder_sale' => 'Cylinder Sale', 'security_deposit' => 'Security Deposit', 'cylinder_return' => 'Cylinder Return'];

        foreach ($rows as &$r) {
            $id = (int) $r['source_id'];
            $s = $sales[$id] ?? null;
            $customer = $s ? ($s['customer'] ?: 'Walk-in customer') : '';
            $p = $purchases[$id] ?? null;
            $t = $transfers[$id] ?? null;
            $ref = '';
            switch ($r['source_type']) {
                case 'opening': case 'opening_cylinder': case 'opening_excel':
                    $event = 'Opening stock entered';
                    break;
                case 'purchase':
                    $event = ($r['f'] <= 0 && $r['e'] < 0 ? 'Empty cylinders sent to the plant for refill' : 'Stock purchased') . ($p && $p['supplier'] ? ' from ' . $p['supplier'] : '');
                    if ($r['f'] > 0 && $r['e'] < 0) $event .= ' (' . (int) round(-$r['e']) . ' own empty cylinders refilled)';
                    $ref = $p['purchase_no'] ?? '';
                    break;
                case 'purchase_void':
                    $event = 'Purchase voided (stock taken back out)';
                    $ref = $p['purchase_no'] ?? '';
                    break;
                case 'sale':
                    $event = ($saleType[$s['transaction_type'] ?? ''] ?? 'Sale') . ' to ' . $customer;
                    if ($r['g'] < 0 && $r['f'] == 0.0) $event .= ' (gas taken from a cylinder)';
                    elseif ($r['f'] < 0 && $r['e'] > 0) $event .= ' (cylinder became empty)';
                    $ref = $s['sale_no'] ?? '';
                    break;
                case 'sale_void':
                    $event = 'Sale voided (stock put back)' . ($customer !== '' ? ' - ' . $customer : '');
                    $ref = $s['sale_no'] ?? '';
                    break;
                case 'security_deposit':
                    $event = 'Cylinder issued to ' . $customer . ' on Security Deposit';
                    $ref = $s['sale_no'] ?? '';
                    break;
                case 'cylinder_return':
                    $event = 'Cylinder returned by ' . $customer;
                    $ref = $s['sale_no'] ?? '';
                    break;
                case 'transfer_out':
                    $event = 'Sent to ' . ($t['to_name'] ?? 'another branch');
                    $ref = $t['transfer_no'] ?? '';
                    break;
                case 'transfer_in':
                    $event = 'Received from ' . ($t['from_name'] ?? 'another branch');
                    $ref = $t['transfer_no'] ?? '';
                    break;
                case 'transfer_back':
                    $event = 'Transfer to ' . ($t['to_name'] ?? 'another branch') . ' cancelled or not received - back in stock';
                    $ref = $t['transfer_no'] ?? '';
                    break;
                case 'gas_decant':
                    $event = $r['g'] < 0 ? 'Gas Decanting - gas taken out of these cylinders' : 'Gas Decanting - gas filled into these cylinders';
                    $ref = $decants[$id]['decant_no'] ?? '';
                    break;
                case 'gas_decant_void':
                    $event = 'Gas Decanting voided (gas put back)';
                    $ref = $decants[$id]['decant_no'] ?? '';
                    break;
                case 'cylinder_fill':
                    $event = (($fills[$id]['direction'] ?? '') === 'full_to_empty') ? 'Full cylinders marked empty' : 'Empty cylinders filled';
                    break;
                case 'adjustment':
                    $a = $adjustments[$id] ?? null;
                    $event = 'Stock Adjustment' . ($a && $a['reason'] !== '' ? ': ' . $a['reason'] : '');
                    $ref = $a['adjustment_no'] ?? '';
                    break;
                case 'wastage':
                    $event = 'Gas wastage' . (!empty($r['note']) ? ': ' . $r['note'] : '');
                    break;
                default:
                    $event = ucwords(str_replace('_', ' ', (string) $r['source_type']));
            }
            $r['event'] = $event;
            $r['reference'] = $ref;
            $r['user'] = $users[(int) $r['uid']]['full_name'] ?? '';
        }
        unset($r);
    }

    /**
     * Stock that left without a sale, between two dates.
     * @return array{rows:array,totals:array,byCause:array,byType:array,gasCost:float}
     */
    public function losses(int $locationId, string $from, string $to, ?int $typeId = null): array
    {
        $start = $from . ' 00:00:00';
        $end = $to . ' 23:59:59';
        $gasCost = $this->averageCost($locationId, 'gas', null);
        $cylCost = [];
        $rows = [];
        $types = [];
        foreach ($this->db->table('cylinder_types')->get()->getResultArray() as $t) $types[(int) $t['id']] = $t;
        $typeLabel = static fn(int $tid): string => isset($types[$tid]) ? $types[$tid]['code'] . ' - ' . $types[$tid]['name'] : '';
        $add = function (array $row) use (&$rows, $typeId, $gasCost, &$cylCost, $locationId): void {
            if ($typeId && (int) $row['tid'] !== $typeId) return;
            $tid = (int) $row['tid'];
            if (!array_key_exists($tid, $cylCost)) $cylCost[$tid] = $this->averageCost($locationId, 'cylinder', $tid);
            $row['gas_value'] = $row['gas_kg'] * $gasCost;
            $row['cyl_value'] = $row['cylinders'] * $cylCost[$tid];
            $row['value'] = $row['gas_value'] + $row['cyl_value'];
            $rows[] = $row;
        };

        // 1. Gas wastage, decanting loss (transfer write-offs are listed from the transfer below).
        $causes = ['gas_decant' => 'Decanting loss', 'adjustment' => 'Gas wastage', 'wastage' => 'Gas wastage'];
        foreach ($this->db->query(
            "SELECT w.*, cu.unit_code, u.full_name, d.decant_no
               FROM inventory_wastage_logs w
               LEFT JOIN cylinder_units cu ON cu.id = w.cylinder_unit_id
               LEFT JOIN users u ON u.id = w.created_by
               LEFT JOIN gas_decants d ON w.source_type = 'gas_decant' AND d.id = w.source_id
              WHERE w.location_id = ? AND w.created_at BETWEEN ? AND ? AND w.source_type <> 'transfer_writeoff'
              ORDER BY w.created_at, w.id",
            [$locationId, $start, $end]
        )->getResultArray() as $w) {
            $add(['date' => $w['created_at'], 'cause' => $causes[$w['source_type']] ?? 'Gas wastage', 'reference' => (string) ($w['decant_no'] ?? ''),
                'tid' => (int) $w['cylinder_type_id'], 'type' => $typeLabel((int) $w['cylinder_type_id']), 'units' => (string) ($w['unit_code'] ?? ''),
                'gas_kg' => (float) $w['gas_weight_kg'], 'cylinders' => 0, 'reason' => (string) $w['reason'], 'user' => (string) ($w['full_name'] ?? '')]);
        }

        // 2. Cylinders written off when a transfer to this branch was received without them.
        foreach ($this->db->query(
            "SELECT t.transfer_no, COALESCE(t.received_at, t.dispatched_at) at, i.cylinder_type_id, cu.unit_code, i.sent_status, i.sent_gas_weight_kg, lf.name from_name, u.full_name
               FROM stock_transfer_items i
               JOIN stock_transfers t ON t.id = i.transfer_id
               JOIN locations lf ON lf.id = t.from_location_id
               LEFT JOIN cylinder_units cu ON cu.id = i.cylinder_unit_id
               LEFT JOIN users u ON u.id = t.received_by
              WHERE i.receive_status = 'written_off' AND t.to_location_id = ? AND COALESCE(t.received_at, t.dispatched_at) BETWEEN ? AND ?
              ORDER BY at, i.id",
            [$locationId, $start, $end]
        )->getResultArray() as $x) {
            $gas = $x['sent_status'] === 'filled' ? (float) $x['sent_gas_weight_kg'] : 0.0;
            $add(['date' => $x['at'], 'cause' => 'Written off on transfer receipt', 'reference' => (string) $x['transfer_no'],
                'tid' => (int) $x['cylinder_type_id'], 'type' => $typeLabel((int) $x['cylinder_type_id']), 'units' => (string) ($x['unit_code'] ?? ''),
                'gas_kg' => $gas, 'cylinders' => 1, 'reason' => 'Sent by ' . $x['from_name'] . ', not found when received', 'user' => (string) ($x['full_name'] ?? '')]);
        }

        // 3. Stock Adjustments that reduced the stock (net of each adjustment's own movements).
        foreach ($this->db->query(
            "SELECT a.id, a.adjustment_no, a.created_at, a.reason, a.notes, u.full_name,
                    COALESCE(m.cylinder_type_id, cu.cylinder_type_id, a.cylinder_type_id) tid,
                    SUM(CASE WHEN m.inventory_type='filled_cylinder' THEN IF(m.direction='in', m.quantity, -m.quantity) ELSE 0 END) f,
                    SUM(CASE WHEN m.inventory_type='empty_cylinder' THEN IF(m.direction='in', m.quantity, -m.quantity) ELSE 0 END) e,
                    SUM(CASE WHEN m.inventory_type='gas_kg' THEN IF(m.direction='in', m.quantity, -m.quantity) ELSE 0 END) g,
                    GROUP_CONCAT(DISTINCT cu.unit_code ORDER BY cu.unit_code SEPARATOR ', ') units
               FROM inventory_adjustments a
               JOIN inventory_movements m ON m.source_type = 'adjustment' AND m.source_id = a.id AND m.location_id = a.location_id AND m.direction IN ('in','out')
               LEFT JOIN cylinder_units cu ON cu.id = m.cylinder_unit_id
               LEFT JOIN users u ON u.id = a.created_by
              WHERE a.location_id = ? AND a.status = 'posted' AND a.created_at BETWEEN ? AND ?
              GROUP BY a.id, a.adjustment_no, a.created_at, a.reason, a.notes, u.full_name, tid
              ORDER BY a.created_at, a.id",
            [$locationId, $start, $end]
        )->getResultArray() as $a) {
            $cyl = -((float) $a['f'] + (float) $a['e']);
            $gas = -(float) $a['g'];
            if ($cyl < 0.0005 && $gas < 0.0005) continue;
            $add(['date' => $a['created_at'], 'cause' => 'Stock Adjustment (stock reduced)', 'reference' => (string) ($a['adjustment_no'] ?? ''),
                'tid' => (int) $a['tid'], 'type' => $typeLabel((int) $a['tid']), 'units' => (string) ($a['units'] ?? ''),
                'gas_kg' => max(0.0, $gas), 'cylinders' => (int) round(max(0.0, $cyl)), 'reason' => trim($a['reason'] . ($a['notes'] ? ' - ' . $a['notes'] : '')), 'user' => (string) ($a['full_name'] ?? '')]);
        }

        usort($rows, static fn($a, $b) => strcmp($a['date'], $b['date']));
        $totals = ['gas_kg' => 0.0, 'cylinders' => 0, 'value' => 0.0, 'count' => count($rows)];
        $byCause = [];
        $byType = [];
        $sum = static function (array $bucket, array $r): array {
            $bucket = $bucket ?: ['gas_kg' => 0.0, 'cylinders' => 0, 'value' => 0.0, 'count' => 0];
            $bucket['gas_kg'] += $r['gas_kg'];
            $bucket['cylinders'] += $r['cylinders'];
            $bucket['value'] += $r['value'];
            $bucket['count']++;
            return $bucket;
        };
        foreach ($rows as $r) {
            $totals['gas_kg'] += $r['gas_kg'];
            $totals['cylinders'] += $r['cylinders'];
            $totals['value'] += $r['value'];
            $byCause[$r['cause']] = $sum($byCause[$r['cause']] ?? [], $r);
            $byType[$r['type'] ?: '-'] = $sum($byType[$r['type'] ?: '-'] ?? [], $r);
        }
        ksort($byType);
        return ['rows' => $rows, 'totals' => $totals, 'byCause' => $byCause, 'byType' => $byType, 'gasCost' => $gasCost];
    }

    /** Average cost per KG of gas, or per cylinder of one type, from the branch's cost layers. */
    protected function averageCost(int $locationId, string $kind, ?int $typeId): float
    {
        $q = $this->db->table('cost_layers')->select('SUM(qty_in * unit_cost) v, SUM(qty_in) q', false)
            ->where(['location_id' => $locationId, 'kind' => $kind]);
        if ($typeId !== null) $q->where('cylinder_type_id', $typeId);
        $row = $q->get()->getRowArray();
        return (float) ($row['q'] ?? 0) > 0 ? (float) $row['v'] / (float) $row['q'] : 0.0;
    }
}
