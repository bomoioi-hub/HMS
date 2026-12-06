<?php

namespace App\Services\Hardware\Adapters\Rfid;

use App\Models\HardwareDevice;
use App\Services\Hardware\Contracts\DeviceInterface;
use App\Services\Hardware\Contracts\RfidEncoderInterface;
use App\Services\Hardware\Contracts\RfidLockInterface;
use App\Services\Hardware\DTO\ConnectionResult;
use App\Services\Hardware\DTO\EncodeCardRequest;
use App\Services\Hardware\DTO\EncodeCardResult;
use App\Services\Hardware\DTO\RevokeCardRequest;
use App\Services\Hardware\DTO\RevokeCardResult;
use Illuminate\Support\Str;

/**
 * Adapter simulasi. Mengimplementasikan antarmuka yang sama dengan adapter vendor
 * sungguhan, tetapi TIDAK menyentuh perangkat fisik. Setiap hasilnya ditandai
 * isSimulation = true agar tidak pernah disajikan sebagai operasi perangkat nyata.
 */
class SimulationAdapter implements DeviceInterface, RfidEncoderInterface, RfidLockInterface
{
    private const SIMULATION_PREFIX = '[SIMULASI] ';

    public function testConnection(HardwareDevice $device): ConnectionResult
    {
        return new ConnectionResult(
            online: true,
            message: self::SIMULATION_PREFIX.'Perangkat simulasi "'.$device->name.'" merespons.',
            isSimulation: true,
        );
    }

    public function encodeCard(HardwareDevice $device, EncodeCardRequest $request): EncodeCardResult
    {
        if ($request->simulateFailure) {
            return new EncodeCardResult(
                success: false,
                cardReference: null,
                message: self::SIMULATION_PREFIX.'Penulisan kartu gagal (kegagalan sengaja untuk pengujian).',
                isSimulation: true,
            );
        }

        // Referensi tiruan. Tidak merepresentasikan UID kartu fisik.
        return new EncodeCardResult(
            success: true,
            cardReference: 'SIM-'.Str::upper(Str::random(12)),
            message: self::SIMULATION_PREFIX.'Kartu berhasil dienkode untuk kamar '.$request->roomNumber.'.',
            isSimulation: true,
        );
    }

    public function supportsRemoteRevocation(): bool
    {
        return true;
    }

    public function revokeCard(HardwareDevice $device, RevokeCardRequest $request): RevokeCardResult
    {
        return new RevokeCardResult(
            success: true,
            message: self::SIMULATION_PREFIX.'Kredensial kamar '.$request->roomNumber.' dicabut.',
            isSimulation: true,
        );
    }
}
