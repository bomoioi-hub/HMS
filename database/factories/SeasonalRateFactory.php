<?php

namespace Database\Factories;

use App\Models\RoomType;
use App\Models\SeasonalRate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<SeasonalRate>
 */
class SeasonalRateFactory extends Factory
{
    /**
     * Periode default berada jauh di masa depan agar tidak bertabrakan dengan data uji lain.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = Carbon::create(2030, 1, 1)->addDays(fake()->unique()->numberBetween(0, 3000));

        return [
            'room_type_id' => RoomType::factory(),
            'name' => 'Musim '.fake()->word(),
            'start_date' => $start->toDateString(),
            'end_date' => $start->copy()->addDays(6)->toDateString(),
            'rate_per_night' => fake()->numberBetween(300, 3000) * 1000,
            'created_by' => User::factory(),
        ];
    }
}
