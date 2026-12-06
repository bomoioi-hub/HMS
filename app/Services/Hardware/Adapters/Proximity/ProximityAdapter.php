<?php

namespace App\Services\Hardware\Adapters\Proximity;

use App\Models\HardwareDevice;
use App\Services\Hardware\Contracts\DeviceInterface;
use App\Services\Hardware\Contracts\ProximityTransportInterface;
use App\Services\Hardware\Contracts\RfidEncoderInterface;
use App\Services\Hardware\Contracts\RfidLockInterface;
use App\Services\Hardware\DTO\ConnectionResult;
use App\Services\Hardware\DTO\EncodeCardRequest;
use App\Services\Hardware\DTO\EncodeCardResult;
use App\Services\Hardware\DTO\RevokeCardRequest;
use App\Services\Hardware\DTO\RevokeCardResult;
use App\Services\Hardware\Exceptions\HardwareException;

/**
 * Adapter untuk reader proximity live. Logika di sini hanya memetakan permintaan ke transport dan
 * menafsirkan hasilnya. Komunikasi fisik dilakukan oleh ProximityTransportInterface.
 *
 * Hasil dianggap berhasil hanya jika perangkat menerima perintah DAN mengembalikan referensi kartu.
 * Referensi tanpa konfirmasi dari perangkat tidak dianggap berhasil, agar kartu tidak tercatat aktif
 * tanpa bukti penulisan.
 */
class ProximityAdapter implements DeviceInterface, RfidEncoderInterface, RfidLockInterface
{
    public function __construct(private readonly ProximityTransportInterface $transport) {}

    public function testConnection(HardwareDevice $device): ConnectionResult
    {
        $response = $this->transport->execute($device, 'status', []);

        return new ConnectionResult(
            online: $response['ok'],
            message: $response['message'],
            isSimulation: false,
        );
    }

    public function encodeCard(HardwareDevice $device, EncodeCardRequest $request): EncodeCardResult
    {
        if ($request->simulateFailure) {
            throw new HardwareException('Kegagalan sengaja hanya tersedia pada perangkat simulasi.');
        }

        $response = $this->transport->execute($device, 'encode', [
            'idempotency_key' => $request->idempotencyKey,
            'room_number' => $request->roomNumber,
            'valid_from' => $request->validFrom->format(DATE_ATOM),
            'valid_until' => $request->validUntil->format(DATE_ATOM),
            'access_profile' => $request->accessProfile,
        ]);

        $confirmed = $response['ok'] && ($response['reference'] ?? '') !== '';

        return new EncodeCardResult(
            success: $confirmed,
            cardReference: $confirmed ? $response['reference'] : null,
            message: $response['message'],
            isSimulation: false,
        );
    }

    /**
     * Pencabutan jarak jauh dianggap tidak didukung sampai vendor mengonfirmasi sebaliknya.
     * Dengan begitu sistem memakai prosedur pencabutan manual, dan tidak menandai kartu sebagai dicabut.
     */
    public function supportsRemoteRevocation(): bool
    {
        return false;
    }

    public function revokeCard(HardwareDevice $device, RevokeCardRequest $request): RevokeCardResult
    {
        throw new HardwareException(
            'Pencabutan jarak jauh belum didukung untuk reader proximity. Ikuti prosedur pencabutan manual dari vendor.'
        );
    }
}
