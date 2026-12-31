<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->string('type', 20);
            $table->string('contact_name', 120)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('billing_address', 500)->nullable();
            $table->decimal('credit_limit', 15, 2)->default(0);
            $table->unsignedSmallInteger('payment_terms_days')->default(30);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::statement("ALTER TABLE companies ADD CONSTRAINT companies_type_valid CHECK (type IN ('corporate', 'travel_agent', 'ota', 'government'))");
        DB::statement('ALTER TABLE companies ADD CONSTRAINT companies_credit_limit_nonnegative CHECK (credit_limit >= 0)');

        Schema::table('reservations', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('guest_id')->constrained('companies')->restrictOnDelete();
        });

        // Satu tagihan berasal dari satu entri folio yang dialihkan. Pembatalan mengikuti pembalikan entri tersebut.
        Schema::create('city_ledger_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('reservation_id')->constrained('reservations')->restrictOnDelete();
            $table->foreignId('folio_entry_id')->unique()->constrained('folio_entries')->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->date('invoice_date');
            $table->date('due_date');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'due_date']);
        });

        DB::statement('ALTER TABLE city_ledger_invoices ADD CONSTRAINT city_ledger_invoices_amount_positive CHECK (amount > 0)');

        Schema::create('city_ledger_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_ledger_invoice_id')->constrained('city_ledger_invoices')->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('payment_method', 20);
            $table->string('reference', 100)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index('city_ledger_invoice_id');
        });

        DB::statement('ALTER TABLE city_ledger_payments ADD CONSTRAINT city_ledger_payments_amount_positive CHECK (amount > 0)');
        DB::statement("ALTER TABLE city_ledger_payments ADD CONSTRAINT city_ledger_payments_method_valid CHECK (payment_method IN ('cash', 'card', 'transfer', 'qris'))");
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER city_ledger_payments_no_update_delete
            BEFORE UPDATE OR DELETE ON city_ledger_payments
            FOR EACH ROW EXECUTE FUNCTION journal_rows_immutable();
            SQL);

        // Seeder bagan akun juga memasukkan akun ini, sehingga penambahan aman untuk basis data baru maupun lama.
        DB::table('accounts')->insertOrIgnore([
            'code' => '1202',
            'name' => 'Piutang City Ledger',
            'type' => 'asset',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Akun 1202 tidak dihapus, karena jurnal yang sudah diposting mungkin merujuknya. */
    public function down(): void
    {
        Schema::dropIfExists('city_ledger_payments');
        Schema::dropIfExists('city_ledger_invoices');
        Schema::table('reservations', fn (Blueprint $table) => $table->dropConstrainedForeignId('company_id'));
        Schema::dropIfExists('companies');
    }
};
