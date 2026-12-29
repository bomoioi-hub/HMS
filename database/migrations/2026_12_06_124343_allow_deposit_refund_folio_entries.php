<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Pengembalian deposit dicatat sebagai jenis entri sendiri agar jurnalnya mendebit
     * kewajiban deposit, bukan piutang tamu.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE folio_entries DROP CONSTRAINT folio_entries_type_valid');
        DB::statement("ALTER TABLE folio_entries ADD CONSTRAINT folio_entries_type_valid CHECK (type IN ('charge', 'payment', 'deposit', 'refund', 'credit_note', 'deposit_refund'))");
    }

    /**
     * Gagal jika sudah ada entri deposit_refund. Hapus atau ubah entri tersebut terlebih dahulu.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE folio_entries DROP CONSTRAINT folio_entries_type_valid');
        DB::statement("ALTER TABLE folio_entries ADD CONSTRAINT folio_entries_type_valid CHECK (type IN ('charge', 'payment', 'deposit', 'refund', 'credit_note'))");
    }
};
