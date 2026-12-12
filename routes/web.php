<?php

use App\Http\Controllers\Admin\CategoriaController;
use App\Http\Controllers\Admin\DiaAtencionController;
use App\Http\Controllers\Admin\MesaController;
use App\Http\Controllers\Admin\PlatoController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\TurnoController;
use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\KitchenController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\StaffTableController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\WaitlistController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('inicio');

// La carta es pública: no pide iniciar sesión.
Route::get('/menu', [MenuController::class, 'index'])->name('menu');

Route::get('/dashboard', DashboardController::class)->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware('auth')->group(function () {
    Route::get('/reservas/disponibilidad', AvailabilityController::class)->name('reservas.disponibilidad');
    Route::get('/reservar', [ReservationController::class, 'create'])->name('reservar');
    Route::get('/mis-reservas', [ReservationController::class, 'index'])->name('reservas.index');
    Route::post('/reservas', [ReservationController::class, 'store'])
        ->middleware('throttle:reservas')
        ->name('reservas.store');
    Route::delete('/reservas/{reserva}', [ReservationController::class, 'destroy'])->name('reservas.destroy');

    // Lista de espera de los turnos llenos: anotarse y salir (o descartar un aviso).
    Route::post('/lista-espera', [WaitlistController::class, 'store'])
        ->middleware('throttle:espera')
        ->name('espera.store');
    Route::delete('/lista-espera/{espera}', [WaitlistController::class, 'destroy'])->name('espera.destroy');

    // Pedir desde la carta: cada envío es una ronda de la reserva. Solo con los pedidos prendidos (config/mesaviva.php).
    Route::middleware('pedidos')->group(function () {
        Route::get('/reservas/{reserva}/pedidos', [OrderController::class, 'index'])->name('pedidos.index');
        Route::post('/reservas/{reserva}/pedidos', [OrderController::class, 'store'])
            ->middleware('throttle:pedidos')
            ->name('pedidos.store');
    });
});

// Administración del menú (T11): categorías y platos. Solo el administrador.
Route::middleware(['auth', 'role:administrador'])->prefix('admin/menu')->name('admin.menu.')->group(function () {
    Route::get('/', [PlatoController::class, 'index'])->name('index');
    Route::resource('platos', PlatoController::class)->except(['index', 'show'])->parameters(['platos' => 'plato']);
    Route::resource('categorias', CategoriaController::class)->only(['store', 'update', 'destroy'])->parameters(['categorias' => 'categoria']);
});

// Administración del local (T13): mesas, turnos y días de atención. Solo el administrador.
Route::middleware(['auth', 'role:administrador'])->prefix('admin/local')->name('admin.local.')->group(function () {
    Route::redirect('/', '/admin/local/mesas')->name('index');
    Route::resource('mesas', MesaController::class)->except(['show'])->parameters(['mesas' => 'mesa']);
    Route::resource('turnos', TurnoController::class)->except(['show'])->parameters(['turnos' => 'turno']);
    Route::get('dias', [DiaAtencionController::class, 'edit'])->name('dias.edit');
    Route::put('dias', [DiaAtencionController::class, 'update'])->name('dias.update');
});

// Cocina (T16): la pantalla, la lista en JSON (se consulta cada 10 s) y el botón «siguiente estado».
// Solo con los pedidos prendidos (config/mesaviva.php); si no, 404.
Route::middleware(['auth', 'pedidos', 'role:personal'])->group(function () {
    Route::get('/cocina', [KitchenController::class, 'index'])->name('cocina');
    Route::get('/cocina/pedidos', [KitchenController::class, 'pedidos'])->name('cocina.pedidos');
    Route::patch('/pedidos/{pedido}/estado', [KitchenController::class, 'avanzar'])->name('pedidos.estado');
});

Route::middleware(['auth', 'role:personal'])->group(function () {
    Route::get('/mesas', [StaffTableController::class, 'index'])->name('mesas.index');
    Route::patch('/reservas/{reserva}/sentar', [StaffTableController::class, 'sentar'])->name('reservas.sentar');
    Route::patch('/reservas/{reserva}/no-presentado', [StaffTableController::class, 'noPresentado'])->name('reservas.no-presentado');
    // Cerrar la visita sin cobrar (solo con los pedidos apagados: con ellos, la cierra el cobro del ticket).
    Route::patch('/reservas/{reserva}/terminar', [StaffTableController::class, 'terminar'])->name('reservas.terminar');
});

// Ticket y cobro simulado (T19): la cuenta de la mesa y el pago, que deja la reserva `completada`.
// Solo el administrador (decisión de Renzo, 2026-12-08, como dice el diseño). Solo con los pedidos prendidos.
Route::middleware(['auth', 'pedidos', 'role:administrador'])->group(function () {
    Route::get('/reservas/{reserva}/ticket', [TicketController::class, 'show'])->name('tickets.show');
    Route::post('/reservas/{reserva}/pago', [TicketController::class, 'pay'])->name('tickets.pay');
});

// Reporte de ventas (T20): ventas por día, platos más vendidos y ocupación. Solo el administrador.
Route::get('/reportes', [ReportController::class, 'index'])
    ->middleware(['auth', 'role:administrador'])
    ->name('reportes.index');

require __DIR__.'/auth.php';
