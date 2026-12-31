<?php

namespace Database\Seeders;

use App\Models\Account;
use Illuminate\Database\Seeder;

/**
 * Bagan akun minimum untuk Front Office dan Restoran. Akun beban, ekuitas, dan persediaan
 * ditambahkan pada fase pembelian dan back office. Kode akun di sini adalah kontrak
 * dengan SalesPostingService, sehingga tidak boleh diganti tanpa migrasi data.
 */
class ChartOfAccountsSeeder extends Seeder
{
    /** @var list<array{code: string, name: string, type: string}> */
    public const ACCOUNTS = [
        ['code' => Account::CASH, 'name' => 'Kas', 'type' => Account::TYPE_ASSET],
        ['code' => Account::BANK, 'name' => 'Bank', 'type' => Account::TYPE_ASSET],
        ['code' => Account::GUEST_RECEIVABLE, 'name' => 'Piutang Tamu', 'type' => Account::TYPE_ASSET],
        ['code' => Account::CITY_LEDGER_RECEIVABLE, 'name' => 'Piutang City Ledger', 'type' => Account::TYPE_ASSET],
        ['code' => Account::ACCOUNTS_PAYABLE, 'name' => 'Utang Usaha', 'type' => Account::TYPE_LIABILITY],
        ['code' => Account::PBJT_PAYABLE, 'name' => 'Utang PBJT', 'type' => Account::TYPE_LIABILITY],
        ['code' => Account::DEPOSIT_LIABILITY, 'name' => 'Utang Deposit Tamu', 'type' => Account::TYPE_LIABILITY],
        ['code' => Account::ROOM_REVENUE, 'name' => 'Pendapatan Kamar', 'type' => Account::TYPE_REVENUE],
        ['code' => Account::FOOD_BEVERAGE_REVENUE, 'name' => 'Pendapatan Makanan dan Minuman', 'type' => Account::TYPE_REVENUE],
        ['code' => Account::SERVICE_REVENUE, 'name' => 'Pendapatan Service Charge', 'type' => Account::TYPE_REVENUE],
        ['code' => Account::OTHER_REVENUE, 'name' => 'Pendapatan Lain-lain', 'type' => Account::TYPE_REVENUE],
        ['code' => Account::INVENTORY, 'name' => 'Persediaan Barang', 'type' => Account::TYPE_ASSET],
        ['code' => Account::INVENTORY_EXPENSE, 'name' => 'Beban Pemakaian Persediaan', 'type' => Account::TYPE_EXPENSE],
        ['code' => Account::INVENTORY_ADJUSTMENT, 'name' => 'Beban Selisih Stock Opname', 'type' => Account::TYPE_EXPENSE],
    ];

    public function run(): void
    {
        foreach (self::ACCOUNTS as $account) {
            Account::updateOrCreate(
                ['code' => $account['code']],
                ['name' => $account['name'], 'type' => $account['type'], 'is_active' => true],
            );
        }
    }
}
