<?php

namespace Database\Factories;

use App\Models\HotelProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HotelProfile>
 */
class HotelProfileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'logo_mime' => null,
            'logo_base64' => null,
        ];
    }
}
