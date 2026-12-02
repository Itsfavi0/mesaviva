<?php

use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\StaffTableController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware('auth')->group(function () {
    Route::get('/reservas/disponibilidad', AvailabilityController::class)->name('reservas.disponibilidad');
    Route::get('/mis-reservas', [ReservationController::class, 'index'])->name('reservas.index');
    Route::post('/reservas', [ReservationController::class, 'store'])
        ->middleware('throttle:reservas')
        ->name('reservas.store');
    Route::delete('/reservas/{reserva}', [ReservationController::class, 'destroy'])->name('reservas.destroy');
});

// Rutas provisionales: las pantallas reales llegan en T11 (menú) y T16 (cocina).
Route::middleware(['auth', 'role:administrador'])->group(function () {
    Route::get('/admin/menu', fn () => 'Administración del menú')->name('admin.menu');
});

Route::middleware(['auth', 'role:personal'])->group(function () {
    Route::get('/cocina', fn () => 'Pantalla de cocina')->name('cocina');

    Route::get('/mesas', [StaffTableController::class, 'index'])->name('mesas.index');
    Route::patch('/reservas/{reserva}/sentar', [StaffTableController::class, 'sentar'])->name('reservas.sentar');
    Route::patch('/reservas/{reserva}/no-presentado', [StaffTableController::class, 'noPresentado'])->name('reservas.no-presentado');
});

require __DIR__.'/auth.php';
