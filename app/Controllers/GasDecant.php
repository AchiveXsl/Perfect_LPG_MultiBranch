<?php

namespace App\Controllers;

use App\Services\BranchContext;
use App\Services\GasDecantService;
use App\Services\PermissionService;
use CodeIgniter\Controller;

/** Inventory → Gas Decanting: move gas by cylinder type and count, with the gas lost recorded. */
class GasDecant extends Controller
{
    private function guard(): ?\CodeIgniter\HTTP\ResponseInterface
    {
        return PermissionService::allows('GAS_DECANT') ? null : $this->response->setStatusCode(403)->setBody('Forbidden');
    }

    private function input(): array
    {
        return GasDecantService::input(
            (array) ($this->request->getVar('src') ?? []),
            (array) ($this->request->getVar('tgt') ?? []),
            (string) $this->request->getVar('loss_mode'),
            $this->request->getVar('loss'),
            (string) $this->request->getVar('loss_reason')
        );
    }

    public function index()
    {
        if ($r = $this->guard()) return $r;
        $svc = new GasDecantService();
        $loc = BranchContext::currentId();
        return view('inventory/decant', ['title' => 'Gas Decanting', 'types' => $svc->candidates($loc), 'recent' => $svc->recent($loc)]);
    }

    /** What the entered rows would do (GET, JSON). Nothing is saved. */
    public function preview()
    {
        if ($r = $this->guard()) return $r;
        $loc = BranchContext::currentId();
        return $this->response->setJSON((new GasDecantService())->plan($loc, $this->input(), BranchContext::latest($loc)));
    }

    public function save()
    {
        if ($r = $this->guard()) return $r;
        try {
            $x = (new GasDecantService())->decant(BranchContext::currentId(), $this->input(), (string) $this->request->getPost('notes'), (int) session()->get('user_id'));
            return redirect()->to('/inventory/decant')->with('success', 'Decanting ' . $x['decant_no'] . ' saved: ' . number_format($x['into'], 3) . ' KG into '
                . $x['targets'] . ' cylinder(s) from ' . $x['sources'] . ' cylinder(s)' . ($x['loss'] > 0 ? ', ' . number_format($x['loss'], 3) . ' KG lost' : '') . '.');
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function void(int $id)
    {
        if ($r = $this->guard()) return $r;
        try {
            $no = (new GasDecantService())->void(BranchContext::currentId(), $id, (string) $this->request->getPost('reason'), (int) session()->get('user_id'));
            return redirect()->to('/inventory/decant')->with('success', 'Decanting ' . $no . ' voided. The cylinders and gas are back as they were.');
        } catch (\Throwable $e) {
            return redirect()->to('/inventory/decant')->with('error', $e->getMessage());
        }
    }
}
