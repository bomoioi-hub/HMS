<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Referensi kartu dari vendor perlu tersedia kembali untuk pencabutan.
     * Nilainya disimpan terenkripsi (cast 'encrypted'), sedangkan reference_hash
     * hanya dipakai untuk pencarian dan pencegahan duplikasi.
     */
    public function up(): void
    {
        Schema::table('rfid_cards', function (Blueprint $table) {
            $table->text('reference_encrypted')->nullable()->after('reference_hash');
        });
    }

    public function down(): void
    {
        Schema::table('rfid_cards', function (Blueprint $table) {
            $table->dropColumn('reference_encrypted');
        });
    }
};
