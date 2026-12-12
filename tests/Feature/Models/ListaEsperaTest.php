<?php

use App\Models\ListaEspera;
use App\Models\Turno;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

// «Hoy» de estas pruebas: domingo 10 de enero de 2027, 12:00 (hora de Lima).
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'America/Lima'));
});

it('creates an entry with the factory defaults', function () {
    $espera = ListaEspera::factory()->create();

    expect($espera->estado)->toBe('esperando')
        ->and($espera->activa)->toBe(1)
        ->and($espera->personas)->toBe(2)
        ->and($espera->avisada_en)->toBeNull()
        ->and($espera->user)->toBeInstanceOf(User::class)
        ->and($espera->turno)->toBeInstanceOf(Turno::class);
});

it('allows one live entry per client, date and shift', function () {
    $cliente = User::factory()->cliente()->create();
    $turno = Turno::factory()->create();
    $datos = ['user_id' => $cliente->id, 'turno_id' => $turno->id, 'fecha_reserva' => '2027-01-12'];

    $primera = ListaEspera::factory()->create($datos);

    expect(fn () => ListaEspera::factory()->create($datos))->toThrow(QueryException::class);

    // Cerrada la primera (activa = NULL), el cliente puede volver a anotarse.
    $primera->update(['estado' => 'cancelada', 'activa' => null]);

    expect(ListaEspera::factory()->create($datos)->exists)->toBeTrue();
});

it('rejects an unknown estado and a party outside 1 to 8', function (array $malos) {
    expect(fn () => ListaEspera::factory()->create($malos))->toThrow(QueryException::class);
})->with([
    'estado desconocido' => [['estado' => 'x']],
    'cero personas' => [['personas' => 0]],
    'nueve personas' => [['personas' => 9]],
    'activa distinta de 1' => [['activa' => 2]],
]);

it('vigentes leaves out closed entries and past dates', function () {
    $viva = ListaEspera::factory()->create(['fecha_reserva' => '2027-01-11']);
    $hoy = ListaEspera::factory()->create(['fecha_reserva' => '2027-01-10']);
    $avisada = ListaEspera::factory()->avisada()->create(['fecha_reserva' => '2027-01-12']);
    ListaEspera::factory()->cancelada()->create(['fecha_reserva' => '2027-01-11']);
    ListaEspera::factory()->atendida()->create(['fecha_reserva' => '2027-01-11']);
    ListaEspera::factory()->create(['fecha_reserva' => '2027-01-09']);

    expect(ListaEspera::vigentes()->pluck('id')->all())
        ->toEqualCanonicalizing([$viva->id, $hoy->id, $avisada->id]);
});

it('gives a client their entries', function () {
    $espera = ListaEspera::factory()->create();

    expect($espera->user->esperas->pluck('id')->all())->toBe([$espera->id]);
});
