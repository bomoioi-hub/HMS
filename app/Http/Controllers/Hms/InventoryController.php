<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\Room;
use App\Models\Supplier;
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
            'lowStockItems' => InventoryItem::where('is_active', true)
                ->whereNotNull('minimum_quantity')
                ->whereColumn('on_hand', '<=', 'minimum_quantity')
                ->orderBy('code')
                ->get(),
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(),
            'rooms' => Room::where('is_active', true)->orderBy('number')->get(),
            'paymentMethods' => ['cash' => 'Tunai', 'card' => 'Kartu', 'transfer' => 'Transfer', 'qris' => 'QRIS'],
        ]);
    }

    public function show(InventoryItem $item): View
    {
        return view('hms.inventory.show', [
            'item' => $item,
            'movements' => $item->movements()->with(['creator', 'room'])->paginate(30),
        ]);
    }

    public function storeItem(Request $request, InventoryService $inventory): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:inventory_items,code'],
            'name' => ['required', 'string', 'max:120'],
            'unit' => ['required', 'string', 'max:20'],
        ], ['code.unique' => 'Kode barang sudah dipakai.']);

        try {
            $inventory->createItem($validated['code'], $validated['name'], $validated['unit'], $request->user());
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Barang persediaan berhasil ditambahkan.');
    }

    public function updateItem(Request $request, InventoryItem $item, InventoryService $inventory): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'unit' => ['required', 'string', 'max:20'],
            'minimum_quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);

        try {
            $inventory->updateItem(
                $item,
                $validated['name'],
                $validated['unit'],
                isset($validated['minimum_quantity']) ? (string) $validated['minimum_quantity'] : null,
                $request->user(),
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Data barang '.$item->code.' berhasil diperbarui.');
    }

    public function setItemActive(Request $request, InventoryItem $item, InventoryService $inventory): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $inventory->setActive($item, (bool) $validated['is_active'], $request->user());

        return back()->with('success', $validated['is_active']
            ? 'Barang '.$item->code.' diaktifkan kembali.'
            : 'Barang '.$item->code.' dinonaktifkan.');
    }

    public function receive(Request $request, InventoryItem $item, InventoryService $inventory): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'total_cost' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            // Kosong berarti pembelian kredit, yang mewajibkan pemasok.
            'payment_method' => ['nullable', 'in:cash,card,transfer,qris'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $inventory->receive(
                $item,
                (string) $validated['quantity'],
                (string) $validated['total_cost'],
                $validated['payment_method'] ?? null,
                $request->user(),
                $validated['note'] ?? null,
                isset($validated['supplier_id']) ? Supplier::findOrFail($validated['supplier_id']) : null,
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Penerimaan dicatat dan dijurnal.');
    }

    public function count(Request $request, InventoryItem $item, InventoryService $inventory): RedirectResponse
    {
        $validated = $request->validate([
            'counted_quantity' => ['required', 'numeric', 'min:0', 'max:999999999'],
            // Wajib hanya jika saldo sistem kosong dan ada selisih lebih.
            'unit_cost' => ['nullable', 'numeric', 'gt:0', 'max:999999999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $movement = $inventory->count(
                $item,
                (string) $validated['counted_quantity'],
                isset($validated['unit_cost']) ? (string) $validated['unit_cost'] : null,
                $request->user(),
                $validated['note'] ?? null,
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', $movement === null
            ? 'Hasil hitung sama dengan saldo sistem. Tidak ada koreksi.'
            : 'Stock opname dicatat dan dijurnal sebagai selisih persediaan.');
    }

    public function issue(Request $request, InventoryItem $item, InventoryService $inventory): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'note' => ['nullable', 'string', 'max:255'],
            'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
        ]);

        try {
            $inventory->issue(
                $item,
                (string) $validated['quantity'],
                $request->user(),
                $validated['note'] ?? null,
                isset($validated['room_id']) ? Room::findOrFail($validated['room_id']) : null,
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pemakaian dicatat dengan biaya rata-rata dan dijurnal.');
    }
}
