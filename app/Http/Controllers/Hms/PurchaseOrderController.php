<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\Supplier;
use App\Services\Inventory\PurchaseOrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PurchaseOrderController extends Controller
{
    public function index(): View
    {
        return view('hms.purchase-orders.index', [
            'orders' => PurchaseOrder::with('supplier')->orderByDesc('id')->paginate(20),
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(),
            'items' => InventoryItem::where('is_active', true)->orderBy('code')->get(),
            'paymentMethods' => ['cash' => 'Tunai', 'card' => 'Kartu', 'transfer' => 'Transfer', 'qris' => 'QRIS'],
        ]);
    }

    public function show(PurchaseOrder $order): View
    {
        return view('hms.purchase-orders.show', [
            'order' => $order->load(['supplier', 'lines.item']),
        ]);
    }

    public function store(Request $request, PurchaseOrderService $orders): RedirectResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'note' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['nullable', 'integer', 'exists:inventory_items,id'],
            'lines.*.quantity' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
            'lines.*.unit_cost' => ['nullable', 'numeric', 'gte:0', 'max:999999999999'],
        ]);

        $lines = collect($validated['lines'])
            ->filter(fn (array $line) => ! empty($line['item_id']) && ! empty($line['quantity']))
            ->map(fn (array $line) => [
                'item' => InventoryItem::findOrFail($line['item_id']),
                'quantity' => (string) $line['quantity'],
                'unit_cost' => isset($line['unit_cost']) && $line['unit_cost'] !== '' ? (string) $line['unit_cost'] : null,
            ])
            ->values()
            ->all();

        try {
            $order = $orders->create(
                Supplier::findOrFail($validated['supplier_id']),
                $lines,
                $request->user(),
                $validated['note'] ?? null,
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('purchase-orders.show', $order)->with('success', 'Pesanan pembelian '.$order->number.' dibuat.');
    }

    public function receive(Request $request, PurchaseOrderLine $line, PurchaseOrderService $orders): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'total_cost' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $orders->receiveLine(
                $line,
                (string) $validated['quantity'],
                (string) $validated['total_cost'],
                $request->user(),
                $validated['note'] ?? null,
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Penerimaan dicatat sebagai utang kepada pemasok dan dijurnal.');
    }

    public function approve(Request $request, PurchaseOrder $order, PurchaseOrderService $orders): RedirectResponse
    {
        try {
            $approved = $orders->approve($order, $request->user());
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        $message = $approved->status === PurchaseOrder::PENDING_SECOND_APPROVAL
            ? 'Persetujuan tingkat pertama dicatat. Pesanan memerlukan persetujuan tingkat kedua.'
            : 'Pesanan disetujui dan dapat diterima sesuai jumlah pesanan.';

        return back()->with('success', $message);
    }

    public function reject(Request $request, PurchaseOrder $order, PurchaseOrderService $orders): RedirectResponse
    {
        $validated = $request->validate([
            'decision_note' => ['required', 'string', 'max:255'],
        ]);

        try {
            $orders->reject($order, $request->user(), $validated['decision_note']);
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pesanan ditolak.');
    }

    public function cancel(Request $request, PurchaseOrder $order, PurchaseOrderService $orders): RedirectResponse
    {
        try {
            $orders->cancel($order, $request->user());
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pesanan dibatalkan.');
    }
}
