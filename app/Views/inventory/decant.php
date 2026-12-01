<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php
$kg = static fn($v) => number_format((float) $v, 3);
$hasSource = (bool) array_filter($types, static fn($t) => $t['sources']);
$hasTarget = (bool) array_filter($types, static fn($t) => $t['targets']);
?>
<style>
    .dc-row { border: 1px solid var(--bs-border-color); border-radius: .5rem; padding: .6rem; margin-bottom: .5rem; background: var(--bs-body-bg); }
    .dc-units { max-height: 170px; overflow: auto; }
    .dc-units label { font-size: .8rem; }
    #dcPreview table td, #dcPreview table th { font-size: .85rem; }
</style>
<div class="mb-3">
    <h4 class="mb-1">Gas Decanting</h4>
    <div class="text-muted small">Move gas from filled cylinders into empty or part-filled cylinders by type and count, and record the gas lost. <?= esc(\App\Services\AsOfStock::label()) ?></div>
</div>

<?php if (!$hasSource || !$hasTarget): ?>
    <div class="alert alert-info"><?= !$hasSource ? 'There is no filled cylinder in this branch\'s stock to take gas from.' : 'There is no empty or part-filled cylinder in this branch\'s stock to fill.' ?></div>
<?php else: ?>
<form method="post" action="<?= site_url('inventory/decant/save') ?>" id="decantForm" autocomplete="off">
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header"><strong>1. Take gas from</strong><div class="small text-muted">Gas is taken in row order, part-filled cylinders first. Cylinders not needed are left untouched.</div></div>
                <div class="card-body">
                    <div id="dcSources"></div>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="dcAddSource"><i class="bi bi-plus-lg me-1"></i>Add source type</button>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header"><strong>2. Put gas into</strong><div class="small text-muted">Part-filled cylinders are topped up first, then empty ones.</div></div>
                <div class="card-body">
                    <div id="dcTargets"></div>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="dcAddTarget"><i class="bi bi-plus-lg me-1"></i>Add target type</button>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header"><strong>3. Gas lost</strong></div>
                <div class="card-body row g-2">
                    <div class="col-12">
                        <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="loss_mode" id="dcLossTotal" value="total" checked><label class="form-check-label" for="dcLossTotal">Total for this decanting</label></div>
                        <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="loss_mode" id="dcLossPer" value="per"><label class="form-check-label" for="dcLossPer">Per filled cylinder</label></div>
                    </div>
                    <div class="col-sm-4"><label class="form-label" for="dcLoss">KG lost</label><input type="number" class="form-control text-end" name="loss" id="dcLoss" min="0" step="0.001" value="0"></div>
                    <div class="col-sm-8"><label class="form-label" for="dcLossReason">Reason</label><input class="form-control" name="loss_reason" id="dcLossReason" maxlength="255" list="dcLossReasons" placeholder="Required when gas is lost">
                        <datalist id="dcLossReasons"><option value="Normal decanting loss"><option value="Leak during transfer"><option value="Vented to purge cylinder"></datalist></div>
                    <div class="col-12 small text-muted">The gas lost leaves stock and its cost is charged as a stock loss (wastage report). More than <?= esc((string) \App\Services\GasDecantService::LOSS_WARN_PERCENT) ?>% of the gas moved shows a warning.</div>
                    <div class="col-12"><label class="form-label" for="dcNotes">Notes</label><input name="notes" id="dcNotes" class="form-control" maxlength="500" placeholder="e.g. 5 × 15 kg for customer Ali"></div>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card shadow-sm h-100">
                <div class="card-header"><strong>4. Check</strong></div>
                <div class="card-body" id="dcPreview"><div class="text-muted small">Choose the cylinders to see what will happen.</div></div>
            </div>
        </div>
    </div>
    <div class="d-flex justify-content-end mt-3">
        <button class="btn btn-primary" type="submit" id="decantSave" disabled><i class="bi bi-arrow-down-up me-1"></i>Save Decanting</button>
    </div>
</form>
<?php endif; ?>

<div class="card shadow-sm mt-4">
    <div class="card-header"><strong>Recent decanting</strong></div>
    <div class="card-body table-responsive">
        <table class="table table-sm align-middle mb-0" id="dcRecent">
            <thead><tr><th>No.</th><th>Date</th><th>From</th><th>Into</th><th class="text-end">KG moved</th><th class="text-end">KG lost</th><th>By</th><th>Notes</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($recent as $r): $void = $r['status'] === 'voided'; ?>
                <tr class="<?= $void ? 'text-muted' : '' ?>" data-no="<?= esc($r['decant_no'], 'attr') ?>">
                    <td class="fw-semibold"><?= esc($r['decant_no']) ?><?= $void ? ' <span class="badge text-bg-secondary">Voided</span>' : '' ?></td>
                    <td class="small"><?= esc(date('d M Y H:i', strtotime($r['created_at']))) ?></td>
                    <td class="small"><?php foreach ($r['sources'] as $s): ?><div><?= esc($s['unit_code']) ?>: −<?= $kg($s['kg']) ?> → <?= $kg($s['after_kg']) ?></div><?php endforeach; ?></td>
                    <td class="small"><?php foreach ($r['items'] as $it): ?><div><?= esc($it['unit_code']) ?>: +<?= $kg($it['kg']) ?> → <?= $kg($it['after_kg']) ?></div><?php endforeach; ?></td>
                    <td class="text-end"><?= $kg($r['total_kg']) ?></td>
                    <td class="text-end"><?= $kg($r['loss_kg'] ?? 0) ?><?php if (!empty($r['loss_reason'])): ?><div class="small text-muted"><?= esc($r['loss_reason']) ?></div><?php endif; ?></td>
                    <td class="small"><?= esc($r['created_by_name'] ?? '') ?></td>
                    <td class="small"><?= esc($r['notes'] ?? '') ?><?php if ($void): ?><div class="text-danger">Voided <?= esc(date('d M Y H:i', strtotime((string) $r['voided_at']))) ?> by <?= esc($r['voided_by_name'] ?? '') ?>: <?= esc($r['void_reason'] ?? '') ?></div><?php endif; ?></td>
                    <td class="text-end"><?php if ($r['voidable']): ?><button type="button" class="btn btn-sm btn-outline-danger dc-void-btn" data-id="<?= (int) $r['id'] ?>" data-no="<?= esc($r['decant_no'], 'attr') ?>">Void</button><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$recent): ?><tr><td colspan="9" class="text-muted text-center py-3">No decanting yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="dcVoidModal" tabindex="-1" aria-labelledby="dcVoidTitle" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content">
        <form method="post" id="dcVoidForm">
            <?= csrf_field() ?>
            <div class="modal-header"><h5 class="modal-title" id="dcVoidTitle">Void decanting</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <p class="small">The cylinders and their gas go back as they were before this decanting, and the gas lost is returned to stock.</p>
                <label class="form-label" for="dcVoidReason">Reason</label>
                <input name="reason" id="dcVoidReason" class="form-control" maxlength="255" required>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button><button class="btn btn-danger" type="submit" id="dcVoidConfirm">Void Decanting</button></div>
        </form>
    </div></div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const voidModal = document.getElementById('dcVoidModal');
    document.querySelectorAll('.dc-void-btn').forEach(b => b.addEventListener('click', () => {
        document.getElementById('dcVoidForm').action = <?= json_encode(site_url('inventory/decant/void/')) ?> + b.dataset.id;
        document.getElementById('dcVoidTitle').textContent = 'Void decanting ' + b.dataset.no;
        document.getElementById('dcVoidReason').value = '';
        bootstrap.Modal.getOrCreateInstance(voidModal).show();
    }));

    const form = document.getElementById('decantForm');
    if (!form) return;
    const TYPES = <?= json_encode($types) ?>;
    const PREVIEW = <?= json_encode(site_url('inventory/decant/preview')) ?>;
    const f3 = v => Number(v || 0).toFixed(3);
    const esc = s => String(s).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
    let seq = 0;

    const addRow = (side) => {
        const i = seq++, src = side === 'src';
        const opts = TYPES.filter(t => src ? t.sources.length : t.targets.length).map(t => {
            const info = src ? `${t.sources.length} filled · ${f3(t.gas)} KG` : `${t.empty} empty · ${t.part} part-filled`;
            return `<option value="${t.id}">${esc(t.code)} ${esc(t.name)} (${t.capacity} kg) — ${info}</option>`;
        }).join('');
        const row = document.createElement('div');
        row.className = 'dc-row'; row.dataset.side = side;
        row.innerHTML = `
            <div class="row g-2 align-items-end">
                <div class="col-sm-7"><label class="form-label small mb-1">Cylinder type</label><select class="form-select form-select-sm dc-type" name="${side}[${i}][type]"><option value="">Select type</option>${opts}</select></div>
                <div class="col-sm-3"><label class="form-label small mb-1">How many</label><input type="number" class="form-control form-control-sm text-end dc-qty" name="${side}[${i}][qty]" min="0" step="1" value=""></div>
                <div class="col-sm-2 text-end"><button type="button" class="btn btn-sm btn-outline-secondary dc-remove" title="Remove row"><i class="bi bi-x-lg"></i></button></div>
                ${src ? '' : `<div class="col-12 d-flex gap-2 align-items-center flex-wrap">
                    <div class="form-check form-check-inline mb-0"><input class="form-check-input dc-fill" type="radio" name="${side}[${i}][fill]" id="dcFull${i}" value="full" checked><label class="form-check-label small" for="dcFull${i}">Fill each to full</label></div>
                    <div class="form-check form-check-inline mb-0"><input class="form-check-input dc-fill" type="radio" name="${side}[${i}][fill]" id="dcKg${i}" value="kg"><label class="form-check-label small" for="dcKg${i}">KG each</label></div>
                    <input type="number" class="form-control form-control-sm text-end dc-kg" name="${side}[${i}][kg]" min="0" step="0.001" style="width:110px" disabled></div>`}
                <div class="col-12"><a href="#" class="small dc-exact-toggle">Choose exact cylinders</a><div class="dc-units d-none mt-1 d-flex flex-wrap gap-1"></div></div>
            </div>`;
        document.getElementById(src ? 'dcSources' : 'dcTargets').appendChild(row);
        const type = row.querySelector('.dc-type'), qty = row.querySelector('.dc-qty'), units = row.querySelector('.dc-units');
        const fillUnits = () => {
            const t = TYPES.find(x => String(x.id) === type.value);
            const list = t ? (src ? t.sources : t.targets) : [];
            units.innerHTML = list.map(u => `<label class="border rounded px-2 py-1 bg-white"><input type="checkbox" class="form-check-input me-1 dc-unit" name="${side}[${i}][units][]" value="${u.id}">${esc(u.code)} · ${src ? f3(u.gas) + ' KG' : 'room ' + f3(u.room)}</label>`).join('') || '<span class="small text-muted">None</span>';
            qty.readOnly = false;
        };
        type.addEventListener('change', () => { fillUnits(); if (!qty.value) qty.value = 1; schedule(); });
        row.querySelector('.dc-exact-toggle').addEventListener('click', e => { e.preventDefault(); units.classList.toggle('d-none'); });
        units.addEventListener('change', () => {
            const n = units.querySelectorAll('.dc-unit:checked').length;
            qty.readOnly = n > 0; if (n > 0) qty.value = n;
            schedule();
        });
        row.querySelectorAll('.dc-fill').forEach(r => r.addEventListener('change', () => { row.querySelector('.dc-kg').disabled = !row.querySelector('input.dc-fill[value="kg"]').checked; schedule(); }));
        row.querySelector('.dc-remove').addEventListener('click', () => { row.remove(); schedule(); });
        return row;
    };

    let timer = null, lastOk = false;
    const save = document.getElementById('decantSave');
    const render = (p) => {
        const box = document.getElementById('dcPreview');
        lastOk = !!p.ok;
        save.disabled = !lastOk;
        const line = (r, sign) => `<tr><td>${esc(r.code)}</td><td>${esc(r.type)}</td><td class="text-end">${f3(r.before)}</td><td class="text-end">${sign}${f3(r.kg)}</td><td class="text-end">${f3(r.after)}${r.after <= 0.0005 && sign === '−' ? ' <span class="badge text-bg-light">empty</span>' : ''}</td></tr>`;
        const used = (p.sources || []).filter(s => s.kg > 0.0005);
        let html = '';
        (p.errors || []).forEach(e => html += `<div class="alert alert-danger py-2 mb-2 dc-error">${esc(e)}</div>`);
        (p.warnings || []).forEach(w => html += `<div class="alert alert-warning py-2 mb-2 dc-warning">${esc(w)}</div>`);
        if ((p.targets || []).length) {
            html += `<div class="fw-semibold mb-2" id="dcBalance">Sources give ${f3(p.given)} KG = ${f3(p.into)} into cylinders + ${f3(p.loss)} lost</div>`;
            html += `<div class="small text-muted mb-1">Gas stock changes by −${f3(p.loss)} KG (the loss only).</div>`;
            html += `<table class="table table-sm mb-2"><thead><tr><th>From</th><th>Type</th><th class="text-end">Before</th><th class="text-end">Gives</th><th class="text-end">After</th></tr></thead><tbody>${used.map(s => line(s, '−')).join('')}</tbody></table>`;
            html += `<table class="table table-sm mb-0"><thead><tr><th>Into</th><th>Type</th><th class="text-end">Before</th><th class="text-end">Gets</th><th class="text-end">After</th></tr></thead><tbody>${p.targets.map(t => line(t, '+')).join('')}</tbody></table>`;
        }
        box.innerHTML = html || '<div class="text-muted small">Choose the cylinders to see what will happen.</div>';
    };
    let reqNo = 0;
    const refresh = () => {
        const data = new FormData(form); data.delete('<?= csrf_token() ?>'); data.delete('notes');
        // Only the latest request may update the panel: an older reply can arrive after a newer one.
        const n = ++reqNo;
        fetch(PREVIEW + '?' + new URLSearchParams(data).toString(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => r.json()).then(p => { if (n === reqNo) render(p); })
            .catch(() => { if (n === reqNo) { lastOk = false; save.disabled = true; } });
    };
    const schedule = () => { save.disabled = true; clearTimeout(timer); timer = setTimeout(refresh, 250); };
    window.lpgDecantRefresh = refresh;

    document.getElementById('dcAddSource').addEventListener('click', () => addRow('src'));
    document.getElementById('dcAddTarget').addEventListener('click', () => addRow('tgt'));
    form.addEventListener('input', e => { if (!e.target.closest('#dcNotes')) schedule(); });
    form.addEventListener('change', e => { if (e.target.name === 'loss_mode') schedule(); });
    addRow('src'); addRow('tgt');
    form.addEventListener('submit', e => {
        if (!lastOk) { e.preventDefault(); return; }
        const t = document.getElementById('dcBalance');
        if (!confirm('Save this decanting?\n' + (t ? t.textContent : ''))) e.preventDefault();
    });
});
</script>
<?= $this->endSection() ?>
