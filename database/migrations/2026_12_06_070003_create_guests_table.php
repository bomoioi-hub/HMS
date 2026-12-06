<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guests', function (Blueprint $table) {
            $table->id();
            $table->string('full_name', 150);
            $table->string('id_type', 20)->nullable();   // KTP, Paspor, SIM
            $table->text('id_number')->nullable();        // disimpan terenkripsi (cast 'encrypted')
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable()->index();
            $table->string('nationality', 60)->nullable();
            $table->text('address')->nullable();
            $table->boolean('is_vip')->default(false);
            $table->string('corporate_name', 150)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('full_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guests');
    }
};
