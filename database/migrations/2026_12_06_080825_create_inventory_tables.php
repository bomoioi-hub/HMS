<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Saldo barang disimpan sebagai kuantitas dan nilai persediaan, dengan biaya rata-rata bergerak.
        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('unit', 20);
            $table->decimal('on_hand', 15, 3)->default(0);
            $table->decimal('stock_value', 15, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::statement('ALTER TABLE inventory_items ADD CONSTRAINT inventory_items_non_negative CHECK (on_hand >= 0 AND stock_value >= 0)');
        DB::statement('ALTER TABLE inventory_items ADD CONSTRAINT inventory_items_zero_value CHECK (on_hand > 0 OR stock_value = 0)');

        // Riwayat pergerakan bersifat append-only, sama seperti folio dan jurnal.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_item_id')->constrained('inventory_items')->restrictOnDelete();
            $table->string('type', 10); // receipt, issue
            $table->decimal('quantity', 15, 3);
            $table->decimal('amount', 15, 2); // nilai total pergerakan, selalu positif
            $table->string('payment_method', 20)->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['inventory_item_id', 'id']);
        });

        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_type_valid CHECK (type IN ('receipt', 'issue'))");
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_positive CHECK (quantity > 0 AND amount >= 0)');

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER stock_movements_no_update_delete
            BEFORE UPDATE OR DELETE ON stock_movements
            FOR EACH ROW EXECUTE FUNCTION journal_rows_immutable();
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS stock_movements_no_update_delete ON stock_movements');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('inventory_items');
    }
};
