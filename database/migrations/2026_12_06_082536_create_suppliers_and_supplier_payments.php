<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Pembayaran kepada pemasok bersifat append-only, sama seperti pergerakan persediaan.
        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('payment_method', 20);
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index('supplier_id');
        });

        DB::statement('ALTER TABLE supplier_payments ADD CONSTRAINT supplier_payments_amount_positive CHECK (amount > 0)');
        DB::statement("ALTER TABLE supplier_payments ADD CONSTRAINT supplier_payments_method_valid CHECK (payment_method IN ('cash', 'card', 'transfer', 'qris'))");
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER supplier_payments_no_update_delete
            BEFORE UPDATE OR DELETE ON supplier_payments
            FOR EACH ROW EXECUTE FUNCTION journal_rows_immutable();
            SQL);

        // Pembelian kredit mencatat pemasok sebagai sumber utang. Pembelian tunai tidak memerlukan pemasok.
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('supplier_id')->nullable()->after('inventory_item_id')->constrained('suppliers')->restrictOnDelete();
            $table->index('supplier_id');
        });

        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_credit_needs_supplier CHECK (type <> 'receipt' OR payment_method IS NOT NULL OR supplier_id IS NOT NULL)");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT IF EXISTS stock_movements_credit_needs_supplier');
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropForeign(['supplier_id']);
            $table->dropIndex(['supplier_id']);
            $table->dropColumn('supplier_id');
        });

        DB::statement('DROP TRIGGER IF EXISTS supplier_payments_no_update_delete ON supplier_payments');
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('suppliers');
    }
};
