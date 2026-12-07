<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Stok minimum per barang. Kosong berarti barang tidak diberi peringatan stok menipis.
     */
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->decimal('minimum_quantity', 15, 3)->nullable()->after('on_hand');
        });

        DB::statement('ALTER TABLE inventory_items ADD CONSTRAINT inventory_items_minimum_non_negative CHECK (minimum_quantity IS NULL OR minimum_quantity >= 0)');
    }

    public function down(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->dropColumn('minimum_quantity');
        });
    }
};
