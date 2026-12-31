<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_night_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->restrictOnDelete();
            $table->date('night');
            $table->foreignId('folio_entry_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['reservation_id', 'night']);
        });

        // Tamu yang sudah check-in sebelum perubahan ini telah dibebankan penuh untuk seluruh malam yang dipesan.
        // Malam-malam itu ditandai agar tidak ditagih lagi oleh night audit.
        DB::statement(<<<'SQL'
            INSERT INTO room_night_charges (reservation_id, night)
            SELECT r.id, n::date
            FROM reservations r
            CROSS JOIN LATERAL generate_series(r.check_in_date::timestamp, r.check_out_date::timestamp - INTERVAL '1 day', INTERVAL '1 day') AS n
            WHERE r.status = 'checked_in'
              AND EXISTS (
                  SELECT 1 FROM folios f JOIN folio_entries e ON e.folio_id = f.id
                  WHERE f.reservation_id = r.id AND e.type = 'charge' AND e.category = 'room'
              )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('room_night_charges');
    }
};
