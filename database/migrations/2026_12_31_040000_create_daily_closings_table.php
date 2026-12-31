<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_closings', function (Blueprint $table) {
            $table->id();
            $table->date('business_date')->unique();
            $table->jsonb('summary');
            $table->string('notes', 1000)->nullable();
            $table->foreignId('closed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        // Laporan hari yang sudah ditutup adalah arsip, sehingga tidak dapat diubah atau dihapus.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION daily_closings_immutable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Laporan tutup hari tidak boleh diubah atau dihapus.';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER daily_closings_no_update_delete
            BEFORE UPDATE OR DELETE ON daily_closings
            FOR EACH ROW EXECUTE FUNCTION daily_closings_immutable();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_closings');
        DB::statement('DROP FUNCTION IF EXISTS daily_closings_immutable()');
    }
};
