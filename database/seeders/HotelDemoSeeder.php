<?php

namespace Database\Seeders;

use App\Models\HardwareDevice;
use App\Models\HardwareVendor;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Data awal untuk pengembangan: tipe kamar, 30 kamar, perangkat simulasi,
 * dan akun pengguna untuk setiap peran. Kata sandi dibaca dari HMS_SEED_PASSWORD;
 * jika kosong, dibuat acak dan ditampilkan sekali di konsol.
 */
class HotelDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedRoomTypesAndRooms();
        $this->seedHardware();
        $this->seedUsers();
    }

    private function seedRoomTypesAndRooms(): void
    {
        $types = [
            ['code' => 'STD', 'name' => 'Standard', 'base_rate' => 550000, 'extra_bed_rate' => 120000, 'max_capacity' => 2, 'bed' => 'Queen', 'prefix' => 1],
            ['code' => 'SUP', 'name' => 'Superior', 'base_rate' => 750000, 'extra_bed_rate' => 150000, 'max_capacity' => 2, 'bed' => 'Queen', 'prefix' => 2],
            ['code' => 'DLX', 'name' => 'Deluxe', 'base_rate' => 950000, 'extra_bed_rate' => 150000, 'max_capacity' => 3, 'bed' => 'King', 'prefix' => 3],
            ['code' => 'JS', 'name' => 'Junior Suite', 'base_rate' => 1400000, 'extra_bed_rate' => 200000, 'max_capacity' => 3, 'bed' => 'King', 'prefix' => 4],
            ['code' => 'ES', 'name' => 'Executive Suite', 'base_rate' => 2200000, 'extra_bed_rate' => 250000, 'max_capacity' => 4, 'bed' => 'King + Sofa bed', 'prefix' => 5],
        ];

        foreach ($types as $t) {
            $type = RoomType::updateOrCreate(
                ['code' => $t['code']],
                [
                    'name' => $t['name'],
                    'base_rate' => $t['base_rate'],
                    'extra_bed_rate' => $t['extra_bed_rate'],
                    'max_capacity' => $t['max_capacity'],
                    'is_active' => true,
                ],
            );

            // Enam kamar per tipe, nomor kamar mengikuti awalan tipe (101–106, 201–206, dst).
            for ($i = 1; $i <= 6; $i++) {
                $number = (string) ($t['prefix'] * 100 + $i);

                Room::updateOrCreate(
                    ['number' => $number],
                    [
                        'floor' => $t['prefix'],
                        'room_type_id' => $type->id,
                        'bed_configuration' => $t['bed'],
                        'status' => Room::VACANT_CLEAN,
                        'facilities' => ['AC', 'TV layar datar', 'Wi-Fi', 'Kamar mandi dengan shower'],
                        'is_active' => true,
                    ],
                );
            }
        }
    }

    private function seedHardware(): void
    {
        $simulation = HardwareVendor::updateOrCreate(
            ['code' => 'simulation'],
            ['name' => 'Simulasi (tanpa perangkat fisik)', 'adapter_key' => 'simulation', 'is_active' => true],
        );

        HardwareVendor::updateOrCreate(
            ['code' => 'vendor_a'],
            ['name' => 'Vendor A (SDK belum tersedia)', 'adapter_key' => 'vendor_a', 'is_active' => true],
        );

        HardwareDevice::updateOrCreate(
            ['name' => 'Encoder Simulasi Front Office'],
            [
                'vendor_id' => $simulation->id,
                'category' => 'rfid_encoder',
                'model' => 'SIM-ENC-1',
                'protocol' => 'sdk',
                'location' => 'Meja Front Office',
                'mode' => HardwareDevice::MODE_SIMULATION,
                'status' => HardwareDevice::STATUS_SIMULATION_MODE,
                'is_active' => true,
            ],
        );

        HardwareDevice::updateOrCreate(
            ['name' => 'Kunci Simulasi Kamar 101'],
            [
                'vendor_id' => $simulation->id,
                'category' => 'rfid_lock',
                'model' => 'SIM-LOCK-1',
                'protocol' => 'sdk',
                'location' => 'Kamar 101',
                'mode' => HardwareDevice::MODE_SIMULATION,
                'status' => HardwareDevice::STATUS_SIMULATION_MODE,
                'is_active' => true,
            ],
        );
    }

    private function seedUsers(): void
    {
        $password = env('HMS_SEED_PASSWORD') ?: Str::random(16);

        foreach (RolePermissionSeeder::ROLES as $roleName => $_) {
            $email = Str::slug($roleName).'@hms.test';

            $user = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => $roleName,
                    'password' => Hash::make($password),
                    'department' => 'Demo',
                    'is_active' => true,
                ],
            );

            $user->syncRoles([$roleName]);
        }

        if (! env('HMS_SEED_PASSWORD')) {
            $this->command?->warn('HMS_SEED_PASSWORD tidak diatur. Kata sandi acak untuk seluruh akun demo: '.$password);
        }
    }
}
