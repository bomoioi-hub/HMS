<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->string('number', 10)->unique();
            $table->smallInteger('floor');
            $table->foreignId('room_type_id')->constrained('room_types')->restrictOnDelete();
            $table->string('bed_configuration', 50)->nullable();
            $table->string('status', 30)->default('vacant_clean');
            $table->json('facilities')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('status');
        });

        // Daftar status kamar dijaga di level database, bukan hanya di aplikasi.
        DB::statement("ALTER TABLE rooms ADD CONSTRAINT rooms_status_valid CHECK (status IN (
            'vacant_clean', 'occupied', 'reserved', 'vacant_dirty',
            'cleaning_in_progress', 'inspected_ready', 'out_of_order', 'out_of_service'
        ))");
    }

    public function down(): void
    {
        Schema::dropIfExists('rooms');
    }
};
