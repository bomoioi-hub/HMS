<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Services\Inventory\InventoryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    public function index(): View
    {
        return view('hms.inventory.index', [
            'items' => InventoryItem::orderBy('code')->get(),
            'paymentMethods' => ['cash' => 'Tunai', 'card' => 'Kartu', 'transfer' => 'Transfer', 'qris' => 'QRIS'],
        ]);
    }

    public function show(InventoryItem $item): View
    {
        return view('hms.inventory.show', [
            'item' => $item,
            'movements' => $item->movements()->with('creator')->paginate(30),
        ]);
    }

    public function storeItem(Request $request, InventoryService $inventory): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:120'],
            'unit' => ['required', 'string', 'max:20'],
        ]);

        try {
            $inventory->createItem($validated['code'], $validated['name'], $validated['unit'], $request->user());
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Barang persediaan berhasil ditambahkan.');
    }

    public function receive(Request $request, InventoryItem $item, InventoryService $inventory): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'total_cost' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'payment_method' => ['required', 'in:cash,card,transfer,qris'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $inventory->receive(
                $item,
                (string) $validated['quantity'],
                (string) $validated['total_cost'],
                $validated['payment_method'],
                $request->user(),
                $validated['note'] ?? null,
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Penerimaan dicatat dan dijurnal.');
    }

    public function issue(Request $request, InventoryItem $item, InventoryService $inventory): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $inventory->issue($item, (string) $validated['quantity'], $request->user(), $validated['note'] ?? null);
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pemakaian dicatat dengan biaya rata-rata dan dijurnal.');
    }
}
