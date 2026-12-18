<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<?php $purchaseReceiptUrl = (string) (session()->getFlashdata('receipt_url') ?? ''); ?>
<style>
#purchaseReceiptOverlay{position:fixed;inset:0;z-index:2000;display:none;align-items:center;justify-content:center;background:rgba(15,23,42,.55);padding:1rem}
#purchaseReceiptOverlay.is-visible{display:flex}
#purchaseReceiptDialog{background:#fff;border-radius:.75rem;width:min(420px,100%);height:min(720px,100%);display:flex;flex-direction:column;overflow:hidden;box-shadow:0 20px 50px rgba(0,0,0,.3)}
#purchaseReceiptDialog .hd{display:flex;justify-content:space-between;align-items:center;padding:.6rem .9rem;border-bottom:1px solid #e5e7eb;font-weight:600}
#purchaseReceiptFrame{flex:1;border:0;width:100%}
</style>
<div id="purchaseReceiptOverlay" aria-hidden="true">
    <div id="purchaseReceiptDialog" role="dialog" aria-modal="true" aria-label="Purchase Receipt">
        <div class="hd"><span>Purchase Receipt</span><button type="button" class="btn btn-sm btn-outline-secondary" id="purchaseReceiptClose">Close</button></div>
        <iframe id="purchaseReceiptFrame" title="Purchase receipt"></iframe>
    </div>
</div>
<script>
window.openPurchaseReceipt = function (url) {
    document.getElementById('purchaseReceiptFrame').src = url;
    document.getElementById('purchaseReceiptOverlay').classList.add('is-visible');
};
document.addEventListener('DOMContentLoaded', function () {
    var overlay = document.getElementById('purchaseReceiptOverlay');
    var close = function () { overlay.classList.remove('is-visible'); };
    document.getElementById('purchaseReceiptClose').onclick = close;
    overlay.addEventListener('click', function (e) { if (e.target === overlay) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    <?php if ($purchaseReceiptUrl !== ''): ?>window.openPurchaseReceipt(<?= json_encode($purchaseReceiptUrl) ?>);<?php endif; ?>
});
</script>

<style>
.purchase-page .card-header { background:#fff; }
.purchase-page .stock-table th,
.purchase-page .stock-table td { vertical-align:middle; }
.purchase-page .stock-table th { white-space:nowrap; font-size:.86rem; font-weight:600; color:#5f6b76; }
.purchase-page .stock-table .form-control,
.purchase-page .stock-table .form-select { min-width:0; }
.purchase-page .stock-table .lineTotal {
    display:flex;
    align-items:center;
    justify-content:flex-end;
    min-height:38px;
    font-weight:600;
    white-space:nowrap;
}
.purchase-page .summary-card { border:1px solid #dee2e6; border-radius:.5rem; }
.purchase-page .summary-row { display:flex; justify-content:space-between; gap:1rem; padding:.6rem 0; }
.purchase-page .summary-row + .summary-row { border-top:1px solid #e9ecef; }
.purchase-page .summary-total { font-size:1.05rem; }
.purchase-page .summary-balance {
    margin-top:.35rem;
    padding-top:.75rem;
    border-top:2px solid #adb5bd;
    font-size:1.15rem;
}
.purchase-page .purchase-tabs { margin-bottom: 1rem; }
.purchase-page .history-table th,
.purchase-page .history-table td { vertical-align: middle; }
.purchase-page .history-table th { white-space: nowrap; font-size: .86rem; font-weight: 600; color: #5f6b76; }
.purchase-page .payment-row {
    border:1px solid #e9ecef;
    border-radius:.5rem;
    padding:.75rem;
    background:#fafbfc;
}
.purchase-page .history-details-table th {
    white-space:nowrap;
    font-size:.82rem;
    color:#5f6b76;
}
.purchase-page .history-details-table td { vertical-align:middle; }
.purchase-page .purchase-detail-summary {
    background:#f8f9fa;
    border:1px solid #e9ecef;
    border-radius:.5rem;
}
@media (max-width: 991.98px) {
    .purchase-page .stock-table { min-width:920px; }
}
</style>

<div class="purchase-page">
    <?php /* Flash success/error messages are rendered once by layouts/app.php. */ ?>
    <ul class="nav nav-tabs purchase-tabs" role="tablist">
        <li class="nav-item" role="presentation">
            <a class="nav-link <?= ($activeTab ?? 'new') === 'new' ? 'active' : '' ?>" href="#new-purchase" data-bs-toggle="tab" role="tab" aria-controls="new-purchase" aria-selected="<?= ($activeTab ?? 'new') === 'new' ? 'true' : 'false' ?>">
                <i class="bi bi-plus-circle me-1"></i>New Purchase
            </a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link <?= ($activeTab ?? 'new') === 'history' ? 'active' : '' ?>" href="#purchase-history" data-bs-toggle="tab" role="tab" aria-controls="purchase-history" aria-selected="<?= ($activeTab ?? 'new') === 'history' ? 'true' : 'false' ?>">
                <i class="bi bi-clock-history me-1"></i>Purchase History
            </a>
        </li>
    </ul>

    <div class="tab-content">
        <div class="tab-pane fade <?= ($activeTab ?? 'new') === 'new' ? 'show active' : '' ?>" id="new-purchase" role="tabpanel">
    <form method="post" action="<?= site_url('purchases/save') ?>" id="purchaseForm">
        <?= csrf_field() ?>
        <input type="hidden" name="lines_json" id="lines_json">
        <input type="hidden" name="payments_json" id="payments_json">

        <div class="card shadow-sm mb-3">
            <div class="card-header py-3">
                <div class="fw-semibold">Supplier &amp; Purchase Details</div>
            </div>
            <div class="card-body">
                <div class="row g-2 align-items-end">
                    <div class="col-lg-3">
                        <label class="form-label fw-semibold">Supplier / Company</label>
                        <select name="supplier_id" id="supplier_id" class="form-select" required>
                            <option value="">Select supplier</option>
                            <?php foreach ($suppliers as $s): ?>
                                <option value="<?= $s['id'] ?>"><?= esc($s['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div id="supplierCreditInfo" class="small fw-semibold text-danger mt-1" style="display:none"></div>
                    </div>
                    <div class="col-lg-3">
                        <label class="form-label fw-semibold">Plant</label>
                        <div class="input-group">
                            <select name="plant_id" id="plant_id" class="form-select">
                                <option value="">Select plant</option>
                            </select>
                            <button type="button" class="btn btn-outline-primary" id="addPlant" title="Add a plant for this supplier"><i class="bi bi-plus-lg"></i></button>
                        </div>
                    </div>
                    <div class="col-lg-3">
                        <label class="form-label fw-semibold">Previous Payable</label>
                        <div class="form-control bg-light fw-semibold text-end" id="previousPayable">Rs. 0.00</div>
                    </div>
                    <div class="col-lg-3">
                        <label class="form-label fw-semibold">Discount</label>
                        <input name="discount_amount" id="discount" class="form-control text-end" type="number" step=".01" min="0" value="0">
                    </div>
                    <div class="col-lg-3">
                        <label class="form-label fw-semibold">Purchase Date &amp; Time</label>
                        <input name="transaction_at" id="purchaseDate" type="datetime-local" class="form-control" required
                            value="<?= esc(old('transaction_at') ?: \App\Services\BranchContext::nowLocal(), 'attr') ?>" max="<?= \App\Services\BranchContext::today().'T23:59' ?>">
                    </div>
                    <div class="col-lg-9 d-none" id="purchaseBackdateBox">
                        <label class="form-label fw-semibold">Reason for back-dating <span class="text-danger">*</span></label>
                        <input name="backdate_reason" id="purchaseBackdateReason" class="form-control" maxlength="255"
                            value="<?= esc(old('backdate_reason') ?? '', 'attr') ?>" placeholder="Why is this purchase dated earlier than today?">
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-header d-flex justify-content-between align-items-center py-3">
                <div>
                    <div class="fw-semibold">Stock Received</div>
                    <div class="small text-muted">Add each stock item received from the supplier.</div>
                </div>
                <button type="button" class="btn btn-outline-primary btn-sm" id="add">
                    <i class="bi bi-plus-lg me-1"></i>Add Stock Line
                </button>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-borderless mb-0 stock-table">
                        <thead class="border-bottom">
                            <tr>
                                <th class="ps-3" style="width:15%">Stock Type</th>
                                <th style="width:14%">Cylinder Type</th>
                                <th style="width:14%" title="Branch whose stock receives this line">Receive at</th>
                                <th class="text-end" style="width:9%">Empty Available</th>
                                <th class="text-end" style="width:10%">Quantity</th>
                                <th class="text-end" style="width:16%">Actual Gas / Cylinder (KG)</th>
                                <th class="text-end" style="width:15%">Cylinder Rate</th>
                                <th class="text-end" style="width:18%">Line Amount</th>
                                <th class="text-center pe-3" style="width:5%"></th>
                            </tr>
                        </thead>
                        <tbody id="lines"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header py-3">
                <div class="fw-semibold">Supplier Settlement</div>
                <div class="small text-muted mt-1">
                    Payment is optional. Leave it as “No Payment” for a full credit purchase, or enter the amount paid now.
                </div>
            </div>

            <div class="card-body">
                <div class="row g-4 mt-2">
                    <div class="col-lg-7">
                        <label class="form-label fw-semibold">Purchase Notes</label>
                        <textarea name="notes" class="form-control" rows="5" placeholder="Optional purchase or supplier notes"></textarea>

                        <div class="alert alert-info mt-3 mb-0">
                            <div class="fw-semibold mb-1">Accounting treatment</div>
                            <div class="small">
                                Stock is received immediately. The unpaid portion becomes supplier account payable.
                                Any payment entered here reduces the supplier balance.
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-5">
                        <div class="summary-card p-3 bg-light">
                            <div class="small text-muted mb-2">Supplier Account Summary</div>

                            <div class="summary-row">
                                <span>Previous Payable</span>
                                <strong>Rs. <span id="summaryPrevious">0.00</span></strong>
                            </div>

                            <div class="summary-row">
                                <span>Current Purchase</span>
                                <strong>Rs. <span id="summaryCurrent">0.00</span></strong>
                            </div>

                            <div class="summary-row summary-total">
                                <span class="fw-semibold">Total Payable</span>
                                <strong>Rs. <span id="summaryTotalPayable">0.00</span></strong>
                            </div>

                            <div class="summary-row align-items-center">
                                <span class="fw-semibold">Payment Type</span>
                                <select id="paymentType" class="form-select form-select-sm" style="max-width:180px">
                                    <option value="">No Payment</option>
                                    <?= \App\Services\PaymentModes::options() ?>
                                </select>
                            </div>

                            <div class="summary-row align-items-center">
                                <span class="fw-semibold">Amount Paid</span>
                                <div class="input-group input-group-sm" style="max-width:180px">
                                    <span class="input-group-text">Rs.</span>
                                    <input id="amountPaid" class="form-control text-end" type="number" min="0" step=".01" value="0" placeholder="0.00">
                                </div>
                            </div>

                            <div class="summary-balance d-flex justify-content-between align-items-center">
                                <span class="fw-bold">Balance Payable</span>
                                <strong>Rs. <span id="summaryBalance">0.00</span></strong>
                            </div>
                        </div>
                    </div>
                </div>

                <button class="btn btn-primary w-100 mt-4" id="postPurchase" type="submit">
                    <i class="bi bi-check2-circle me-1"></i>Post Purchase
                </button>
            </div>
        </div>
    </form>
        </div>

        <div class="tab-pane fade <?= ($activeTab ?? 'new') === 'history' ? 'show active' : '' ?>" id="purchase-history" role="tabpanel">
            <div class="card shadow-sm">
                <div class="card-header py-3">
                    <div class="fw-semibold">Purchase History</div>
                    <div class="small text-muted">View purchases posted for the selected date range.</div>
                </div>
                <div class="card-body">
                    <form method="get" action="<?= site_url('purchases') ?>" class="row g-3 align-items-end mb-4">
                        <input type="hidden" name="tab" value="history">
                        <div class="col-md-4 col-lg-3">
                            <label class="form-label fw-semibold">From Date</label>
                            <input type="date" name="from_date" class="form-control" value="<?= esc($fromDate ?? \App\Services\BranchContext::today()) ?>" required>
                        </div>
                        <div class="col-md-4 col-lg-3">
                            <label class="form-label fw-semibold">To Date</label>
                            <input type="date" name="to_date" class="form-control" value="<?= esc($toDate ?? \App\Services\BranchContext::today()) ?>" required>
                        </div>
                        <div class="col-md-4 col-lg-3">
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="bi bi-search me-1"></i>Search History
                            </button>
                        </div>
                        <div class="col-md-12 col-lg-3 d-flex gap-2">
                            <button type="button" class="btn btn-sm btn-outline-success" id="purchaseHistoryExport">Export CSV</button>
                            <button type="button" class="btn btn-sm btn-outline-danger" id="purchaseHistoryExportPdf" title="Opens the print dialog. Choose Save as PDF as the destination.">Export PDF</button>
                            <button type="button" class="btn btn-sm btn-success" id="purchaseHistoryShareWa" title="Share the list as an image on WhatsApp"><i class="bi bi-whatsapp me-1"></i>WhatsApp</button>
                        </div>
                    </form>

                    <?php if (!empty($purchaseHistory)): ?>
                        <div class="table-responsive">
                            <table class="table table-hover history-table mb-0" id="purchaseHistoryTable">
                                <thead class="border-bottom">
                                    <tr>
                                        <th>Date</th>
                                        <th>Purchase No.</th>
                                        <th>Supplier</th>
                                        <th>Plant</th>
                                        <th class="text-end">Quantity</th>
                                        <th class="text-end">Subtotal</th>
                                        <th class="text-end">Discount</th>
                                        <th class="text-end">Total</th>
                                        <th class="text-end">Paid</th>
                                        <th class="text-end">Current Credit</th>
                                        <th>Status</th>
                                        <th class="text-center">Details</th>
                                        <th class="text-center">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($purchaseHistory as $purchase): ?>
                                        <?php
                                        $status = (string) ($purchase['status'] ?? 'posted');
                                        $statusClass = $status === 'posted' ? 'bg-success' : 'bg-danger';
                                        ?>
                                        <tr class="purchase-history-row">
                                            <td><?= esc(date('d-M-Y h:i A', strtotime($purchase['transaction_at']))) ?></td>
                                            <td class="fw-semibold"><?= esc($purchase['purchase_no']) ?></td>
                                            <td><?= esc($purchase['supplier_name']) ?></td>
                                            <td><?= esc($purchase['plant_name'] ?? '—') ?></td>
                                            <td class="text-end text-nowrap"><?php
                                                $qtyParts = [];
                                                if ((float) ($purchase['cylinder_qty'] ?? 0) > 0) $qtyParts[] = number_format((float) $purchase['cylinder_qty'], 0) . ' cyl';
                                                if ((float) ($purchase['gas_qty'] ?? 0) > 0) $qtyParts[] = rtrim(rtrim(number_format((float) $purchase['gas_qty'], 3), '0'), '.') . ' KG';
                                                echo esc($qtyParts ? implode(' + ', $qtyParts) : '—');
                                            ?></td>
                                            <td class="text-end">Rs. <?= number_format((float) $purchase['subtotal'], 2) ?></td>
                                            <td class="text-end">Rs. <?= number_format((float) $purchase['discount_amount'], 2) ?></td>
                                            <td class="text-end fw-semibold">Rs. <?= number_format((float) $purchase['total_amount'], 2) ?></td>
                                            <td class="text-end">Rs. <?= number_format((float) $purchase['amount_paid'], 2) ?></td>
                                            <td class="text-end">Rs. <?= number_format((float) $purchase['credit_amount'], 2) ?></td>
                                            <td><span class="badge <?= $statusClass ?>"><?= esc(ucfirst($status)) ?></span></td>
                                            <td class="text-center text-nowrap">
                                                <button type="button"
                                                    class="btn btn-sm btn-outline-primary"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#purchaseDetailModal<?= (int) $purchase['id'] ?>">
                                                    <i class="bi bi-eye me-1"></i>View
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-secondary"
                                                    onclick="openPurchaseReceipt(<?= esc(json_encode(site_url('purchases/receipt/' . (int) $purchase['id'] . '?reprint=1')), 'attr') ?>)">
                                                    <i class="bi bi-printer me-1"></i>Receipt
                                                </button>
                                            </td>
                                            <td class="text-center">
                                                <?php if (($canVoidPurchases ?? false) && $status === 'posted'): ?>
                                                    <form method="post"
                                                        action="<?= site_url('purchases/void/' . (int) $purchase['id']) ?>"
                                                        class="d-inline"
                                                        onsubmit="return confirm('Void purchase <?= esc($purchase['purchase_no'], 'js') ?>? Stock, cash and supplier ledger effects will be reversed.');">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="void_reason" value="Voided from Purchase History">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                                            <i class="bi bi-x-circle me-1"></i>Void
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php foreach ($purchaseHistory as $purchase): ?>
                            <?php
                            $detail = $purchaseDetails[(int) $purchase['id']] ?? ['items' => [], 'payments' => []];
                            $detailStatus = (string) ($purchase['status'] ?? 'posted');
                            $detailStatusClass = $detailStatus === 'posted' ? 'bg-success' : 'bg-danger';
                            ?>
                            <div class="modal fade" id="purchaseDetailModal<?= (int) $purchase['id'] ?>" tabindex="-1" aria-labelledby="purchaseDetailLabel<?= (int) $purchase['id'] ?>" aria-hidden="true">
                                <div class="modal-dialog modal-xl modal-dialog-scrollable">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <div>
                                                <h5 class="modal-title" id="purchaseDetailLabel<?= (int) $purchase['id'] ?>">
                                                    Purchase <?= esc($purchase['purchase_no']) ?>
                                                </h5>
                                                <div class="small text-muted">
                                                    <?= esc(date('d-M-Y h:i A', strtotime($purchase['transaction_at']))) ?>
                                                    &nbsp;•&nbsp; <?= esc($purchase['supplier_name']) ?>
                                                </div>
                                            </div>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>

                                        <div class="modal-body">
                                            <?php if ($detailStatus === 'voided'): ?>
                                                <div class="alert alert-danger py-2">
                                                    <strong>VOID</strong>
                                                    — <?= esc($purchase['voided_at'] ?? '') ?>
                                                    by <?= esc($purchase['voided_by_name'] ?? '-') ?>
                                                    <br>
                                                    Reason: <?= esc($purchase['void_reason'] ?? '-') ?>
                                                </div>
                                            <?php endif; ?>

                                            <div class="row g-3 mb-4">
                                                <div class="col-md-4">
                                                    <div class="purchase-detail-summary p-3 h-100">
                                                        <div class="small text-muted">Supplier</div>
                                                        <div class="fw-semibold"><?= esc($purchase['supplier_name']) ?></div>
                                                    </div>
                                                </div>
                                                <div class="col-md-4">
                                                    <div class="purchase-detail-summary p-3 h-100">
                                                        <div class="small text-muted">Purchase Date</div>
                                                        <div class="fw-semibold"><?= esc(date('d-M-Y h:i A', strtotime($purchase['transaction_at']))) ?></div>
                                                    </div>
                                                </div>
                                                <div class="col-md-4">
                                                    <div class="purchase-detail-summary p-3 h-100">
                                                        <div class="small text-muted">Status</div>
                                                        <div><span class="badge <?= $detailStatusClass ?>"><?= esc(ucfirst($detailStatus)) ?></span></div>
                                                    </div>
                                                </div>
                                            </div>

                                            <h6 class="fw-semibold mb-2">Stock Received</h6>
                                            <?php if (!empty($detail['items'])): ?>
                                                <div class="table-responsive mb-4">
                                                    <table class="table table-sm table-bordered history-details-table mb-0">
                                                        <thead class="table-light">
                                                            <tr>
                                                                <th>#</th>
                                                                <th>Stock Type</th>
                                                                <th>Cylinder Type</th>
                                                                <th>Received at</th>
                                                                <th class="text-end">Quantity</th>
                                                                <th class="text-end">Actual Gas / Cylinder (KG)</th>
                                                                <th class="text-end">Cylinder Rate</th>
                                                                <th class="text-end">Line Amount</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <?php foreach ($detail['items'] as $item): ?>
                                                                <tr>
                                                                    <td><?= (int) $item['line_no'] ?></td>
                                                                    <td><?= esc(ucwords(str_replace('_', ' ', $item['line_type']))) ?></td>
                                                                    <td><?= esc(trim(($item['cylinder_code'] ?? '') . ' ' . ($item['cylinder_name'] ?? '')) ?: '—') ?></td>
                                                                    <td><?= esc($item['receive_location_name'] ?? '—') ?></td>
                                                                    <td class="text-end"><?= number_format((float) $item['quantity'], 2) ?></td>
                                                                    <td class="text-end">
                                                                        <?= in_array($item['line_type'], ['filled_cylinder', 'refill_empty'], true) ? number_format((float) $item['actual_gas_weight_kg'], 2) : '—' ?>
                                                                    </td>
                                                                    <td class="text-end">Rs. <?= number_format((float) $item['unit_rate'], 2) ?></td>
                                                                    <td class="text-end fw-semibold">Rs. <?= number_format((float) $item['line_total'], 2) ?></td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            <?php else: ?>
                                                <div class="alert alert-light border">No purchase line details found.</div>
                                            <?php endif; ?>

                                            <?php if ($detailStatus === 'posted' && !empty($detail['items'])): ?>
                                                <details class="mb-4 purchase-rate-edit">
                                                    <summary class="fw-semibold text-primary" style="cursor:pointer"><i class="bi bi-pencil-square me-1"></i>Edit Rates</summary>
                                                    <form method="post" action="<?= site_url('purchases/rates/' . (int) $purchase['id']) ?>" class="border rounded p-3 mt-2 purchase-rate-form">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="from_date" value="<?= esc($fromDate) ?>">
                                                        <input type="hidden" name="to_date" value="<?= esc($toDate) ?>">
                                                        <input type="hidden" name="confirm_sold" value="0">
                                                        <div class="small text-muted mb-2">Only the rate changes: quantity and stock stay the same. The supplier payable changes by the difference.</div>
                                                        <table class="table table-sm align-middle mb-2">
                                                            <thead><tr><th>#</th><th>Stock</th><th class="text-end">Qty</th><th class="text-end">Sold</th><th class="text-end">Current Rate</th><th style="width:150px" class="text-end">New Rate</th></tr></thead>
                                                            <tbody>
                                                            <?php foreach ($detail['items'] as $item): ?>
                                                                <tr>
                                                                    <td><?= (int) $item['line_no'] ?></td>
                                                                    <td><?= esc(ucwords(str_replace('_', ' ', $item['line_type']))) ?> <?= esc($item['cylinder_code'] ?? '') ?></td>
                                                                    <td class="text-end"><?= number_format((float) $item['quantity'], 2) ?></td>
                                                                    <td class="text-end <?= (float) $item['sold_qty'] > 0 ? 'text-danger fw-semibold' : 'text-muted' ?>"><?= (float) $item['sold_qty'] > 0 ? number_format((float) $item['sold_qty'], 2) . ' ' . esc($item['stock_unit']) : 'None' ?></td>
                                                                    <td class="text-end"><?= number_format((float) $item['unit_rate'], 2) ?></td>
                                                                    <td><input type="number" step="0.01" min="0" class="form-control form-control-sm text-end rate-input" name="rates[<?= (int) $item['id'] ?>]" value="<?= esc(rtrim(rtrim(number_format((float) $item['unit_rate'], 4, '.', ''), '0'), '.'), 'attr') ?>" data-old="<?= esc((string) (float) $item['unit_rate'], 'attr') ?>" data-sold="<?= esc((string) (float) $item['sold_qty'], 'attr') ?>"></td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                            </tbody>
                                                        </table>
                                                        <input name="reason" class="form-control form-control-sm mb-2" maxlength="500" placeholder="Reason (required), e.g. final rate received from supplier" required>
                                                        <button class="btn btn-sm btn-primary" type="submit"><i class="bi bi-check2 me-1"></i>Update Rates</button>
                                                    </form>
                                                </details>
                                            <?php endif; ?>

                                            <div class="row g-4">
                                                <div class="col-lg-7">
                                                    <h6 class="fw-semibold mb-2">Payments</h6>
                                                    <?php if (!empty($detail['payments'])): ?>
                                                        <div class="table-responsive">
                                                            <table class="table table-sm table-bordered history-details-table mb-0">
                                                                <thead class="table-light">
                                                                    <tr>
                                                                        <th>Date</th>
                                                                        <th>Payment Mode</th>
                                                                        <th>Reference</th>
                                                                        <th class="text-end">Amount</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody>
                                                                    <?php foreach ($detail['payments'] as $payment): ?>
                                                                        <tr>
                                                                            <td><?= esc(date('d-M-Y h:i A', strtotime($payment['payment_at']))) ?></td>
                                                                            <td><?= esc(ucfirst($payment['payment_mode'])) ?></td>
                                                                            <td><?= esc($payment['reference_no'] ?? '—') ?></td>
                                                                            <td class="text-end">Rs. <?= number_format((float) $payment['amount'], 2) ?></td>
                                                                        </tr>
                                                                    <?php endforeach; ?>
                                                                </tbody>
                                                            </table>
                                                        </div>
                                                    <?php else: ?>
                                                        <div class="alert alert-light border mb-0">No payment was recorded for this purchase.</div>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="col-lg-5">
                                                    <h6 class="fw-semibold mb-2">Purchase Summary</h6>
                                                    <div class="purchase-detail-summary p-3">
                                                        <div class="d-flex justify-content-between py-1">
                                                            <span>Subtotal</span>
                                                            <strong>Rs. <?= number_format((float) $purchase['subtotal'], 2) ?></strong>
                                                        </div>
                                                        <div class="d-flex justify-content-between py-1">
                                                            <span>Discount</span>
                                                            <strong>Rs. <?= number_format((float) $purchase['discount_amount'], 2) ?></strong>
                                                        </div>
                                                        <div class="d-flex justify-content-between py-1 border-top mt-2 pt-2">
                                                            <span>Total</span>
                                                            <strong>Rs. <?= number_format((float) $purchase['total_amount'], 2) ?></strong>
                                                        </div>
                                                        <div class="d-flex justify-content-between py-1">
                                                            <span>Paid</span>
                                                            <strong>Rs. <?= number_format((float) $purchase['amount_paid'], 2) ?></strong>
                                                        </div>
                                                        <div class="d-flex justify-content-between py-1">
                                                            <span>Current Credit</span>
                                                            <strong>Rs. <?= number_format((float) $purchase['credit_amount'], 2) ?></strong>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <?php if (trim((string) ($purchase['backdate_reason'] ?? '')) !== ''): ?>
                                                <div class="mt-4">
                                                    <h6 class="fw-semibold mb-2">Reason for back-dating</h6>
                                                    <div class="purchase-detail-summary p-3"><?= esc($purchase['backdate_reason']) ?></div>
                                                </div>
                                            <?php endif; ?>

                                            <?php if (trim((string) ($purchase['notes'] ?? '')) !== ''): ?>
                                                <div class="mt-4">
                                                    <h6 class="fw-semibold mb-2">Notes</h6>
                                                    <div class="purchase-detail-summary p-3"><?= nl2br(esc($purchase['notes'])) ?></div>
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                            <?php if (($canVoidPurchases ?? false) && $detailStatus === 'posted'): ?>
                                                <form method="post"
                                                    action="<?= site_url('purchases/void/' . (int) $purchase['id']) ?>"
                                                    class="d-flex align-items-center gap-2"
                                                    onsubmit="return confirm('Void purchase <?= esc($purchase['purchase_no'], 'js') ?>? Stock, cash and supplier ledger effects will be reversed.');">
                                                    <?= csrf_field() ?>
                                                    <input type="text" name="void_reason" class="form-control form-control-sm" style="width:240px" value="Voided from Purchase Details" aria-label="Void reason">
                                                    <button type="submit" class="btn btn-danger">
                                                        <i class="bi bi-x-circle me-1"></i>Void Purchase
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="alert alert-light border mb-0 text-center">
                            No purchases found between <?= esc(date('d-M-Y', strtotime($fromDate ?? \App\Services\BranchContext::today()))) ?> and <?= esc(date('d-M-Y', strtotime($toDate ?? \App\Services\BranchContext::today()))) ?>.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

<script>
const canVoidPurchases = <?= json_encode($canVoidPurchases ?? false) ?>;
const types = <?= json_encode($types) ?>;
const supplierBalances = <?= json_encode($supplierBalances ?? []) ?>;
// Empty cylinders on hand per branch: emptyStock[branchId][cylinderTypeId].
const emptyStock = <?= json_encode((object) $emptyStock) ?>;
const receiveBranches = <?= json_encode(array_map(static fn($b) => ['id' => (int) $b['id'], 'name' => $b['name'], 'ho' => (int) $b['is_head_office']], $branches ?? [])) ?>;
const defaultReceiveBranch = <?= (int) ($headOfficeId ?? 0) ?>;
const emptyAt = (branchId, typeId) => Number((emptyStock[branchId] || {})[typeId] || 0);
const supplierLimits = <?= json_encode(array_column($suppliers, 'credit_limit', 'id')) ?>;
const plants = <?= json_encode($plants ?? []) ?>;

const money = value => fmtMoney(value);

// A negative previous payable is an advance already paid to the supplier.
function getPreviousPayable() {
    const supplierId = document.getElementById('supplier_id').value;
    return Number(supplierBalances[supplierId] || 0);
}

function loadPlants(selectedId) {
    const supplierId = document.getElementById('supplier_id').value;
    const select = document.getElementById('plant_id');
    select.innerHTML = '<option value="">Select plant</option>' + plants
        .filter(p => String(p.supplier_id) === String(supplierId))
        .map(p => `<option value="${p.id}">${p.name.replace(/</g, '&lt;')}</option>`).join('');
    if (selectedId) select.value = selectedId;
}

document.getElementById('supplier_id').addEventListener('change', () => loadPlants());
document.getElementById('addPlant').addEventListener('click', async () => {
    const supplierId = document.getElementById('supplier_id').value;
    if (!supplierId) { alert('Select a supplier first.'); return; }
    const name = (prompt('Plant name for this supplier:') || '').trim();
    if (!name) return;
    const body = new URLSearchParams({ supplier_id: supplierId, name });
    body.append('<?= csrf_token() ?>', document.querySelector('#purchaseForm [name="<?= csrf_token() ?>"]').value);
    try {
        const response = await fetch('<?= site_url('purchases/plants/save') ?>', {
            method: 'POST', body, headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await response.json();
        if (!data.success) { alert(data.error || 'Plant could not be saved.'); return; }
        if (!plants.some(p => String(p.id) === String(data.plant.id))) plants.push(data.plant);
        loadPlants(data.plant.id);
    } catch (e) {
        alert('Plant could not be saved.');
    }
});

function addLine() {
    const row = document.createElement('tr');
    row.className = 'line border-bottom';
    row.innerHTML = `
        <td class="ps-3">
            <select class="form-select type">
                <option value="filled_cylinder">Filled Cylinder</option>
                <option value="empty_cylinder">Empty Cylinder</option>
                <option value="refill_empty">Refill Empty Cylinder (from stock)</option>
            </select>
        </td>
        <td>
            <select class="form-select cyl">
                <option value="">—</option>
                ${types.map(t => `<option value="${t.id}">${t.code} — ${t.name}</option>`).join('')}
            </select>
        </td>
        <td>
            <select class="form-select dest">
                ${receiveBranches.map(b => `<option value="${b.id}" ${b.id === defaultReceiveBranch ? 'selected' : ''}>${b.name.replace(/</g, '&lt;')}${b.ho ? ' (HO)' : ''}</option>`).join('')}
            </select>
        </td>
        <td>
            <input class="form-control emptyAvail text-end" type="text" value="—" readonly tabindex="-1">
        </td>
        <td>
            <input class="form-control qty text-end" type="number" min=".001" step=".001" value="1">
            <div class="invalid-feedback text-end stockMsg">Stock not available</div>
        </td>
        <td>
            <input class="form-control actual text-end" type="number" min="0" step=".001" placeholder="Filled cylinders only">
        </td>
        <td>
            <input class="form-control rate text-end" type="number" min="0" step=".01" value="0">
        </td>
        <td>
            <div class="lineTotal">Rs. 0.00</div>
        </td>
        <td class="text-center pe-3">
            <button type="button" class="btn btn-outline-danger btn-sm rm" title="Remove line">
                <i class="bi bi-trash"></i>
            </button>
        </td>`;

    document.getElementById('lines').append(row);
    row.querySelector('.rm').onclick = () => { row.remove(); calculate(); };
    row.querySelectorAll('input,select').forEach(element => element.addEventListener('input', calculate));
    row.querySelectorAll('select').forEach(element => element.addEventListener('change', calculate));

    const typeSelect = row.querySelector('.type');
    const actualInput = row.querySelector('.actual');
    const syncActual = () => {
        const needsGas = typeSelect.value !== 'empty_cylinder';
        actualInput.disabled = !needsGas;
        if (!needsGas) actualInput.value = '';
        actualInput.placeholder = needsGas ? 'KG per cylinder' : 'Filled / refill only';
        // Default to the cylinder type's capacity. Anything the user typed is kept.
        if (needsGas && !actualInput.dataset.touched) fillCapacity();
    };
    const cylSelect = row.querySelector('.cyl');
    const fillCapacity = () => {
        const t = types.find(x => String(x.id) === cylSelect.value);
        actualInput.value = t ? Number(t.capacity_kg) : '';
        calculate();
    };
    actualInput.addEventListener('input', () => { actualInput.dataset.touched = '1'; });
    cylSelect.addEventListener('change', () => {
        delete actualInput.dataset.touched;
        if (typeSelect.value !== 'empty_cylinder') fillCapacity();
    });
    typeSelect.addEventListener('change', syncActual);
    syncActual();
}

function checkEmptyStock() {
    const requested = {};
    const rows = [...document.querySelectorAll('.line')];
    // Refill uses the empty cylinders of the receiving branch, so availability is per branch + cylinder type.
    const keyOf = row => row.querySelector('.dest').value + ':' + row.querySelector('.cyl').value;
    const availOf = key => { const [b, t] = key.split(':'); return emptyAt(b, t); };
    rows.forEach(row => {
        const id = row.querySelector('.cyl').value;
        const avail = id ? availOf(keyOf(row)) : null;
        row.querySelector('.emptyAvail').value = avail === null ? '—' : avail;
        if (id && row.querySelector('.type').value === 'refill_empty') {
            requested[keyOf(row)] = (requested[keyOf(row)] || 0) + Number(row.querySelector('.qty').value || 0);
        }
    });
    rows.forEach(row => {
        const id = row.querySelector('.cyl').value;
        const isRefill = id && row.querySelector('.type').value === 'refill_empty';
        const short = isRefill && requested[keyOf(row)] > availOf(keyOf(row));
        const qty = row.querySelector('.qty');
        const avail = row.querySelector('.emptyAvail');
        qty.classList.toggle('is-invalid', !!short);
        avail.classList.toggle('is-invalid', !!short);
        row.querySelector('.stockMsg').style.display = short ? 'block' : 'none';
    });
    return !Object.keys(requested).some(key => requested[key] > availOf(key));
}

function calculate() {
    checkEmptyStock();
    let current = 0;

    document.querySelectorAll('.line').forEach(row => {
        const amount =
            Number(row.querySelector('.qty').value || 0) *
            Number(row.querySelector('.rate').value || 0);

        row.querySelector('.lineTotal').textContent = 'Rs. ' + money(amount);
        current += amount;
    });

    current = Math.max(0, current - Number(document.getElementById('discount').value || 0));

    const previous = getPreviousPayable();
    const totalPayable = previous + current;

    const paid = Math.max(0, Number(document.getElementById('amountPaid').value || 0));

    const balance = totalPayable - paid;

    document.getElementById('previousPayable').textContent = 'Rs. ' + money(previous);
    document.getElementById('summaryPrevious').textContent = money(previous);
    document.getElementById('summaryCurrent').textContent = money(current);
    document.getElementById('summaryTotalPayable').textContent = money(totalPayable);
    document.getElementById('summaryBalance').textContent = money(balance);

    const creditInfo = document.getElementById('supplierCreditInfo');
    const supplierId = document.getElementById('supplier_id').value;
    if (!supplierId) {
        creditInfo.style.display = 'none';
    } else {
        const limit = Number(supplierLimits[supplierId] || 0);
        const available = limit - balance;
        creditInfo.textContent = 'Credit limit: Rs. ' + money(limit) + ' | Available: Rs. ' + money(Math.max(0, available))
            + (available < -0.005 ? ' | Limit exceeded by Rs. ' + money(-available) : '');
        creditInfo.style.display = '';
    }
}

document.getElementById('add').onclick = addLine;
document.getElementById('discount').addEventListener('input', calculate);
document.getElementById('supplier_id').addEventListener('change', calculate);
document.getElementById('paymentType').addEventListener('change', function () {
    if (!this.value) document.getElementById('amountPaid').value = '0.00';
    calculate();
});
document.getElementById('amountPaid').addEventListener('input', calculate);

// Back-dating: a reason is required before today, and cash cannot go before the open counter session.
const purchaseDate = document.getElementById('purchaseDate');
const cashOpenedAt = <?= json_encode(str_replace(' ', 'T', substr((string) ($cashOpenedAt ?? ''), 0, 16))) ?>;
function refreshPurchaseDate() {
    const back = purchaseDate.value !== '' && purchaseDate.value.slice(0, 10) < purchaseDate.max.slice(0, 10);
    document.getElementById('purchaseBackdateBox').classList.toggle('d-none', !back);
    document.getElementById('purchaseBackdateReason').required = back;
    purchaseDate.min = document.getElementById('paymentType').value === 'cash' ? cashOpenedAt : '';
}
purchaseDate.addEventListener('change', refreshPurchaseDate);
purchaseDate.addEventListener('input', refreshPurchaseDate);
document.getElementById('paymentType').addEventListener('change', refreshPurchaseDate);
refreshPurchaseDate();

document.getElementById('purchaseForm').onsubmit = function () {
    const lines = [...document.querySelectorAll('.line')].map(row => ({
        line_type: row.querySelector('.type').value,
        cylinder_type_id: row.querySelector('.cyl').value,
        receive_location_id: row.querySelector('.dest').value,
        quantity: row.querySelector('.qty').value,
        unit_rate: row.querySelector('.rate').value,
        actual_gas_weight_kg: row.querySelector('.actual').value
    }));

    const paymentType = document.getElementById('paymentType').value;
    const paidAmount = Number(document.getElementById('amountPaid').value || 0);

    if (paidAmount > 0 && !paymentType) {
        alert('Select a payment type for the amount paid.');
        return false;
    }

    const payments = paidAmount > 0 ? [{
        payment_mode: paymentType,
        amount: paidAmount,
        reference_no: ''
    }] : [];

    if (!lines.length) {
        alert('Add at least one stock line.');
        return false;
    }

    if (!checkEmptyStock()) {
        alert('Stock not available: not enough empty cylinders to refill.');
        return false;
    }

    document.getElementById('lines_json').value = JSON.stringify(lines);
    document.getElementById('payments_json').value = JSON.stringify(payments);

    return true;
};

addLine();
calculate();

// Edit Rates: when a changed line's stock is already sold, ask before restating those sales.
document.querySelectorAll('.purchase-rate-form').forEach(form => form.addEventListener('submit', e => {
    const soldChanged = [...form.querySelectorAll('.rate-input')].some(i =>
        Number(i.dataset.sold) > 0 && Math.abs(Number(i.value || 0) - Number(i.dataset.old)) > 0.00005);
    form.querySelector('input[name="confirm_sold"]').value = '0';
    if (soldChanged) {
        if (!confirm('Stock of this purchase is already sold. Changing the rate may change the profit and loss of those sales.\n\nDo you want to apply the new purchase rate to all sales linked with this purchase batch?')) {
            e.preventDefault();
            return;
        }
        form.querySelector('input[name="confirm_sold"]').value = '1';
    }
}));
</script>

<script>
// Purchase History export (same layout as Sale History): the rows on screen for the selected dates.
(function () {
    const heads = ['Date', 'Purchase No.', 'Supplier', 'Plant', 'Quantity', 'Subtotal', 'Discount', 'Total', 'Paid', 'Current Credit', 'Status'];
    const num = new Set([4, 5, 6, 7, 8, 9]);
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    const csvCell = v => '"' + String(v ?? '').replace(/"/g, '""') + '"';
    const range = () => {
        const f = document.querySelector('#purchase-history input[name="from_date"], input[name="from_date"]');
        const t = document.querySelector('#purchase-history input[name="to_date"], input[name="to_date"]');
        return [(f && f.value) || 'all', (t && t.value) || 'all'];
    };
    const rows = () => [...document.querySelectorAll('#purchaseHistoryTable tr.purchase-history-row')]
        .map(r => [...r.querySelectorAll('td')].slice(0, heads.length).map(td => td.innerText.replace(/\s+/g, ' ').trim()));
    function exportCsv() {
        const data = rows();
        if (!data.length) { alert('There are no purchases to export for the selected dates.'); return; }
        const [from, to] = range();
        const csv = [heads, ...data].map(r => r.map(csvCell).join(',')).join('\r\n');
        const url = URL.createObjectURL(new Blob(['\uFEFF' + csv], {type: 'text/csv;charset=utf-8;'}));
        const a = document.createElement('a');
        a.href = url; a.download = 'purchase-history-' + from + '-to-' + to + '.csv';
        document.body.appendChild(a); a.click(); a.remove(); URL.revokeObjectURL(url);
    }
    function exportPdf() {
        const data = rows();
        if (!data.length) { alert('There are no purchases to export for the selected dates.'); return; }
        const [from, to] = range();
        const body = data.map(r => '<tr>' + r.map((v, i) => '<td' + (num.has(i) ? ' class="n"' : '') + '>' + esc(v) + '</td>').join('') + '</tr>').join('');
        const title = 'Purchase History ' + from + ' to ' + to;
        const w = window.open('', '_blank');
        if (!w) { alert('Allow pop-ups for this site to export the PDF.'); return; }
        w.document.write('<!doctype html><html><head><meta charset="utf-8"><title>' + esc(title) + '</title><style>@page{size:A4 landscape;margin:10mm}body{font-family:Arial,sans-serif;font-size:10px;color:#111}h2{margin:0 0 2px;font-size:15px}.sub{margin:0 0 8px;color:#555}table{width:100%;border-collapse:collapse}th,td{border:1px solid #cfd6dd;padding:4px 5px;text-align:left;vertical-align:top}th{background:#eef2f6;font-weight:700}td.n,th.n{text-align:right;white-space:nowrap}</style></head><body><h2>Purchase History</h2><p class="sub">' + esc(from + ' to ' + to) + ' · ' + data.length + ' purchase(s)</p><table><thead><tr>' + heads.map((h, i) => '<th' + (num.has(i) ? ' class="n"' : '') + '>' + h + '</th>').join('') + '</tr></thead><tbody>' + body + '</tbody></table></body></html>');
        w.document.close(); w.focus(); setTimeout(() => w.print(), 250);
    }
    // WhatsApp: the same table as the PDF, as a PNG image (html2canvas, served locally).
    const html2canvasUrl = <?= json_encode(base_url('lib/cdnjs/') . 'html2canvas/1.4.1/html2canvas.min.js') ?>;
    const amount = v => Number(String(v).replace(/[^0-9.-]/g, '')) || 0;
    const money = n => 'Rs. ' + n.toLocaleString('en-PK', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    function loadHtml2canvas() {
        if (window.html2canvas) return Promise.resolve();
        return new Promise((ok, fail) => {
            const sc = document.createElement('script');
            sc.src = html2canvasUrl; sc.onload = ok; sc.onerror = () => fail(new Error('Could not load the image tool.'));
            document.head.appendChild(sc);
        });
    }
    async function shareWhatsApp() {
        const data = rows();
        if (!data.length) { alert('There are no purchases to share for the selected dates.'); return; }
        const [from, to] = range();
        const total = data.reduce((t, r) => t + amount(r[7]), 0), paid = data.reduce((t, r) => t + amount(r[8]), 0), credit = data.reduce((t, r) => t + amount(r[9]), 0);
        const summary = 'Purchase History ' + from + ' to ' + to + ': ' + data.length + ' purchase(s), Total ' + money(total) + ', Paid ' + money(paid) + ', Credit ' + money(credit);
        const box = document.createElement('div');
        box.style.cssText = 'position:fixed;left:-10000px;top:0;width:1100px;background:#fff;padding:16px;font-family:Arial,sans-serif;font-size:12px;color:#111';
        box.innerHTML = '<style>.pw table{width:100%;border-collapse:collapse}.pw th,.pw td{border:1px solid #cfd6dd;padding:5px 6px;text-align:left}.pw th{background:#eef2f6}.pw .n{text-align:right;white-space:nowrap}</style>'
            + '<div class="pw"><div style="font-size:16px;font-weight:700">Purchase History</div><div style="color:#555;margin:2px 0 8px">' + esc(from + ' to ' + to) + ' · ' + data.length + ' purchase(s) · Total ' + esc(money(total)) + ' · Paid ' + esc(money(paid)) + ' · Credit ' + esc(money(credit)) + '</div>'
            + '<table><thead><tr>' + heads.map((h, i) => '<th' + (num.has(i) ? ' class="n"' : '') + '>' + h + '</th>').join('') + '</tr></thead><tbody>'
            + data.map(r => '<tr>' + r.map((v, i) => '<td' + (num.has(i) ? ' class="n"' : '') + '>' + esc(v) + '</td>').join('') + '</tr>').join('') + '</tbody></table></div>';
        document.body.appendChild(box);
        const btn = document.getElementById('purchaseHistoryShareWa'); btn.disabled = true;
        try {
            await loadHtml2canvas();
            const canvas = await window.html2canvas(box, {scale: 2, backgroundColor: '#ffffff'});
            const blob = await new Promise(res => canvas.toBlob(res, 'image/png'));
            if (!blob) throw new Error('Could not create the image.');
            const fname = 'purchase-history-' + from + '-to-' + to + '.png';
            const file = new File([blob], fname, {type: 'image/png'});
            if (navigator.canShare && navigator.canShare({files: [file]})) {
                await navigator.share({files: [file], title: 'Purchase History', text: summary}).catch(() => {});
                return;
            }
            window.open('https://wa.me/?text=' + encodeURIComponent(summary), '_blank');
            const download = () => { const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = fname; document.body.appendChild(a); a.click(); a.remove(); };
            if (navigator.clipboard && window.ClipboardItem) {
                navigator.clipboard.write([new ClipboardItem({'image/png': blob})])
                    .then(() => alert('The purchase list image is copied. In the WhatsApp chat, press Ctrl+V to paste it, then Send.'))
                    .catch(() => { download(); alert('The image was saved as ' + fname + '. Attach it in the WhatsApp chat.'); });
            } else { download(); alert('The image was saved as ' + fname + '. Attach it in the WhatsApp chat.'); }
        } catch (e) {
            alert(e.message || 'Could not create the image.');
        } finally {
            box.remove(); btn.disabled = false;
        }
    }
    document.getElementById('purchaseHistoryShareWa')?.addEventListener('click', shareWhatsApp);
    document.getElementById('purchaseHistoryExport')?.addEventListener('click', exportCsv);
    document.getElementById('purchaseHistoryExportPdf')?.addEventListener('click', exportPdf);
})();
</script>
<?= $this->endSection() ?>
