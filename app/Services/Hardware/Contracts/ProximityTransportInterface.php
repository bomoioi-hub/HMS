<?php

namespace App\Services\Hardware\Contracts;

use App\Models\HardwareDevice;

/**
 * Lapisan komunikasi fisik ke reader proximity (serial, TCP, atau USB). Protokol kawat sengaja tidak
 * ditentukan di sini, karena hanya dapat ditetapkan dari dokumentasi atau SDK vendor yang sebenarnya.
 *
 * Implementasi melempar HardwareException jika perangkat tidak dapat dihubungi. Hasil yang diterima
 * tetapi ditolak perangkat dikembalikan dengan ok = false, sehingga pemanggil tidak menganggapnya berhasil.
 */
interface ProximityTransportInterface
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, message: string, reference: ?string}
     */
    public function execute(HardwareDevice $device, string $operation, array $payload): array;
}
