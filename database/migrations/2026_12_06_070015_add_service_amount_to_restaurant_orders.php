<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table) {
            $table->decimal('service_amount', 14, 2)->default(0);
        });
        DB::statement('ALTER TABLE restaurant_orders ADD CONSTRAINT restaurant_orders_service_check CHECK (service_amount >= 0)');
    }

    public function down(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table) {
            $table->dropColumn('service_amount');
        });
    }
};
