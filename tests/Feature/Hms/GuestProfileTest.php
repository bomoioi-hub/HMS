<?php

namespace Tests\Feature\Hms;

use App\Models\AuditLog;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\TaxCategory;
use App\Models\User;
use App\Services\Folio\CheckInService;
use App\Services\Reservations\GuestHistoryService;
use App\Services\Reservations\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class GuestProfileTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private User $receptionist;

    private Guest $guest;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->seedTaxCategories();
        $this->seedChartOfAccounts();
        $this->makeTaxRate(TaxCategory::HOTEL, '10');
        $this->makeTaxRate(TaxCategory::SERVICE_CHARGE, '0');
        $this->receptionist = $this->makeUserWithRole('Receptionist');
        $this->guest = $this->makeGuest('Sari Dewi');
        $this->room = $this->makeRoom($this->makeRoomType('GST', 1000000), '301');
    }

    public function test_riwayat_hanya_menghitung_menginap_yang_terjadi(): void
    {
        $checkInDate = now('Asia/Jakarta')->toDateString();
        $reservation = app(CheckInService::class)->checkIn($this->reserve(0, 2), $this->receptionist);
        app(ReservationService::class)->cancel($this->reserve(5, 9), $this->receptionist, 'Batal');
        $this->reserve(20, 25);

        $this->postBookedNights($reservation, $this->receptionist);

        $summary = app(GuestHistoryService::class)->summarize($this->guest);

        $this->assertSame([1, 2, 1, 0], [$summary['stays'], $summary['nights'], $summary['cancelled'], $summary['no_shows']]);
        $this->assertSame($checkInDate, $summary['last_check_in']->toDateString());
        // 2 malam × 1.000.000 ditambah PBJT 10%.
        $this->assertSame(220000000, $summary['spending_cents']);
        $this->actingAs($this->receptionist)->get(route('guests.show', $this->guest))->assertOk()->assertSee('2.200.000');
    }

    public function test_perubahan_data_tamu_tersimpan_tanpa_menyalin_nilainya_ke_audit(): void
    {
        $this->actingAs($this->receptionist)->get(route('guests.edit', $this->guest))->assertOk()->assertSee('Sari Dewi');
        $this->put(route('guests.update', $this->guest), ['full_name' => 'Sari Dewi', 'phone' => '0812000111', 'is_vip' => 1])
            ->assertRedirect(route('guests.show', $this->guest));

        $this->assertTrue($this->guest->refresh()->is_vip);
        $context = AuditLog::where('action', 'guest.updated')->sole()->context;
        $this->assertEqualsCanonicalizing(['phone', 'is_vip'], $context['fields']);
        $this->assertStringNotContainsString('0812000111', json_encode($context));
    }

    public function test_profil_tamu_ditolak_tanpa_izin(): void
    {
        $this->actingAs($this->makeUserWithRole('Housekeeping Staff'))->get(route('guests.show', $this->guest))->assertForbidden();
    }

    private function reserve(int $from, int $to): Reservation
    {
        return app(ReservationService::class)->create([
            'guest_id' => $this->guest->id,
            'room_id' => $this->room->id,
            'check_in_date' => now('Asia/Jakarta')->addDays($from)->toDateString(),
            'check_out_date' => now('Asia/Jakarta')->addDays($to)->toDateString(),
        ], $this->receptionist);
    }
}
