<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pesanan baru menunggu persetujuan. Pesanan yang sudah ada berstatus open dan tetap dianggap disetujui.
     */
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreignId('approved_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->string('decision_note', 255)->nullable()->after('approved_at');
        });

        DB::statement('ALTER TABLE purchase_orders DROP CONSTRAINT purchase_orders_status_valid');
        DB::statement("ALTER TABLE purchase_orders ADD CONSTRAINT purchase_orders_status_valid CHECK (status IN ('pending_approval', 'open', 'received', 'rejected', 'cancelled'))");
        DB::statement("ALTER TABLE purchase_orders ALTER COLUMN status SET DEFAULT 'pending_approval'");
    }

    public function down(): void
    {
        DB::statement("UPDATE purchase_orders SET status = 'open' WHERE status = 'pending_approval'");
        DB::statement("UPDATE purchase_orders SET status = 'cancelled' WHERE status = 'rejected'");

        DB::statement('ALTER TABLE purchase_orders DROP CONSTRAINT purchase_orders_status_valid');
        DB::statement("ALTER TABLE purchase_orders ADD CONSTRAINT purchase_orders_status_valid CHECK (status IN ('open', 'received', 'cancelled'))");
        DB::statement("ALTER TABLE purchase_orders ALTER COLUMN status SET DEFAULT 'open'");

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropForeign(['approved_by']);
            $table->dropColumn(['approved_by', 'approved_at', 'decision_note']);
        });
    }
};
