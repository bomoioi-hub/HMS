<?php

namespace Tests\Feature\Hms;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class RateLimitSensitiveRoutesTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();

        // Penghitung batas disimpan di cache dan tidak ikut dibersihkan antartes.
        Cache::flush();
    }

    public function test_permintaan_reset_kata_sandi_dibatasi_lima_kali_per_menit(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/forgot-password', ['email' => 'tamu@example.com'])->assertStatus(302);
        }

        $this->post('/forgot-password', ['email' => 'tamu@example.com'])->assertStatus(429);
    }

    public function test_konfirmasi_kata_sandi_dibatasi_lima_kali_per_menit(): void
    {
        $user = $this->makeUserWithRole('Receptionist');
        $this->actingAs($user);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/confirm-password', ['password' => 'salah-terus'])->assertStatus(302);
        }

        $this->post('/confirm-password', ['password' => 'salah-terus'])->assertStatus(429);
    }

    public function test_penerbitan_kartu_dibatasi_tiga_puluh_kali_per_menit(): void
    {
        $this->actingAs($this->makeUserWithRole('Receptionist'));

        for ($attempt = 1; $attempt <= 30; $attempt++) {
            $response = $this->post('/rfid/terbitkan', []);
            $this->assertNotSame(429, $response->getStatusCode());
        }

        $this->post('/rfid/terbitkan', [])->assertStatus(429);
    }
}
