<?php

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const FECHA_PRUEBA = '2027-01-15';

beforeEach(function () {
    $this->seed();

    $this->zonaId = DB::table('zonas')->value('id');
    $this->turnos = DB::table('turnos')->orderBy('hora_inicio')->pluck('id')->all();
    $this->confirmadaId = DB::table('estados_reserva')->where('codigo', 'confirmada')->value('id');
    $this->canceladaId = DB::table('estados_reserva')->where('codigo', 'cancelada')->value('id');
    $this->userId = User::factory()->create()->id;
    $this->mesaId = crearMesa(1);
});

function crearMesa(int $numero, int $capacidad = 4): int
{
    return DB::table('mesas')->insertGetId([
        'zona_id' => DB::table('zonas')->value('id'),
        'numero' => $numero,
        'capacidad' => $capacidad,
        'pos_x' => 1.5,
        'pos_z' => 2.5,
        'forma' => 'redonda',
        'activa' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function crearReserva(array $datos = []): int
{
    return DB::table('reservas')->insertGetId(array_merge([
        'user_id' => test()->userId,
        'mesa_id' => test()->mesaId,
        'turno_id' => test()->turnos[0],
        'fecha_reserva' => FECHA_PRUEBA,
        'personas' => 2,
        'estado_id' => test()->confirmadaId,
        'activa' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ], $datos));
}

it('rejects a second active reservation for the same table, date and shift', function () {
    crearReserva();

    // Otro cliente: así solo actúa el índice de la mesa.
    expect(fn () => crearReserva(['user_id' => User::factory()->create()->id]))->toThrow(QueryException::class);
});

it('rejects a second active reservation of the same client in the same date and shift, even on another table', function () {
    crearReserva();

    expect(fn () => crearReserva(['mesa_id' => crearMesa(2)]))
        ->toThrow(QueryException::class, 'reservas_un_cliente_por_turno_unique');
});

it('allows the same client again after cancelling, and other clients in the same shift', function () {
    $primera = crearReserva();
    DB::table('reservas')->where('id', $primera)->update(['estado_id' => $this->canceladaId, 'activa' => null]);

    expect(crearReserva(['mesa_id' => crearMesa(2)]))->toBeInt();                                    // el mismo cliente, tras cancelar
    expect(crearReserva(['mesa_id' => crearMesa(3), 'user_id' => User::factory()->create()->id]))->toBeInt();   // otro cliente
});

it('allows a new reservation after the first one is cancelled', function () {
    $primera = crearReserva();

    DB::table('reservas')->where('id', $primera)->update([
        'estado_id' => $this->canceladaId,
        'activa' => null,
    ]);

    expect(crearReserva())->toBeInt();
});

it('allows several cancelled reservations for the same slot plus one active', function () {
    crearReserva(['estado_id' => $this->canceladaId, 'activa' => null]);
    crearReserva(['estado_id' => $this->canceladaId, 'activa' => null]);

    expect(crearReserva())->toBeInt();
    expect(DB::table('reservas')->count())->toBe(3);
});

it('allows the same table and date in a different shift', function () {
    crearReserva();

    expect(crearReserva(['turno_id' => $this->turnos[1]]))->toBeInt();
});

it('allows the same shift and date in a different table', function () {
    crearReserva();

    // Otro cliente: un mismo cliente no puede tener dos mesas en el mismo turno.
    expect(crearReserva(['mesa_id' => crearMesa(2), 'user_id' => User::factory()->create()->id]))->toBeInt();
});

it('allows the same table and shift on a different date', function () {
    crearReserva();

    expect(crearReserva(['fecha_reserva' => '2027-01-16']))->toBeInt();
});

it('rejects activa = 0 so a cancelled reservation cannot keep blocking the slot by mistake', function () {
    expect(fn () => crearReserva(['activa' => 0]))->toThrow(QueryException::class);
});

it('rejects a party size of 0 or above 8', function () {
    expect(fn () => crearReserva(['personas' => 0]))->toThrow(QueryException::class);
    expect(fn () => crearReserva(['personas' => 9]))->toThrow(QueryException::class);
});

it('rejects a table capacity of 0 or above 8 and a repeated table number', function () {
    expect(fn () => crearMesa(3, 9))->toThrow(QueryException::class);
    expect(fn () => crearMesa(4, 0))->toThrow(QueryException::class);
    expect(fn () => crearMesa(1))->toThrow(QueryException::class);
});

it('rejects a reservation for a table that does not exist', function () {
    expect(fn () => crearReserva(['mesa_id' => 99999]))->toThrow(QueryException::class);
});

it('rejects a duplicated allergen on the same dish', function () {
    $categoriaId = DB::table('categorias')->insertGetId(['nombre' => 'Fondos', 'orden' => 1]);
    $platoId = DB::table('platos')->insertGetId([
        'categoria_id' => $categoriaId,
        'nombre' => 'Lomo saltado',
        'precio' => 48.00,
        'disponible' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $alergenoId = DB::table('alergenos')->value('id');

    DB::table('plato_alergeno')->insert(['plato_id' => $platoId, 'alergeno_id' => $alergenoId]);

    expect(fn () => DB::table('plato_alergeno')->insert(['plato_id' => $platoId, 'alergeno_id' => $alergenoId]))
        ->toThrow(QueryException::class);
});

it('does not let a dish be physically deleted while it has order items', function () {
    $categoriaId = DB::table('categorias')->insertGetId(['nombre' => 'Fondos', 'orden' => 1]);
    $platoId = DB::table('platos')->insertGetId([
        'categoria_id' => $categoriaId,
        'nombre' => 'Lomo saltado',
        'precio' => 48.00,
        'disponible' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $pedidoId = DB::table('pedidos')->insertGetId([
        'reserva_id' => crearReserva(),
        'estado_id' => DB::table('estados_pedido')->where('codigo', 'recibido')->value('id'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('items_pedido')->insert([
        'pedido_id' => $pedidoId,
        'plato_id' => $platoId,
        'cantidad' => 2,
        'precio_unitario' => 48.00,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('platos')->where('id', $platoId)->delete())->toThrow(QueryException::class);
});

it('rejects an order item with quantity 0 or a negative unit price', function () {
    $categoriaId = DB::table('categorias')->insertGetId(['nombre' => 'Fondos', 'orden' => 1]);
    $platoId = DB::table('platos')->insertGetId([
        'categoria_id' => $categoriaId,
        'nombre' => 'Lomo saltado',
        'precio' => 48.00,
        'disponible' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $pedidoId = DB::table('pedidos')->insertGetId([
        'reserva_id' => crearReserva(),
        'estado_id' => DB::table('estados_pedido')->where('codigo', 'recibido')->value('id'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $item = fn (array $datos) => DB::table('items_pedido')->insert(array_merge([
        'pedido_id' => $pedidoId,
        'plato_id' => $platoId,
        'cantidad' => 1,
        'precio_unitario' => 48.00,
        'created_at' => now(),
        'updated_at' => now(),
    ], $datos));

    expect(fn () => $item(['cantidad' => 0]))->toThrow(QueryException::class);
    expect(fn () => $item(['precio_unitario' => -1]))->toThrow(QueryException::class);
});

it('rejects a user without a role', function () {
    expect(fn () => DB::table('users')->insert([
        'name' => 'Sin rol',
        'email' => 'sin-rol@example.com',
        'password' => 'x',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('gives users the cliente role by default in the factory', function () {
    $user = User::factory()->create();

    expect($user->rol->codigo)->toBe('cliente');
});
