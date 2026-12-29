<?php

namespace Tests\Feature\Hms;

use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->seedChartOfAccounts();
    }

    public function test_setiap_peran_mendarat_di_halaman_yang_boleh_dibuka_setelah_login(): void
    {
        foreach (array_keys(RolePermissionSeeder::ROLES) as $role) {
            $user = $this->makeUserWithRole($role);

            $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);
            $response->assertRedirect();
            $landing = $response->headers->get('Location');

            $this->assertSame(200, $this->get($landing)->getStatusCode(), $role.' mendarat di '.$landing);

            $this->post('/logout');
        }
    }

    public function test_pengguna_yang_sudah_login_diarahkan_dari_halaman_login_ke_halaman_yang_diizinkan(): void
    {
        $this->actingAs($this->makeUserWithRole('Housekeeping Staff'))
            ->get('/login')
            ->assertRedirect(route('housekeeping.index'));
    }

    public function test_akun_nonaktif_tidak_dapat_mengubah_kata_sandi_dari_sesi_lama(): void
    {
        $user = $this->makeUserWithRole('Receptionist');
        $hash = $user->password;
        $this->actingAs($user);
        $user->update(['is_active' => false]);

        $this->put('/password', [
            'current_password' => 'password',
            'password' => 'kata-sandi-baru',
            'password_confirmation' => 'kata-sandi-baru',
        ])->assertRedirect(route('login'));

        $this->assertSame($hash, $user->refresh()->password);
    }
}
