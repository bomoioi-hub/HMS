<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_tables', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 100);
            $table->unsignedSmallInteger('seats')->default(2);
            $table->string('status', 20)->default('available');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        DB::statement("ALTER TABLE restaurant_tables ADD CONSTRAINT restaurant_tables_status_check CHECK (status IN ('available', 'occupied'))");

        Schema::create('menu_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('menu_categories')->restrictOnDelete();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->decimal('price', 14, 2);
            $table->string('station', 20)->default('kitchen');
            $table->boolean('is_available')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        DB::statement('ALTER TABLE menu_items ADD CONSTRAINT menu_items_price_check CHECK (price >= 0)');
        DB::statement("ALTER TABLE menu_items ADD CONSTRAINT menu_items_station_check CHECK (station IN ('kitchen', 'bar'))");

        Schema::create('restaurant_orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->foreignId('restaurant_table_id')->nullable()->constrained('restaurant_tables')->restrictOnDelete();
            $table->string('guest_name', 150)->nullable();
            $table->foreignId('reservation_id')->nullable()->constrained('reservations')->restrictOnDelete();
            $table->string('status', 20)->default('open');
            $table->string('payment_method', 20)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'restaurant_table_id']);
            $table->index('reservation_id');
        });
        DB::statement("ALTER TABLE restaurant_orders ADD CONSTRAINT restaurant_orders_status_check CHECK (status IN ('open', 'paid', 'charged_to_room', 'cancelled'))");
        DB::statement("ALTER TABLE restaurant_orders ADD CONSTRAINT restaurant_orders_payment_check CHECK (payment_method IS NULL OR payment_method IN ('cash', 'card', 'transfer', 'qris'))");

        // Satu meja hanya boleh memiliki satu pesanan terbuka.
        DB::statement("CREATE UNIQUE INDEX restaurant_orders_one_open_per_table ON restaurant_orders (restaurant_table_id) WHERE status = 'open'");

        Schema::create('kot_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_order_id')->constrained()->cascadeOnDelete();
            $table->string('station', 20);
            $table->unsignedInteger('sequence_no');
            $table->foreignId('sent_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->unique(['restaurant_order_id', 'sequence_no']);
            $table->index(['station', 'sent_at']);
        });
        DB::statement("ALTER TABLE kot_tickets ADD CONSTRAINT kot_tickets_station_check CHECK (station IN ('kitchen', 'bar'))");

        Schema::create('restaurant_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_item_id')->constrained('menu_items')->restrictOnDelete();
            $table->foreignId('kot_ticket_id')->nullable()->constrained('kot_tickets')->nullOnDelete();
            $table->string('item_name', 150);
            $table->decimal('unit_price', 14, 2);
            $table->unsignedSmallInteger('quantity');
            $table->decimal('line_total', 14, 2);
            $table->string('station', 20);
            $table->string('kitchen_status', 20)->default('pending');
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['restaurant_order_id', 'kitchen_status']);
            $table->index(['station', 'kitchen_status']);
        });
        DB::statement('ALTER TABLE restaurant_order_items ADD CONSTRAINT roi_quantity_check CHECK (quantity > 0)');
        DB::statement('ALTER TABLE restaurant_order_items ADD CONSTRAINT roi_price_check CHECK (unit_price >= 0 AND line_total >= 0)');
        DB::statement("ALTER TABLE restaurant_order_items ADD CONSTRAINT roi_status_check CHECK (kitchen_status IN ('pending', 'sent', 'ready', 'served', 'cancelled'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('restaurant_order_items');
        Schema::dropIfExists('kot_tickets');
        Schema::dropIfExists('restaurant_orders');
        Schema::dropIfExists('menu_items');
        Schema::dropIfExists('menu_categories');
        Schema::dropIfExists('restaurant_tables');
    }
};
