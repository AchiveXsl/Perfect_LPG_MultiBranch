<?php

namespace App\Services;

use Config\Database;
use RuntimeException;

/**
 * Gas decanting (owner decision 2026-12-01): move gas from filled shop cylinders (sources) into empty or
 * part-filled shop cylinders (targets) of the same branch, chosen by cylinder type and count.
 *
 * - Sources: one or more rows of type + count (or exact cylinders). Gas is taken in row order, part-filled
 *   cylinders first within a type. Cylinders not needed are left untouched.
 * - Targets: one or more rows of type + count, filled to full or with a fixed KG each. Part-filled cylinders
 *   are topped up first, then empty ones.
 * - Gas lost: a total KG or KG per target cylinder. The sources give what the targets receive plus the loss.
 *   The loss is a stock loss: it leaves the gas cost layers (branch cost method) and is written to the
 *   wastage log. More than LOSS_WARN_PERCENT of the KG moved shows a warning only.
 * - Void with a reason reverses everything, refused while a cylinder involved moved again later.
 * Only stock and gas cost change: no sale, purchase, cash or customer.
 */
class GasDecantService
{
    public const SOURCE_TYPE = 'gas_decant';
    public const VOID_TYPE = 'gas_decant_void';
    public const LOSS_WARN_PERCENT = 3.0;
    protected const EPS = 0.0005;

    protected $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    /** Request fields into the plan input. */
    public static function input(array $src, array $tgt, string $lossMode, $loss, string $lossReason): array
    {
        $rows = static function (array $raw, bool $target): array {
            $out = [];
            foreach ($raw as $r) {
                if (!is_array($r)) continue;
                $units = array_values(array_unique(array_filter(array_map('intval', (array) ($r['units'] ?? [])))));
                $type = (int) ($r['type'] ?? 0);
                $qty = $units ? count($units) : max(0, (int) ($r['qty'] ?? 0));
                if ($type <= 0 || $qty <= 0) continue;
                $row = ['type' => $type, 'qty' => $qty, 'units' => $units];
                if ($target) {
                    $row['fill'] = ($r['fill'] ?? 'full') === 'kg' ? 'kg' : 'full';
                    $row['kg'] = round((float) ($r['kg'] ?? 0), 3);
                }
                $out[] = $row;
            }
            return $out;
        };
        return [
            'sources' => $rows($src, false), 'targets' => $rows($tgt, true),
            'loss_mode' => $lossMode === 'per' ? 'per' : 'total',
            'loss' => max(0, round((float) $loss, 3)),
            'loss_reason' => trim($lossReason),
        ];
    }

    /** Shop cylinders of the branch that are free at $at (no movement after it), by type. */
    protected function freeUnits(int $locationId, string $at): array
    {
        $rows = $this->db->query(
            "SELECT cu.id, cu.unit_code, cu.status, cu.gas_weight_kg, cu.cylinder_type_id, ct.code type_code, ct.name type_name, ct.capacity_kg, ct.sort_order
             FROM cylinder_units cu JOIN cylinder_types ct ON ct.id = cu.cylinder_type_id
             WHERE cu.location_id = ? AND cu.status IN ('filled','empty') AND cu.custody_customer_id IS NULL"
                . TimelineGuard::freeAtSql('cu', $at) . '
             ORDER BY ct.sort_order, ct.code, cu.unit_code',
            [$locationId]
        )->getResultArray();
        foreach ($rows as &$r) {
            $r['gas'] = round((float) $r['gas_weight_kg'], 3);
            $r['room'] = round(max(0, (float) $r['capacity_kg'] - (float) $r['gas_weight_kg']), 3);
        }
        return $rows;
    }

    /** Per type: filled cylinders that can give gas and cylinders with room, with their units (for the screen). */
    public function candidates(int $locationId): array
    {
        $types = [];
        foreach ($this->freeUnits($locationId, BranchContext::latest($locationId)) as $u) {
            $t = (int) $u['cylinder_type_id'];
            $types[$t] ??= ['id' => $t, 'code' => $u['type_code'], 'name' => $u['type_name'], 'capacity' => (float) $u['capacity_kg'], 'sources' => [], 'targets' => [], 'gas' => 0.0, 'empty' => 0, 'part' => 0];
            if ($u['status'] === 'filled' && $u['gas'] > self::EPS) {
                $types[$t]['sources'][] = ['id' => (int) $u['id'], 'code' => $u['unit_code'], 'gas' => $u['gas']];
                $types[$t]['gas'] += $u['gas'];
            }
            if ($u['room'] > self::EPS) {
                $types[$t]['targets'][] = ['id' => (int) $u['id'], 'code' => $u['unit_code'], 'gas' => $u['gas'], 'room' => $u['room']];
                $u['gas'] > self::EPS ? $types[$t]['part']++ : $types[$t]['empty']++;
            }
        }
        return array_values($types);
    }

    /**
     * Works out which cylinders give and take how much. Nothing is saved.
     * @return array{ok:bool,errors:string[],warnings:string[],sources:array,targets:array,into:float,loss:float,need:float,given:float}
     */
    public function plan(int $locationId, array $in, string $at): array
    {
        $errors = $warnings = [];
        $byType = [];
        $byId = [];
        foreach ($this->freeUnits($locationId, $at) as $u) {
            $byType[(int) $u['cylinder_type_id']][] = $u;
            $byId[(int) $u['id']] = $u;
        }
        $typeName = function (int $t): string {
            $r = $this->db->table('cylinder_types')->select('code, name')->where('id', $t)->get()->getRowArray();
            return $r ? $r['code'] . ' ' . $r['name'] : '#' . $t;
        };
        $used = [];

        // Targets: part-filled first (most gas first), then empty.
        $targets = [];
        if (!$in['targets']) $errors[] = 'Choose the cylinder type and how many cylinders to fill.';
        foreach ($in['targets'] as $row) {
            if ($row['fill'] === 'kg' && $row['kg'] <= 0) { $errors[] = 'Enter the KG to put into each ' . $typeName($row['type']) . ' cylinder.'; continue; }
            if ($row['units']) {
                $pick = [];
                foreach ($row['units'] as $id) {
                    $u = $byId[$id] ?? null;
                    if (!$u || (int) $u['cylinder_type_id'] !== $row['type'] || $u['room'] <= self::EPS || isset($used[$id])) { $errors[] = 'Cylinder ' . ($u['unit_code'] ?? '#' . $id) . ' cannot take gas now.'; continue; }
                    if ($row['fill'] === 'kg' && $u['room'] < $row['kg'] - self::EPS) { $errors[] = 'Cylinder ' . $u['unit_code'] . ' has room for only ' . number_format($u['room'], 3) . ' KG.'; continue; }
                    $pick[] = $u;
                }
            } else {
                $cands = array_values(array_filter($byType[$row['type']] ?? [], fn($u) => !isset($used[(int) $u['id']]) && $u['room'] > self::EPS
                    && ($row['fill'] !== 'kg' || $u['room'] >= $row['kg'] - self::EPS)));
                usort($cands, static fn($a, $b) => [$b['gas'] > self::EPS, $b['gas'], $a['unit_code']] <=> [$a['gas'] > self::EPS, $a['gas'], $b['unit_code']]);
                if (count($cands) < $row['qty']) {
                    $errors[] = 'Only ' . count($cands) . ' ' . $typeName($row['type']) . ' cylinder(s) can take '
                        . ($row['fill'] === 'kg' ? number_format($row['kg'], 3) . ' KG' : 'gas') . '; ' . $row['qty'] . ' requested.';
                }
                $pick = array_slice($cands, 0, $row['qty']);
            }
            foreach ($pick as $u) {
                $used[(int) $u['id']] = true;
                $kg = $row['fill'] === 'kg' ? $row['kg'] : $u['room'];
                $targets[] = ['id' => (int) $u['id'], 'code' => $u['unit_code'], 'type' => $u['type_code'], 'status' => $u['status'],
                    'before' => $u['gas'], 'kg' => $kg, 'after' => round($u['gas'] + $kg, 3)];
            }
        }
        $into = round(array_sum(array_column($targets, 'kg')), 3);
        $loss = $in['loss_mode'] === 'per' ? round($in['loss'] * count($targets), 3) : $in['loss'];
        $need = round($into + $loss, 3);
        if ($loss > self::EPS && $in['loss_reason'] === '') $errors[] = 'Enter the reason for the gas lost.';
        if ($loss > self::EPS && $into > 0 && $loss > $into * self::LOSS_WARN_PERCENT / 100) {
            $warnings[] = 'Gas lost ' . number_format($loss, 3) . ' KG is ' . number_format($loss * 100 / $into, 1) . '% of the gas moved (more than ' . self::LOSS_WARN_PERCENT . '%). Check it before saving.';
        }

        // Sources: in row order, part-filled (least gas) first within a type.
        $sources = [];
        if (!$in['sources']) $errors[] = 'Choose the cylinder type and how many cylinders to take gas from.';
        foreach ($in['sources'] as $row) {
            if ($row['units']) {
                $pick = [];
                foreach ($row['units'] as $id) {
                    $u = $byId[$id] ?? null;
                    if (!$u || (int) $u['cylinder_type_id'] !== $row['type'] || $u['status'] !== 'filled' || $u['gas'] <= self::EPS || isset($used[$id])) { $errors[] = 'Cylinder ' . ($u['unit_code'] ?? '#' . $id) . ' cannot give gas now.'; continue; }
                    $pick[] = $u;
                }
            } else {
                $cands = array_values(array_filter($byType[$row['type']] ?? [], fn($u) => !isset($used[(int) $u['id']]) && $u['status'] === 'filled' && $u['gas'] > self::EPS));
                usort($cands, static fn($a, $b) => [$a['gas'], $a['unit_code']] <=> [$b['gas'], $b['unit_code']]);
                if (count($cands) < $row['qty']) $errors[] = 'Only ' . count($cands) . ' filled ' . $typeName($row['type']) . ' cylinder(s) in stock; ' . $row['qty'] . ' requested.';
                $pick = array_slice($cands, 0, $row['qty']);
            }
            foreach ($pick as $u) {
                $used[(int) $u['id']] = true;
                $sources[] = ['id' => (int) $u['id'], 'code' => $u['unit_code'], 'type' => $u['type_code'], 'before' => $u['gas'], 'kg' => 0.0, 'after' => $u['gas']];
            }
        }
        $left = $need;
        foreach ($sources as &$s) {
            $give = round(min($s['before'], $left), 3);
            $s['kg'] = $give;
            $s['after'] = round($s['before'] - $give, 3);
            $left = round($left - $give, 3);
        }
        unset($s);
        $given = round(array_sum(array_column($sources, 'kg')), 3);
        if ($sources && $targets && $left > self::EPS) {
            $errors[] = 'The source cylinders hold ' . number_format($given, 3) . ' KG; ' . number_format($need, 3) . ' KG is needed ('
                . number_format($into, 3) . ' into the cylinders + ' . number_format($loss, 3) . ' lost). Add ' . number_format($left, 3) . ' KG more source.';
        }
        $unused = array_values(array_filter($sources, static fn($s) => $s['kg'] <= self::EPS));
        if ($unused && !$errors) $warnings[] = count($unused) . ' source cylinder(s) not needed: ' . implode(', ', array_column($unused, 'code')) . '.';
        return ['ok' => !$errors && $targets && $into > self::EPS, 'errors' => array_values(array_unique($errors)), 'warnings' => $warnings,
            'sources' => $sources, 'targets' => $targets, 'into' => $into, 'loss' => $loss, 'need' => $need, 'given' => $given];
    }

    /** @return array{id:int,decant_no:string,into:float,loss:float,sources:int,targets:int} */
    public function decant(int $locationId, array $in, string $notes, int $userId): array
    {
        $notes = trim($notes);
        if (mb_strlen($notes) > 500) throw new RuntimeException('Notes are too long.');
        if (mb_strlen($in['loss_reason']) > 255) throw new RuntimeException('The loss reason is too long.');
        // On a back-dated System Date the decanting is dated at the end of that day (BranchContext::latest), so it
        // comes after everything already posted that day and the cylinders listed on the screen are the ones it can use.
        $at = BranchContext::latest($locationId);
        $plan = $this->plan($locationId, $in, $at);
        if (!$plan['ok']) throw new RuntimeException($plan['errors'] ? implode(' ', $plan['errors']) : 'Nothing to decant.');
        $sources = array_values(array_filter($plan['sources'], static fn($s) => $s['kg'] > self::EPS));
        $targets = $plan['targets'];
        $cost = new CostService();
        if ($plan['loss'] > self::EPS) $cost->ensureReady($locationId);

        $this->db->transBegin();
        $tgMark = TimelineGuard::mark();
        try {
            // Lock the chosen cylinders and make sure nothing changed since the plan.
            $ids = array_merge(array_column($sources, 'id'), array_column($targets, 'id'));
            sort($ids);
            $locked = [];
            foreach ($this->db->query('SELECT * FROM cylinder_units WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id FOR UPDATE', $ids)->getResultArray() as $u) {
                $locked[(int) $u['id']] = $u;
            }
            foreach (array_merge($sources, $targets) as $p) {
                $u = $locked[$p['id']] ?? null;
                if (!$u || (int) $u['location_id'] !== $locationId || $u['custody_customer_id'] !== null || !in_array($u['status'], ['filled', 'empty'], true)
                    || abs((float) $u['gas_weight_kg'] - $p['before']) > self::EPS) {
                    throw new RuntimeException('Cylinder ' . $p['code'] . ' changed while you were entering. Check the decanting again.');
                }
            }

            $no = 'DC' . date('YmdHis') . '-' . random_int(100, 999);
            $first = $sources[0];
            $this->db->table('gas_decants')->insert([
                'decant_no' => $no, 'location_id' => $locationId, 'source_unit_id' => $first['id'],
                'source_before_kg' => $first['before'], 'source_after_kg' => $first['after'], 'total_kg' => $plan['into'],
                'loss_kg' => $plan['loss'], 'loss_reason' => $plan['loss'] > self::EPS ? mb_substr($in['loss_reason'], 0, 255) : null,
                'status' => 'posted', 'notes' => $notes !== '' ? $notes : null, 'created_by' => $userId, 'created_at' => $at,
            ]);
            $decantId = (int) $this->db->insertID();
            $move = function (array $u, string $type, string $dir, float $qty, string $note) use ($locationId, $decantId, $userId, $at, $locked): void {
                $this->db->table('inventory_movements')->insert([
                    'location_id' => $locationId, 'inventory_type' => $type, 'cylinder_type_id' => $type === 'gas_kg' ? null : (int) $locked[$u['id']]['cylinder_type_id'],
                    'quantity' => $qty, 'direction' => $dir, 'movement_at' => $at, 'source_type' => self::SOURCE_TYPE, 'source_id' => $decantId,
                    'cylinder_unit_id' => $u['id'], 'created_by' => $userId, 'notes' => mb_substr($note, 0, 255),
                ]);
            };

            // Sources give gas; one left with 0 KG becomes an empty cylinder.
            foreach ($sources as $s) {
                $this->db->table('gas_decant_sources')->insert(['decant_id' => $decantId, 'source_unit_id' => $s['id'], 'kg' => $s['kg'], 'before_kg' => $s['before'], 'after_kg' => $s['after']]);
                $move($s, 'gas_kg', 'out', $s['kg'], 'Gas moved out by decanting ' . $no);
                if ($s['after'] <= self::EPS) {
                    $move($s, 'filled_cylinder', 'out', 1, 'Emptied by decanting ' . $no);
                    $move($s, 'empty_cylinder', 'in', 1, 'Emptied by decanting ' . $no);
                    $this->db->table('cylinder_units')->where('id', $s['id'])->update(['status' => 'empty', 'gas_weight_kg' => 0]);
                } else {
                    $this->db->table('cylinder_units')->where('id', $s['id'])->update(['gas_weight_kg' => $s['after']]);
                }
            }
            // Targets take gas; an empty one becomes a filled cylinder.
            foreach ($targets as $t) {
                $this->db->table('gas_decant_items')->insert(['decant_id' => $decantId, 'target_unit_id' => $t['id'], 'kg' => $t['kg'], 'before_kg' => $t['before'], 'after_kg' => $t['after']]);
                if ($locked[$t['id']]['status'] === 'empty') {
                    $move($t, 'empty_cylinder', 'out', 1, 'Filled by decanting ' . $no);
                    $move($t, 'filled_cylinder', 'in', 1, 'Filled by decanting ' . $no);
                }
                $move($t, 'gas_kg', 'in', $t['kg'], 'Gas received by decanting ' . $no);
                $this->db->table('cylinder_units')->where('id', $t['id'])->update(['status' => 'filled', 'gas_weight_kg' => $t['after']]);
            }
            // Gas lost: out of the gas cost layers and into the wastage log.
            if ($plan['loss'] > self::EPS) {
                $parts = $cost->consumeGasLoss($locationId, $plan['loss']);
                $this->db->table('gas_decants')->where('id', $decantId)->update(['loss_cost_layers' => json_encode($parts)]);
                $this->db->table('inventory_wastage_logs')->insert([
                    'location_id' => $locationId, 'cylinder_type_id' => (int) $locked[$first['id']]['cylinder_type_id'], 'cylinder_unit_id' => $first['id'],
                    'gas_weight_kg' => $plan['loss'], 'reason' => mb_substr('Decanting ' . $no . ': ' . $in['loss_reason'], 0, 255),
                    'source_type' => self::SOURCE_TYPE, 'source_id' => $decantId, 'created_by' => $userId, 'created_at' => $at,
                ]);
            }
            if (!$this->db->transStatus()) throw new RuntimeException('Gas decanting could not be saved.');
            TimelineGuard::check($tgMark, 'this gas decanting');
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
        AuditService::log('DECANT', 'gas_decant', $decantId, null, [
            'decant_no' => $no, 'into_kg' => $plan['into'], 'loss_kg' => $plan['loss'], 'loss_reason' => $in['loss_reason'],
            'sources' => array_map(static fn($s) => [$s['code'], $s['kg']], $sources), 'targets' => array_map(static fn($t) => [$t['code'], $t['kg']], $targets),
        ], $userId, $locationId);
        return ['id' => $decantId, 'decant_no' => $no, 'into' => $plan['into'], 'loss' => $plan['loss'], 'sources' => count($sources), 'targets' => count($targets)];
    }

    /** Reverses a decanting: cylinders, gas and the loss cost go back as they were. */
    public function void(int $locationId, int $decantId, string $reason, int $userId): string
    {
        $reason = trim($reason);
        if ($reason === '') throw new RuntimeException('A reason is required to void a decanting.');
        $this->db->transBegin();
        $tgMark = TimelineGuard::mark();
        try {
            $d = $this->db->query('SELECT * FROM gas_decants WHERE id = ? FOR UPDATE', [$decantId])->getRowArray();
            if (!$d || (int) $d['location_id'] !== $locationId) throw new RuntimeException('Decanting not found at this branch.');
            if (($d['status'] ?? 'posted') !== 'posted') throw new RuntimeException('Decanting ' . $d['decant_no'] . ' is already voided.');
            $own = $this->db->table('inventory_movements')->where(['source_type' => self::SOURCE_TYPE, 'source_id' => $decantId])->orderBy('id')->get()->getResultArray();
            if (!$own) throw new RuntimeException('Decanting ' . $d['decant_no'] . ' has no stock movements, so it cannot be voided here.');
            $maxId = max(array_map(static fn($m) => (int) $m['id'], $own));
            $sources = $this->db->table('gas_decant_sources')->where('decant_id', $decantId)->get()->getResultArray();
            $items = $this->db->table('gas_decant_items')->where('decant_id', $decantId)->get()->getResultArray();
            $ids = array_values(array_unique(array_merge(array_map('intval', array_column($sources, 'source_unit_id')), array_map('intval', array_column($items, 'target_unit_id')))));
            sort($ids);
            $in = implode(',', array_fill(0, count($ids), '?'));
            // A voided sale or voided decanting (with its reversal) cancels out, so it is not later use (same rule as PurchaseService::notReversedSql).
            $later = $this->db->query(
                "SELECT m.movement_at, m.source_type, u.unit_code FROM inventory_movements m JOIN cylinder_units u ON u.id = m.cylinder_unit_id
                 WHERE m.cylinder_unit_id IN ($in) AND NOT (m.source_type = ? AND m.source_id = ?) AND (m.id > ? OR m.movement_at > ?)
                   AND NOT (m.source_type IN ('sale','security_deposit','cylinder_return','sale_void') AND EXISTS (SELECT 1 FROM sales vs WHERE vs.id = m.source_id AND vs.status = 'voided'))
                   AND NOT (m.source_type IN ('gas_decant','gas_decant_void') AND EXISTS (SELECT 1 FROM gas_decants vg WHERE vg.id = m.source_id AND vg.status = 'voided'))
                 ORDER BY m.movement_at DESC LIMIT 1",
                array_merge($ids, [self::SOURCE_TYPE, $decantId, $maxId, $d['created_at']])
            )->getRowArray();
            if ($later) {
                throw new RuntimeException('Cylinder ' . $later['unit_code'] . ' was used again on ' . date('d M Y H:i', strtotime($later['movement_at']))
                    . ' (' . ucwords(str_replace('_', ' ', $later['source_type'])) . '). Void that entry first.');
            }
            $this->db->query("SELECT id FROM cylinder_units WHERE id IN ($in) ORDER BY id FOR UPDATE", $ids);
            foreach ($sources as $s) {
                $this->db->table('cylinder_units')->where('id', (int) $s['source_unit_id'])->update(['status' => 'filled', 'gas_weight_kg' => $s['before_kg']]);
            }
            foreach ($items as $it) {
                $before = (float) $it['before_kg'];
                $this->db->table('cylinder_units')->where('id', (int) $it['target_unit_id'])->update(['status' => $before > self::EPS ? 'filled' : 'empty', 'gas_weight_kg' => $before]);
            }
            // Mirror every movement at its own date: the decanting nets to nothing in stock history.
            foreach ($own as $m) {
                unset($m['id'], $m['entered_at']);
                $m['direction'] = $m['direction'] === 'in' ? 'out' : 'in';
                $m['source_type'] = self::VOID_TYPE;
                $m['created_by'] = $userId;
                $m['notes'] = mb_substr('Void of decanting ' . $d['decant_no'], 0, 255);
                $this->db->table('inventory_movements')->insert($m);
            }
            if (!empty($d['loss_cost_layers'])) (new CostService())->restoreParts((array) json_decode((string) $d['loss_cost_layers'], true));
            $this->db->table('inventory_wastage_logs')->where(['source_type' => self::SOURCE_TYPE, 'source_id' => $decantId])->delete();
            $this->db->table('gas_decants')->where('id', $decantId)->update([
                'status' => 'voided', 'void_reason' => mb_substr($reason, 0, 255), 'voided_by' => $userId, 'voided_at' => BranchContext::realNow(),
            ]);
            if (!$this->db->transStatus()) throw new RuntimeException('Decanting could not be voided.');
            TimelineGuard::check($tgMark, 'this decanting void');
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
        AuditService::log('VOID', 'gas_decant', $decantId, ['status' => 'posted'], ['status' => 'voided', 'reason' => $reason], $userId, $locationId);
        return (string) $d['decant_no'];
    }

    /** Recent decantings of a branch with their sources and targets. */
    public function recent(int $locationId, int $limit = 50): array
    {
        $rows = $this->db->table('gas_decants d')
            ->select('d.*, u.full_name created_by_name, v.full_name voided_by_name')
            ->join('users u', 'u.id = d.created_by', 'left')
            ->join('users v', 'v.id = d.voided_by', 'left')
            ->where('d.location_id', $locationId)->orderBy('d.id', 'DESC')->limit($limit)->get()->getResultArray();
        if (!$rows) return [];
        $ids = array_column($rows, 'id');
        $items = $srcs = [];
        foreach ($this->db->table('gas_decant_items i')->select('i.*, cu.unit_code')->join('cylinder_units cu', 'cu.id = i.target_unit_id')
            ->whereIn('i.decant_id', $ids)->get()->getResultArray() as $it) {
            $items[(int) $it['decant_id']][] = $it;
        }
        foreach ($this->db->table('gas_decant_sources s')->select('s.*, cu.unit_code')->join('cylinder_units cu', 'cu.id = s.source_unit_id')
            ->whereIn('s.decant_id', $ids)->get()->getResultArray() as $s) {
            $srcs[(int) $s['decant_id']][] = $s;
        }
        $hasMoves = [];
        foreach ($this->db->table('inventory_movements')->select('source_id')->distinct()->where('source_type', self::SOURCE_TYPE)->whereIn('source_id', $ids)->get()->getResultArray() as $m) {
            $hasMoves[(int) $m['source_id']] = true;
        }
        foreach ($rows as &$r) {
            $r['items'] = $items[(int) $r['id']] ?? [];
            $r['sources'] = $srcs[(int) $r['id']] ?? [];
            $r['status'] = $r['status'] ?? 'posted';
            $r['voidable'] = $r['status'] === 'posted' && isset($hasMoves[(int) $r['id']]);
        }
        return $rows;
    }
}
