<?php

/*
|--------------------------------------------------------------------------
| Konfigurasi Operasional HMS
|--------------------------------------------------------------------------
| Nilai di sini dapat diubah per hotel. Persentase pajak TIDAK ditulis di sini;
| tarif pajak akan dikelola sebagai data konfigurasi (Fase 7) agar mengikuti
| peraturan daerah yang berlaku.
*/

return [

    'hotel_name' => env('HMS_HOTEL_NAME', 'Hotel Contoh'),

    // Waktu standar check-in dan check-out. Dipakai untuk menentukan masa
    // berlaku kartu RFID (valid_from dan valid_until).
    'check_in_time' => env('HMS_CHECK_IN_TIME', '14:00'),
    'check_out_time' => env('HMS_CHECK_OUT_TIME', '12:00'),

    'timezone' => 'Asia/Jakarta',

    // Wilayah pemungut PBJT. Tarif dicari berdasarkan nama wilayah ini.
    'tax_region' => env('HMS_TAX_REGION', 'Kota Medan'),

    // Pesanan pembelian dengan estimasi nilai sama dengan atau di atas ambang ini memerlukan persetujuan tingkat kedua.
    // Kosongkan untuk hanya memakai satu tingkat persetujuan. Nilainya ditetapkan oleh kebijakan hotel, bukan kode.
    'purchasing' => [
        'second_approval_threshold' => env('HMS_PO_SECOND_APPROVAL_THRESHOLD'),
    ],

    // Hanya Hardware Administrator yang boleh menjalankan mode live.
    // Mode simulasi selalu tersedia tanpa perangkat fisik.
    'allow_live_hardware' => env('HMS_ALLOW_LIVE_HARDWARE', false),
];
