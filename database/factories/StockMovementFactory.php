<?php

namespace Database\Factories;

use App\Models\InventoryItem;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * Default berupa penerimaan kecil. Pergerakan nyata harus dicatat lewat InventoryService.
 *
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'inventory_item_id' => InventoryItem::factory(),
            'type' => StockMovement::RECEIPT,
            'quantity' => '1.000',
            'amount' => '10000.00',
            'payment_method' => 'cash',
            'note' => null,
            'created_by' => null,
            'created_at' => Carbon::now(),
        ];
    }
}
