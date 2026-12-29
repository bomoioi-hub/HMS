<?php

namespace Database\Factories;

use App\Models\InventoryItem;
use App\Models\RoomType;
use App\Models\RoomTypeSupply;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoomTypeSupply>
 */
class RoomTypeSupplyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'room_type_id' => RoomType::factory(),
            'inventory_item_id' => InventoryItem::factory(),
            'quantity_per_clean' => '2.000',
        ];
    }
}
