<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Reservation;
use App\Models\RestaurantOrder;
use App\Models\RestaurantOrderItem;
use App\Models\RestaurantTable;
use App\Services\Restaurant\RestaurantOrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RestaurantController extends Controller
{
    public function index(): View
    {
        return view('hms.restaurant.index', [
            'tables' => RestaurantTable::with(['orders' => fn ($q) => $q->where('status', RestaurantOrder::STATUS_OPEN)])
                ->where('is_active', true)->orderBy('code')->get(),
            'openOrders' => RestaurantOrder::with('table')
                ->where('status', RestaurantOrder::STATUS_OPEN)->latest()->get(),
            'statusLabels' => RestaurantOrder::STATUS_LABELS,
        ]);
    }

    public function openOrder(Request $request, RestaurantOrderService $service): RedirectResponse
    {
        $validated = $request->validate([
            'restaurant_table_id' => ['nullable', 'integer', 'exists:restaurant_tables,id'],
            'guest_name' => ['nullable', 'string', 'max:150'],
        ]);

        $table = isset($validated['restaurant_table_id']) ? RestaurantTable::find($validated['restaurant_table_id']) : null;

        try {
            $order = $service->open($table, $validated['guest_name'] ?? null, $request->user());
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('restaurant.orders.show', $order);
    }

    public function showOrder(RestaurantOrder $order, RestaurantOrderService $service): View
    {
        $order->load(['table', 'items' => fn ($q) => $q->orderBy('id')]);

        return view('hms.restaurant.order', [
            'order' => $order,
            'categories' => MenuCategory::with(['items' => fn ($q) => $q->where('is_active', true)->orderBy('name')])
                ->where('is_active', true)->orderBy('sort_order')->get(),
            'subtotal' => $service->subtotal($order),
            'itemStatusLabels' => RestaurantOrderItem::STATUS_LABELS,
            'stationLabels' => MenuItem::STATION_LABELS,
            // Tamu yang sedang menginap, untuk dibebankan ke folio.
            'inHouse' => Reservation::with(['guest', 'room'])
                ->where('status', Reservation::CHECKED_IN)->orderBy('room_id')->get(),
            'paymentMethods' => RestaurantOrder::PAYMENT_METHODS,
        ]);
    }

    public function addItem(Request $request, RestaurantOrder $order, RestaurantOrderService $service): RedirectResponse
    {
        $validated = $request->validate([
            'menu_item_id' => ['required', 'integer', 'exists:menu_items,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $service->addItem($order, MenuItem::findOrFail($validated['menu_item_id']), $validated['quantity'], $validated['notes'] ?? null, $request->user());
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Item ditambahkan ke pesanan.');
    }

    public function sendKot(Request $request, RestaurantOrder $order, RestaurantOrderService $service): RedirectResponse
    {
        try {
            $tickets = $service->sendKot($order, $request->user());
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', count($tickets).' KOT dikirim ke dapur atau bar.');
    }

    public function cancelOrder(Request $request, RestaurantOrder $order, RestaurantOrderService $service): RedirectResponse
    {
        try {
            $service->cancelEmptyOrder($order, $request->user());
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('restaurant.index')->with('success', 'Pesanan '.$order->code.' dibatalkan.');
    }

    public function cancelItem(Request $request, RestaurantOrderItem $item, RestaurantOrderService $service): RedirectResponse
    {
        try {
            $service->cancelPendingItem($item, $request->user());
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Item dibatalkan.');
    }

    public function serveItem(Request $request, RestaurantOrderItem $item, RestaurantOrderService $service): RedirectResponse
    {
        try {
            $service->markItemServed($item, $request->user());
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Item ditandai disajikan.');
    }

    public function pay(Request $request, RestaurantOrder $order, RestaurantOrderService $service): RedirectResponse
    {
        $validated = $request->validate([
            'payment_method' => ['required', 'in:'.implode(',', RestaurantOrder::PAYMENT_METHODS)],
        ]);

        try {
            $service->pay($order, $validated['payment_method'], $request->user());
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('restaurant.index')->with('success', 'Pesanan '.$order->code.' lunas.');
    }

    public function chargeToRoom(Request $request, RestaurantOrder $order, RestaurantOrderService $service): RedirectResponse
    {
        $validated = $request->validate([
            'reservation_id' => ['required', 'integer', 'exists:reservations,id'],
        ]);

        try {
            $service->chargeToRoom($order, Reservation::findOrFail($validated['reservation_id']), $request->user());
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('restaurant.index')->with('success', 'Pesanan '.$order->code.' dibebankan ke folio tamu.');
    }

    public function kitchen(): View
    {
        $items = RestaurantOrderItem::with(['order.table'])
            ->whereIn('kitchen_status', [RestaurantOrderItem::SENT, RestaurantOrderItem::READY])
            ->orderBy('created_at')
            ->get()
            ->groupBy('station');

        return view('hms.restaurant.kitchen', [
            'itemsByStation' => $items,
            'stationLabels' => MenuItem::STATION_LABELS,
            'itemStatusLabels' => RestaurantOrderItem::STATUS_LABELS,
        ]);
    }

    public function markReady(Request $request, RestaurantOrderItem $item, RestaurantOrderService $service): RedirectResponse
    {
        try {
            $service->markItemReady($item, $request->user());
        } catch (BusinessRuleException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $item->item_name.' siap disajikan.');
    }
}
