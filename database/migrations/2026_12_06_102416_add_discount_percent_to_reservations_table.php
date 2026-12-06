<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Diskon harga kamar per reservasi, dibatasi 0 sampai 50 persen oleh basis data.
 * Hanya pemegang izin rates.manage yang boleh mengisinya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->decimal('discount_percent', 5, 2)->default(0);
        });

        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_discount_check CHECK (discount_percent >= 0 AND discount_percent <= 50)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE reservations DROP CONSTRAINT IF EXISTS reservations_discount_check');

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn('discount_percent');
        });
    }
};
