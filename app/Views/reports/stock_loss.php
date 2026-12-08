<?= $this->extend('layouts/app') ?><?= $this->section('content') ?>
<?php
/**
 * @var array $rows, $totals, $byCause, $byType, $branch, $typeList
 * @var float $gasCost
 * @var string $from, $to
 * @var int|null $typeId
 */
$period = date('d-M-Y', strtotime($from)) . ' to ' . date('d-M-Y', strtotime($to));
$money = static fn(float $v): string => 'Rs. ' . number_format($v, 2);
?>
<style>.loss-table th,.loss-table td{vertical-align:middle}.loss-table td.nw{white-space:nowrap}.loss-units{font-size:.75rem;color:#64748b}</style>

<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
  <div>
    <h4 class="mb-0">Stock Loss History</h4>
    <div class="text-muted small"><i class="bi bi-shop me-1"></i><?= esc($branch['name']) ?> &middot; <?= esc($period) ?></div>
  </div>
  <div class="d-flex gap-2">
    <button type="button" class="btn btn-sm btn-outline-success" id="lossExportExcel"><i class="bi bi-file-earmark-excel me-1"></i>Export Excel</button>
    <button type="button" class="btn btn-sm btn-outline-danger" id="lossExportPdf" title="Opens the print dialog. Choose Save as PDF as the destination."><i class="bi bi-file-earmark-pdf me-1"></i>Export PDF</button>
  </div>
</div>

<form method="get" class="row g-2 align-items-end mb-3">
  <div class="col-md-2"><label class="form-label">From Date</label><input type="date" name="from" class="form-control" value="<?= esc($from) ?>"></div>
  <div class="col-md-2"><label class="form-label">To Date</label><input type="date" name="to" class="form-control" value="<?= esc($to) ?>"></div>
  <div class="col-md-3"><label class="form-label">Cylinder Type</label><select name="type" class="form-select"><option value="">All types</option><?php foreach ($typeList as $t): ?><option value="<?= (int) $t['id'] ?>" <?= (int) $t['id'] === (int) $typeId ? 'selected' : '' ?>><?= esc($t['code'] . ' - ' . $t['name']) ?></option><?php endforeach; ?></select></div>
  <?php if ($branch['canPick']): ?>
  <div class="col-md-2"><label class="form-label">Branch</label><select name="branch" class="form-select"><?php foreach ($branch['branches'] as $b): ?><option value="<?= (int) $b['id'] ?>" <?= (int) $b['id'] === (int) $branch['id'] ? 'selected' : '' ?>><?= esc($b['name']) ?></option><?php endforeach; ?></select></div>
  <?php endif; ?>
  <div class="col-md-auto"><button class="btn btn-primary">Run Report</button></div>
</form>

<div class="alert alert-light border small">
  Stock that left the shop <strong>without a sale</strong>: gas wastage, gas lost while decanting, cylinders written off when a transfer arrived without them, and Stock Adjustments that reduced the stock (shortages found on counting).
  The value is an estimate at this branch's average cost<?= $gasCost > 0 ? ' (gas ' . esc($money($gasCost)) . ' per KG)' : '' ?>.
</div>

<div id="lossReport">
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="card card-body border-danger"><div class="text-muted">Gas lost</div><h3 class="mb-0"><?= number_format($totals['gas_kg'], 2) ?> KG</h3></div></div>
  <div class="col-md-4"><div class="card card-body border-danger"><div class="text-muted">Cylinders lost</div><h3 class="mb-0"><?= (int) $totals['cylinders'] ?></h3></div></div>
  <div class="col-md-4"><div class="card card-body border-danger"><div class="text-muted">Estimated value</div><h3 class="mb-0"><?= esc($money($totals['value'])) ?></h3><div class="small text-muted"><?= (int) $totals['count'] ?> loss entries</div></div></div>
</div>

<?php if ($rows): ?>
<div class="row g-3 mb-3">
  <?php foreach (['Loss by cause' => $byCause, 'Loss by cylinder type' => $byType] as $heading => $group): ?>
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <h5 class="mb-2"><?= esc($heading) ?></h5>
    <table class="table table-sm mb-0"><thead><tr><th></th><th class="text-end">Entries</th><th class="text-end">Gas KG</th><th class="text-end">Cylinders</th><th class="text-end">Value</th></tr></thead><tbody>
    <?php foreach ($group as $label => $g): ?>
      <tr><td><?= esc($label) ?></td><td class="text-end"><?= (int) $g['count'] ?></td><td class="text-end"><?= number_format($g['gas_kg'], 2) ?></td><td class="text-end"><?= (int) $g['cylinders'] ?></td><td class="text-end"><?= esc($money($g['value'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
  </div></div></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="card"><div class="card-body">
  <h5 class="mb-2">Loss details</h5>
  <div class="table-responsive"><table class="table table-sm table-hover mb-0 loss-table" id="lossTable">
    <thead class="table-light"><tr><th>#</th><th>Date / Time</th><th>Cause</th><th>Reference</th><th>Cylinder Type</th><th>Cylinder(s)</th><th class="text-end">Gas KG lost</th><th class="text-end">Cylinders lost</th><th class="text-end">Est. value</th><th>Reason</th><th>By</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $i => $r): ?>
      <tr>
        <td class="text-muted"><?= $i + 1 ?></td>
        <td class="nw"><?= esc(date('d-M-Y H:i', strtotime($r['date']))) ?></td>
        <td><?= esc($r['cause']) ?></td>
        <td class="nw"><?= esc($r['reference']) ?></td>
        <td class="nw"><?= esc($r['type']) ?></td>
        <td class="loss-units"><?= esc($r['units']) ?></td>
        <td class="text-end"><?= number_format($r['gas_kg'], 2) ?></td>
        <td class="text-end"><?= (int) $r['cylinders'] ?></td>
        <td class="text-end nw"><?= esc($money($r['value'])) ?></td>
        <td><?= esc($r['reason']) ?></td>
        <td class="nw small"><?= esc($r['user']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="11" class="text-center text-muted py-4">No stock loss in this period.</td></tr><?php endif; ?>
    </tbody>
    <?php if ($rows): ?>
    <tfoot><tr class="fw-bold table-light"><td colspan="6">Total</td><td class="text-end"><?= number_format($totals['gas_kg'], 2) ?></td><td class="text-end"><?= (int) $totals['cylinders'] ?></td><td class="text-end nw"><?= esc($money($totals['value'])) ?></td><td colspan="2"></td></tr></tfoot>
    <?php endif; ?>
  </table></div>
</div></div>
</div>

<script>
(() => {
  const meta = <?= json_encode(['branch' => $branch['name'], 'period' => $period], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const text = el => (el ? el.innerText : '').replace(/\s+/g, ' ').trim();
  const csvCell = v => /[",\r\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v;
  document.getElementById('lossExportExcel').onclick = () => {
    const lines = [['Stock Loss History', meta.branch, meta.period].map(csvCell).join(','), ''];
    const table = document.getElementById('lossTable');
    lines.push([...table.querySelectorAll('thead th')].map(th => csvCell(text(th))).join(','));
    table.querySelectorAll('tbody tr, tfoot tr').forEach(tr => {
      if (tr.children.length < 11 && !tr.closest('tfoot')) return;
      const cells = [];
      [...tr.children].forEach(td => { const span = Number(td.getAttribute('colspan') || 1); cells.push(text(td).replace(/^Rs\. /, '').replace(/,/g, '')); for (let k = 1; k < span; k++) cells.push(''); });
      lines.push(cells.map(csvCell).join(','));
    });
    const blob = new Blob(['﻿' + lines.join('\r\n')], {type: 'text/csv;charset=utf-8;'});
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'stock-loss-' + meta.branch.replace(/[^A-Za-z0-9]+/g, '-') + '-' + <?= json_encode($from . '_' . $to) ?> + '.csv';
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
  };
  document.getElementById('lossExportPdf').onclick = () => {
    const w = window.open('', '_blank');
    w.document.write('<!doctype html><html><head><meta charset="utf-8"><title>Stock Loss History</title><style>@page{size:A4 landscape;margin:8mm}body{font-family:Arial,sans-serif;font-size:9px;color:#111}h2{margin:0 0 2px;font-size:15px}h3{margin:2px 0;font-size:14px}h5{font-size:12px;margin:6px 0}.sub{margin:0 0 8px;color:#555}table{width:100%;border-collapse:collapse;margin-bottom:8px}th,td{border:1px solid #cfd6dd;padding:3px 4px;text-align:left;vertical-align:top}.text-end{text-align:right}thead th{background:#e8eef4;-webkit-print-color-adjust:exact;print-color-adjust:exact}tfoot td,.fw-bold{font-weight:700}.row{display:flex;gap:10px;margin-bottom:6px}.row>div{flex:1}.card{border:1px solid #cfd6dd;padding:6px}.text-muted,.small{color:#666}</style></head><body><h2>Stock Loss History</h2><p class="sub">' + esc(meta.branch) + ' &middot; ' + esc(meta.period) + ' &middot; Printed ' + new Date().toLocaleString() + '</p>' + document.getElementById('lossReport').innerHTML + '</body></html>');
    w.document.close(); w.focus(); setTimeout(() => w.print(), 300);
  };
})();
</script>
<?= $this->endSection() ?>
