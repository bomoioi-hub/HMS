<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ekstensi tepercaya (trusted) di PostgreSQL 13+; dibutuhkan untuk
        // exclusion constraint pada reservasi (lihat migrasi reservations).
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        Schema::create('room_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 100);
            $table->decimal('base_rate', 15, 2);
            $table->decimal('extra_bed_rate', 15, 2)->default(0);
            $table->unsignedSmallInteger('max_capacity')->default(2);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::statement('ALTER TABLE room_types ADD CONSTRAINT room_types_rates_nonnegative CHECK (base_rate >= 0 AND extra_bed_rate >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('room_types');
    }
};
