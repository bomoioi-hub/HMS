<?php

namespace Database\Factories;

use App\Models\InventoryItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Barang dengan saldo nol. Saldo hanya boleh berubah lewat InventoryService agar jurnal ikut tercatat.
 *
 * @extends Factory<InventoryItem>
 */
class InventoryItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('UJI-###'),
            'name' => 'Barang uji '.fake()->word(),
            'unit' => 'pcs',
            'on_hand' => '0.000',
            'stock_value' => '0.00',
            'is_active' => true,
        ];
    }
}
