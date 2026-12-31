<?php

namespace Tests\Concerns;

use App\Models\Guest;
use App\Models\HardwareDevice;
use App\Models\HardwareVendor;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\TaxCategory;
use App\Models\User;
use App\Services\Folio\RoomChargeService;
use App\Services\Tax\TaxService;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\TaxCategorySeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

trait CreatesHotelData
{
    protected function seedRolesAndPermissions(): void
    {
        $this->seed(RolePermissionSeeder::class);
    }

    protected function seedTaxCategories(): void
    {
        $this->seed(TaxCategorySeeder::class);
    }

    protected function seedChartOfAccounts(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
    }

    /** Tarif uji untuk wilayah konfigurasi, dicatat oleh akun Accounting Manager. */
    protected function makeTaxRate(string $categoryCode, string $percent, string $from = '2020-01-01', ?string $to = null): void
    {
        app(TaxService::class)->createRate(
            TaxCategory::where('code', $categoryCode)->firstOrFail(),
            config('hms.tax_region'),
            $percent,
            $from,
            $to,
            'Perda uji (data pengujian)',
            $this->makeUserWithRole('Accounting Manager'),
        );
    }

    protected function makeUserWithRole(string $role): User
    {
        $user = User::create([
            'name' => $role.' '.Str::random(4),
            'email' => Str::slug($role).'-'.Str::random(6).'@test.local',
            'password' => 'password',
            'is_active' => true,
        ]);

        $user->assignRole($role);

        return $user;
    }

    protected function makeRoomType(string $code = 'DLX', float $rate = 950000): RoomType
    {
        return RoomType::create([
            'code' => $code.Str::random(3),
            'name' => 'Tipe '.$code,
            'base_rate' => $rate,
            'extra_bed_rate' => 100000,
            'max_capacity' => 2,
            'is_active' => true,
        ]);
    }

    protected function makeRoom(RoomType $type, string $number, string $status = Room::VACANT_CLEAN): Room
    {
        return Room::create([
            'number' => $number,
            'floor' => 1,
            'room_type_id' => $type->id,
            'status' => $status,
            'is_active' => true,
        ]);
    }

    protected function makeGuest(string $name = 'Budi Santoso'): Guest
    {
        return Guest::create(['full_name' => $name, 'is_vip' => false]);
    }

    /** Membukukan seluruh malam yang dipesan, seolah-olah masa menginapnya sudah lewat. Waktu uji maju ke tanggal check-out. */
    protected function postBookedNights(Reservation $reservation, User $actor): void
    {
        $checkOut = $reservation->check_out_date->toDateString();
        $this->travelTo(Carbon::parse($checkOut.' 11:00', 'Asia/Jakarta'));
        app(RoomChargeService::class)->postDueNights($reservation, $checkOut, $actor);
    }

    protected function makeEncoder(bool $simulation = true): HardwareDevice
    {
        $vendor = HardwareVendor::firstOrCreate(
            ['code' => $simulation ? 'simulation' : 'vendor_a'],
            [
                'name' => $simulation ? 'Simulasi' : 'Vendor A',
                'adapter_key' => $simulation ? 'simulation' : 'vendor_a',
                'is_active' => true,
            ],
        );

        return HardwareDevice::create([
            'vendor_id' => $vendor->id,
            'name' => 'Encoder '.Str::random(4),
            'category' => 'rfid_encoder',
            'mode' => $simulation ? HardwareDevice::MODE_SIMULATION : HardwareDevice::MODE_LIVE,
            'status' => $simulation ? HardwareDevice::STATUS_SIMULATION_MODE : HardwareDevice::STATUS_OFFLINE,
            'is_active' => true,
        ]);
    }
}
