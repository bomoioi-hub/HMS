<?php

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
        'simulation' => App\Services\Hardware\Adapters\Rfid\SimulationAdapter::class,

        // Placeholder: SDK vendor belum tersedia. Dipakai hingga adapter nyata dibuat.
        'vendor_a' => App\Services\Hardware\Adapters\Rfid\PendingVendorAdapter::class,
    ],
];
