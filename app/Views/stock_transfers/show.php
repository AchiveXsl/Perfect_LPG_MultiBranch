<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php
$status = [
    'in_transit' => '<span class="badge text-bg-warning">In transit</span>',
    'received' => '<span class="badge text-bg-success">Received</span>',
    'cancelled' => '<span class="badge text-bg-secondary">Cancelled</span>',
][$t['status']] ?? esc($t['status']);
$itemStatus = static fn(string $s): string => [
    'pending' => '<span class="badge text-bg-warning">On the way</span>',
    'received' => '<span class="badge text-bg-success">Received</span>',
    'missing' => '<span class="badge text-bg-danger">Missing — back at sender</span>',
    'returned' => '<span class="badge text-bg-secondary">Returned to sender</span>',
    'written_off' => '<span class="badge text-bg-dark">Written off at receiver</span>',
][$s] ?? esc($s);
$fmtAt = static fn(?string $at): string => $at ? date('d M Y H:i', strtotime($at)) : '—';
$reopened = !empty($t['reopened_at']);
$pendingCount = count(array_filter($t['items'], static fn($i) => $i['receive_status'] === 'pending'));
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h4 class="mb-1">Transfer <?= esc($t['transfer_no']) ?> <?= $status ?></h4>
        <div class="text-muted"><?= esc($t['from_name']) ?> <i class="bi bi-arrow-right"></i> <?= esc($t['to_name']) ?></div>
    </div>
    <a class="btn btn-outline-secondary" href="<?= site_url('stock-transfers') ?>"><i class="bi bi-arrow-left me-1"></i>Transfers</a>
</div>

<?php if ($reopened): ?>
<div class="alert alert-info" id="transferReopened"><i class="bi bi-arrow-counterclockwise me-1"></i><?= esc($t['reopen_note'] ?? 'Reopened by a branch data refresh.') ?>
    The cylinders are in transit again: <?= esc($t['to_name']) ?> can receive them, or <?= esc($t['from_name']) ?> can cancel the transfer.
    A cylinder not ticked on the new receipt is written off at <?= esc($t['to_name']) ?> (it does not go back to <?= esc($t['from_name']) ?>).</div>
<?php endif; ?>
<div class="row g-3 mb-3">
    <div class="col-md-4"><div class="card h-100"><div class="card-body"><div class="small text-muted">Dispatched</div><div class="fw-semibold"><?= esc($fmtAt($t['dispatched_at'])) ?></div><div class="small"><?= esc($t['dispatched_by_name'] ?? '') ?></div><?php if ($t['notes']): ?><div class="small text-muted mt-1"><?= esc($t['notes']) ?></div><?php endif; ?></div></div></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-body"><div class="small text-muted">Received</div><div class="fw-semibold"><?= esc($fmtAt($t['received_at'])) ?></div><div class="small"><?= esc($t['received_by_name'] ?? '') ?></div><?php if ($t['receive_notes']): ?><div class="small text-muted mt-1"><?= esc($t['receive_notes']) ?></div><?php endif; ?></div></div></div>
    <div class="col-md-4"><div class="card h-100"><div class="card-body"><div class="small text-muted">Cancelled</div><div class="fw-semibold"><?= esc($fmtAt($t['cancelled_at'])) ?></div><div class="small"><?= esc($t['cancelled_by_name'] ?? '') ?></div><?php if ($t['cancel_reason']): ?><div class="small text-muted mt-1"><?= esc($t['cancel_reason']) ?></div><?php endif; ?></div></div></div>
</div>

<form method="post" action="<?= site_url('stock-transfers/receive/' . $t['id']) ?>" id="receiveForm">
    <?= csrf_field() ?>
    <div class="card shadow-sm mb-3">
        <div class="card-header">
            <strong>Cylinders</strong>
            <?php if ($canReceive): ?><div class="small text-muted">Untick any cylinder that did not arrive: <?= $reopened ? 'it is written off at ' . esc($t['to_name']) : 'it goes back to ' . esc($t['from_name']) . "'s stock" ?>. For filled cylinders, enter the gas actually found if it is less than what was sent.</div><?php endif; ?>
        </div>
        <div class="card-body table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><?php if ($canReceive): ?><th style="width:40px">Arrived</th><?php endif; ?><th>Cylinder</th><th>Type</th><th>Sent as</th><th class="text-end">Gas sent (KG)</th><th class="text-end" style="width:170px">Gas received (KG)</th><th>Status</th></tr></thead>
                <tbody>
                <?php $sentKg = 0.0; $recvKg = 0.0; foreach ($t['items'] as $it): $sentKg += (float) $it['sent_gas_weight_kg']; $recvKg += (float) ($it['received_gas_weight_kg'] ?? 0); $pending = $it['receive_status'] === 'pending'; ?>
                    <tr>
                        <?php if ($canReceive): ?><td><?php if ($pending): ?><input type="checkbox" class="form-check-input arrived" name="lines[<?= (int) $it['id'] ?>][received]" value="1" checked><?php endif; ?></td><?php endif; ?>
                        <td><?= esc($it['unit_code']) ?></td>
                        <td><?= esc($it['type_code'] . ' ' . $it['type_name']) ?></td>
                        <td><?= $it['sent_status'] === 'filled' ? 'Filled' : 'Empty' ?></td>
                        <td class="text-end"><?= $it['sent_status'] === 'filled' ? number_format((float) $it['sent_gas_weight_kg'], 3) : '—' ?></td>
                        <td class="text-end">
                            <?php if ($canReceive && $pending && $it['sent_status'] === 'filled'): ?>
                                <input type="number" class="form-control form-control-sm text-end gas-in" name="lines[<?= (int) $it['id'] ?>][gas]" min="0" max="<?= esc((string) $it['sent_gas_weight_kg'], 'attr') ?>" step="0.001" value="<?= esc((string) (float) $it['sent_gas_weight_kg'], 'attr') ?>">
                            <?php elseif ($it['received_gas_weight_kg'] !== null && $it['sent_status'] === 'filled'): ?>
                                <?= number_format((float) $it['received_gas_weight_kg'], 3) ?>
                                <?php $short = (float) $it['sent_gas_weight_kg'] - (float) $it['received_gas_weight_kg']; if ($it['receive_status'] === 'received' && $short > 0.0005): ?><div class="small text-danger">short <?= number_format($short, 3) ?></div><?php endif; ?>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td><?= $itemStatus($it['receive_status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr class="fw-semibold"><td colspan="<?= $canReceive ? 4 : 3 ?>"><?= count($t['items']) ?> cylinder(s)</td><td class="text-end"><?= number_format($sentKg, 3) ?></td><td class="text-end"><?= $t['status'] === 'received' ? number_format($recvKg, 3) : '' ?></td><td></td></tr></tfoot>
            </table>
        </div>
    </div>
    <?php if ($canReceive): ?>
    <div class="card shadow-sm mb-3"><div class="card-body row g-2 align-items-end">
        <?php $minReceive = max($earliestDate . 'T00:00', date('Y-m-d\TH:i', strtotime($t['dispatched_at'])));
        $maxReceive = \App\Services\BranchContext::latestLocal(); ?>
        <?php if ($minReceive > $maxReceive): /* the System Date is before the dispatch: nothing can be received yet */ ?>
        <div class="col-12"><div class="alert alert-warning mb-0" id="receiveTooEarly"><i class="bi bi-calendar-x me-1"></i>
            This transfer was dispatched on <strong><?= esc(date('d M Y H:i', strtotime($minReceive))) ?></strong>, after this branch's System Date
            (<?= esc(date('d M Y', strtotime(\App\Services\BranchContext::today()))) ?>). Cylinders cannot be received before they were sent.
            Change the System Date to <strong><?= esc(date('d M Y', strtotime($minReceive))) ?></strong> or later, then receive.</div></div>
        <?php endif; ?>
        <div class="col-md-3"><label class="form-label">Receive date</label><input type="datetime-local" name="receive_date" id="receiveDate" class="form-control" min="<?= esc($minReceive) ?>" max="<?= esc($maxReceive) ?>" value="<?= esc(max(\App\Services\BranchContext::nowLocal(), $minReceive)) ?>"><div class="form-text">Not before dispatch or <?= esc(date('d M Y', strtotime($earliestDate))) ?>.</div></div>
        <div class="col-md-5"><label class="form-label">Receiving notes</label><input name="receive_notes" class="form-control" maxlength="500"></div>
        <div class="col-md-4 text-end"><button class="btn btn-success" type="submit"<?= $minReceive > $maxReceive ? ' disabled' : '' ?>><i class="bi bi-box-arrow-in-down me-1"></i>Confirm Receipt</button></div>
    </div></div>
    <?php endif; ?>
</form>

<?php if ($canCancel): ?>
<?php
// A cancelled transfer never happened: the cylinders count as back from the dispatch time (default).
// A later date is allowed if they really came back later, up to the end of the System Date.
$minCancel = date('Y-m-d\TH:i', strtotime($t['dispatched_at']));
$maxCancel = max(\App\Services\BranchContext::latestLocal(), $minCancel);
?>
<div class="card shadow-sm border-danger-subtle">
    <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="small text-muted">Only possible until <?= esc($t['to_name']) ?> receives it.</div>
        <button class="btn btn-outline-danger" type="button" id="cancelTransferBtn" data-bs-toggle="modal" data-bs-target="#cancelTransferModal"><i class="bi bi-x-circle me-1"></i>Cancel Transfer</button>
    </div>
</div>
<div class="modal fade" id="cancelTransferModal" tabindex="-1" aria-labelledby="cancelTransferTitle" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content">
        <form method="post" action="<?= site_url('stock-transfers/cancel/' . $t['id']) ?>" id="cancelTransferForm">
            <?= csrf_field() ?>
            <div class="modal-header"><h5 class="modal-title" id="cancelTransferTitle">Cancel transfer <?= esc($t['transfer_no']) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <p class="small">All <?= $pendingCount ?> cylinder(s) still in transit go back to <?= esc($t['from_name']) ?>'s stock.</p>
                <label class="form-label" for="cancelDate">Back in stock from</label>
                <input type="datetime-local" name="cancel_date" id="cancelDate" class="form-control" min="<?= esc($minCancel) ?>" max="<?= esc($maxCancel) ?>" value="<?= esc($minCancel) ?>" required>
                <div class="form-text mb-3">Default: the dispatch time (<?= esc(date('d M Y H:i', strtotime($t['dispatched_at']))) ?>), as if the transfer never happened. Change it only if the cylinders came back later.</div>
                <label class="form-label" for="cancelReason">Reason</label>
                <input name="reason" id="cancelReason" class="form-control" maxlength="255" required>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button><button class="btn btn-danger" type="submit" id="cancelTransferConfirm"><i class="bi bi-x-circle me-1"></i>Cancel Transfer</button></div>
        </form>
    </div></div>
</div>
<?php endif; ?>

<?php if ($canReceive): ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('#receiveForm tr').forEach(row => {
        const box = row.querySelector('.arrived'), gas = row.querySelector('.gas-in');
        if (box && gas) box.addEventListener('change', () => { gas.disabled = !box.checked; });
    });
    document.getElementById('receiveForm').addEventListener('submit', e => {
        const missing = document.querySelectorAll('#receiveForm .arrived:not(:checked)').length;
        const msg = missing ? missing + (<?= $reopened ? 'true' : 'false' ?> ? ' cylinder(s) are not ticked and will be written off at this branch. Continue?' : ' cylinder(s) are not ticked and will be returned to the sending branch as missing. Continue?') : 'Confirm that all cylinders arrived?';
        if (!confirm(msg)) e.preventDefault();
    });
});
</script>
<?php endif; ?>
<?= $this->endSection() ?>
