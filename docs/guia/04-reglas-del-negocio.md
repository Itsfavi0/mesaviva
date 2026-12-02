# 4. Reglas del negocio

## Roles y permisos (T6)

Hay tres roles: `cliente`, `personal` y `administrador`. Cada usuario tiene uno obligatorio (`users.rol_id`).

- **Middleware** = filtro que corre *antes* de la ruta. `EnsureRole` (`app/Http/Middleware/EnsureRole.php`) mira el rol del usuario y, si no corresponde, responde **403**. Se registra con el alias `role` en `bootstrap/app.php` y se usa así:
  ```php
  Route::middleware(['auth', 'role:personal'])->group(...);
  ```
- El **administrador** pasa siempre; `personal` entra a `/cocina`; `cliente` solo a lo suyo.
- El registro asigna el rol `cliente` con `$user->rol()->associate(...)`.
- **Por qué `rol_id` no está en `#[Fillable]`:** si lo estuviera, un cliente podría enviar `rol_id=3` en un formulario y volverse administrador. Así el rol solo lo asigna el código del servidor (una prueba lo comprueba).
- **Por qué `rol_id` es obligatorio** (migración `210018`): ningún usuario puede existir sin rol; la factory crea `cliente` por defecto.
- Las rutas `/admin/menu` y `/cocina` son provisionales; las pantallas reales llegan en T11 y T16.

## Qué es un servicio

Una clase que concentra las *reglas de negocio* («¿se puede reservar esto?»). Los controladores (T9) solo reciben la petición y llaman al servicio; así las reglas viven en un solo lugar y se prueban sin pantallas.

## El servicio de reservas (T7)

`app/Services/ReservationService.php` tiene cuatro métodos:

| Método | Qué hace |
| --- | --- |
| `book(...)` | Valida ventana de fechas, día abierto y personas; crea la reserva `confirmada` con `activa = 1` |
| `cancel(...)` | Solo el dueño o un administrador; con 2 horas de margen (el administrador sin margen); deja `activa = null` |
| `seat(...)` | Pasa a `sentada` y guarda `hora_llegada` |
| `markNoShow(...)` | Pasa a `no_presentado` y deja `activa = null` |

Reglas de reserva: grupo de 1 hasta la capacidad de la mesa; fecha entre hoy y 30 días; no un turno que ya empezó; solo días con `abierto = true` (un día sin configurar cuenta como cerrado). `seat` y `markNoShow` solo se aplican a una reserva `confirmada`.

### Excepciones propias

En vez de devolver `false`, cada regla rota lanza una excepción con nombre y un mensaje en español (`app/Exceptions/Reservation/`):

| Excepción | Cuándo |
| --- | --- |
| `TableAlreadyBooked` | La mesa ya tiene reserva activa en ese turno |
| `InvalidPartySize` | 0 personas o más que la capacidad |
| `RestaurantClosed` | Día cerrado |
| `OutsideBookingWindow` | Fecha pasada, turno ya empezado o más de 30 días |
| `CancellationTooLate` | Faltan menos de 2 horas, o la reserva ya no está confirmada |

Así el controlador puede mostrar el mensaje exacto con `catch`.

### Cosas que conviene entender (y que se preguntan en la defensa)

1. **La base decide el choque, no PHP.** `book` *intenta* insertar; si el índice único rechaza, lo traducimos a `TableAlreadyBooked`. Comprobar antes con un `if` no bastaría: dos personas podrían reservar a la vez y las dos pasarían el `if`.
2. **Solo se traduce el error 1062 de nuestro índice** (`reservas_sin_choques_unique`). Cualquier otro error de la base (clave foránea, `CHECK`) se relanza para no disfrazarlo de «mesa ocupada». Hay una prueba que lo comprueba.
3. **Un solo `UPDATE` al cambiar de estado.** `estado_id` y `activa` cambian juntos; si fueran dos pasos, una caída entre ambos dejaría una reserva «cancelada» bloqueando la mesa.
4. **Mensaje por defecto de una excepción:** se define como valor por defecto del constructor (`string $message = '...'`). Con `protected $message` y `new Excepcion(previous: $e)` el mensaje salía vacío; lo detectó una prueba.

## Reglas que ya están decididas (de la revisión de código)

- Borrar una cuenta que tiene reservas no se permite: se muestra un aviso (las reservas son historial de pagos y reportes).
- Categorías, mesas y turnos con datos se **desactivan**, no se borran (se aplica en T11 y T13).
