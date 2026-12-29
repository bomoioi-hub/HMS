<?php

namespace Database\Seeders;

use App\Models\TaxCategory;
use Illuminate\Database\Seeder;

/**
 * Kategori dan rentang tarif berdasarkan UU No. 1 Tahun 2022 (HKPD). Seeder ini TIDAK
 * memasukkan tarif wilayah; tarif harus diisi admin berdasarkan peraturan daerah yang berlaku.
 */
class TaxCategorySeeder extends Seeder
{
    public function run(): void
    {
        $basis = 'UU No. 1 Tahun 2022 tentang Hubungan Keuangan antara Pemerintah Pusat dan Pemerintahan Daerah';

        $categories = [
            ['code' => TaxCategory::HOTEL, 'name' => 'PBJT Jasa Perhotelan', 'min' => 0, 'max' => 10],
            ['code' => TaxCategory::FOOD_BEVERAGE, 'name' => 'PBJT Makanan dan/atau Minuman', 'min' => 0, 'max' => 10],
            ['code' => TaxCategory::ENTERTAINMENT, 'name' => 'PBJT Jasa Kesenian dan Hiburan', 'min' => 0, 'max' => 10],
            ['code' => TaxCategory::ENTERTAINMENT_SPECIAL, 'name' => 'PBJT Hiburan Khusus (diskotek, karaoke, kelab malam, bar, mandi uap/spa)', 'min' => 40, 'max' => 75],
            // Service charge bukan pajak, sehingga tidak memiliki rentang undang-undang. Batas 0 sampai 100
            // hanya mencegah nilai di luar akal; tarif yang dipakai ditetapkan kebijakan hotel.
            ['code' => TaxCategory::SERVICE_CHARGE, 'name' => 'Service Charge (kebijakan hotel, bukan pajak)', 'min' => 0, 'max' => 100],
        ];

        foreach ($categories as $c) {
            TaxCategory::updateOrCreate(
                ['code' => $c['code']],
                [
                    'name' => $c['name'],
                    'band_min_percent' => $c['min'],
                    'band_max_percent' => $c['max'],
                    'legal_basis' => $c['code'] === TaxCategory::SERVICE_CHARGE
                        ? 'Kebijakan internal hotel. Bukan objek pajak daerah.'
                        : $basis,
                ],
            );
        }
    }
}
