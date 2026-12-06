<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pemakaian linen dan perlengkapan dapat dikaitkan ke kamar, sehingga biayanya bisa ditelusuri per kamar.
     */
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('room_id')->nullable()->after('supplier_id')->constrained('rooms')->restrictOnDelete();
            $table->index('room_id');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropForeign(['room_id']);
            $table->dropIndex(['room_id']);
            $table->dropColumn('room_id');
        });
    }
};
