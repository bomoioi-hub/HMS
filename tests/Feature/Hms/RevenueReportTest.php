<?php

namespace Tests\Feature\Hms;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\Accounting\JournalService;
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

    public function test_kepulangan_lebih_awal_mengurangi_malam_terjual(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '306');

        // Dipesan 1 sampai 5 Maret, tetapi tamu pulang pada 2 Maret: hanya malam 1 Maret yang terjual.
        $this->stay($room, '2027-03-01', '2027-03-05', Reservation::CHECKED_OUT, 1000000, null, '2027-03-02');

        $metrics = $this->report->forPeriod(
            Carbon::parse('2027-03-01', 'Asia/Jakarta'),
            Carbon::parse('2027-03-05', 'Asia/Jakarta'),
        );

        $this->assertSame(1, $metrics['nights_sold']);
        $this->assertSame(100000000, $metrics['room_revenue_cents']);
    }

    public function test_keluar_pada_hari_masuk_tetap_dihitung_satu_malam(): void
    {
        $this->stay($this->makeRoom($this->makeRoomType(), '308'), '2027-03-01', '2027-03-03', Reservation::CHECKED_OUT, 1000000, null, '2027-03-01');

        $metrics = $this->report->forPeriod(Carbon::parse('2027-03-01', 'Asia/Jakarta'), Carbon::parse('2027-03-05', 'Asia/Jakarta'));

        $this->assertSame([1, 100000000], [$metrics['nights_sold'], $metrics['room_revenue_cents']]);
    }

    public function test_kepulangan_lebih_lambat_tidak_menambah_malam_terjual(): void
    {
        $type = $this->makeRoomType();
        $room = $this->makeRoom($type, '307');

        // Dipesan 1 sampai 3 Maret, tamu pulang 7 Maret: hanya dua malam yang dipesan yang dihitung.
        $this->stay($room, '2027-03-01', '2027-03-03', Reservation::CHECKED_OUT, 1000000, null, '2027-03-07');

        $metrics = $this->report->forPeriod(
            Carbon::parse('2027-03-01', 'Asia/Jakarta'),
            Carbon::parse('2027-03-07', 'Asia/Jakarta'),
        );

        $this->assertSame(2, $metrics['nights_sold']);
    }

    public function test_dashboard_menampilkan_pendapatan_restoran_hari_ini_dan_bulan_berjalan(): void
    {
        // Pukul 00.30 WIB tanggal 10 Maret, saat tanggal UTC masih 9 Maret.
        $this->travelTo(Carbon::parse('2027-03-10 00:30', 'Asia/Jakarta'));
        $this->seedChartOfAccounts();
        $accountant = $this->makeUserWithRole('Accounting Manager');
        $cash = Account::where('code', Account::CASH)->value('id');
        $fb = Account::where('code', Account::FOOD_BEVERAGE_REVENUE)->value('id');

        foreach (['2027-02-28' => '900000.00', '2027-03-09' => '200000.00', '2027-03-10' => '150000.00'] as $date => $amount) {
            app(JournalService::class)->record('Penjualan restoran uji', [
                ['account_id' => $cash, 'debit' => $amount, 'credit' => '0.00'],
                ['account_id' => $fb, 'debit' => '0.00', 'credit' => $amount],
            ], null, null, $accountant, null, $date);
        }

        $this->actingAs($accountant)->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder(['Pendapatan Restoran Hari Ini', 'Rp 150.000', 'Bulan ini Rp 350.000']);
    }

    public function test_pendapatan_fb_dibaca_dari_jurnal_akun_4102(): void
    {
        $this->seedChartOfAccounts();
        $accountant = $this->makeUserWithRole('Accounting Manager');
        $cash = Account::where('code', Account::CASH)->value('id');
        $fb = Account::where('code', Account::FOOD_BEVERAGE_REVENUE)->value('id');

        app(JournalService::class)->record('Penjualan restoran uji', [
            ['account_id' => $cash, 'debit' => '150000.00', 'credit' => '0.00'],
            ['account_id' => $fb, 'debit' => '0.00', 'credit' => '150000.00'],
        ], null, null, $accountant, null, '2027-03-01');

        $metrics = $this->report->forPeriod(
            Carbon::parse('2027-03-01', 'Asia/Jakarta'),
            Carbon::parse('2027-03-02', 'Asia/Jakarta'),
        );

        $this->assertSame(15000000, $metrics['fb_revenue_cents']);
        $this->assertSame($metrics['room_revenue_cents'] + 15000000, $metrics['total_revenue_cents']);
    }

    public function test_malam_di_luar_layanan_tidak_dihitung_sebagai_kamar_tersedia(): void
    {
        $type = $this->makeRoomType();
        $roomA = $this->makeRoom($type, '308');
        $this->makeRoom($type, '309');

        // Kamar 308 rusak mulai 2 Maret pukul 08.00 dan kembali kosong pada 3 Maret pukul 08.00.
        // Status dihitung pada awal hari, jadi malam 3 Maret tidak tersedia, sedangkan 2 Maret tersedia.
        $this->roomStatusChange($roomA, Room::VACANT_CLEAN, Room::OUT_OF_ORDER, '2027-03-02 08:00');
        $this->roomStatusChange($roomA, Room::OUT_OF_ORDER, Room::VACANT_CLEAN, '2027-03-03 08:00');

        $metrics = $this->report->forPeriod(
            Carbon::parse('2027-03-01', 'Asia/Jakarta'),
            Carbon::parse('2027-03-03', 'Asia/Jakarta'),
        );

        // Tiga hari untuk dua kamar: enam malam, dikurangi satu malam kamar 308.
        $this->assertSame(2, $metrics['rooms']);
        $this->assertSame(5, $metrics['available_room_nights']);
    }

    /** Mencatat perubahan status kamar seperti yang dilakukan RoomStatusService. */
    private function roomStatusChange(Room $room, string $from, string $to, string $when): void
    {
        AuditLog::create([
            'action' => 'room.status_changed',
            'subject_type' => (new Room)->getMorphClass(),
            'subject_id' => $room->id,
            'context' => ['from' => $from, 'to' => $to],
            'created_at' => Carbon::parse($when, 'Asia/Jakarta')->utc(),
        ]);
    }

    /** Membuat reservasi langsung dengan status tertentu untuk menguji perhitungan laporan. */
    private function stay(Room $room, string $checkIn, string $checkOut, string $status, float $rate, ?string $code = null, ?string $actualCheckOut = null): Reservation
    {
        return Reservation::create([
            'code' => $code ?? 'RSV-'.strtoupper(uniqid()),
            'guest_id' => $this->makeGuest()->id,
            'room_type_id' => $room->room_type_id,
            'room_id' => $room->id,
            'check_in_date' => $checkIn,
            'check_out_date' => $checkOut,
            'actual_check_out_date' => $actualCheckOut,
            'status' => $status,
            'rate_per_night' => $rate,
        ]);
    }
}
