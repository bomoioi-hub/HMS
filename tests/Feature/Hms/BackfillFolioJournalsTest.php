<?php

namespace Tests\Feature\Hms;

use App\Models\Folio;
use App\Models\FolioEntry;
use App\Models\JournalEntry;
use App\Models\TaxCategory;
use App\Services\Accounting\AccountingReportService;
use App\Services\Accounting\FolioJournalBackfillService;
use App\Services\Folio\FolioService;
use App\Services\Reservations\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesHotelData;
use Tests\TestCase;

class BackfillFolioJournalsTest extends TestCase
{
    use CreatesHotelData;
    use RefreshDatabase;

    private $receptionist;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRolesAndPermissions();
        $this->seedTaxCategories();
        $this->seedChartOfAccounts();
        $this->receptionist = $this->makeUserWithRole('Receptionist');
        $this->makeTaxRate(TaxCategory::HOTEL, '0');
        $this->makeTaxRate(TaxCategory::SERVICE_CHARGE, '0');
    }

    /**
     * Folio dengan entri yang sengaja dibuat langsung lewat model, sehingga tidak ada jurnalnya.
     * Ini meniru data dari sebelum modul akuntansi aktif.
     */
    private function legacyFolio(): Folio
    {
        $type = $this->makeRoomType('DLX', 1000000);
        $room = $this->makeRoom($type, '601');
        $reservation = app(ReservationService::class)->create([
            'guest_id' => $this->makeGuest()->id,
            'room_id' => $room->id,
            'check_in_date' => now('Asia/Jakarta')->toDateString(),
            'check_out_date' => now('Asia/Jakarta')->addDays(2)->toDateString(),
            'rate_per_night' => 1000000,
        ], $this->receptionist);

        return app(FolioService::class)->openFor($reservation);
    }

    private function legacyEntry(Folio $folio, string $type, string $category, string $amount, ?int $reversalOf = null, ?string $method = null, ?string $createdAt = null): FolioEntry
    {
        $entry = new FolioEntry([
            'folio_id' => $folio->id,
            'type' => $type,
            'category' => $category,
            'description' => 'Entri lama '.$type,
            'amount' => $amount,
            'payment_method' => $method,
            'reversal_of_id' => $reversalOf,
            'created_by' => $this->receptionist->id,
        ]);

        // created_at tidak termasuk fillable, sehingga tanggal transaksi lama diatur langsung untuk uji ini.
        if ($createdAt !== null) {
            $entry->created_at = Carbon::parse($createdAt, 'Asia/Jakarta')->utc();
        }

        $entry->save();

        return $entry;
    }

    public function test_entri_lama_dan_pembaliknya_dijurnal_dan_neraca_saldo_seimbang(): void
    {
        $folio = $this->legacyFolio();
        $charge = $this->legacyEntry($folio, 'charge', 'room', '1000000');
        $this->legacyEntry($folio, 'payment', 'payment', '400000', null, 'cash');
        $creditNote = $this->legacyEntry($folio, FolioEntry::REVERSAL_TYPE['charge'], 'adjustment', '1000000', $charge->id);

        $result = app(FolioJournalBackfillService::class)->run();

        $this->assertSame(3, $result['journaled']);
        $this->assertSame([], $result['failed']);
        $this->assertSame(3, JournalEntry::where('source_type', JournalEntry::SOURCE_FOLIO_ENTRY)->count());

        $mirror = JournalEntry::where('source_type', JournalEntry::SOURCE_FOLIO_ENTRY)
            ->where('source_id', $creditNote->id)
            ->firstOrFail();
        $this->assertSame(JournalEntry::where('source_id', $charge->id)->value('id'), $mirror->reversal_of_id);

        $today = now('Asia/Jakarta')->startOfDay();
        $trial = app(AccountingReportService::class)->trialBalance($today, $today);
        $this->assertTrue($trial['balanced']);
    }

    public function test_tanggal_jurnal_mengikuti_tanggal_transaksi_asal(): void
    {
        $folio = $this->legacyFolio();
        $entry = $this->legacyEntry($folio, 'charge', 'room', '1000000', null, null, '2026-11-15 10:00:00');

        app(FolioJournalBackfillService::class)->run();

        $this->assertSame('2026-11-15', JournalEntry::where('source_id', $entry->id)->value('entry_date')->format('Y-m-d'));
    }

    public function test_menjalankan_ulang_backfill_tidak_menjurnal_dua_kali(): void
    {
        $folio = $this->legacyFolio();
        $this->legacyEntry($folio, 'charge', 'room', '1000000');

        app(FolioJournalBackfillService::class)->run();
        $second = app(FolioJournalBackfillService::class)->run();

        $this->assertSame(0, $second['journaled']);
        $this->assertSame(1, JournalEntry::where('source_type', JournalEntry::SOURCE_FOLIO_ENTRY)->count());
    }

    public function test_entri_yang_sudah_dijurnal_tidak_disentuh(): void
    {
        $folio = $this->legacyFolio();
        $this->legacyEntry($folio, 'charge', 'room', '1000000');

        $service = app(FolioService::class);
        $service->post($folio->refresh(), 'charge', 'restaurant', 'Tambahan manual', '50000', $this->receptionist);

        $result = app(FolioJournalBackfillService::class)->run();

        $this->assertSame(1, $result['journaled']);
        $this->assertSame(2, JournalEntry::where('source_type', JournalEntry::SOURCE_FOLIO_ENTRY)->count());
    }

    public function test_mode_uji_coba_menghitung_tanpa_menulis_jurnal(): void
    {
        $folio = $this->legacyFolio();
        $this->legacyEntry($folio, 'charge', 'room', '1000000');

        $result = app(FolioJournalBackfillService::class)->run(true);

        $this->assertSame(1, $result['journaled']);
        $this->assertSame(0, JournalEntry::where('source_type', JournalEntry::SOURCE_FOLIO_ENTRY)->count());
    }

    public function test_perintah_artisan_menampilkan_jumlah_entri(): void
    {
        $folio = $this->legacyFolio();
        $this->legacyEntry($folio, 'charge', 'room', '1000000');

        $this->artisan('accounting:backfill-folio', ['--dry-run' => true])
            ->expectsOutput('Akan dijurnal: 1 entri.')
            ->assertSuccessful();
    }
}
