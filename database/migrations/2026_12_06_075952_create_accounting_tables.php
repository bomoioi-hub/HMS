<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name', 120);
            $table->string('type', 10); // asset, liability, equity, revenue, expense
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_type_valid CHECK (type IN ('asset', 'liability', 'equity', 'revenue', 'expense'))");

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->date('entry_date');
            $table->string('description', 255);
            $table->string('source_type', 30)->nullable(); // folio_entry, restaurant_order
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('reversal_of_id')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('entry_date');
            // Satu kejadian sumber hanya boleh menghasilkan satu jurnal.
            $table->unique(['source_type', 'source_id']);
        });

        DB::statement('ALTER TABLE journal_entries ADD CONSTRAINT journal_entries_source_pair CHECK ((source_type IS NULL) = (source_id IS NULL))');

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->decimal('debit', 15, 2)->default(0);
            $table->decimal('credit', 15, 2)->default(0);
            $table->timestamps();

            $table->index(['account_id', 'journal_entry_id']);
        });

        // Setiap baris hanya boleh berisi satu sisi, dan nominalnya tidak boleh negatif.
        DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT journal_lines_one_side CHECK (debit >= 0 AND credit >= 0 AND ((debit > 0 AND credit = 0) OR (credit > 0 AND debit = 0)))');

        // Jurnal yang sudah diposting tidak boleh diubah atau dihapus. Koreksi memakai jurnal pembalik.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION journal_rows_immutable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Jurnal tidak boleh diubah atau dihapus. Gunakan jurnal pembalik.';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER journal_entries_no_update_delete
            BEFORE UPDATE OR DELETE ON journal_entries
            FOR EACH ROW EXECUTE FUNCTION journal_rows_immutable();

            CREATE TRIGGER journal_lines_no_update_delete
            BEFORE UPDATE OR DELETE ON journal_lines
            FOR EACH ROW EXECUTE FUNCTION journal_rows_immutable();
            SQL);

        // Setiap jurnal wajib memiliki minimal dua baris dan total debit sama dengan total kredit.
        // Dicek saat transaksi di-commit, sehingga baris yang disisipkan satu per satu tetap diuji sebagai satu jurnal utuh.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION journal_entry_must_balance() RETURNS trigger AS $$
            DECLARE
                total_debit NUMERIC;
                total_credit NUMERIC;
                line_count INTEGER;
            BEGIN
                SELECT COALESCE(SUM(debit), 0), COALESCE(SUM(credit), 0), COUNT(*)
                INTO total_debit, total_credit, line_count
                FROM journal_lines
                WHERE journal_entry_id = NEW.journal_entry_id;

                IF line_count < 2 OR total_debit <> total_credit THEN
                    RAISE EXCEPTION 'Jurnal % tidak seimbang: debit %, kredit %', NEW.journal_entry_id, total_debit, total_credit;
                END IF;

                RETURN NULL;
            END;
            $$ LANGUAGE plpgsql;

            CREATE CONSTRAINT TRIGGER journal_lines_must_balance
            AFTER INSERT ON journal_lines
            DEFERRABLE INITIALLY DEFERRED
            FOR EACH ROW EXECUTE FUNCTION journal_entry_must_balance();
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS journal_lines_must_balance ON journal_lines');
        DB::statement('DROP FUNCTION IF EXISTS journal_entry_must_balance()');
        DB::statement('DROP TRIGGER IF EXISTS journal_lines_no_update_delete ON journal_lines');
        DB::statement('DROP TRIGGER IF EXISTS journal_entries_no_update_delete ON journal_entries');
        DB::statement('DROP FUNCTION IF EXISTS journal_rows_immutable()');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('accounts');
    }
};
