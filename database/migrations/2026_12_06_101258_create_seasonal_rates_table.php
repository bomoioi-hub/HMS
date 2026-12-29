<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kalender tarif musiman per tipe kamar. Setiap periode berlaku untuk malam-malam
 * dengan tanggal dalam rentang start_date sampai end_date (keduanya termasuk).
 * Dua periode untuk tipe kamar yang sama tidak boleh tumpang tindih.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        Schema::create('seasonal_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_type_id')->constrained('room_types')->restrictOnDelete();
            $table->string('name', 100);
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('rate_per_night', 15, 2);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE seasonal_rates ADD CONSTRAINT seasonal_rates_period_check CHECK (end_date >= start_date)');
        DB::statement('ALTER TABLE seasonal_rates ADD CONSTRAINT seasonal_rates_rate_check CHECK (rate_per_night > 0)');

        DB::statement(<<<'SQL'
            ALTER TABLE seasonal_rates ADD CONSTRAINT seasonal_rates_no_overlap EXCLUDE USING gist (
                room_type_id WITH =,
                daterange(start_date, end_date, '[]') WITH &&
            )
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('seasonal_rates');
    }
};
