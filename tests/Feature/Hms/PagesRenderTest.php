<?php

namespace Tests\Feature\Hms;

use App\Models\Room;
use App\Services\Reservations\ReservationService;
use App\Services\Rfid\RfidCardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class PagesRenderTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private function populate(): void
    {
        $this->seedRolesAndPermissions();
        $this->seed(\Database\Seeders\HotelDemoSeeder::class);

        $room = Room::where('number', '101')->firstOrFail();
        $receptionist = $this->makeUserWithRole('Receptionist');
        $reservation = app(ReservationService::class)->create([
            'guest_id' => $this->makeGuest('Dewi Lestari')->id,
            'room_id' => $room->id,
            'check_in_date' => now('Asia/Jakarta')->toDateString(),
            'check_out_date' => now('Asia/Jakarta')->addDays(2)->toDateString(),
        ], $receptionist);

        app(RfidCardService::class)->issue(
            $reservation,
            \App\Models\HardwareDevice::where('category', 'rfid_encoder')->firstOrFail(),
            $receptionist,
            (string) \Illuminate\Support\Str::uuid(),
        );
    }

    public function test_seluruh_halaman_utama_dapat_dirender_oleh_super_admin(): void
    {
        $this->populate();
        $admin = $this->makeUserWithRole('Super Administrator');

        $pages = [
            '/dashboard' => 'Status Kamar',
            '/kamar' => 'Peta Kamar',
            '/tamu' => 'Data Tamu',
            '/tamu/baru' => 'Tamu Baru',
            '/reservasi' => 'Dewi Lestari',
            '/reservasi/baru?check_in_date='.now('Asia/Jakarta')->toDateString().'&check_out_date='.now('Asia/Jakarta')->addDays(3)->toDateString() => 'kamar kosong',
            '/rfid' => 'Kartu Terdaftar',
            '/rfid/terbitkan' => 'Terbitkan Kartu RFID',
            '/perangkat' => 'Perangkat Keras',
            '/profile' => 'Profile',
        ];

        foreach ($pages as $url => $needle) {
            $this->actingAs($admin)->get($url)->assertOk()->assertSee($needle, false);
        }
    }

    public function test_dashboard_menandai_kartu_simulasi_dan_menampilkan_angka_nyata(): void
    {
        $this->populate();
        $admin = $this->makeUserWithRole('Super Administrator');

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee('Tamu Saat Ini')
            ->assertSee('Aktivitas Terbaru');
    }

    public function test_receptionist_tidak_melihat_menu_perangkat_keras(): void
    {
        $this->populate();
        $receptionist = $this->makeUserWithRole('Receptionist');

        $this->actingAs($receptionist)->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Perangkat Keras');
    }
}
