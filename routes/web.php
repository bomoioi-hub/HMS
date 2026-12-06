<?php

use App\Http\Controllers\Hms\DashboardController;
use App\Http\Controllers\Hms\GuestController;
use App\Http\Controllers\Hms\HardwareController;
use App\Http\Controllers\Hms\ReservationController;
use App\Http\Controllers\Hms\RfidController;
use App\Http\Controllers\Hms\RoomController;
use App\Http\Controllers\ProfileController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

Route::middleware(['auth', EnsureUserIsActive::class])->group(function () {
    // Setiap rute dijaga izin spesifik (backend). Antarmuka juga menyembunyikan menu
    // yang tidak diizinkan, tetapi pemeriksaan di sini adalah penentu utama.
    Route::get('/dashboard', DashboardController::class)
        ->middleware('permission:dashboard.view')->name('dashboard');

    Route::get('/kamar', [RoomController::class, 'index'])
        ->middleware('permission:rooms.view')->name('rooms.index');
    Route::patch('/kamar/{room}/status', [RoomController::class, 'updateStatus'])
        ->middleware('permission:rooms.update_status')->name('rooms.status');

    Route::get('/tamu', [GuestController::class, 'index'])
        ->middleware('permission:guests.view')->name('guests.index');
    Route::get('/tamu/baru', [GuestController::class, 'create'])
        ->middleware('permission:guests.manage')->name('guests.create');
    Route::post('/tamu', [GuestController::class, 'store'])
        ->middleware('permission:guests.manage')->name('guests.store');

    Route::get('/reservasi', [ReservationController::class, 'index'])
        ->middleware('permission:reservations.view')->name('reservations.index');
    Route::get('/reservasi/baru', [ReservationController::class, 'create'])
        ->middleware('permission:reservations.manage')->name('reservations.create');
    Route::post('/reservasi', [ReservationController::class, 'store'])
        ->middleware('permission:reservations.manage')->name('reservations.store');
    Route::post('/reservasi/{reservation}/batal', [ReservationController::class, 'cancel'])
        ->middleware('permission:reservations.cancel')->name('reservations.cancel');

    Route::get('/rfid', [RfidController::class, 'index'])
        ->middleware('permission:rfid.view')->name('rfid.index');
    Route::get('/rfid/terbitkan', [RfidController::class, 'create'])
        ->middleware('permission:rfid.issue')->name('rfid.create');
    Route::post('/rfid/terbitkan', [RfidController::class, 'store'])
        ->middleware('permission:rfid.issue')->name('rfid.store');
    Route::post('/rfid/{card}/cabut', [RfidController::class, 'revoke'])
        ->middleware('permission:rfid.revoke')->name('rfid.revoke');

    Route::get('/perangkat', [HardwareController::class, 'index'])
        ->middleware('permission:hardware.view')->name('hardware.index');
    Route::post('/perangkat/{device}/uji', [HardwareController::class, 'test'])
        ->middleware('permission:hardware.test')->name('hardware.test');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

require __DIR__.'/auth.php';
