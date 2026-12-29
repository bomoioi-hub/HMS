<?php

namespace Database\Seeders;

use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\RestaurantTable;
use Illuminate\Database\Seeder;

/**
 * Menu dan meja contoh untuk pengembangan. Hotel ini tidak menjual di bar, sehingga seluruh
 * menu, termasuk minuman, dikerjakan oleh dapur restoran. Harga adalah data contoh, bukan tarif resmi,
 * dan dapat diubah langsung di basis data sebelum dipakai di lingkungan nyata.
 */
class RestaurantDemoSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Makanan Utama', 'sort_order' => 1, 'items' => [
                ['code' => 'MKN-01', 'name' => 'Nasi Goreng Spesial', 'price' => 65000, 'station' => MenuItem::STATION_KITCHEN],
                ['code' => 'MKN-02', 'name' => 'Ayam Bakar Madu', 'price' => 85000, 'station' => MenuItem::STATION_KITCHEN],
                ['code' => 'MKN-03', 'name' => 'Sup Iga Sapi', 'price' => 95000, 'station' => MenuItem::STATION_KITCHEN],
            ]],
            ['name' => 'Minuman', 'sort_order' => 2, 'items' => [
                ['code' => 'MNM-01', 'name' => 'Es Teh Manis', 'price' => 15000, 'station' => MenuItem::STATION_KITCHEN],
                ['code' => 'MNM-02', 'name' => 'Jus Jeruk', 'price' => 35000, 'station' => MenuItem::STATION_KITCHEN],
                ['code' => 'MNM-03', 'name' => 'Kopi Susu', 'price' => 30000, 'station' => MenuItem::STATION_KITCHEN],
            ]],
            ['name' => 'Pencuci Mulut', 'sort_order' => 3, 'items' => [
                ['code' => 'DST-01', 'name' => 'Pisang Goreng', 'price' => 25000, 'station' => MenuItem::STATION_KITCHEN],
            ]],
        ];

        foreach ($categories as $data) {
            $category = MenuCategory::updateOrCreate(
                ['name' => $data['name']],
                ['sort_order' => $data['sort_order'], 'is_active' => true],
            );

            foreach ($data['items'] as $item) {
                MenuItem::updateOrCreate(
                    ['code' => $item['code']],
                    [
                        'category_id' => $category->id,
                        'name' => $item['name'],
                        'price' => $item['price'],
                        'station' => $item['station'],
                        'is_available' => true,
                        'is_active' => true,
                    ],
                );
            }
        }

        foreach (range(1, 6) as $n) {
            RestaurantTable::updateOrCreate(
                ['code' => 'M-'.str_pad((string) $n, 2, '0', STR_PAD_LEFT)],
                ['name' => 'Meja '.$n, 'seats' => $n <= 2 ? 2 : 4, 'status' => RestaurantTable::AVAILABLE, 'is_active' => true],
            );
        }
    }
}
