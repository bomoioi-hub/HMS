<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Menambahkan akun 2201 untuk basis data yang sudah berjalan. Seeder bagan akun juga
     * memasukkannya, sehingga penambahan ini aman dijalankan ulang.
     */
    public function up(): void
    {
        DB::table('accounts')->insertOrIgnore([
            'code' => '2201',
            'name' => 'Utang Deposit Tamu',
            'type' => 'liability',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('accounts')->where('code', '2201')->delete();
    }
};
