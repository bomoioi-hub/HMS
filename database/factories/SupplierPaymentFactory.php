<?php

namespace Database\Factories;

use App\Models\Supplier;
use App\Models\SupplierPayment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * Hanya untuk data uji. Pembayaran nyata harus dicatat lewat SupplierService agar jurnal ikut tercatat.
 *
 * @extends Factory<SupplierPayment>
 */
class SupplierPaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'supplier_id' => Supplier::factory(),
            'amount' => '10000.00',
            'payment_method' => 'cash',
            'note' => null,
            'created_by' => null,
            'created_at' => Carbon::now(),
        ];
    }
}
