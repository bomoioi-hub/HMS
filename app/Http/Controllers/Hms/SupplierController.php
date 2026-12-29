<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Services\Accounting\Money;
use App\Services\Inventory\SupplierService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SupplierController extends Controller
{
    public function index(SupplierService $suppliers): View
    {
        $outstandingCents = $suppliers->outstandingCentsByIds();
        $list = Supplier::orderBy('code')->get()->map(fn (Supplier $supplier) => [
            'supplier' => $supplier,
            'outstanding' => Money::fromCents($outstandingCents[$supplier->id] ?? 0),
        ]);

        return view('hms.suppliers.index', [
            'suppliers' => $list,
            'paymentMethods' => ['cash' => 'Tunai', 'card' => 'Kartu', 'transfer' => 'Transfer', 'qris' => 'QRIS'],
        ]);
    }

    public function store(Request $request, SupplierService $suppliers): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:suppliers,code'],
            'name' => ['required', 'string', 'max:120'],
        ], ['code.unique' => 'Kode pemasok sudah dipakai.']);

        try {
            $suppliers->create($validated['code'], $validated['name'], $request->user());
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pemasok berhasil ditambahkan.');
    }

    public function pay(Request $request, Supplier $supplier, SupplierService $suppliers): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'payment_method' => ['required', 'in:cash,card,transfer,qris'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $suppliers->pay($supplier, (string) $validated['amount'], $validated['payment_method'], $request->user(), $validated['note'] ?? null);
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pembayaran utang dicatat dan dijurnal.');
    }
}
