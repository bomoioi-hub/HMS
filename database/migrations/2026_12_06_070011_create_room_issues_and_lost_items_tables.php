<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->string('issue_type', 20);
            $table->text('description');
            $table->string('status', 20)->default('open');
            $table->foreignId('reported_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('resolution_note')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'issue_type']);
        });

        DB::statement("ALTER TABLE room_issues ADD CONSTRAINT room_issues_type_check CHECK (issue_type IN ('maintenance', 'discrepancy'))");
        DB::statement("ALTER TABLE room_issues ADD CONSTRAINT room_issues_status_check CHECK (status IN ('open', 'resolved'))");

        Schema::create('lost_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $table->text('description');
            $table->string('location_note', 255)->nullable();
            $table->string('status', 20)->default('stored');
            $table->foreignId('found_by')->constrained('users')->restrictOnDelete();
            $table->string('claimed_by_name', 150)->nullable();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('found_at');
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        DB::statement("ALTER TABLE lost_items ADD CONSTRAINT lost_items_status_check CHECK (status IN ('stored', 'released', 'disposed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('lost_items');
        Schema::dropIfExists('room_issues');
    }
};
