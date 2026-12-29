<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kebutuhan linen dan perlengkapan standar per tipe kamar. Angka ini adalah rekaan awal
     * dan dapat diubah kapan saja tanpa mengubah kode.
     */
    public function up(): void
    {
        Schema::create('room_type_supplies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_type_id')->constrained('room_types')->restrictOnDelete();
            $table->foreignId('inventory_item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->decimal('quantity_per_clean', 15, 3);
            $table->timestamps();

            $table->unique(['room_type_id', 'inventory_item_id']);
        });

        DB::statement('ALTER TABLE room_type_supplies ADD CONSTRAINT room_type_supplies_quantity_positive CHECK (quantity_per_clean > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('room_type_supplies');
    }
};
