<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hardware_vendors', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();          // contoh: simulation, vendor_a
            $table->string('name', 120);
            $table->string('adapter_key', 60)->unique();   // kunci pada config/hardware.php
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hardware_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->nullable()->constrained('hardware_vendors')->nullOnDelete();
            $table->string('name', 120);
            $table->string('category', 40);                // rfid_encoder, rfid_lock, printer, dll.
            $table->string('model', 80)->nullable();
            $table->string('serial_number', 80)->nullable()->unique();
            $table->string('ip_address', 45)->nullable();
            $table->string('protocol', 30)->nullable();    // tcp, usb, serial, sdk
            $table->string('location', 120)->nullable();
            $table->string('mode', 20)->default('simulation'); // simulation | live
            $table->string('status', 30)->default('integration_pending');
            // Konfigurasi koneksi yang mungkin berisi kredensial, dienkripsi dengan APP_KEY.
            $table->text('connection_config')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('category');
        });

        DB::statement("ALTER TABLE hardware_devices ADD CONSTRAINT hardware_devices_mode_valid CHECK (mode IN ('simulation', 'live'))");
        DB::statement("ALTER TABLE hardware_devices ADD CONSTRAINT hardware_devices_status_valid CHECK (status IN ('online', 'offline', 'warning', 'maintenance', 'integration_pending', 'simulation_mode'))");

        Schema::create('hardware_commands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->nullable()->constrained('hardware_devices')->restrictOnDelete();
            $table->string('idempotency_key', 64)->unique(); // mencegah eksekusi ganda
            $table->string('command_type', 40);              // encode_card, revoke_card, test_connection
            $table->json('payload')->nullable();             // tanpa kunci atau rahasia kartu
            $table->string('status', 20)->default('pending'); // pending, success, failed
            $table->boolean('is_simulation')->default(true);
            $table->text('result_message')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();

            $table->index(['device_id', 'status']);
        });

        DB::statement("ALTER TABLE hardware_commands ADD CONSTRAINT hardware_commands_status_valid CHECK (status IN ('pending', 'success', 'failed'))");

        Schema::create('hardware_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->nullable()->constrained('hardware_devices')->nullOnDelete();
            $table->string('level', 10)->default('info'); // info, warning, error
            $table->string('message', 500);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['device_id', 'created_at']);
        });

        Schema::create('rfid_cards', function (Blueprint $table) {
            $table->id();
            // Referensi kartu dari vendor disimpan sebagai hash dan versi tersamarkan.
            // UID mentah tidak disimpan di tabel aplikasi.
            $table->string('reference_hash', 64)->unique();
            $table->string('reference_masked', 20);
            $table->string('status', 20)->default('pending');
            $table->foreignId('reservation_id')->nullable()->constrained('reservations')->nullOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->string('access_profile', 30)->default('guest_room');
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->boolean('is_simulation')->default(true);
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revocation_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['reservation_id', 'status']);
        });

        DB::statement("ALTER TABLE rfid_cards ADD CONSTRAINT rfid_cards_status_valid CHECK (status IN ('pending', 'active', 'revoked', 'expired', 'returned', 'replaced', 'lost', 'damaged'))");
        DB::statement("ALTER TABLE rfid_cards ADD CONSTRAINT rfid_cards_validity_valid CHECK (valid_until IS NULL OR valid_from IS NULL OR valid_until > valid_from)");

        Schema::create('rfid_card_issuances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfid_card_id')->nullable()->constrained('rfid_cards')->nullOnDelete();
            $table->foreignId('reservation_id')->nullable()->constrained('reservations')->nullOnDelete();
            $table->foreignId('room_id')->constrained('rooms')->restrictOnDelete();
            $table->foreignId('device_id')->nullable()->constrained('hardware_devices')->nullOnDelete();
            $table->string('action', 20);                    // issue, replace, transfer
            $table->string('status', 20)->default('pending'); // pending, success, failed
            $table->string('idempotency_key', 64)->unique();
            $table->text('failure_reason')->nullable();
            $table->boolean('is_simulation')->default(true);
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['reservation_id', 'status']);
        });

        DB::statement("ALTER TABLE rfid_card_issuances ADD CONSTRAINT rfid_card_issuances_status_valid CHECK (status IN ('pending', 'success', 'failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('rfid_card_issuances');
        Schema::dropIfExists('rfid_cards');
        Schema::dropIfExists('hardware_logs');
        Schema::dropIfExists('hardware_commands');
        Schema::dropIfExists('hardware_devices');
        Schema::dropIfExists('hardware_vendors');
    }
};
