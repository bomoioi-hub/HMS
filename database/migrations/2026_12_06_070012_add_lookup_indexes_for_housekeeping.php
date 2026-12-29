<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

/**
 * PostgreSQL tidak membuat indeks otomatis pada kolom kunci asing. Indeks ini
 * mempercepat pencarian riwayat per kamar dan per inspeksi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('housekeeping_tasks', fn (Blueprint $t) => $t->index('room_id'));
        Schema::table('room_inspections', fn (Blueprint $t) => $t->index('room_id'));
        Schema::table('inspection_photos', fn (Blueprint $t) => $t->index('room_inspection_id'));
        Schema::table('room_issues', fn (Blueprint $t) => $t->index('room_id'));
        Schema::table('lost_items', fn (Blueprint $t) => $t->index('room_id'));
    }

    public function down(): void
    {
        Schema::table('housekeeping_tasks', fn (Blueprint $t) => $t->dropIndex(['room_id']));
        Schema::table('room_inspections', fn (Blueprint $t) => $t->dropIndex(['room_id']));
        Schema::table('inspection_photos', fn (Blueprint $t) => $t->dropIndex(['room_inspection_id']));
        Schema::table('room_issues', fn (Blueprint $t) => $t->dropIndex(['room_id']));
        Schema::table('lost_items', fn (Blueprint $t) => $t->dropIndex(['room_id']));
    }
};
