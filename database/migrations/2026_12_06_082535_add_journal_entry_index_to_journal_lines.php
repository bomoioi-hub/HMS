<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Trigger keseimbangan jurnal dan pembacaan jurnal per kejadian mencari baris berdasarkan journal_entry_id.
     * Tanpa indeks, setiap pemeriksaan memindai seluruh tabel baris jurnal.
     */
    public function up(): void
    {
        Schema::table('journal_lines', function (Blueprint $table) {
            $table->index('journal_entry_id');
        });
    }

    public function down(): void
    {
        Schema::table('journal_lines', function (Blueprint $table) {
            $table->dropIndex(['journal_entry_id']);
        });
    }
};
