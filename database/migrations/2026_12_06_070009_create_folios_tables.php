<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('folios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->unique()->constrained('reservations')->restrictOnDelete();
            $table->string('status', 10)->default('open'); // open, closed
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE folios ADD CONSTRAINT folios_status_valid CHECK (status IN ('open', 'closed'))");

        // Entri folio bersifat append-only: aplikasi tidak menyediakan jalur ubah atau hapus.
        // Koreksi dilakukan dengan entri pembalik (reversal) yang merujuk entri asal.
        Schema::create('folio_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('folio_id')->constrained('folios')->restrictOnDelete();
            $table->string('type', 20);      // charge, payment, deposit, refund, credit_note
            $table->string('category', 30);  // room, restaurant, service, laundry, tax, deposit, payment, adjustment
            $table->string('description', 255);
            $table->decimal('amount', 15, 2);
            $table->foreignId('reversal_of_id')->nullable()->unique()->constrained('folio_entries')->restrictOnDelete();
            $table->string('payment_method', 20)->nullable(); // cash, card, transfer, qris
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['folio_id', 'type']);
        });

        DB::statement("ALTER TABLE folio_entries ADD CONSTRAINT folio_entries_type_valid CHECK (type IN ('charge', 'payment', 'deposit', 'refund', 'credit_note'))");
        DB::statement("ALTER TABLE folio_entries ADD CONSTRAINT folio_entries_amount_positive CHECK (amount > 0)");

        // Mencegah perubahan atau penghapusan baris entri folio dari sisi basis data.
        DB::statement("
            CREATE OR REPLACE FUNCTION folio_entries_immutable() RETURNS trigger AS \$\$
            BEGIN
                RAISE EXCEPTION 'Entri folio tidak boleh diubah atau dihapus. Gunakan entri pembalik.';
            END;
            \$\$ LANGUAGE plpgsql
        ");
        DB::statement("
            CREATE TRIGGER folio_entries_no_update_delete
            BEFORE UPDATE OR DELETE ON folio_entries
            FOR EACH ROW EXECUTE FUNCTION folio_entries_immutable()
        ");
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS folio_entries_no_update_delete ON folio_entries');
        DB::statement('DROP FUNCTION IF EXISTS folio_entries_immutable()');
        Schema::dropIfExists('folio_entries');
        Schema::dropIfExists('folios');
    }
};
