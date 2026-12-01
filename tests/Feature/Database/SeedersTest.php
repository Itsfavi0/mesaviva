<?php

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed();
});

it('seeds the three roles', function () {
    expect(DB::table('roles')->orderBy('id')->pluck('code')->all())
        ->toBe(['cliente', 'personal', 'administrador']);
});

it('seeds 3 provisional shifts of 90 minutes', function () {
    $shifts = DB::table('shifts')->orderBy('starts_at')->get();

    expect($shifts)->toHaveCount(3);

    foreach ($shifts as $shift) {
        $minutes = Carbon::parse($shift->starts_at)->diffInMinutes(Carbon::parse($shift->ends_at));
        expect((int) $minutes)->toBe(90);
        expect((bool) $shift->is_active)->toBeTrue();
    }
});

it('seeds shifts that do not overlap', function () {
    $shifts = DB::table('shifts')->orderBy('starts_at')->get()->values();

    foreach ($shifts as $i => $shift) {
        if ($i === 0) {
            continue;
        }

        expect($shift->starts_at >= $shifts[$i - 1]->ends_at)->toBeTrue();
    }
});

it('seeds 7 business days', function () {
    expect(DB::table('business_days')->orderBy('weekday')->pluck('weekday')->map(fn ($d) => (int) $d)->all())
        ->toBe([0, 1, 2, 3, 4, 5, 6]);
});

it('seeds the reservation statuses with their codes', function () {
    expect(DB::table('reservation_statuses')->orderBy('id')->pluck('code')->all())
        ->toBe(['confirmed', 'seated', 'completed', 'cancelled', 'no_show']);
});

it('seeds the order statuses with their codes', function () {
    expect(DB::table('order_statuses')->orderBy('id')->pluck('code')->all())
        ->toBe(['received', 'preparing', 'ready', 'delivered']);
});

it('seeds the payment methods', function () {
    expect(DB::table('payment_methods')->orderBy('id')->pluck('code')->all())
        ->toBe(['efectivo', 'tarjeta', 'billetera']);
});

it('seeds the zones', function () {
    expect(DB::table('zones')->orderBy('id')->pluck('name')->all())
        ->toBe(['interior', 'terraza', 'ventana']);
});

it('seeds the common allergens', function () {
    expect(DB::table('allergens')->orderBy('id')->pluck('name')->all())
        ->toBe(['maní', 'frutos secos', 'gluten', 'lácteos', 'huevo', 'pescado', 'mariscos', 'soya']);
});

it('can be seeded twice without duplicating rows', function () {
    $this->seed();

    expect(DB::table('roles')->count())->toBe(3)
        ->and(DB::table('shifts')->count())->toBe(3)
        ->and(DB::table('business_days')->count())->toBe(7);
});
