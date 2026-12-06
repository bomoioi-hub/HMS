<?php

namespace Tests\Feature\Hms;

use App\Models\HardwareDevice;
use App\Models\HardwareVendor;
use App\Services\Hardware\Adapters\Proximity\ProximityAdapter;
use App\Services\Hardware\Adapters\Proximity\UnavailableProximityTransport;
use App\Services\Hardware\Contracts\ProximityTransportInterface;
use App\Services\Hardware\DTO\EncodeCardRequest;
use App\Services\Hardware\DTO\RevokeCardRequest;
use App\Services\Hardware\Exceptions\HardwareException;
use App\Services\Hardware\HardwareManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ProximityAdapterTest extends TestCase
{
    use RefreshDatabase;

    /** @var array{ok: bool, message: string, reference: ?string} */
    private array $response = ['ok' => true, 'message' => 'Kartu ditulis.', 'reference' => 'PX-0001'];

    /** @var list<array{operation: string, payload: array<string, mixed>}> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();

        $test = $this;
        $this->app->instance(ProximityTransportInterface::class, new class($test) implements ProximityTransportInterface
        {
            public function __construct(private readonly ProximityAdapterTest $test) {}

            public function execute(HardwareDevice $device, string $operation, array $payload): array
            {
                $this->test->recordCall($operation, $payload);

                return $this->test->nextResponse();
            }
        });
    }

    /** @internal dipanggil oleh transport uji. */
    public function recordCall(string $operation, array $payload): void
    {
        $this->calls[] = ['operation' => $operation, 'payload' => $payload];
    }

    /** @internal dipanggil oleh transport uji. */
    public function nextResponse(): array
    {
        return $this->response;
    }

    public function test_perangkat_live_memakai_adapter_proximity(): void
    {
        $device = $this->liveProximityDevice();

        $this->assertInstanceOf(ProximityAdapter::class, app(HardwareManager::class)->encoder($device));
    }

    public function test_penulisan_berhasil_hanya_jika_perangkat_mengembalikan_referensi(): void
    {
        $result = app(HardwareManager::class)->encoder($this->liveProximityDevice())
            ->encodeCard($this->liveProximityDevice(), $this->encodeRequest());

        $this->assertTrue($result->success);
        $this->assertSame('PX-0001', $result->cardReference);
        $this->assertFalse($result->isSimulation);

        $this->assertSame('encode', $this->calls[0]['operation']);
        $this->assertSame('301', $this->calls[0]['payload']['room_number']);
        $this->assertStringContainsString('+07:00', $this->calls[0]['payload']['valid_from']);
    }

    public function test_respons_tanpa_referensi_tidak_dianggap_berhasil(): void
    {
        $this->response = ['ok' => true, 'message' => 'Diterima.', 'reference' => null];
        $device = $this->liveProximityDevice();

        $result = app(ProximityAdapter::class)->encodeCard($device, $this->encodeRequest());

        $this->assertFalse($result->success);
        $this->assertNull($result->cardReference);
    }

    public function test_penolakan_perangkat_dikembalikan_sebagai_gagal(): void
    {
        $this->response = ['ok' => false, 'message' => 'Kartu tidak terdeteksi.', 'reference' => 'PX-0002'];
        $device = $this->liveProximityDevice();

        $result = app(ProximityAdapter::class)->encodeCard($device, $this->encodeRequest());

        $this->assertFalse($result->success);
        $this->assertNull($result->cardReference);
        $this->assertSame('Kartu tidak terdeteksi.', $result->message);
    }

    public function test_tanpa_transport_fisik_perintah_ditolak_dengan_jelas(): void
    {
        $this->app->forgetInstance(ProximityTransportInterface::class);
        $this->app->bind(
            ProximityTransportInterface::class,
            UnavailableProximityTransport::class,
        );
        $device = $this->liveProximityDevice();

        $this->expectException(HardwareException::class);
        $this->expectExceptionMessage('belum tersedia');

        app(ProximityAdapter::class)->encodeCard($device, $this->encodeRequest());
    }

    public function test_kegagalan_sengaja_hanya_untuk_simulasi(): void
    {
        $this->expectException(HardwareException::class);

        app(ProximityAdapter::class)->encodeCard(
            $this->liveProximityDevice(),
            $this->encodeRequest(simulateFailure: true),
        );
    }

    public function test_pencabutan_jarak_jauh_tidak_didukung_dan_ditolak(): void
    {
        $adapter = app(ProximityAdapter::class);

        $this->assertFalse($adapter->supportsRemoteRevocation());

        $this->expectException(HardwareException::class);
        $this->expectExceptionMessage('prosedur pencabutan manual');

        $adapter->revokeCard($this->liveProximityDevice(), new RevokeCardRequest('k2', 'PX-0001', '301'));
    }

    public function test_perangkat_simulasi_tidak_boleh_memakai_adapter_proximity(): void
    {
        $vendor = HardwareVendor::create([
            'code' => 'proximity-sim', 'name' => 'Proximity simulasi', 'adapter_key' => 'proximity', 'is_active' => true,
        ]);
        $device = HardwareDevice::create([
            'vendor_id' => $vendor->id,
            'name' => 'Reader simulasi',
            'category' => 'rfid_encoder',
            'mode' => HardwareDevice::MODE_SIMULATION,
            'status' => HardwareDevice::STATUS_SIMULATION_MODE,
            'is_active' => true,
        ]);

        $this->expectException(HardwareException::class);
        $this->expectExceptionMessage('Ketidakcocokan mode');

        app(HardwareManager::class)->encoder($device);
    }

    private function liveProximityDevice(): HardwareDevice
    {
        $vendor = HardwareVendor::firstOrCreate(
            ['code' => 'proximity'],
            ['name' => 'Proximity', 'adapter_key' => 'proximity', 'is_active' => true],
        );

        return HardwareDevice::firstOrCreate(
            ['name' => 'Reader proximity uji'],
            [
                'vendor_id' => $vendor->id,
                'category' => 'rfid_encoder',
                'mode' => HardwareDevice::MODE_LIVE,
                'status' => HardwareDevice::STATUS_OFFLINE,
                'is_active' => true,
            ],
        );
    }

    private function encodeRequest(bool $simulateFailure = false): EncodeCardRequest
    {
        return new EncodeCardRequest(
            idempotencyKey: 'uji-proximity-1',
            roomNumber: '301',
            validFrom: Carbon::parse('2027-03-01 14:00', 'Asia/Jakarta'),
            validUntil: Carbon::parse('2027-03-03 12:00', 'Asia/Jakarta'),
            accessProfile: 'room',
            simulateFailure: $simulateFailure,
        );
    }
}
