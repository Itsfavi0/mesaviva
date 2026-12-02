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

## Disponibilidad de mesas (T8)

`AvailabilityService::forSlot(fecha, turno, personas)` devuelve, para cada mesa activa, su estado en ese día y turno. La ruta `GET /reservas/disponibilidad` (exige sesión) lo entrega en JSON; la usarán el plano 2D (T14) y el mapa 3D (T18). Ejemplo de consulta: `/reservas/disponibilidad?fecha=2027-01-11&turno_id=1&personas=4`.

Cada elemento trae exactamente `id`, `numero`, `zona`, `capacidad`, `pos_x`, `pos_z` y `estado`. El estado **no se guarda**: se deriva de las reservas activas de ese turno.

| Estado | Cuándo | Prioridad |
| --- | --- | --- |
| `no_cabe` | La capacidad es menor que las personas pedidas | 1.ª: manda sobre todo |
| `ocupada` | Reserva activa `sentada` (o `completada`: sigue bloqueando el turno) | 2.ª |
| `apartada` | Reserva activa `confirmada` | 3.ª |
| `libre` | Sin reserva activa | |

Cosas que conviene entender:

1. **Una sola consulta para todas las mesas.** `with(['zona', 'reservas' => ...])` es *eager loading*: Laravel trae las mesas, sus zonas y sus reservas del turno en pocas consultas. Sin eso haría una consulta por mesa (el problema «N+1»), que se nota con 30 mesas y refrescando cada 10 segundos.
2. **Por qué `libre` es «no hay reserva activa».** Las canceladas y las «no presentado» tienen `activa = NULL`, así que el filtro `where('activa', 1)` ya las deja fuera. La misma columna que garantiza «sin choques» sirve para calcular el color del mapa.
3. **Validación en el controlador.** `$request->validate([...])` revisa `fecha` (`Y-m-d`), `turno_id` (debe existir en `turnos`) y `personas` (1 a 8); si algo falla responde **422** con el detalle de los errores en JSON.
4. **Controlador de una sola acción.** `AvailabilityController` usa `__invoke`, así la ruta se declara solo con la clase.
5. La consulta no aplica el margen de 30 días ni el turno ya iniciado: eso lo valida `book`. Aquí solo se muestra el estado.

## Reglas que ya están decididas (de la revisión de código)

- Borrar una cuenta que tiene reservas no se permite: se muestra un aviso (las reservas son historial de pagos y reportes).
- Categorías, mesas y turnos con datos se **desactivan**, no se borran (se aplica en T11 y T13).
