<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Stock opname mencatat selisih hitung fisik sebagai pergerakan koreksi, masuk (adjustment_in)
     * atau keluar (adjustment_out), agar riwayat tetap menunjukkan asal setiap perubahan saldo.
     */
    public function up(): void
    {
        // Kolom awalnya varchar(10), terlalu pendek untuk "adjustment_out".
        DB::statement('ALTER TABLE stock_movements ALTER COLUMN type TYPE VARCHAR(20)');
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT stock_movements_type_valid');
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_type_valid CHECK (type IN ('receipt', 'issue', 'adjustment_in', 'adjustment_out'))");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM stock_movements WHERE type IN ('adjustment_in', 'adjustment_out')");
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT stock_movements_type_valid');
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_type_valid CHECK (type IN ('receipt', 'issue'))");
    }
};
