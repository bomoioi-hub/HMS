<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * 19 peran default sesuai spesifikasi HMS. Izin bersifat granular agar
 * otorisasi dapat dibatasi per fungsi, baik di antarmuka maupun di backend.
 */
class RolePermissionSeeder extends Seeder
{
    /** @var array<string, string> kode izin => deskripsi */
    public const PERMISSIONS = [
        'dashboard.view' => 'Melihat dashboard',
        'reservations.view' => 'Melihat reservasi',
        'reservations.manage' => 'Membuat dan mengubah reservasi',
        'reservations.cancel' => 'Membatalkan reservasi',
        'guests.view' => 'Melihat data tamu',
        'guests.manage' => 'Mengelola data tamu',
        'rooms.view' => 'Melihat kamar dan peta kamar',
        'rooms.update_status' => 'Mengubah status kebersihan kamar',
        'rooms.approve_ready' => 'Menyetujui kamar siap jual',
        'housekeeping.assign' => 'Menugaskan tugas housekeeping',
        'housekeeping.inspect' => 'Melakukan inspeksi kamar dan mengunggah foto',
        'frontoffice.checkin' => 'Melakukan check-in tamu',
        'frontoffice.checkout' => 'Melakukan check-out tamu',
        'folio.view' => 'Melihat folio tamu',
        'folio.post' => 'Mencatat biaya dan pembayaran pada folio',
        'rfid.view' => 'Melihat kartu RFID',
        'rfid.issue' => 'Menerbitkan kartu RFID',
        'rfid.revoke' => 'Mencabut kartu RFID',
        'hardware.view' => 'Melihat perangkat keras',
        'hardware.configure' => 'Mengonfigurasi perangkat keras',
        'hardware.test' => 'Menguji koneksi perangkat',
        'reports.view' => 'Melihat laporan',
        'reports.export' => 'Ekspor laporan',
        'audit.view' => 'Melihat jejak audit',
        'users.manage' => 'Mengelola pengguna dan peran',
        'tax.view' => 'Melihat tarif PBJT',
        'tax.configure' => 'Mengatur tarif PBJT per wilayah',
        'restaurant.view' => 'Melihat meja dan pesanan restoran',
        'restaurant.order' => 'Membuka dan mengubah pesanan restoran',
        'restaurant.kot' => 'Memperbarui status dapur dan bar (KOT)',
        'restaurant.pay' => 'Menutup pembayaran restoran dan membebankan ke kamar',
        'accounting.view' => 'Melihat jurnal, neraca saldo, buku besar, dan laba rugi',
        'inventory.view' => 'Melihat persediaan dan riwayat pergerakan',
        'inventory.manage' => 'Mencatat penerimaan, pemakaian, dan stock opname persediaan',
        'suppliers.pay' => 'Membayar utang kepada pemasok',
        'purchasing.approve' => 'Menyetujui atau menolak pesanan pembelian',
        'purchasing.approve_high' => 'Menyetujui tingkat kedua pesanan pembelian bernilai tinggi',
        'cityledger.view' => 'Melihat perusahaan dan piutang city ledger',
        'cityledger.manage' => 'Mengelola perusahaan, batas kredit, dan jangka waktu pembayaran',
        'cityledger.receive' => 'Mencatat pembayaran piutang city ledger',
        'nightaudit.view' => 'Melihat night audit dan laporan harian',
        'nightaudit.close' => 'Menutup hari lewat night audit',
        'rates.manage' => 'Mengelola kalender tarif musiman dan menetapkan tarif manual reservasi',
        'settings.manage' => 'Mengatur nama dan logo hotel',
    ];

    /** @var array<string, list<string>> */
    public const ROLES = [
        'Super Administrator' => ['*'],
        'General Manager' => ['*'],
        'Hotel Manager' => [
            'restaurant.view', 'restaurant.order', 'restaurant.pay', 'tax.view', 'purchasing.approve', 'rates.manage',
            'cityledger.view', 'cityledger.manage', 'nightaudit.view', 'nightaudit.close',
            'dashboard.view', 'reservations.view', 'reservations.manage', 'reservations.cancel',
            'guests.view', 'guests.manage', 'rooms.view', 'rooms.update_status', 'rooms.approve_ready',
            'housekeeping.assign', 'housekeeping.inspect',
            'frontoffice.checkin', 'frontoffice.checkout', 'folio.view', 'folio.post',
            'rfid.view', 'reports.view', 'reports.export', 'audit.view',
        ],
        'Front Office Manager' => [
            'dashboard.view', 'reservations.view', 'reservations.manage', 'reservations.cancel',
            'guests.view', 'guests.manage', 'rooms.view', 'rooms.update_status', 'rooms.approve_ready',
            'frontoffice.checkin', 'frontoffice.checkout', 'folio.view', 'folio.post',
            'rfid.view', 'rfid.issue', 'rfid.revoke', 'reports.view', 'cityledger.view',
            'nightaudit.view', 'nightaudit.close',
        ],
        'Receptionist' => [
            'dashboard.view', 'reservations.view', 'reservations.manage',
            'guests.view', 'guests.manage', 'rooms.view', 'rfid.view', 'rfid.issue',
            'frontoffice.checkin', 'frontoffice.checkout', 'folio.view', 'folio.post',
        ],
        'Reservation Officer' => [
            'dashboard.view', 'reservations.view', 'reservations.manage',
            'guests.view', 'guests.manage', 'rooms.view', 'folio.view',
        ],
        'Housekeeping Manager' => [
            'dashboard.view', 'rooms.view', 'rooms.update_status', 'rooms.approve_ready', 'reports.view',
            'housekeeping.assign', 'housekeeping.inspect',
        ],
        'Housekeeping Staff' => ['rooms.view', 'rooms.update_status'],
        'Restaurant Manager' => ['dashboard.view', 'reports.view', 'restaurant.view', 'restaurant.order', 'restaurant.kot', 'restaurant.pay'],
        'Restaurant Cashier' => ['dashboard.view', 'restaurant.view', 'restaurant.order', 'restaurant.pay'],
        'Kitchen Staff' => ['restaurant.view', 'restaurant.kot'],
        'Purchasing Officer' => ['dashboard.view', 'inventory.view', 'inventory.manage'],
        'Storekeeper' => ['dashboard.view', 'inventory.view', 'inventory.manage'],
        'Accounting Manager' => ['dashboard.view', 'reports.view', 'reports.export', 'tax.view', 'tax.configure', 'accounting.view', 'inventory.view', 'suppliers.pay', 'purchasing.approve', 'cityledger.view', 'cityledger.manage', 'cityledger.receive', 'nightaudit.view', 'nightaudit.close'],
        'Accountant' => ['reports.view', 'tax.view', 'accounting.view', 'inventory.view', 'suppliers.pay', 'cityledger.view', 'cityledger.receive', 'nightaudit.view'],
        'Finance Staff' => ['reports.view'],
        'Internal Auditor' => [
            'dashboard.view', 'reports.view', 'reports.export', 'audit.view', 'rfid.view', 'hardware.view', 'accounting.view', 'cityledger.view', 'nightaudit.view',
        ],
        'Hardware Administrator' => [
            'dashboard.view', 'rfid.view', 'hardware.view', 'hardware.configure', 'hardware.test',
        ],
        'Security Manager' => [
            'dashboard.view', 'rfid.view', 'rfid.revoke', 'hardware.view', 'audit.view',
        ],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $name => $description) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $allPermissions = Permission::where('guard_name', 'web')->pluck('name')->all();

        foreach (self::ROLES as $roleName => $permissions) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);

            $granted = in_array('*', $permissions, true) ? $allPermissions : $permissions;
            $role->syncPermissions($granted);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
