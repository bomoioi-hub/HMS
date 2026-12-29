<?php

namespace Database\Factories;

use App\Models\RoomType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<RoomType>
 */
class RoomTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => Str::upper(Str::random(8)),
            'name' => 'Tipe '.fake()->unique()->word(),
            'base_rate' => 950000,
            'extra_bed_rate' => 100000,
            'max_capacity' => 2,
            'description' => null,
            'is_active' => true,
        ];
    }
}
