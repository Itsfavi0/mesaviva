<?php

use App\Models\ListaEspera;
use App\Models\Mesa;
use App\Models\Turno;
use App\Models\User;
use App\Services\ReservationService;
use Carbon\CarbonImmutable;

// «Hoy» de todas las pruebas: domingo 10 de enero de 2027, 12:00 (hora de Lima). Mañana, a las 19:00, el turno está lleno:
// Ana tiene la mesa de 4 (para 4 personas) y otro cliente la de 2. Ppassado mañana (12 de enero) no hay ninguna reserva.
beforeEach(function () {
    $this->seed();

    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'America/Lima'));
    config(['mesaviva.max_reservas_activas' => 20]);

    $reservas = app(ReservationService::class);
    $this->turno = Turno::factory()->create(['hora_inicio' => '19:00:00', 'hora_fin' => '20:30:00']);
    $this->mesa4 = Mesa::factory()->create(['capacidad' => 4]);
    $this->mesa2 = Mesa::factory()->create(['capacidad' => 2]);
    $manana = CarbonImmutable::parse('2027-01-11', 'America/Lima');

    $this->ana = User::factory()->cliente()->create();
    $this->luis = User::factory()->cliente()->create();

    $this->reservaAna = $reservas->book($this->ana, $this->mesa4, $this->turno, $manana, 4);
    $reservas->book(User::factory()->cliente()->create(), $this->mesa2, $this->turno, $manana, 2);

    $this->datos = ['fecha' => '2027-01-11', 'turno_id' => $this->turno->id, 'personas' => 4];
});

it('joins over HTTP and answers 201', function () {
    $this->actingAs($this->luis)->postJson('/lista-espera', $this->datos)
        ->assertCreated()
        ->assertJson(['estado' => 'esperando', 'turno_id' => $this->turno->id, 'fecha' => '2027-01-11', 'personas' => 4])
        ->assertJsonStructure(['id']);

    expect(ListaEspera::where('user_id', $this->luis->id)->count())->toBe(1);
});

it('answers 401 to a guest', function () {
    $this->postJson('/lista-espera', $this->datos)->assertUnauthorized();
});

it('answers 422 while a table is still free', function () {
    $this->actingAs($this->luis)->postJson('/lista-espera', ['fecha' => '2027-01-12'] + $this->datos)
        ->assertStatus(422)
        ->assertJsonPath('message', fn ($mensaje) => str_contains($mensaje, 'mesas libres'));
});

it('answers 409 when already on the list', function () {
    $this->actingAs($this->luis)->postJson('/lista-espera', $this->datos)->assertCreated();

    $this->actingAs($this->luis)->postJson('/lista-espera', $this->datos)
        ->assertStatus(409)
        ->assertJsonPath('message', fn ($mensaje) => str_contains($mensaje, 'lista de espera'));
});

it('answers 409 when the client already has a reservation in that shift', function () {
    $this->actingAs($this->ana)->postJson('/lista-espera', $this->datos)->assertStatus(409);
});

it('answers 422 for a party of 9 and a badly written date', function () {
    $this->actingAs($this->luis)->postJson('/lista-espera', ['personas' => 9] + $this->datos)
        ->assertStatus(422)->assertJsonValidationErrors('personas');

    $this->actingAs($this->luis)->postJson('/lista-espera', ['fecha' => 'mañana'] + $this->datos)
        ->assertStatus(422)->assertJsonValidationErrors('fecha');
});

it('lets the owner leave: 200 as JSON and a redirect from a form', function () {
    $espera = ListaEspera::factory()->create(['user_id' => $this->luis->id, 'turno_id' => $this->turno->id, 'fecha_reserva' => '2027-01-11', 'personas' => 4]);

    $this->actingAs($this->luis)->deleteJson("/lista-espera/{$espera->id}")
        ->assertOk()
        ->assertJson(['id' => $espera->id, 'estado' => 'cancelada']);

    $otra = ListaEspera::factory()->create(['user_id' => $this->luis->id, 'turno_id' => $this->turno->id, 'fecha_reserva' => '2027-01-11', 'personas' => 4]);

    $this->actingAs($this->luis)->delete("/lista-espera/{$otra->id}")
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('status', 'Saliste de la lista de espera.');

    expect($otra->fresh()->estado)->toBe('cancelada');
});

it('answers 422 when leaving an entry that already ended', function () {
    $espera = ListaEspera::factory()->atendida()->create(['user_id' => $this->luis->id, 'turno_id' => $this->turno->id, 'fecha_reserva' => '2027-01-11']);

    $this->actingAs($this->luis)->deleteJson("/lista-espera/{$espera->id}")->assertStatus(422);
});

it('forbids leaving someone else\'s entry', function () {
    $espera = ListaEspera::factory()->create(['user_id' => $this->luis->id, 'turno_id' => $this->turno->id, 'fecha_reserva' => '2027-01-11', 'personas' => 4]);

    $this->actingAs($this->ana)->deleteJson("/lista-espera/{$espera->id}")->assertForbidden();

    expect($espera->fresh()->estado)->toBe('esperando');
});

it('throttles after 10 attempts', function () {
    foreach (range(1, 10) as $intento) {
        $this->actingAs($this->luis)->postJson('/lista-espera', $this->datos);
    }

    $this->actingAs($this->luis)->postJson('/lista-espera', $this->datos)->assertStatus(429);
});

it('notifies the waiting client when the reservation is cancelled over HTTP', function () {
    $this->actingAs($this->luis)->postJson('/lista-espera', $this->datos)->assertCreated();

    $this->actingAs($this->ana)->deleteJson("/reservas/{$this->reservaAna->id}")->assertOk();

    expect(ListaEspera::where('user_id', $this->luis->id)->first()->estado)->toBe('avisada');
});
