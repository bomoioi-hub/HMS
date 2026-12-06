<?php

namespace App\Services\Hardware\Contracts;

use App\Models\HardwareDevice;
use App\Services\Hardware\DTO\EncodeCardRequest;
use App\Services\Hardware\DTO\EncodeCardResult;

interface RfidEncoderInterface
{
    /**
     * Menulis kredensial akses ke kartu. Jika hasilnya gagal, pemanggil TIDAK
     * boleh menandai kartu sebagai berhasil diterbitkan.
     */
    public function encodeCard(HardwareDevice $device, EncodeCardRequest $request): EncodeCardResult;
}
