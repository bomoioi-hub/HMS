<?php

namespace Tests\Feature\Hms;

use App\Models\Reservation;
use App\Models\Room;
use App\Services\Reservations\RevenueReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class RevenueReportTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private RevenueReportService $report;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->report = app(RevenueReportService::class);
    }

    public function test_okupansi_adr_dan_revpar_dihitung_dari_malam_yang_terjual(): void
    {
        $type = $this->makeRoomType();
        $roomA = $this->makeRoom($type, '301');
        $this->makeRoom($type, '302');

        // Dua malam di rentang 1 sampai 2 Maret 2027, tarif 1.000.000 per malam.
        $this->stay($roomA, '2027-03-01', '2027-03-03', Reservation::CHECKED_OUT, 1000000);

        $metrics = $this->report->forPeriod(
            Carbon::parse('2027-03-01', 'Asia/Jakarta'),
            Carbon::parse('2027-03-02', 'Asia/Jakarta'),
        );

        $this->assertSame(2, $metrics['rooms']);
        $this->assertSame(2, $metrics['days']);
        $this->assertSame(4, $metrics['available_room_nights']);
        $this->assertSame(2, $metrics['nights_sold']);
        $this->assertSame(200000000, $metrics['room_revenue_cents']);
        $this->assertSame(50.0, $metrics['occupancy_percent']);
        $this->assertSame(100000000, $metrics['adr_cents']);
        $this->assertSame(50000000, $metrics['revpar_cents']);
    }

    public function test_reservasi_yang_belum_check_in_dan_dibatalkan_tidak_dihitung(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '303');

        $this->stay($room, '2027-03-01', '2027-03-03', Reservation::CONFIRMED, 1000000, 'RSV-KONF');
        $this->stay($this->makeRoom($type, '304'), '2027-03-01', '2027-03-03', Reservation::CANCELLED, 1000000, 'RSV-BATAL');

        $metrics = $this->report->forPeriod(
            Carbon::parse('2027-03-01', 'Asia/Jakarta'),
            Carbon::parse('2027-03-02', 'Asia/Jakarta'),
        );

        $this->assertSame(0, $metrics['nights_sold']);
        $this->assertSame(0, $metrics['room_revenue_cents']);
        $this->assertSame(0.0, $metrics['occupancy_percent']);
        $this->assertSame(0, $metrics['adr_cents']);
    }

    public function test_tamu_yang_masih_menginap_hanya_dihitung_sampai_malam_ini(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '305');

        $today = Carbon::now('Asia/Jakarta')->startOfDay();
        $this->stay(
            $room,
            $today->copy()->subDay()->toDateString(),
            $today->copy()->addDays(3)->toDateString(),
            Reservation::CHECKED_IN,
            1000000,
        );

        // Malam kemarin dan malam ini terjadi. Dua malam berikutnya belum terjadi.
        $metrics = $this->report->forPeriod(
            $today->copy()->subDay(),
            $today->copy()->addDays(3),
        );

        $this->assertSame(2, $metrics['nights_sold']);
    }

    public function test_halaman_laporan_hanya_untuk_pemegang_izin_laporan(): void
    {
        $this->actingAs($this->makeUserWithRole('Hotel Manager'))
            ->get(route('revenue.index', ['start' => '2027-03-01', 'end' => '2027-03-31']))
            ->assertOk()
            ->assertSee('Okupansi');

        $this->actingAs($this->makeUserWithRole('Receptionist'))
            ->get(route('revenue.index'))
            ->assertForbidden();
    }

    public function test_rentang_laporan_di_atas_satu_tahun_ditolak(): void
    {
        $this->actingAs($this->makeUserWithRole('Hotel Manager'))
            ->get(route('revenue.index', ['start' => '2027-01-01', 'end' => '2028-06-01']))
            ->assertSessionHas('error');
    }

    /** Membuat reservasi langsung dengan status tertentu untuk menguji perhitungan laporan. */
    private function stay(Room $room, string $checkIn, string $checkOut, string $status, float $rate, ?string $code = null): Reservation
    {
        return Reservation::create([
            'code' => $code ?? 'RSV-'.strtoupper(uniqid()),
            'guest_id' => $this->makeGuest()->id,
            'room_type_id' => $room->room_type_id,
            'room_id' => $room->id,
            'check_in_date' => $checkIn,
            'check_out_date' => $checkOut,
            'status' => $status,
            'rate_per_night' => $rate,
        ]);
    }
}
