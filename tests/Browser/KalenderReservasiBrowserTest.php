<?php

namespace Tests\Browser;

use App\Models\Reservation;
use App\Models\Room;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use Tests\Concerns\CreatesHotelData;
use Tests\DuskTestCase;

class KalenderReservasiBrowserTest extends DuskTestCase
{
    use CreatesHotelData;
    use DatabaseTruncation;

    /**
     * Dijalankan sebelum DatabaseTruncation membersihkan tabel. Tes ini tidak boleh pernah
     * mengosongkan basis data pengembangan, jadi berhenti jika koneksinya bukan hms_test.
     */
    protected function setUpTraits()
    {
        if (DB::connection()->getDatabaseName() !== 'hms_test') {
            throw new \RuntimeException('Tes browser hanya boleh berjalan di basis hms_test.');
        }

        return parent::setUpTraits();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
    }

    public function test_manajer_masuk_dan_melihat_reservasi_di_kalender(): void
    {
        $room = $this->makeRoom($this->makeRoomType('DSK'), '901', Room::VACANT_CLEAN);
        Reservation::create([
            'guest_id' => $this->makeGuest('Tamu Browser')->id,
            'room_id' => $room->id,
            'room_type_id' => $room->room_type_id,
            'check_in_date' => '2030-03-02',
            'check_out_date' => '2030-03-04',
            'adults' => 2,
            'children' => 0,
            'status' => Reservation::CONFIRMED,
            'source' => 'direct',
            'rate_per_night' => '950000.00',
            'code' => 'RSV-BRW-1',
        ]);
        $manager = $this->makeUserWithRole('Hotel Manager');

        $this->browse(function (Browser $browser) use ($manager) {
            $browser->visit('/login')
                ->type('email', $manager->email)
                ->type('password', 'password')
                ->press('button[type="submit"]')
                ->waitForLocation('/dashboard')
                ->visit('/kalender-reservasi?tanggal=2030-03-01')
                ->assertSee('RSV-BRW-1')
                ->assertSee('901');
        });
    }

    public function test_housekeeping_staff_ditolak_membuka_daftar_reservasi(): void
    {
        $staf = $this->makeUserWithRole('Housekeeping Staff');

        $this->browse(function (Browser $browser) use ($staf) {
            $browser->visit('/login')
                ->type('email', $staf->email)
                ->type('password', 'password')
                ->press('button[type="submit"]')
                ->waitForLocation('/housekeeping')
                ->visit('/reservasi')
                ->assertSee('403')
                ->assertDontSee('Reservasi Baru');
        });
    }
}
