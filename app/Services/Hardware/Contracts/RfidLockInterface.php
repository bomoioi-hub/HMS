<?php

namespace App\Services\Hardware\Contracts;

use App\Models\HardwareDevice;
use App\Services\Hardware\DTO\RevokeCardRequest;
use App\Services\Hardware\DTO\RevokeCardResult;

interface RfidLockInterface
{
    /**
     * Apakah vendor ini mendukung pencabutan akses jarak jauh. Jika tidak,
     * sistem wajib mengikuti prosedur pencabutan manual dari vendor.
     */
    public function supportsRemoteRevocation(): bool;

    public function revokeCard(HardwareDevice $device, RevokeCardRequest $request): RevokeCardResult;
}
