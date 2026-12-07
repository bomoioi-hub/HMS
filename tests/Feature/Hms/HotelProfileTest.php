<?php

namespace Tests\Feature\Hms;

use App\Models\AuditLog;
use App\Models\HotelProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class HotelProfileTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
    }

    public function test_pengguna_tanpa_izin_tidak_dapat_membuka_atau_mengubah_profil_hotel(): void
    {
        $staf = $this->makeUserWithRole('Housekeeping Staff');

        $this->actingAs($staf)->get(route('settings.hotel.edit'))->assertForbidden();
        $this->actingAs($staf)->put(route('settings.hotel.update'), ['name' => 'Hotel Baru'])->assertForbidden();

        $this->assertNotSame('Hotel Baru', HotelProfile::current()->name);
    }

    public function test_general_manager_mengubah_nama_dan_tercatat_di_jejak_audit(): void
    {
        $manajer = $this->makeUserWithRole('General Manager');

        $this->actingAs($manajer)
            ->put(route('settings.hotel.update'), ['name' => 'Hotel Sumatera Indah'])
            ->assertRedirect(route('settings.hotel.edit'));

        $this->assertSame('Hotel Sumatera Indah', HotelProfile::current()->name);
        $this->assertTrue(AuditLog::where('action', 'hotel_profile.updated')->exists());
    }

    public function test_nama_baru_tampil_di_halaman_masuk(): void
    {
        HotelProfile::current()->update(['name' => 'Hotel Sumatera Indah']);

        $this->get(route('login'))->assertSee('Hotel Sumatera Indah');
    }

    public function test_logo_png_disimpan_dan_dapat_diambil_tanpa_login(): void
    {
        $manajer = $this->makeUserWithRole('General Manager');

        $this->actingAs($manajer)
            ->put(route('settings.hotel.update'), [
                'name' => 'Hotel Contoh',
                'logo' => UploadedFile::fake()->image('logo.png', 80, 80),
            ])
            ->assertSessionHasNoErrors();

        $profile = HotelProfile::current();
        $this->assertSame('image/png', $profile->logo_mime);

        $this->get(route('hotel.logo'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_berkas_bukan_gambar_ditolak(): void
    {
        $manajer = $this->makeUserWithRole('General Manager');

        $this->actingAs($manajer)
            ->put(route('settings.hotel.update'), [
                'name' => 'Hotel Contoh',
                'logo' => UploadedFile::fake()->create('dokumen.pdf', 10, 'application/pdf'),
            ])
            ->assertSessionHasErrors('logo');

        $this->assertNull(HotelProfile::current()->logo_mime);
    }

    public function test_logo_lebih_dari_batas_ditolak(): void
    {
        $manajer = $this->makeUserWithRole('General Manager');

        $this->actingAs($manajer)
            ->put(route('settings.hotel.update'), [
                'name' => 'Hotel Contoh',
                'logo' => UploadedFile::fake()->image('besar.png')->size(600),
            ])
            ->assertSessionHasErrors('logo');

        $this->assertNull(HotelProfile::current()->logo_mime);
    }

    public function test_rute_logo_menghasilkan_404_bila_belum_ada_logo(): void
    {
        $this->get(route('hotel.logo'))->assertNotFound();
    }
}
