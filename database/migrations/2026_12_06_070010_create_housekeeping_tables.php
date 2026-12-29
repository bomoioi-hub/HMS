<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('housekeeping_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('task_type', 20)->default('cleaning');
            $table->string('status', 20)->default('pending');
            $table->text('notes')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('cleaned_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'assigned_to']);
        });

        DB::statement("ALTER TABLE housekeeping_tasks ADD CONSTRAINT housekeeping_tasks_type_check CHECK (task_type IN ('cleaning'))");
        DB::statement("ALTER TABLE housekeeping_tasks ADD CONSTRAINT housekeeping_tasks_status_check CHECK (status IN ('pending', 'in_progress', 'awaiting_inspection', 'completed', 'cancelled'))");

        // Satu kamar hanya boleh memiliki satu tugas yang masih terbuka. Dijaga basis data,
        // sehingga tidak bisa dibobol oleh dua permintaan yang berjalan bersamaan.
        DB::statement("CREATE UNIQUE INDEX housekeeping_tasks_one_open_per_room ON housekeeping_tasks (room_id) WHERE status IN ('pending', 'in_progress', 'awaiting_inspection')");

        Schema::create('room_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('housekeeping_task_id')->constrained()->restrictOnDelete();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->foreignId('inspector_id')->constrained('users')->restrictOnDelete();
            $table->string('result', 20);
            $table->text('remarks')->nullable();
            $table->timestamp('inspected_at');
            $table->timestamps();
        });

        DB::statement("ALTER TABLE room_inspections ADD CONSTRAINT room_inspections_result_check CHECK (result IN ('passed', 'failed'))");

        Schema::create('inspection_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_inspection_id')->constrained()->cascadeOnDelete();
            $table->string('path', 255);
            $table->string('mime_type', 100);
            $table->unsignedInteger('size_bytes');
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_photos');
        Schema::dropIfExists('room_inspections');
        Schema::dropIfExists('housekeeping_tasks');
    }
};
