<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tanggal keluar aktual tamu. Diisi saat check-out, sehingga kepulangan lebih awal
 * atau lebih lambat dapat dihitung dengan benar pada laporan revenue.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->date('actual_check_out_date')->nullable();
        });

        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_actual_check_out_check CHECK (actual_check_out_date IS NULL OR actual_check_out_date >= check_in_date)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE reservations DROP CONSTRAINT IF EXISTS reservations_actual_check_out_check');

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn('actual_check_out_date');
        });
    }
};
