<?php

namespace Database\Factories;

use App\Models\JournalEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Hanya menyiapkan kepala jurnal. Baris debit dan kredit harus ditambahkan lewat JournalService
 * agar aturan keseimbangan tetap berlaku.
 *
 * @extends Factory<JournalEntry>
 */
class JournalEntryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'entry_date' => now('Asia/Jakarta')->toDateString(),
            'description' => fake()->sentence(4),
            'source_type' => null,
            'source_id' => null,
            'reversal_of_id' => null,
            'created_by' => null,
        ];
    }
}
