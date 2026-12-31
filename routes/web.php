<?php

use App\Http\Controllers\Hms\AccountingController;
use App\Http\Controllers\Hms\CityLedgerController;
use App\Http\Controllers\Hms\DashboardController;
use App\Http\Controllers\Hms\FolioController;
use App\Http\Controllers\Hms\FrontOfficeController;
use App\Http\Controllers\Hms\GuestController;
use App\Http\Controllers\Hms\HardwareController;
use App\Http\Controllers\Hms\HotelProfileController;
use App\Http\Controllers\Hms\HousekeepingController;
use App\Http\Controllers\Hms\HousekeepingIssueController;
use App\Http\Controllers\Hms\InventoryController;
use App\Http\Controllers\Hms\NightAuditController;
use App\Http\Controllers\Hms\PurchaseOrderController;
use App\Http\Controllers\Hms\ReservationCalendarController;
use App\Http\Controllers\Hms\ReservationController;
use App\Http\Controllers\Hms\ReservationGroupController;
use App\Http\Controllers\Hms\RestaurantController;
use App\Http\Controllers\Hms\RevenueReportController;
use App\Http\Controllers\Hms\RfidController;
use App\Http\Controllers\Hms\RoomController;
use App\Http\Controllers\Hms\RoomSupplyController;
use App\Http\Controllers\Hms\SeasonalRateController;
use App\Http\Controllers\Hms\StayChangeController;
use App\Http\Controllers\Hms\SupplierController;
use App\Http\Controllers\Hms\TaxController;
use App\Http\Controllers\ProfileController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

Route::get('/logo-hotel', [HotelProfileController::class, 'logo'])->name('hotel.logo');

Route::middleware(['auth', EnsureUserIsActive::class])->group(function () {
    // Setiap rute dijaga izin spesifik (backend). Antarmuka juga menyembunyikan menu
    // yang tidak diizinkan, tetapi pemeriksaan di sini adalah penentu utama.
    Route::get('/dashboard', DashboardController::class)
        ->middleware('permission:dashboard.view')->name('dashboard');

    Route::get('/kamar', [RoomController::class, 'index'])
        ->middleware('permission:rooms.view')->name('rooms.index');
    Route::patch('/kamar/{room}/status', [RoomController::class, 'updateStatus'])
        ->middleware('permission:rooms.update_status')->name('rooms.status');

    Route::get('/housekeeping', [HousekeepingController::class, 'index'])
        ->middleware('permission:rooms.view')->name('housekeeping.index');
    Route::post('/housekeeping/tugas', [HousekeepingController::class, 'assign'])
        ->middleware('permission:housekeeping.assign')->name('housekeeping.assign');
    Route::post('/housekeeping/tugas/{task}/mulai', [HousekeepingController::class, 'start'])
        ->middleware('permission:rooms.update_status')->name('housekeeping.start');
    Route::post('/housekeeping/tugas/{task}/selesai', [HousekeepingController::class, 'finish'])
        ->middleware('permission:rooms.update_status')->name('housekeeping.finish');
    Route::post('/housekeeping/tugas/{task}/linen', [HousekeepingController::class, 'recordSupplies'])
        ->middleware('permission:rooms.update_status')->name('housekeeping.supplies');
    Route::get('/housekeeping/tugas/{task}/inspeksi', [HousekeepingController::class, 'inspectForm'])
        ->middleware('permission:housekeeping.inspect')->name('housekeeping.inspect');
    Route::post('/housekeeping/tugas/{task}/inspeksi', [HousekeepingController::class, 'inspect'])
        ->middleware('permission:housekeeping.inspect')->name('housekeeping.inspect.store');
    Route::post('/housekeeping/masalah', [HousekeepingIssueController::class, 'storeIssue'])
        ->middleware('permission:rooms.update_status')->name('housekeeping.issues.store');
    Route::post('/housekeeping/masalah/{issue}/tutup', [HousekeepingIssueController::class, 'resolveIssue'])
        ->middleware('permission:housekeeping.assign')->name('housekeeping.issues.resolve');
    Route::post('/housekeeping/barang-temuan', [HousekeepingIssueController::class, 'storeLostItem'])
        ->middleware('permission:rooms.update_status')->name('housekeeping.lost.store');
    Route::post('/housekeeping/barang-temuan/{item}/serahkan', [HousekeepingIssueController::class, 'releaseLostItem'])
        ->middleware('permission:housekeeping.assign')->name('housekeeping.lost.release');
    Route::get('/housekeeping/foto/{photo}', [HousekeepingController::class, 'photo'])
        ->middleware('permission:rooms.view')->name('housekeeping.photo');

    Route::get('/tamu', [GuestController::class, 'index'])
        ->middleware('permission:guests.view')->name('guests.index');
    Route::get('/tamu/baru', [GuestController::class, 'create'])
        ->middleware('permission:guests.manage')->name('guests.create');
    Route::post('/tamu', [GuestController::class, 'store'])
        ->middleware('permission:guests.manage')->name('guests.store');
    Route::get('/tamu/{guest}', [GuestController::class, 'show'])
        ->middleware('permission:guests.view')->name('guests.show');
    Route::get('/tamu/{guest}/ubah', [GuestController::class, 'edit'])
        ->middleware('permission:guests.manage')->name('guests.edit');
    Route::put('/tamu/{guest}', [GuestController::class, 'update'])
        ->middleware('permission:guests.manage')->name('guests.update');

    Route::get('/reservasi', [ReservationController::class, 'index'])
        ->middleware('permission:reservations.view')->name('reservations.index');
    Route::get('/kalender-reservasi', [ReservationCalendarController::class, 'index'])
        ->middleware('permission:reservations.view')->name('reservations.calendar');
    Route::get('/reservasi/grup/{groupCode}', [ReservationGroupController::class, 'show'])
        ->middleware('permission:reservations.view')->name('reservations.group');
    Route::get('/reservasi/baru', [ReservationController::class, 'create'])
        ->middleware('permission:reservations.manage')->name('reservations.create');
    Route::post('/reservasi', [ReservationController::class, 'store'])
        ->middleware('permission:reservations.manage')->name('reservations.store');
    Route::post('/reservasi/{reservation}/batal', [ReservationController::class, 'cancel'])
        ->middleware('permission:reservations.cancel')->name('reservations.cancel');

    Route::get('/reservasi/{reservation}/ubah', [StayChangeController::class, 'edit'])
        ->middleware('permission:reservations.manage')->name('reservations.change');
    Route::put('/reservasi/{reservation}/jadwal', [StayChangeController::class, 'reschedule'])
        ->middleware('permission:reservations.manage')->name('reservations.reschedule');
    Route::post('/reservasi/{reservation}/perpanjang', [StayChangeController::class, 'extend'])
        ->middleware(['permission:frontoffice.checkin', 'throttle:30,1'])->name('reservations.extend');
    Route::post('/reservasi/{reservation}/pindah-kamar', [StayChangeController::class, 'moveRoom'])
        ->middleware(['permission:reservations.manage', 'throttle:30,1'])->name('reservations.move');

    Route::post('/reservasi/{reservation}/check-in', [FrontOfficeController::class, 'checkIn'])
        ->middleware(['permission:frontoffice.checkin', 'throttle:30,1'])->name('reservations.checkin');
    Route::post('/reservasi/{reservation}/check-out', [FrontOfficeController::class, 'checkOut'])
        ->middleware(['permission:frontoffice.checkout', 'throttle:30,1'])->name('reservations.checkout');

    Route::get('/reservasi/{reservation}/folio', [FolioController::class, 'show'])
        ->middleware('permission:folio.view')->name('folio.show');
    Route::post('/reservasi/{reservation}/folio', [FolioController::class, 'post'])
        ->middleware(['permission:folio.post', 'throttle:30,1'])->name('folio.post');
    Route::post('/reservasi/{reservation}/folio/malam', [FolioController::class, 'postNights'])
        ->middleware(['permission:folio.post', 'throttle:30,1'])->name('folio.post-nights');
    Route::post('/folio/entri/{entry}/balik', [FolioController::class, 'reverse'])
        ->middleware(['permission:folio.post', 'throttle:30,1'])->name('folio.reverse');

    Route::get('/rfid', [RfidController::class, 'index'])
        ->middleware('permission:rfid.view')->name('rfid.index');
    Route::get('/rfid/terbitkan', [RfidController::class, 'create'])
        ->middleware('permission:rfid.issue')->name('rfid.create');
    Route::post('/rfid/terbitkan', [RfidController::class, 'store'])
        ->middleware(['permission:rfid.issue', 'throttle:30,1'])->name('rfid.store');
    Route::post('/rfid/{card}/cabut', [RfidController::class, 'revoke'])
        ->middleware(['permission:rfid.revoke', 'throttle:30,1'])->name('rfid.revoke');

    Route::get('/perangkat', [HardwareController::class, 'index'])
        ->middleware('permission:hardware.view')->name('hardware.index');
    // Uji koneksi dibatasi agar tidak membanjiri perangkat atau jaringan lokal dengan permintaan berulang.
    Route::post('/perangkat/{device}/uji', [HardwareController::class, 'test'])
        ->middleware(['permission:hardware.test', 'throttle:10,1'])->name('hardware.test');

    Route::get('/restoran', [RestaurantController::class, 'index'])
        ->middleware('permission:restaurant.view')->name('restaurant.index');
    Route::post('/restoran/pesanan', [RestaurantController::class, 'openOrder'])
        ->middleware('permission:restaurant.order')->name('restaurant.orders.open');
    Route::get('/restoran/pesanan/{order}', [RestaurantController::class, 'showOrder'])
        ->middleware('permission:restaurant.view')->name('restaurant.orders.show');
    Route::post('/restoran/pesanan/{order}/item', [RestaurantController::class, 'addItem'])
        ->middleware('permission:restaurant.order')->name('restaurant.orders.items.add');
    Route::post('/restoran/pesanan/{order}/kot', [RestaurantController::class, 'sendKot'])
        ->middleware('permission:restaurant.order')->name('restaurant.orders.kot');
    Route::post('/restoran/pesanan/{order}/batal', [RestaurantController::class, 'cancelOrder'])
        ->middleware('permission:restaurant.order')->name('restaurant.orders.cancel');
    Route::post('/restoran/pesanan/{order}/bayar', [RestaurantController::class, 'pay'])
        ->middleware(['permission:restaurant.pay', 'throttle:30,1'])->name('restaurant.orders.pay');
    Route::post('/restoran/pesanan/{order}/bebankan', [RestaurantController::class, 'chargeToRoom'])
        ->middleware(['permission:restaurant.pay', 'throttle:30,1'])->name('restaurant.orders.charge');
    Route::post('/restoran/item/{item}/batal', [RestaurantController::class, 'cancelItem'])
        ->middleware('permission:restaurant.order')->name('restaurant.items.cancel');
    Route::post('/restoran/item/{item}/sajikan', [RestaurantController::class, 'serveItem'])
        ->middleware('permission:restaurant.order')->name('restaurant.items.serve');

    Route::get('/pengaturan-hotel', [HotelProfileController::class, 'edit'])
        ->middleware('permission:settings.manage')->name('settings.hotel.edit');
    Route::put('/pengaturan-hotel', [HotelProfileController::class, 'update'])
        ->middleware('permission:settings.manage')->name('settings.hotel.update');

    Route::prefix('persediaan')->name('inventory.')->middleware('permission:inventory.view')->group(function () {
        Route::get('/', [InventoryController::class, 'index'])->name('index');
        Route::get('/barang/{item}', [InventoryController::class, 'show'])->name('show');
        Route::get('/kebutuhan-linen', [RoomSupplyController::class, 'index'])->name('linen.index');
        Route::post('/kebutuhan-linen', [RoomSupplyController::class, 'store'])
            ->middleware('permission:inventory.manage')->name('linen.store');
        Route::delete('/kebutuhan-linen/{supply}', [RoomSupplyController::class, 'destroy'])
            ->middleware('permission:inventory.manage')->name('linen.destroy');
        Route::post('/barang', [InventoryController::class, 'storeItem'])
            ->middleware('permission:inventory.manage')->name('items.store');
        Route::put('/barang/{item}', [InventoryController::class, 'updateItem'])
            ->middleware('permission:inventory.manage')->name('items.update');
        Route::post('/barang/{item}/status', [InventoryController::class, 'setItemActive'])
            ->middleware('permission:inventory.manage')->name('items.status');
        Route::post('/barang/{item}/terima', [InventoryController::class, 'receive'])
            ->middleware('permission:inventory.manage')->name('receive');
        Route::post('/barang/{item}/pakai', [InventoryController::class, 'issue'])
            ->middleware('permission:inventory.manage')->name('issue');
        Route::post('/barang/{item}/opname', [InventoryController::class, 'count'])
            ->middleware('permission:inventory.manage')->name('count');
    });

    Route::prefix('pesanan-pembelian')->name('purchase-orders.')->middleware('permission:inventory.view')->group(function () {
        Route::get('/', [PurchaseOrderController::class, 'index'])->name('index');
        Route::get('/{order}', [PurchaseOrderController::class, 'show'])->name('show');
        Route::post('/', [PurchaseOrderController::class, 'store'])
            ->middleware('permission:inventory.manage')->name('store');
        Route::post('/baris/{line}/terima', [PurchaseOrderController::class, 'receive'])
            ->middleware('permission:inventory.manage')->name('receive');
        Route::post('/{order}/batal', [PurchaseOrderController::class, 'cancel'])
            ->middleware('permission:inventory.manage')->name('cancel');
        // Izin tingkat kedua dicek di layanan, karena izin yang berlaku bergantung pada status pesanan.
        Route::post('/{order}/setujui', [PurchaseOrderController::class, 'approve'])
            ->middleware('permission:purchasing.approve|purchasing.approve_high')->name('approve');
        Route::post('/{order}/tolak', [PurchaseOrderController::class, 'reject'])
            ->middleware('permission:purchasing.approve|purchasing.approve_high')->name('reject');
    });

    Route::prefix('pemasok')->name('suppliers.')->middleware('permission:inventory.view')->group(function () {
        Route::get('/', [SupplierController::class, 'index'])->name('index');
        Route::post('/', [SupplierController::class, 'store'])
            ->middleware('permission:inventory.manage')->name('store');
        Route::post('/{supplier}/bayar', [SupplierController::class, 'pay'])
            ->middleware(['permission:suppliers.pay', 'throttle:30,1'])->name('pay');
    });

    Route::prefix('city-ledger')->name('city-ledger.')->middleware('permission:cityledger.view')->group(function () {
        Route::get('/', [CityLedgerController::class, 'index'])->name('index');
        Route::get('/perusahaan/{company}', [CityLedgerController::class, 'show'])->name('show');
        Route::post('/perusahaan', [CityLedgerController::class, 'store'])
            ->middleware('permission:cityledger.manage')->name('store');
        Route::put('/perusahaan/{company}', [CityLedgerController::class, 'update'])
            ->middleware('permission:cityledger.manage')->name('update');
        Route::post('/tagihan/{invoice}/bayar', [CityLedgerController::class, 'pay'])
            ->middleware(['permission:cityledger.receive', 'throttle:30,1'])->name('pay');
    });
    // Pengalihan adalah pelunasan folio oleh front office, sehingga mengikuti izin folio dan dibatasi oleh batas kredit.
    Route::post('/reservasi/{reservation}/folio/city-ledger', [CityLedgerController::class, 'transfer'])
        ->middleware(['permission:folio.post', 'throttle:30,1'])->name('city-ledger.transfer');

    Route::prefix('night-audit')->name('night-audit.')->middleware('permission:nightaudit.view')->group(function () {
        Route::get('/', [NightAuditController::class, 'index'])->name('index');
        Route::get('/{closing}', [NightAuditController::class, 'show'])->name('show');
        Route::post('/', [NightAuditController::class, 'store'])
            ->middleware(['permission:nightaudit.close', 'throttle:30,1'])->name('store');
        Route::post('/tidak-datang/{reservation}', [NightAuditController::class, 'noShow'])
            ->middleware('permission:nightaudit.close')->name('no-show');
    });

    Route::prefix('pembukuan')->name('accounting.')->middleware('permission:accounting.view')->group(function () {
        Route::get('/jurnal', [AccountingController::class, 'journal'])->name('journal');
        Route::get('/neraca-saldo', [AccountingController::class, 'trialBalance'])->name('trial-balance');
        Route::get('/buku-besar/{account}', [AccountingController::class, 'ledger'])->name('ledger');
        Route::get('/laba-rugi', [AccountingController::class, 'profitLoss'])->name('profit-loss');
    });

    Route::get('/dapur', [RestaurantController::class, 'kitchen'])
        ->middleware('permission:restaurant.kot')->name('kitchen.index');
    Route::post('/dapur/item/{item}/siap', [RestaurantController::class, 'markReady'])
        ->middleware('permission:restaurant.kot')->name('kitchen.items.ready');

    Route::get('/pajak', [TaxController::class, 'index'])
        ->middleware('permission:tax.view')->name('tax.index');
    Route::post('/pajak', [TaxController::class, 'store'])
        ->middleware('permission:tax.configure')->name('tax.store');

    Route::get('/kalender-tarif', [SeasonalRateController::class, 'index'])
        ->middleware('permission:rates.manage')->name('rates.index');
    Route::post('/kalender-tarif', [SeasonalRateController::class, 'store'])
        ->middleware('permission:rates.manage')->name('rates.store');
    Route::get('/laporan-revenue', [RevenueReportController::class, 'index'])
        ->middleware('permission:reports.view')->name('revenue.index');

    Route::put('/kalender-tarif/{period}', [SeasonalRateController::class, 'update'])
        ->middleware('permission:rates.manage')->name('rates.update');
    Route::delete('/kalender-tarif/{period}', [SeasonalRateController::class, 'destroy'])
        ->middleware('permission:rates.manage')->name('rates.destroy');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

require __DIR__.'/auth.php';
