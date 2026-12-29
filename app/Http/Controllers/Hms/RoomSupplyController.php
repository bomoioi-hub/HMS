<?php

namespace App\Http\Controllers\Hms;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\RoomType;
use App\Models\RoomTypeSupply;
use App\Services\Housekeeping\RoomSupplyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RoomSupplyController extends Controller
{
    public function index(): View
    {
        return view('hms.inventory.linen', [
            'roomTypes' => RoomType::where('is_active', true)
                ->with(['supplies.item'])
                ->orderBy('name')
                ->get(),
            'items' => InventoryItem::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, RoomSupplyService $service): RedirectResponse
    {
        $validated = $request->validate([
            'room_type_id' => ['required', 'integer', 'exists:room_types,id'],
            'inventory_item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'quantity_per_clean' => ['required', 'numeric', 'gt:0', 'max:999999.999'],
        ]);

        try {
            $service->setRequirement(
                RoomType::findOrFail($validated['room_type_id']),
                InventoryItem::findOrFail($validated['inventory_item_id']),
                (string) $validated['quantity_per_clean'],
                $request->user(),
            );
        } catch (BusinessRuleException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('inventory.linen.index')->with('success', 'Kebutuhan linen disimpan.');
    }

    public function destroy(Request $request, RoomTypeSupply $supply, RoomSupplyService $service): RedirectResponse
    {
        $service->removeRequirement($supply, $request->user());

        return redirect()->route('inventory.linen.index')->with('success', 'Kebutuhan linen dihapus.');
    }
}
