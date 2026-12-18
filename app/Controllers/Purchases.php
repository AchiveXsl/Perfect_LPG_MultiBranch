<?php
namespace App\Controllers;

use App\Services\BranchContext;
use App\Services\PurchaseService;
use CodeIgniter\Controller;
use Config\Database;

class Purchases extends Controller
{
    /**
     * Purchasing is central: purchases, supplier plants and voids are done while working in the Head Office.
     * Each purchase line names the branch whose stock receives it.
     */
    private function guard()
    {
        if (!\App\Services\PermissionService::allows('PURCHASE_MANAGE')) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }
        if (!BranchContext::canPurchase()) {
            $ho = BranchContext::find(BranchContext::headOfficeId());
            $message = 'Purchases are entered at the Head Office' . ($ho ? ' (' . $ho['name'] . ')' : '') . '. Switch to the Head Office branch to purchase stock for any branch.';
            if ($this->request->isAJAX()) {
                return $this->response->setStatusCode(403)->setJSON(['success' => false, 'error' => $message]);
            }
            return redirect()->to('/dashboard')->with('error', $message);
        }
        return null;
    }

    public function index()
    {
        if ($r = $this->guard()) {
            return $r;
        }

        $db = Database::connect();
        $today = \App\Services\BranchContext::today();
        $activeTab = (string) $this->request->getGet('tab') === 'history' ? 'history' : 'new';
        $fromDate = $this->validHistoryDate($this->request->getGet('from_date'), $today);
        $toDate = $this->validHistoryDate($this->request->getGet('to_date'), $today);

        if ($fromDate > $toDate) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }
        $purchaseService = new PurchaseService();
        $suppliers = $db->table('suppliers')
            ->where('is_active', 1)
            ->orderBy('name')
            ->get()
            ->getResultArray();

        $supplierBalances = [];
        foreach ($suppliers as $supplier) {
            $supplierBalances[(int) $supplier['id']] = round(
                $purchaseService->supplierBalance((int) $supplier['id'], (int) session()->get('location_id')),
                2
            );
        }

        $history = [];
        $purchaseService = new PurchaseService();
        $canVoidPurchases = $purchaseService->canVoidPurchase(
            (int) session()->get('user_id'),
            (int) session()->get('location_id')
        );

        $purchaseDetails = [];
        if ($activeTab === 'history') {
            $history = $db->table('purchases p')
                ->select('p.id, p.purchase_no, p.transaction_at, p.subtotal, p.discount_amount, p.total_amount, p.credit_amount, p.status, p.voided_at, p.void_reason, p.notes, p.backdate_reason, s.name AS supplier_name, sp.name AS plant_name, vu.full_name AS voided_by_name, COALESCE(SUM(pp.amount), 0) AS amount_paid')
                // Quantity column: cylinders received (filled, empty, refill lines) and gas bought by KG.
                ->select("(SELECT COALESCE(SUM(qi.quantity),0) FROM purchase_items qi WHERE qi.purchase_id = p.id AND qi.line_type <> 'gas_kg') AS cylinder_qty, (SELECT COALESCE(SUM(qi.quantity),0) FROM purchase_items qi WHERE qi.purchase_id = p.id AND qi.line_type = 'gas_kg') AS gas_qty", false)
                ->join('suppliers s', 's.id = p.supplier_id')
                ->join('supplier_plants sp', 'sp.id = p.plant_id', 'left')
                ->join('users vu', 'vu.id = p.voided_by', 'left')
                ->join('purchase_payments pp', 'pp.purchase_id = p.id', 'left')
                ->where('p.location_id', (int) session()->get('location_id'))
                ->where('p.transaction_at >=', $fromDate . ' 00:00:00')
                ->where('p.transaction_at <=', $toDate . ' 23:59:59')
                ->groupBy('p.id')
                ->orderBy('p.transaction_at', 'DESC')
                ->orderBy('p.id', 'DESC')
                ->get()
                ->getResultArray();

            if ($history) {
                $purchaseIds = array_map(static fn(array $row): int => (int) $row['id'], $history);

                $items = $db->table('purchase_items pi')
                    ->select('pi.id, pi.purchase_id, pi.line_no, pi.line_type, pi.quantity, pi.actual_gas_weight_kg, pi.unit_rate, pi.line_total, ct.code AS cylinder_code, ct.name AS cylinder_name, rl.name AS receive_location_name')
                    ->join('cylinder_types ct', 'ct.id = pi.cylinder_type_id', 'left')
                    ->join('locations rl', 'rl.id = pi.receive_location_id', 'left')
                    ->whereIn('pi.purchase_id', $purchaseIds)
                    ->orderBy('pi.purchase_id', 'ASC')
                    ->orderBy('pi.line_no', 'ASC')
                    ->get()
                    ->getResultArray();

                $payments = $db->table('purchase_payments pp')
                    ->select('pp.purchase_id, pp.payment_mode, pp.amount, pp.reference_no, pp.payment_at')
                    ->whereIn('pp.purchase_id', $purchaseIds)
                    ->orderBy('pp.purchase_id', 'ASC')
                    ->orderBy('pp.payment_at', 'ASC')
                    ->get()
                    ->getResultArray();

                foreach ($purchaseIds as $purchaseId) {
                    $purchaseDetails[$purchaseId] = [
                        'items' => [],
                        'payments' => [],
                    ];
                }

                // How much of each line is already sold (rate edits ask before restating those sales).
                $stockUse = [];
                foreach ($history as $h) {
                    if ($h['status'] === 'posted') $stockUse += $purchaseService->lineStockUse((int) $h['id']);
                }
                foreach ($items as $item) {
                    $item['sold_qty'] = $stockUse[(int) $item['id']]['sold'] ?? 0;
                    $item['moved_qty'] = $stockUse[(int) $item['id']]['moved'] ?? 0;
                    $item['stock_unit'] = $stockUse[(int) $item['id']]['unit'] ?? '';
                    $purchaseDetails[(int) $item['purchase_id']]['items'][] = $item;
                }

                foreach ($payments as $payment) {
                    $purchaseDetails[(int) $payment['purchase_id']]['payments'][] = $payment;
                }
            }
        }

        // Empty cylinders on hand per branch and cylinder type: a refill line uses the receiving branch's empties.
        // Split purchasing: a branch buys only its own stock.
        $split = BranchContext::purchaseMode() === 'split';
        $branches = BranchContext::allActive();
        if ($split) {
            $branches = array_values(array_filter($branches, static fn($b) => (int) $b['id'] === BranchContext::currentId()));
        }
        $emptyStock = [];
        $emptyRows = $db->table('cylinder_units')
            ->select('location_id, cylinder_type_id, COUNT(*) AS total')
            ->whereIn('location_id', array_map(static fn($b) => (int) $b['id'], $branches) ?: [0])
            ->where('status', 'empty')
            // Empties free on the System Date (no movement on a later date): the ones a refill dated today can use.
            ->where('1=1' . \App\Services\TimelineGuard::freeAtSql('cylinder_units', BranchContext::latest()), null, false)
            ->groupBy(['location_id', 'cylinder_type_id'])
            ->get()
            ->getResultArray();
        foreach ($emptyRows as $row) {
            $emptyStock[(int) $row['location_id']][(int) $row['cylinder_type_id']] = (int) $row['total'];
        }

        return view('purchases/index', [
            'title'            => 'Purchases',
            'activeTab'        => $activeTab,
            'fromDate'         => $fromDate,
            'toDate'           => $toDate,
            'purchaseHistory'  => $history,
            'purchaseDetails'  => $purchaseDetails,
            'suppliers'        => $suppliers,
            'supplierBalances' => $supplierBalances,
            'plants'           => $db->table('supplier_plants')->where('is_active', 1)->orderBy('name')->get()->getResultArray(),
            'canVoidPurchases' => $canVoidPurchases,
            'cashOpenedAt' => (new \App\Services\CashService())->openSessionForLocation((int) session()->get('location_id'))['opened_at'] ?? null,
            'emptyStock'       => $emptyStock,
            'branches'         => $branches,
            'headOfficeId'     => $split ? BranchContext::currentId() : BranchContext::headOfficeId(),
            'types'            => $db->table('cylinder_types')
                ->where('is_active', 1)
                ->orderBy('sort_order')
                ->get()
                ->getResultArray(),
        ]);
    }

    private function validHistoryDate($value, string $default): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return $default;
        }

        $date = \DateTime::createFromFormat('!Y-m-d', $value);
        $errors = \DateTime::getLastErrors();
        $hasErrors = is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0);

        return $date && !$hasErrors && $date->format('Y-m-d') === $value ? $value : $default;
    }

    public function savePlant()
    {
        if ($r = $this->guard()) {
            return $r;
        }

        $supplierId = (int) $this->request->getPost('supplier_id');
        $name = trim((string) $this->request->getPost('name'));
        $db = Database::connect();

        if ($supplierId <= 0 || $name === '' || mb_strlen($name) > 150) {
            return $this->response->setStatusCode(422)->setJSON(['success' => false, 'error' => 'Select a supplier and enter a plant name.']);
        }
        if (!$db->table('suppliers')->where(['id' => $supplierId, 'is_active' => 1])->countAllResults()) {
            return $this->response->setStatusCode(422)->setJSON(['success' => false, 'error' => 'Supplier is invalid or inactive.']);
        }

        $existing = $db->table('supplier_plants')->where(['supplier_id' => $supplierId, 'name' => $name])->get()->getRowArray();
        if ($existing) {
            $db->table('supplier_plants')->where('id', (int) $existing['id'])->update(['is_active' => 1]);
            $id = (int) $existing['id'];
        } else {
            $db->table('supplier_plants')->insert(['supplier_id' => $supplierId, 'name' => $name, 'is_active' => 1]);
            $id = (int) $db->insertID();
        }

        return $this->response->setJSON(['success' => true, 'plant' => ['id' => $id, 'supplier_id' => $supplierId, 'name' => $name]]);
    }

    public function save()
    {
        if ($r = $this->guard()) {
            return $r;
        }

        try {
            $lines = json_decode((string) $this->request->getPost('lines_json'), true);
            $payments = json_decode((string) $this->request->getPost('payments_json'), true);

            $x = (new PurchaseService())->post([
                'supplier_id'     => $this->request->getPost('supplier_id'),
                'plant_id'        => $this->request->getPost('plant_id'),
                'discount_amount' => $this->request->getPost('discount_amount'),
                'lines'           => $lines,
                'payments'        => $payments,
                'notes'           => $this->request->getPost('notes'),
                'transaction_at'  => $this->request->getPost('transaction_at'),
                'backdate_reason' => $this->request->getPost('backdate_reason'),
            ], (int) session()->get('user_id'), (int) session()->get('location_id'));

            return redirect()->to('/purchases')->with(
                'success',
                'Purchase ' . $x['purchase_no'] . ' posted. Balance payable: Rs. ' .
                    number_format((float) $x['balance_payable'], 2)
            )->with('receipt_url', site_url('purchases/receipt/' . (int) $x['id']));
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function receipt(int $id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $db = Database::connect();
        $locationId = (int) session()->get('location_id');
        $purchase = $db->table('purchases p')
            ->select('p.*, s.name AS supplier_name, s.phone AS supplier_phone, sp.name AS plant_name, u.full_name AS created_by_name')
            ->join('suppliers s', 's.id = p.supplier_id')
            ->join('supplier_plants sp', 'sp.id = p.plant_id', 'left')
            ->join('users u', 'u.id = p.created_by', 'left')
            ->where('p.id', $id)->where('p.location_id', $locationId)
            ->get()->getRowArray();
        if (!$purchase) {
            return $this->response->setStatusCode(404)->setBody('Purchase not found');
        }
        $items = $db->table('purchase_items pi')
            ->select('pi.*, ct.code AS cylinder_code, ct.capacity_kg, rl.name AS receive_location_name')
            ->join('cylinder_types ct', 'ct.id = pi.cylinder_type_id', 'left')
            ->join('locations rl', 'rl.id = pi.receive_location_id', 'left')
            ->where('pi.purchase_id', $id)->orderBy('pi.line_no')->get()->getResultArray();
        $payments = $db->table('purchase_payments')->where('purchase_id', $id)->orderBy('id')->get()->getResultArray();
        $location = $db->table('locations')->where('id', $locationId)->get()->getRowArray() ?: [];
        $supplierBalance = round((new PurchaseService())->supplierBalance((int) $purchase['supplier_id'], $locationId), 2);

        return view('purchases/receipt', compact('purchase', 'items', 'payments', 'location', 'supplierBalance'));
    }

    /** Change purchase line rates after posting. Sold stock needs confirm_sold=1 (restates linked sales). */
    public function changeRates(int $id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $back = site_url('purchases?tab=history&from_date=' . rawurlencode((string) $this->request->getPost('from_date')) . '&to_date=' . rawurlencode((string) $this->request->getPost('to_date')));
        try {
            $res = (new PurchaseService())->changeRates(
                $id,
                (array) $this->request->getPost('rates'),
                (string) $this->request->getPost('reason'),
                (string) $this->request->getPost('confirm_sold') === '1',
                (int) session()->get('user_id'),
                BranchContext::currentId()
            );
            $msg = 'Purchase ' . $res['purchase_no'] . ' rates updated. Total changed by Rs. ' . number_format($res['delta'], 2) . ' (supplier payable adjusted).';
            if ($res['sales'] > 0) $msg .= ' Cost and profit of ' . $res['sales'] . ' linked sale line(s) restated.';
            return redirect()->to($back)->with('success', $msg);
        } catch (\Throwable $e) {
            return redirect()->to($back)->with('error', $e->getMessage());
        }
    }

    public function void(int $id)
    {
        if ($r = $this->guard()) {
            return $r;
        }

        try {
            $purchaseService = new PurchaseService();
            if (!$purchaseService->canVoidPurchase(
                (int) session()->get('user_id'),
                (int) session()->get('location_id')
            )) {
                throw new \RuntimeException('You are not authorized to void purchases. Purchase Void must be enabled in Shop Settings and your user must be assigned to this function.');
            }

            $reason = trim((string) $this->request->getPost('void_reason'));
            if ($reason === '') {
                $reason = 'Voided from Purchase History';
            }

            $no = (new PurchaseService())->void(
                $id,
                (int) session()->get('user_id'),
                (int) session()->get('location_id'),
                $reason
            );

            $returnTo = (string) $this->request->getPost('return_to');
            $target = preg_match('#^/suppliers/ledger/\d+$#', $returnTo) ? $returnTo . '#supplierDetails' : '/purchases?tab=history';
            return redirect()->to($target)
                ->with('success', 'Purchase ' . $no . ' voided successfully. Stock, cash and supplier ledger effects were reversed.');
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }
}
