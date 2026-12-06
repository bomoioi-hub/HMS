<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Referensi kartu disimpan terenkripsi segera setelah encoder mengonfirmasi,
        // agar penerbitan yang terhenti bisa diselesaikan tanpa mengodekan ulang kartu.
        Schema::table('rfid_card_issuances', function (Blueprint $table) {
            $table->text('card_reference_encrypted')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rfid_card_issuances', function (Blueprint $table) {
            $table->dropColumn('card_reference_encrypted');
        });
    }
};
