<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tarif PBJT disimpan sebagai data, bukan di kode. Setiap tarif berlaku pada rentang
 * tanggal tertentu untuk satu wilayah, dan rentang tarif yang sama tidak boleh tumpang tindih.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        Schema::create('tax_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 150);
            $table->decimal('band_min_percent', 5, 2);
            $table->decimal('band_max_percent', 5, 2);
            $table->string('legal_basis', 255);
            $table->timestamps();
        });
        DB::statement('ALTER TABLE tax_categories ADD CONSTRAINT tax_categories_band_check CHECK (band_min_percent >= 0 AND band_max_percent <= 100 AND band_min_percent <= band_max_percent)');

        Schema::create('tax_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tax_category_id')->constrained('tax_categories')->restrictOnDelete();
            $table->string('region_name', 100);
            $table->decimal('rate_percent', 5, 2);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('legal_reference', 255);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE tax_rates ADD CONSTRAINT tax_rates_rate_check CHECK (rate_percent >= 0 AND rate_percent <= 100)');
        DB::statement('ALTER TABLE tax_rates ADD CONSTRAINT tax_rates_period_check CHECK (effective_to IS NULL OR effective_to >= effective_from)');

        // Dua tarif untuk kategori dan wilayah yang sama tidak boleh berlaku pada hari yang sama.
        DB::statement(<<<'SQL'
            ALTER TABLE tax_rates ADD CONSTRAINT tax_rates_no_overlap EXCLUDE USING gist (
                tax_category_id WITH =,
                region_name WITH =,
                daterange(effective_from, COALESCE(effective_to + 1, 'infinity'::date), '[)') WITH &&
            )
        SQL);

        Schema::table('restaurant_orders', function (Blueprint $table) {
            $table->foreignId('tax_rate_id')->nullable()->constrained('tax_rates')->restrictOnDelete();
            $table->decimal('tax_amount', 14, 2)->default(0);
        });
        DB::statement('ALTER TABLE restaurant_orders ADD CONSTRAINT restaurant_orders_tax_check CHECK (tax_amount >= 0)');
    }

    public function down(): void
    {
        Schema::table('restaurant_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tax_rate_id');
            $table->dropColumn('tax_amount');
        });
        Schema::dropIfExists('tax_rates');
        Schema::dropIfExists('tax_categories');
    }
};
