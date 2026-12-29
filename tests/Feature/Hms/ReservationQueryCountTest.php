<?php

namespace Tests\Feature\Hms;

use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\Reservations\ReservationCalendarService;
use App\Services\Reservations\ReservationGroupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class ReservationQueryCountTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
    }

    public function test_jumlah_query_kalender_tidak_bertambah_mengikuti_jumlah_reservasi(): void
    {
        $type = $this->makeRoomType('QRY');
        $this->seedReservations($type, 2, 'CAL', '2030-04-01', 'KAL-CAL');
        $sedikit = $this->countQueries(fn () => app(ReservationCalendarService::class)->forRange(Carbon::parse('2030-04-01', 'Asia/Jakarta'), 14));

        $this->seedReservations($type, 20, 'CAL2', '2030-05-01', 'KAL-CAL2');
        $banyak = $this->countQueries(fn () => app(ReservationCalendarService::class)->forRange(Carbon::parse('2030-04-01', 'Asia/Jakarta'), 14));

        $this->assertGreaterThan(0, $sedikit);
        $this->assertSame($sedikit, $banyak, "Query kalender naik dari {$sedikit} menjadi {$banyak}.");
    }

    public function test_jumlah_query_ringkasan_grup_tidak_bertambah_mengikuti_jumlah_reservasi(): void
    {
        $type = $this->makeRoomType('QGR');
        $this->seedReservations($type, 2, 'GRP', '2030-06-01', 'GRP-SMALL', 'KELUARGA-QRY');
        $sedikit = $this->countQueries(fn () => app(ReservationGroupService::class)->summarize('KELUARGA-QRY'));

        $this->seedReservations($type, 20, 'GRQ', '2030-07-01', 'GRP-BIG', 'KELUARGA-QRY');
        $banyak = $this->countQueries(fn () => app(ReservationGroupService::class)->summarize('KELUARGA-QRY'));

        $this->assertGreaterThan(0, $sedikit);
        $this->assertSame($sedikit, $banyak, "Query ringkasan grup naik dari {$sedikit} menjadi {$banyak}.");
    }

    /**
     * Membuat reservasi satu per satu di kamar baru agar tidak bertabrakan.
     */
    private function seedReservations(RoomType $type, int $count, string $prefix, string $startDate, string $codePrefix, ?string $groupCode = null): void
    {
        $start = Carbon::parse($startDate, 'Asia/Jakarta');
        for ($i = 0; $i < $count; $i++) {
            $room = $this->makeRoom($type, $prefix.str_pad((string) $i, 3, '0', STR_PAD_LEFT), Room::VACANT_CLEAN);
            Reservation::create([
                'guest_id' => $this->makeGuest('Tamu '.$prefix.$i)->id,
                'room_id' => $room->id,
                'room_type_id' => $type->id,
                'check_in_date' => $start->toDateString(),
                'check_out_date' => $start->copy()->addDays(2)->toDateString(),
                'adults' => 1,
                'children' => 0,
                'status' => Reservation::CONFIRMED,
                'source' => 'direct',
                'rate_per_night' => '950000.00',
                'code' => $codePrefix.'-'.$prefix.$i,
                'group_code' => $groupCode,
            ]);
        }
    }

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
