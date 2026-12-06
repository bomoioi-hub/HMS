<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->foreignId('guest_id')->constrained('guests')->restrictOnDelete();
            $table->foreignId('room_type_id')->constrained('room_types')->restrictOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('rooms')->restrictOnDelete();
            $table->date('check_in_date');
            $table->date('check_out_date');
            $table->unsignedSmallInteger('adults')->default(1);
            $table->unsignedSmallInteger('children')->default(0);
            $table->string('status', 20)->default('confirmed');
            $table->string('source', 30)->default('direct');
            $table->decimal('rate_per_night', 15, 2);
            $table->decimal('deposit_amount', 15, 2)->default(0);
            $table->string('group_code', 30)->nullable()->index();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'check_in_date']);
        });

        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_dates_valid CHECK (check_out_date > check_in_date)");
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_status_valid CHECK (status IN ('confirmed', 'checked_in', 'checked_out', 'cancelled', 'no_show'))");
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_rates_nonnegative CHECK (rate_per_night >= 0 AND deposit_amount >= 0)");

        // Pencegahan double booking di level database: dua reservasi aktif
        // untuk kamar yang sama tidak boleh memiliki rentang malam yang beririsan.
        // Rentang '[)' berarti tanggal check-out tidak dihitung sebagai malam menginap,
        // sehingga tamu keluar jam 12 dan tamu masuk hari yang sama tidak bentrok.
        DB::statement("
            ALTER TABLE reservations ADD CONSTRAINT reservations_no_room_overlap
            EXCLUDE USING gist (
                room_id WITH =,
                daterange(check_in_date, check_out_date, '[)') WITH &&
            )
            WHERE (status IN ('confirmed', 'checked_in') AND room_id IS NOT NULL)
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
