<?php

namespace App\Services\Hardware\Adapters\Proximity;

use App\Models\HardwareDevice;
use App\Services\Hardware\Contracts\ProximityTransportInterface;
use App\Services\Hardware\Exceptions\HardwareException;

/**
 * Transport bawaan selama reader proximity belum memiliki vendor dan protokol yang diuji.
 * Setiap pemanggilan menolak, sehingga tidak ada penerbitan kartu yang tampak berhasil di perangkat fisik.
 */
class UnavailableProximityTransport implements ProximityTransportInterface
{
    public function execute(HardwareDevice $device, string $operation, array $payload): array
    {
        throw new HardwareException(
            'Koneksi ke reader proximity belum tersedia. Vendor dan protokol perangkat harus dikonfirmasi dan diuji langsung sebelum perangkat ini dipakai.'
        );
    }
}
