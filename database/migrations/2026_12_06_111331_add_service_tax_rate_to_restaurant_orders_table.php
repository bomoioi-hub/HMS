<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tarif service charge yang dipakai saat pesanan ditutup, sehingga nominal service charge
 * dapat diverifikasi ulang saat dijurnal. Pesanan lama yang belum memilikinya tetap diterima
 * dengan nominal tersimpan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table) {
            $table->foreignId('service_tax_rate_id')->nullable()->constrained('tax_rates')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_tax_rate_id');
        });
    }
};
