<?php

use App\Services\Hardware\Adapters\Proximity\ProximityAdapter;
use App\Services\Hardware\Adapters\Rfid\PendingVendorAdapter;
use App\Services\Hardware\Adapters\Rfid\SimulationAdapter;

/*
|--------------------------------------------------------------------------
| Pemetaan Adapter Perangkat
|--------------------------------------------------------------------------
| Kunci adalah nilai adapter_key pada tabel hardware_vendors. Tambahkan vendor
| baru dengan membuat kelas adapter yang mengimplementasikan kontrak di
| App\Services\Hardware\Contracts, lalu mendaftarkannya di sini.
*/

return [

    'adapters' => [
        'simulation' => SimulationAdapter::class,

        // Placeholder: SDK vendor belum tersedia. Dipakai hingga adapter nyata dibuat.
        'vendor_a' => PendingVendorAdapter::class,

        // Reader proximity. Komunikasi fisik memakai transport yang diikat di AppServiceProvider.
        'proximity' => ProximityAdapter::class,
    ],
];
