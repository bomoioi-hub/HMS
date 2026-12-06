<?php

namespace App\Services\Hardware\Contracts;

use App\Models\HardwareDevice;
use App\Services\Hardware\DTO\ConnectionResult;

interface DeviceInterface
{
    /**
     * Memeriksa apakah perangkat merespons. Implementasi wajib menandai hasil
     * simulasi dengan isSimulation = true.
     */
    public function testConnection(HardwareDevice $device): ConnectionResult;
}
