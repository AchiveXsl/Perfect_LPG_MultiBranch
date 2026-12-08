<?= $this->extend('layouts/app') ?><?= $this->section('content') ?>
<?php
/**
 * @var array $types, $opening, $closing, $rows, $summary, $categories, $branch
 * @var string $from, $to
 * @var int|null $typeId
 */
$num = static fn(float $v, int $dec = 0): string => number_format($v, $dec);
$chg = static function (float $v, int $dec = 0): string {
    if (abs($v) < 0.0005) return '<span class="text-muted">-</span>';
    return '<span class="fw-semibold ' . ($v > 0 ? 'text-success' : 'text-danger') . '">' . ($v > 0 ? '+' : '&minus;') . number_format(abs($v), $dec) . '</span>';
};
$typeName = static fn(int $tid): string => isset($types[$tid]) ? $types[$tid]['code'] . ' - ' . $types[$tid]['name'] . ' (' . rtrim(rtrim(number_format((float) $types[$tid]['capacity_kg'], 2), '0'), '.') . ' KG)' : 'Type ' . $tid;
$zero = ['f' => 0.0, 'e' => 0.0, 'g' => 0.0];
$rowsByType = [];
foreach ($rows as $r) $rowsByType[(int) $r['tid']][] = $r;
// Types shown: those with an event in the period or stock at its start or end.
$shown = [];
foreach ($closing as $tid => $c) {
    $o = $opening[$tid] ?? $zero;
    if (!empty($rowsByType[$tid]) || abs($o['f']) + abs($o['e']) + abs($o['g']) + abs($c['f']) + abs($c['e']) + abs($c['g']) > 0.0005) $shown[] = (int) $tid;
}
$sumOf = static function (array $list, array $ids) use ($zero): array {
    $s = $zero;
    foreach ($ids as $id) foreach (['f', 'e', 'g'] as $k) $s[$k] += (float) ($list[$id][$k] ?? 0);
    return $s;
};
$openAll = $sumOf($opening, $shown);
$closeAll = $sumOf($closing, $shown);
$period = date('d-M-Y', strtotime($from)) . ' to ' . date('d-M-Y', strtotime($to));
?>
<style>
.sl-table th,.sl-table td{white-space:nowrap;vertical-align:middle}
.sl-table td.sl-event{white-space:normal;min-width:240px}
.sl-table .sl-bal{background:#f1f5f9;font-weight:700}
.sl-table tr.sl-open td,.sl-table tr.sl-close td{background:#eef6ff;font-weight:700}
.sl-units{font-size:.75rem;color:#64748b;white-space:normal;max-width:260px}
.sl-type-head{background:#1f6f9f;color:#fff;padding:.45rem .75rem;border-radius:.4rem .4rem 0 0;font-weight:700}
.sl-help li{margin-bottom:.15rem}
</style>

<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
  <div>
    <h4 class="mb-0">Stock Ledger</h4>
    <div class="text-muted small"><i class="bi bi-shop me-1"></i><?= esc($branch['name']) ?> &middot; <?= esc($period) ?></div>
  </div>
  <div class="d-flex gap-2">
    <button type="button" class="btn btn-sm btn-outline-success" id="slExportExcel"><i class="bi bi-file-earmark-excel me-1"></i>Export Excel</button>
    <button type="button" class="btn btn-sm btn-outline-danger" id="slExportPdf" title="Opens the print dialog. Choose Save as PDF as the destination."><i class="bi bi-file-earmark-pdf me-1"></i>Export PDF</button>
  </div>
</div>

<form method="get" class="row g-2 align-items-end mb-3">
  <div class="col-md-2"><label class="form-label">From Date</label><input type="date" name="from" class="form-control" value="<?= esc($from) ?>"></div>
  <div class="col-md-2"><label class="form-label">To Date</label><input type="date" name="to" class="form-control" value="<?= esc($to) ?>"></div>
  <div class="col-md-3"><label class="form-label">Cylinder Type</label><select name="type" class="form-select"><option value="">All types</option><?php foreach ($types as $t): if (!(int) $t['is_active'] && (int) $t['id'] !== (int) $typeId) continue; ?><option value="<?= (int) $t['id'] ?>" <?= (int) $t['id'] === (int) $typeId ? 'selected' : '' ?>><?= esc($t['code'] . ' - ' . $t['name']) ?></option><?php endforeach; ?></select></div>
  <?php if ($branch['canPick']): ?>
  <div class="col-md-2"><label class="form-label">Branch</label><select name="branch" class="form-select"><?php foreach ($branch['branches'] as $b): ?><option value="<?= (int) $b['id'] ?>" <?= (int) $b['id'] === (int) $branch['id'] ? 'selected' : '' ?>><?= esc($b['name']) ?></option><?php endforeach; ?></select></div>
  <?php endif; ?>
  <div class="col-md-auto"><button class="btn btn-primary">Run Report</button></div>
</form>

<div class="alert alert-light border small sl-help">
  <strong>How to read this report.</strong> Every time the stock of a cylinder type changes, one line is written with what happened, how much changed and the stock left after it.
  <ul class="mb-0 mt-1">
    <li><strong>Filled</strong> = full and part-filled cylinders in the shop. <strong>Empty</strong> = empty cylinders in the shop. <strong>Gas KG</strong> = gas inside the filled cylinders.</li>
    <li><span class="text-success fw-semibold">+</span> stock came in, <span class="text-danger fw-semibold">&minus;</span> stock went out. <strong>Balance</strong> is the stock after that line.</li>
    <li>When gas is sold from a cylinder, only Gas KG goes down. When the cylinder is used up, it moves from Filled to Empty on that line.</li>
    <li>Cylinders with customers, in transit to another branch or sold are not in the shop stock.</li>
  </ul>
</div>

<div id="slReport">
<div class="row g-3 mb-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <h5 class="mb-2">What changed the stock</h5>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0 sl-summary">
      <thead><tr><th></th><th class="text-end">Filled</th><th class="text-end">Empty</th><th class="text-end">Gas KG</th></tr></thead>
      <tbody>
        <tr class="table-light fw-bold"><td>Opening stock on <?= esc(date('d-M-Y', strtotime($from))) ?></td><td class="text-end"><?= $num($openAll['f']) ?></td><td class="text-end"><?= $num($openAll['e']) ?></td><td class="text-end"><?= $num($openAll['g'], 2) ?></td></tr>
        <?php foreach ($categories as $key => $label): if (!isset($summary[$key])) continue; $s = $summary[$key]; ?>
        <tr><td><?= esc($label) ?></td><td class="text-end"><?= $chg($s['f']) ?></td><td class="text-end"><?= $chg($s['e']) ?></td><td class="text-end"><?= $chg($s['g'], 2) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$summary): ?><tr><td colspan="4" class="text-muted">No stock changes in this period.</td></tr><?php endif; ?>
        <tr class="table-light fw-bold"><td>Closing stock on <?= esc(date('d-M-Y', strtotime($to))) ?></td><td class="text-end"><?= $num($closeAll['f']) ?></td><td class="text-end"><?= $num($closeAll['e']) ?></td><td class="text-end"><?= $num($closeAll['g'], 2) ?></td></tr>
      </tbody>
    </table></div>
    <div class="small text-muted mt-2">Opening + changes = Closing. Counts are cylinders of all types shown.</div>
  </div></div></div>
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <h5 class="mb-2">Stock by cylinder type</h5>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
      <thead><tr><th rowspan="2">Cylinder Type</th><th colspan="3" class="text-center border-start">Opening</th><th colspan="3" class="text-center border-start">Closing</th></tr>
      <tr><th class="text-end border-start">Filled</th><th class="text-end">Empty</th><th class="text-end">Gas KG</th><th class="text-end border-start">Filled</th><th class="text-end">Empty</th><th class="text-end">Gas KG</th></tr></thead>
      <tbody>
      <?php foreach ($shown as $tid): $o = $opening[$tid] ?? $zero; $c = $closing[$tid] ?? $zero; ?>
        <tr><td><a href="#slType<?= $tid ?>"><?= esc($types[$tid]['code'] ?? $tid) ?></a> <span class="text-muted small"><?= esc($types[$tid]['name'] ?? '') ?></span></td>
          <td class="text-end border-start"><?= $num($o['f']) ?></td><td class="text-end"><?= $num($o['e']) ?></td><td class="text-end"><?= $num($o['g'], 2) ?></td>
          <td class="text-end border-start fw-semibold"><?= $num($c['f']) ?></td><td class="text-end fw-semibold"><?= $num($c['e']) ?></td><td class="text-end fw-semibold"><?= $num($c['g'], 2) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$shown): ?><tr><td colspan="7" class="text-muted">No stock.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div></div></div>
</div>

<?php foreach ($shown as $tid): $o = $opening[$tid] ?? $zero; $c = $closing[$tid] ?? $zero; $list = $rowsByType[$tid] ?? []; ?>
<div class="card mb-3 sl-type" id="slType<?= $tid ?>" data-type="<?= esc($typeName($tid), 'attr') ?>">
  <div class="sl-type-head"><?= esc($typeName($tid)) ?></div>
  <div class="table-responsive"><table class="table table-sm table-hover mb-0 sl-table">
    <thead class="table-light">
      <tr><th rowspan="2">#</th><th rowspan="2">Date / Time</th><th rowspan="2">What happened</th><th rowspan="2">Reference</th><th colspan="2" class="text-center border-start">Filled cylinders</th><th colspan="2" class="text-center border-start">Empty cylinders</th><th colspan="2" class="text-center border-start">Gas KG</th><th rowspan="2" class="border-start">By</th></tr>
      <tr><th class="text-end border-start">Change</th><th class="text-end">Balance</th><th class="text-end border-start">Change</th><th class="text-end">Balance</th><th class="text-end border-start">Change</th><th class="text-end">Balance</th></tr>
    </thead>
    <tbody>
      <tr class="sl-open" data-kind="open"><td></td><td><?= esc(date('d-M-Y', strtotime($from))) ?></td><td class="sl-event">Opening stock (start of the period)</td><td></td>
        <td class="border-start"></td><td class="text-end"><?= $num($o['f']) ?></td><td class="border-start"></td><td class="text-end"><?= $num($o['e']) ?></td><td class="border-start"></td><td class="text-end"><?= $num($o['g'], 2) ?></td><td class="border-start"></td></tr>
      <?php foreach ($list as $i => $r): ?>
      <tr data-kind="row">
        <td class="text-muted"><?= $i + 1 ?></td>
        <td><?= esc(date('d-M-Y H:i', strtotime($r['movement_at']))) ?></td>
        <td class="sl-event"><?= esc($r['event']) ?><?php if (!empty($r['units'])): $u = explode(', ', $r['units']); ?><div class="sl-units" title="<?= esc($r['units'], 'attr') ?>" data-units="<?= esc($r['units'], 'attr') ?>">Cylinders: <?= esc(implode(', ', array_slice($u, 0, 6)) . (count($u) > 6 ? ' +' . (count($u) - 6) . ' more' : '')) ?></div><?php endif; ?></td>
        <td><?= esc($r['reference']) ?></td>
        <td class="text-end border-start"><?= $chg($r['f']) ?></td><td class="text-end sl-bal"><?= $num($r['after']['f']) ?></td>
        <td class="text-end border-start"><?= $chg($r['e']) ?></td><td class="text-end sl-bal"><?= $num($r['after']['e']) ?></td>
        <td class="text-end border-start"><?= $chg($r['g'], 2) ?></td><td class="text-end sl-bal"><?= $num($r['after']['g'], 2) ?></td>
        <td class="border-start small"><?= esc($r['user']) ?></td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$list): ?><tr><td colspan="11" class="text-muted text-center">No stock changes in this period.</td></tr><?php endif; ?>
      <tr class="sl-close" data-kind="close"><td></td><td><?= esc(date('d-M-Y', strtotime($to))) ?></td><td class="sl-event">Closing stock (end of the period)</td><td></td>
        <td class="border-start"></td><td class="text-end"><?= $num($c['f']) ?></td><td class="border-start"></td><td class="text-end"><?= $num($c['e']) ?></td><td class="border-start"></td><td class="text-end"><?= $num($c['g'], 2) ?></td><td class="border-start"></td></tr>
    </tbody>
  </table></div>
</div>
<?php endforeach; ?>
</div>

<script>
(() => {
  const meta = <?= json_encode(['branch' => $branch['name'], 'period' => $period], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const text = el => (el ? el.innerText : '').replace(/−/g, '-').replace(/\s+/g, ' ').trim();
  const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const csvCell = v => /[",\r\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v;
  document.getElementById('slExportExcel').onclick = () => {
    const lines = [['Stock Ledger', meta.branch, meta.period].map(csvCell).join(','), '',
      ['Cylinder Type', 'Date / Time', 'What happened', 'Cylinders', 'Reference', 'Filled change', 'Filled balance', 'Empty change', 'Empty balance', 'Gas KG change', 'Gas KG balance', 'By'].join(',')];
    document.querySelectorAll('#slReport .sl-type').forEach(card => {
      card.querySelectorAll('tbody tr[data-kind]').forEach(tr => {
        const td = tr.children, units = tr.querySelector('.sl-units');
        const event = units ? text(td[2]).replace(text(units), '').trim() : text(td[2]);
        const n = v => (v === '-' ? '' : v.replace(/,/g, ''));
        lines.push([card.dataset.type, text(td[1]), event, units ? units.dataset.units : '', text(td[3]),
          n(text(td[4])), n(text(td[5])), n(text(td[6])), n(text(td[7])), n(text(td[8])), n(text(td[9])), text(td[10])].map(csvCell).join(','));
      });
    });
    const blob = new Blob(['﻿' + lines.join('\r\n')], {type: 'text/csv;charset=utf-8;'});
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'stock-ledger-' + meta.branch.replace(/[^A-Za-z0-9]+/g, '-') + '-' + <?= json_encode($from . '_' . $to) ?> + '.csv';
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
  };
  document.getElementById('slExportPdf').onclick = () => {
    const clone = document.getElementById('slReport').cloneNode(true);
    clone.querySelectorAll('.sl-units').forEach(u => { u.textContent = 'Cylinders: ' + u.dataset.units; });
    clone.querySelectorAll('a').forEach(a => a.replaceWith(document.createTextNode(a.textContent)));
    const w = window.open('', '_blank');
    w.document.write('<!doctype html><html><head><meta charset="utf-8"><title>Stock Ledger</title><style>@page{size:A4 landscape;margin:8mm}body{font-family:Arial,sans-serif;font-size:9px;color:#111}h2{margin:0 0 2px;font-size:15px}h5{font-size:12px;margin:6px 0}.sub{margin:0 0 8px;color:#555}table{width:100%;border-collapse:collapse;margin-bottom:8px}th,td{border:1px solid #cfd6dd;padding:3px 4px;text-align:left;vertical-align:top}.text-end{text-align:right}.text-center{text-align:center}thead th{background:#e8eef4;-webkit-print-color-adjust:exact;print-color-adjust:exact}.sl-type-head{background:#1f6f9f;color:#fff;padding:4px 6px;font-weight:700;margin-top:10px;-webkit-print-color-adjust:exact;print-color-adjust:exact}.sl-type{page-break-inside:auto}.sl-open td,.sl-close td,.sl-bal,.fw-bold{font-weight:700}.text-success{color:#15803d}.text-danger{color:#b91c1c}.sl-units{color:#555;font-size:8px}.text-muted{color:#777}.row{display:flex;gap:10px}.row>div{flex:1}</style></head><body><h2>Stock Ledger</h2><p class="sub">' + esc(meta.branch) + ' &middot; ' + esc(meta.period) + ' &middot; Printed ' + new Date().toLocaleString() + '</p>' + clone.innerHTML + '</body></html>');
    w.document.close(); w.focus(); setTimeout(() => w.print(), 300);
  };
})();
</script>
<?= $this->endSection() ?>
