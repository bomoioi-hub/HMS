<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Estimasi nilai pesanan dipakai untuk menentukan apakah persetujuan tingkat kedua diperlukan.
     */
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreignId('first_approved_by')->nullable()->after('approved_by')->constrained('users')->nullOnDelete();
            $table->timestamp('first_approved_at')->nullable()->after('first_approved_by');
            $table->decimal('estimated_total', 15, 2)->default(0)->after('status');
        });

        DB::statement('ALTER TABLE purchase_orders ADD CONSTRAINT purchase_orders_estimated_total_nonnegative CHECK (estimated_total >= 0)');
        // 'pending_second_approval' lebih panjang dari 20 karakter yang dipakai saat status pertama kali dibuat.
        DB::statement('ALTER TABLE purchase_orders ALTER COLUMN status TYPE VARCHAR(30)');
        DB::statement('ALTER TABLE purchase_orders DROP CONSTRAINT purchase_orders_status_valid');
        DB::statement("ALTER TABLE purchase_orders ADD CONSTRAINT purchase_orders_status_valid CHECK (status IN ('pending_approval', 'pending_second_approval', 'open', 'received', 'rejected', 'cancelled'))");

        Schema::table('purchase_order_lines', function (Blueprint $table) {
            $table->decimal('estimated_unit_cost', 15, 2)->nullable()->after('ordered_quantity');
        });

        DB::statement('ALTER TABLE purchase_order_lines ADD CONSTRAINT purchase_order_lines_estimated_cost_nonnegative CHECK (estimated_unit_cost IS NULL OR estimated_unit_cost >= 0)');
    }

    public function down(): void
    {
        DB::statement("UPDATE purchase_orders SET status = 'pending_approval' WHERE status = 'pending_second_approval'");

        DB::statement('ALTER TABLE purchase_order_lines DROP CONSTRAINT IF EXISTS purchase_order_lines_estimated_cost_nonnegative');
        Schema::table('purchase_order_lines', function (Blueprint $table) {
            $table->dropColumn('estimated_unit_cost');
        });

        DB::statement('ALTER TABLE purchase_orders DROP CONSTRAINT purchase_orders_status_valid');
        DB::statement("ALTER TABLE purchase_orders ADD CONSTRAINT purchase_orders_status_valid CHECK (status IN ('pending_approval', 'open', 'received', 'rejected', 'cancelled'))");
        DB::statement('ALTER TABLE purchase_orders DROP CONSTRAINT IF EXISTS purchase_orders_estimated_total_nonnegative');
        DB::statement('ALTER TABLE purchase_orders ALTER COLUMN status TYPE VARCHAR(20)');

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropForeign(['first_approved_by']);
            $table->dropColumn(['first_approved_by', 'first_approved_at', 'estimated_total']);
        });
    }
};
