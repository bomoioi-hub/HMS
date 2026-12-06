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
use App\Services\Hardware\Exceptions\HardwareException;

/**
 * Placeholder untuk vendor yang SDK atau dokumentasinya belum tersedia.
 * Setiap pemanggilan menolak dengan jelas, sehingga tidak ada perintah palsu
 * yang seolah-olah berhasil ke perangkat fisik.
 */
class PendingVendorAdapter implements DeviceInterface, RfidEncoderInterface, RfidLockInterface
{
    public function testConnection(HardwareDevice $device): ConnectionResult
    {
        throw $this->notReady();
    }

    public function encodeCard(HardwareDevice $device, EncodeCardRequest $request): EncodeCardResult
    {
        throw $this->notReady();
    }

    public function supportsRemoteRevocation(): bool
    {
        return false;
    }

    public function revokeCard(HardwareDevice $device, RevokeCardRequest $request): RevokeCardResult
    {
        throw $this->notReady();
    }

    private function notReady(): HardwareException
    {
        return new HardwareException(
            'Adapter vendor belum terpasang. SDK atau dokumentasi vendor harus tersedia dan diuji sebelum integrasi aktif.'
        );
    }
}
