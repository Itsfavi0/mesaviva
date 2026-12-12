# Lista de espera para turnos llenos: plan de implementación

> **Para quien ejecute el plan:** SUB-SKILL OBLIGATORIA: usar `superpowers:subagent-driven-development` (recomendada) o `superpowers:executing-plans` para llevarlo tarea por tarea. Los pasos usan casillas (`- [ ]`).

**Meta:** que un cliente se anote cuando no hay mesa libre para su grupo en una fecha y turno, y que el sistema avise (dentro del sitio) al primero de la fila al que le sirva la mesa cuando alguien cancela.

**Arquitectura:** tabla `lista_espera` + modelo `ListaEspera`; un `WaitlistService` con las reglas (anotarse, salir, avisar, cerrar); `ReservationService` lo llama al cancelar y al reservar; un controlador HTTP delgado; el aviso se ve en el panel del cliente y en `/reservar`. Sin correo y sin temporizadores.

**Tecnología:** Laravel 13, PHP 8.4, MySQL 8, Pest 5, Blade, JavaScript sin librerías en `reserve-map-2d.js`, Vite, Tailwind.

**Diseño:** `docs/superpowers/specs/2026-12-12-lista-de-espera-design.md` (léelo primero; aquí no se repite).

## Restricciones globales

- Nombres en español para tablas, columnas, modelos y códigos guardados (`lista_espera`, `ListaEspera`, `esperando`, `avisada`, `atendida`, `cancelada`); servicios, excepciones, rutas internas de código y títulos de pruebas en inglés (`it('notifies the first client whose party fits')`). Los mensajes al usuario van en español, tuteando.
- Todo en `routes/web.php` con `auth`, sesión y CSRF. Sin `api.php`.
- `activa` vale `1` mientras la espera vive (`esperando` o `avisada`) y `NULL` al cerrarse (`atendida` o `cancelada`), como en `reservas`.
- Las pruebas corren en MySQL (`mesaviva_testing`). Prueba primero: verla fallar, implementar, verla pasar.
- **No cambiar** el JSON de `GET /reservas/disponibilidad`.
- Los cambios de estado de una espera son `UPDATE` condicionados (`WHERE estado = …`), como en `ReservationService`.
- Commits: mensaje corto con prefijo (`feat:`, `test:`, `docs:`), **sin `Co-Authored-By` ni línea de atribución a Claude** (regla de Favio).
- Tras tocar JavaScript: `npm run build` (las pruebas de páginas con `@vite` fallan sin el build).
- Las pruebas de servicio parten como `ReservationServiceTest`: `$this->seed()`, `travelTo('2027-01-10 12:00', 'America/Lima')`, un turno propio (19:00 a 20:30), mesas propias con `Mesa::factory()` y `config(['mesaviva.max_reservas_activas' => 20])`.

## Qué mirar (casos que el diseño implica y ninguna prueba obvia cubre)

1. Un grupo que no cabe en **ninguna** mesa (8 personas con solo mesas de 2) no puede anotarse: esperar no serviría. → Tarea 2.
2. Cancelar cuando el turno **ya empezó** (el administrador cancela a las 19:30) no avisa a nadie. → Tarea 3.
3. Quien reservó otra mesa mientras esperaba se salta, y su espera queda `atendida`. → Tarea 3.
4. Dos cancelaciones seguidas avisan a **dos personas distintas**, nunca a la misma dos veces. → Tarea 3.
5. Esperas de fechas pasadas o de turnos que ya empezaron no aparecen ni en el panel ni en `/reservar`. → Tareas 2, 5 y 6.

## Mapa de archivos

| Archivo | Responsabilidad |
|---|---|
| `database/migrations/2026_12_12_120000_create_lista_espera_table.php` | tabla, índice único y CHECK |
| `app/Models/ListaEspera.php`, `database/factories/ListaEsperaFactory.php` | modelo y fábrica |
| `app/Services/WaitlistService.php` | reglas de la lista |
| `app/Exceptions/Waitlist/` | `TableStillAvailable`, `AlreadyOnWaitlist`, `NoTableFits` |
| `app/Services/ReservationService.php` | expone `ensureBookable`/`isBookable` y llama a la lista al reservar y cancelar |
| `app/Http/Controllers/WaitlistController.php`, `StoreWaitlistRequest.php`, `ListaEsperaPolicy.php` | puerta HTTP |
| `resources/js/reserve-map-2d.js`, `reservas/create.blade.php`, `dashboard.blade.php` | pantallas |
| `database/seeders/EsperaDemoSeeder.php` | turno lleno para la demostración |

---

### Tarea 1: tabla y modelo

**Archivos:**
- Crear: `database/migrations/2026_12_12_120000_create_lista_espera_table.php`, `app/Models/ListaEspera.php`, `database/factories/ListaEsperaFactory.php`
- Modificar: `app/Models/User.php` (agregar `esperas(): HasMany`)
- Prueba: `tests/Feature/Models/ListaEsperaTest.php`

**Interfaces:**
- Produce: `ListaEspera` con `#[Table(name: 'lista_espera')]`, `#[Fillable(['user_id','turno_id','fecha_reserva','personas','estado','avisada_en','activa'])]`, casts (`fecha_reserva` date, `personas` y `activa` integer, `avisada_en` datetime), relaciones `user()` y `turno()`, `scopeVigentes(Builder): Builder` (= `activa = 1` y `fecha_reserva >= hoy`). Fábrica con estados `avisada()`, `atendida()` y `cancelada()` (los dos últimos con `activa = null`); por defecto `esperando`, `activa = 1`, `personas = 2`. `User::esperas()`.
- Migración: `user_id` y `turno_id` con clave foránea; `fecha_reserva` date; `personas` tinyint; `estado` string(20) por defecto `esperando`; `avisada_en` timestamp nulo; `activa` tinyint nulo por defecto 1; `timestamps`; único `lista_espera_una_viva_unique` sobre `(user_id, fecha_reserva, turno_id, activa)`; índice `(fecha_reserva, turno_id, estado)`; CHECK `lista_espera_estado_valido` (los 4 códigos), `lista_espera_personas_rango` (1 a 8) y `lista_espera_activa_valida` (`NULL` o `1`), con `DB::statement` como `create_reservas_table`.

- [ ] **Paso 1: escribir las pruebas que fallan.** En `ListaEsperaTest.php`:
  - `it('creates an entry with the factory defaults')`: `estado` `esperando`, `activa` 1.
  - `it('allows one live entry per client, date and shift')`: la segunda con la misma terna lanza `QueryException`; después de `cancelada()` la primera, la segunda sí entra.
  - `it('rejects an unknown estado and a party outside 1 to 8')`: `QueryException` con `estado = 'x'`, `personas = 0` y `personas = 9`.
  - `it('vigentes leaves out closed entries and past dates')`.
- [ ] **Paso 2: verlas fallar.** `php artisan test --filter=ListaEsperaTest` → falla por tabla o clase inexistente.
- [ ] **Paso 3: implementar** migración, modelo, fábrica y `User::esperas()` como indica Interfaces.
- [ ] **Paso 4: verlas pasar.** `php artisan test --filter=ListaEsperaTest` → 4 pasan.
- [ ] **Paso 5: commit.** `git add database app tests && git commit -m "feat: tabla y modelo de la lista de espera"`

---

### Tarea 2: anotarse, salir y ver las esperas vivas

**Archivos:**
- Crear: `app/Services/WaitlistService.php`, `app/Exceptions/Waitlist/TableStillAvailable.php`, `AlreadyOnWaitlist.php`, `NoTableFits.php`
- Modificar: `app/Services/ReservationService.php`
- Prueba: `tests/Feature/WaitlistServiceTest.php`

**Interfaces:**
- Consume: `AvailabilityService::forSlot(CarbonImmutable, Turno, ?int): Collection` (estado `libre` / `apartada` / `ocupada` / `no_cabe`), `Mesa::admite(int): bool`.
- Produce en `ReservationService`: `public function ensureBookable(Turno $turno, CarbonImmutable $date): void` (lanza `OutsideBookingWindow` o `RestaurantClosed`; es lo que hoy hacen juntas `verificarVentana` y `verificarDiaAbierto`) y `public function isBookable(Turno $turno, CarbonImmutable $date): bool`. `book()` pasa a llamar a `ensureBookable` en lugar de las dos privadas; su comportamiento no cambia.
- Produce en `WaitlistService` (constructor: `AvailabilityService`, `ReservationService`):
  - `join(User $user, Turno $turno, CarbonImmutable $fecha, int $personas): ListaEspera`. Orden de comprobaciones: `ensureBookable`; reserva activa del cliente en ese turno → `UserAlreadyBooked` (la de `Reservation`); ninguna mesa con estado distinto de `no_cabe` → `NoTableFits`; alguna `libre` → `TableStillAvailable`; el choque del índice `lista_espera_una_viva_unique` (1062) → `AlreadyOnWaitlist`. Crea `esperando`, `activa = 1`.
  - `leave(ListaEspera $espera, User $actor): ListaEspera`: solo su dueño (si no, `AuthorizationException`); `UPDATE … WHERE id = ? AND activa = 1` a `cancelada` y `activa = NULL`; si no cambió ninguna fila, `DomainException('Esa espera ya terminó.')`.
  - `pendientesDe(User $user): Collection<int, ListaEspera>`: sus esperas `vigentes()` cuyo turno todavía se puede reservar (`isBookable`), por fecha y hora de inicio, con `turno` cargado.
- Mensajes (español): `TableStillAvailable` «Todavía hay mesas libres para tu grupo en ese turno: reserva una.»; `AlreadyOnWaitlist` «Ya estás en la lista de espera de ese turno.»; `NoTableFits` «Ninguna mesa del restaurante admite a un grupo de ese tamaño.». Siguen el molde de `UserAlreadyBooked` (`RuntimeException` con mensaje por defecto).

- [ ] **Paso 1: escribir las pruebas que fallan** (`WaitlistServiceTest.php`, con la preparación común de arriba y una mesa de 2 reservada por otro cliente para tener el turno lleno):
  - `it('joins the waitlist when no table is free for the party')`: `estado` `esperando`, `activa` 1, `personas` 2.
  - `it('refuses while a table is still free')` → `TableStillAvailable`.
  - `it('refuses a party that fits no table')`: grupo de 8 con solo mesas de 2 → `NoTableFits`.
  - `it('refuses a client who already has a reservation in that shift')` → `UserAlreadyBooked`.
  - `it('refuses a second live entry for the same shift')` → `AlreadyOnWaitlist`.
  - `it('refuses a closed day and a shift that already started')` → `RestaurantClosed` y `OutsideBookingWindow`.
  - `it('lets the owner leave and then join again')`.
  - `it('does not let another client leave someone else's entry')` → `AuthorizationException`.
  - `it('lists only live entries whose shift can still be booked, in date order')`.
- [ ] **Paso 2: verlas fallar.** `php artisan test --filter=WaitlistServiceTest` → falla (clases inexistentes).
- [ ] **Paso 3: implementar** las tres excepciones, `ensureBookable`/`isBookable` en `ReservationService` y `WaitlistService` con `join`, `leave` y `pendientesDe`.
- [ ] **Paso 4: verlas pasar y comprobar que nada se rompió.** `php artisan test --filter=WaitlistServiceTest` (9 pasan) y `php artisan test --filter=ReservationServiceTest` (siguen pasando todas).
- [ ] **Paso 5: commit.** `git commit -am "feat: anotarse y salir de la lista de espera"` (después de `git add` de los archivos nuevos).

---

### Tarea 3: avisar al cancelar y cerrar al reservar

**Archivos:**
- Modificar: `app/Services/WaitlistService.php`, `app/Services/ReservationService.php` (`cancel` y `book`)
- Prueba: `tests/Feature/WaitlistNotifyTest.php`

**Interfaces:**
- Consume: lo de la Tarea 2.
- Produce en `WaitlistService`:
  - `notifyOnCancellation(Reserva $cancelada): ?ListaEspera`. Si `! isBookable($turno, $fecha)` devuelve `null`. Recorre por `id` ascendente las esperas `esperando` y vivas de la misma fecha y turno, sin el cliente que canceló; se salta a quien no cabe en la mesa liberada (`Mesa::admite`) y a quien ya tiene una reserva activa en ese turno; pasa la primera a `avisada` con `avisada_en = now()` con `UPDATE … WHERE id = ? AND estado = 'esperando'` y, si el `UPDATE` cambió una fila, la devuelve; si no (otra cancelación la ganó), sigue con la siguiente. Avisa a **una** sola persona.
  - `resolveOnBooking(User $user, Turno $turno, CarbonImmutable $fecha): int`: pasa a `atendida` (`activa = NULL`) las esperas vivas de ese cliente, fecha y turno; devuelve cuántas.
- Ganchos: `ReservationService` resuelve `WaitlistService` con `app(WaitlistService::class)` **al usarlo** (no en el constructor, para que `new ReservationService` de las pruebas viejas siga funcionando y no haya dependencia circular). En `book()`: después de crear la reserva, dentro de la transacción, `resolveOnBooking(...)` (fuera del `try` que captura el error 1062 de la reserva). En `cancel()`: justo después de que `cambiarDesdeConfirmada` devuelva `true`, `notifyOnCancellation($reserva->loadMissing('mesa', 'turno'))` dentro de un `try/catch (Throwable $e)` que solo hace `report($e)`: un fallo al avisar nunca deshace ni bloquea la cancelación.

- [ ] **Paso 1: escribir las pruebas que fallan** (`WaitlistNotifyTest.php`; usar `app(ReservationService::class)` para reservar y cancelar; mesas de 4 y de 2; turno lleno):
  - `it('notifies the first waiting client whose party fits the freed table')`: Luis y Mara (grupo de 4) esperan; Ana cancela la mesa de 4; Luis queda `avisada` con `avisada_en` puesta, Mara sigue `esperando`, y la lista no ganó ninguna fila de Ana.
  - `it('skips a waiting client whose party does not fit the freed table')`: el primero pide 2 y la mesa liberada es de 4 → se avisa al segundo.
  - `it('skips a waiting client who already has a reservation in that shift')`.
  - `it('does not notify for another date or another shift')`.
  - `it('does not notify when the shift already started')`: el administrador cancela a las 19:30 de hoy → devuelve `null`, nadie `avisada`.
  - `it('notifies when an administrator cancels')`.
  - `it('notifies a different client on each cancellation')`: dos cancelaciones seguidas avisan a dos personas distintas.
  - `it('closes the entry as atendida when the client books the shift')`: `activa` queda `NULL`.
  - `it('keeps the cancellation when notifying fails')`: `$this->mock(WaitlistService::class)` con `notifyOnCancellation` que lanza `RuntimeException`; `cancel` igual devuelve la reserva `cancelada`.
- [ ] **Paso 2: verlas fallar.** `php artisan test --filter=WaitlistNotifyTest` → falla (métodos inexistentes).
- [ ] **Paso 3: implementar** `notifyOnCancellation`, `resolveOnBooking` y los dos ganchos como indica Interfaces.
- [ ] **Paso 4: verlas pasar y revisar lo ya hecho.** `php artisan test --filter="WaitlistNotifyTest|WaitlistServiceTest|ReservationServiceTest|HardeningTest|ReservationHttpTest"` → todo pasa.
- [ ] **Paso 5: commit.** `git commit -am "feat: avisar a la lista de espera al cancelar una reserva"`

---

### Tarea 4: rutas, controlador y política

**Archivos:**
- Crear: `app/Http/Controllers/WaitlistController.php`, `app/Http/Requests/StoreWaitlistRequest.php`, `app/Policies/ListaEsperaPolicy.php`
- Modificar: `routes/web.php`, `app/Providers/AppServiceProvider.php`
- Prueba: `tests/Feature/WaitlistHttpTest.php`

**Interfaces:**
- Consume: `WaitlistService::join/leave`.
- Produce:
  - `POST /lista-espera` (`espera.store`, middleware `auth` y `throttle:espera`): cuerpo `fecha` (`Y-m-d`), `turno_id` (existe y activo), `personas` (1 a 8), igual que `StoreReservationRequest`. Responde 201 con `{id, estado, turno_id, fecha, personas}`; 409 para `AlreadyOnWaitlist` y `UserAlreadyBooked`; 422 para `TableStillAvailable`, `NoTableFits`, `RestaurantClosed`, `OutsideBookingWindow` y errores de validación.
  - `DELETE /lista-espera/{espera}` (`espera.destroy`, parámetro ligado a `ListaEspera`): `Gate::authorize('leave', $espera)` (403 si no es suya); con `expectsJson()` responde 200 `{id, estado}`; si no, redirige a `dashboard` con `status` «Saliste de la lista de espera.»; `DomainException` → 422 en JSON, o redirección con `error`.
  - `ListaEsperaPolicy::leave(User, ListaEspera): bool` (`$user->id === $espera->user_id`; Laravel la encuentra sola por nombre, como `ReservaPolicy`).
  - Limitador `espera`: 10 por minuto por usuario, junto a `reservas` en `AppServiceProvider`.

- [ ] **Paso 1: escribir las pruebas que fallan** (`WaitlistHttpTest.php`, con la preparación común y turno lleno):
  - `it('joins over HTTP and answers 201')`; `it('answers 401 to a guest')`.
  - `it('answers 422 while a table is free')`; `it('answers 409 when already on the list')`.
  - `it('answers 422 for a party of 9 and a badly written date')`.
  - `it('lets the owner leave: 200 as JSON and a redirect from a form')`.
  - `it('forbids leaving someone else's entry')` → 403.
  - `it('throttles after 10 attempts')` → 429.
  - `it('notifies the waiting client when the reservation is cancelled over HTTP')`: `DELETE /reservas/{id}` de Ana → la espera de Luis queda `avisada`.
- [ ] **Paso 2: verlas fallar.** `php artisan test --filter=WaitlistHttpTest` → falla (rutas inexistentes, 404).
- [ ] **Paso 3: implementar** las tres clases, las rutas dentro del grupo `auth` de `routes/web.php` y el limitador.
- [ ] **Paso 4: verlas pasar.** `php artisan test --filter=WaitlistHttpTest` → pasan.
- [ ] **Paso 5: commit.** `git add app routes tests && git commit -m "feat: rutas de la lista de espera"`

---

### Tarea 5: la lista de espera en `/reservar`

**Archivos:**
- Modificar: `app/Http/Controllers/ReservationController.php` (`create`), `resources/views/reservas/create.blade.php`, `resources/js/reserve-map-2d.js`
- Prueba: agregar a `tests/Feature/ReservePageTest.php`

**Interfaces:**
- Consume: `WaitlistService::pendientesDe`, rutas `espera.store` y `espera.destroy`.
- Produce en `data-config`: `esperas`: lista de `{id: int, fecha: 'Y-m-d', turno_id: int, personas: int, estado: 'esperando'|'avisada'}` de `pendientesDe($request->user())`, y `urls.lista_espera` = `route('espera.store', absolute: false)` (el `DELETE` va a `${urls.lista_espera}/${id}`).
- Vista: en la tarjeta de la derecha, bajo el panel de la mesa, una zona `data-espera` oculta (`hidden`) con el texto, un botón `data-espera-unir` («Avisarme si se libera»), un botón `data-espera-salir` («Salir de la lista») y un aviso `data-aviso="espera"` con `role="status"`.
- Reglas del JavaScript (`actualizarEspera()`, llamada al final de `dibujar()` y vaciada en `sinPlano()`):
  - `espera` = la de `cfg.esperas` con la fecha y el turno elegidos.
  - Con `espera` y sin mesa `libre`: «Estás en la lista de espera de este turno (N personas). Te avisaremos en tu inicio si se libera una mesa.» y solo «Salir de la lista».
  - Con `espera` y alguna mesa `libre`: «Hay una mesa libre: elígela y reserva.» y «Salir de la lista».
  - Sin `espera`, con mesas cargadas, ninguna `libre` y al menos una con estado distinto de `no_cabe`: «No quedan mesas libres para N personas en este turno.» y «Avisarme si se libera».
  - En cualquier otro caso, la zona queda oculta.
  - Unirse hace `POST` a `cfg.urls.lista_espera` con `{fecha, turno_id, personas}` y las mismas defensas que `reservar()`: bloquea el botón mientras envía, cabecera `X-CSRF-TOKEN`, 201 añade la respuesta a `cfg.esperas`, 401/419 detiene el sondeo y avisa, 429 y 5xx con mensaje propio, 409/422 muestran el mensaje del servidor con `primerError`; todo texto con `textContent`. Salir hace `DELETE` y quita la espera de `cfg.esperas`.

- [ ] **Paso 1: escribir las pruebas que fallan** en `ReservePageTest.php`:
  - `it('hands the client's live waitlist entries to the page')`: `$configuracion['esperas']` trae la espera viva con sus campos y `urls.lista_espera` es `/lista-espera`.
  - `it('leaves out entries of past dates and shifts that already started')`.
  - `it('renders the waitlist zone, hidden')`: el HTML trae `data-espera`.
- [ ] **Paso 2: verlas fallar.** `php artisan test --filter=ReservePageTest` → fallan las tres nuevas.
- [ ] **Paso 3: implementar** el controlador, la vista y el JavaScript como indica Interfaces.
- [ ] **Paso 4: verlas pasar y compilar.** `php artisan test --filter=ReservePageTest` y `npm run build` → sin errores.
- [ ] **Paso 5: commit.** `git add app resources tests && git commit -m "feat: lista de espera en la página de reservar"`

---

### Tarea 6: avisos y esperas en el panel del cliente

**Archivos:**
- Modificar: `app/Http/Controllers/DashboardController.php`, `resources/views/dashboard.blade.php`
- Prueba: agregar a `tests/Feature/DashboardTest.php`

**Interfaces:**
- Consume: `WaitlistService::pendientesDe`, ruta `espera.destroy`, `DashboardController::cuando()` (ya existe, privada).
- Produce las variables de la vista `avisos` (esperas `avisada`) y `esperas` (esperas `esperando`), cada una `Collection<int, array{espera: ListaEspera, cuando: string}>` con `cuando` = «Hoy», «Mañana» o «Sábado 12 de diciembre».
- Vista: encima de «Tu próxima reserva», solo si hay datos: sección «Se liberó una mesa» con una tarjeta por aviso («{cuando}, {turno} · {personas} personas», botón «Reservar ahora» hacia `route('reservar', ['fecha' => …, 'turno' => <turno_id>])` y formulario `DELETE` «Descartar»); y sección «Tus esperas» con una fila por espera y formulario `DELETE` «Salir de la lista». Estilo con las piezas que ya usa el panel (`tarjeta`, `btn`, `titulo`, colores con nombre; sin clases `dark:`).

- [ ] **Paso 1: escribir las pruebas que fallan** en `DashboardTest.php`:
  - `it('shows the freed-table notice with a link to reserve that date and shift')`: ve «Se liberó una mesa», `fecha=2027-01-11` y `turno=<id>` en el enlace.
  - `it('lists waiting entries with a leave button')`.
  - `it('shows nothing about the waitlist to a client without entries')`.
  - `it('hides entries of past dates and shifts that already started')`.
  - `it('leaves the list from the dashboard and comes back with a message')`.
- [ ] **Paso 2: verlas fallar.** `php artisan test --filter=DashboardTest` → fallan las cinco nuevas.
- [ ] **Paso 3: implementar** el controlador y la vista.
- [ ] **Paso 4: verlas pasar.** `php artisan test --filter=DashboardTest` → pasan todas (las viejas también).
- [ ] **Paso 5: commit.** `git add app resources tests && git commit -m "feat: avisos de la lista de espera en el panel del cliente"`

---

### Tarea 7: turno lleno para la demostración

**Archivos:**
- Crear: `database/seeders/EsperaDemoSeeder.php`, `tests/Feature/Database/EsperaDemoSeederTest.php`
- Modificar: `database/seeders/DemoSeeder.php` (la llama al final, después de `UsuariosDemoSeeder`)

**Interfaces:**
- Produce: `EsperaDemoSeeder::run()`. Se niega a correr en producción (igual que `UsuariosDemoSeeder`). Elige el primer día abierto desde **mañana** (`DiaAtencion::estaAbierto`) y el primer turno activo por `hora_inicio`. Borra lo marcado con la nota `DEMO-ESPERA` (reservas) y las esperas de ese día y turno, y vuelve a armar: un cliente `lleno01@mesaviva.test`, `lleno02@…` (uno por mesa activa, rol `cliente`, clave `UsuariosDemoSeeder::CLAVE`, `updateOrCreate` por correo) con una reserva `confirmada` en **cada** mesa activa para su capacidad completa, de modo que el turno queda lleno; `lleno01` toma una mesa de 4. Escribe en consola la fecha, el turno y el guion de la demostración. Si no hay mesas activas, avisa y no hace nada.

- [ ] **Paso 1: escribir las pruebas que fallan:**
  - `it('fills every active table for the first open day from tomorrow')`.
  - `it('can run twice without duplicating anything')`.
  - `it('refuses to run in production')`.
  - `it('lets luis join the waitlist and be notified when lleno01 cancels')`: integración con `WaitlistService` y `ReservationService` (grupo de 4).
- [ ] **Paso 2: verlas fallar.** `php artisan test --filter=EsperaDemoSeederTest` → falla (clase inexistente).
- [ ] **Paso 3: implementar** el seeder y agregarlo a `DemoSeeder`.
- [ ] **Paso 4: verlas pasar.** `php artisan test --filter=EsperaDemoSeederTest` → pasan.
- [ ] **Paso 5: commit.** `git add database tests && git commit -m "chore: turno lleno para demostrar la lista de espera"`

---

### Tarea 8: documentación y verificación final

**Archivos:**
- Modificar: `docs/guia/04-reglas-del-negocio.md` (la lista de espera: reglas, estados, por qué avisa a uno solo, límites), `docs/guia/06-herramientas-y-flujo.md` (guion de la demostración y `EsperaDemoSeeder`), `README.md` (qué hace la función y el comando), `CLAUDE.md` (una entrada en «Estado» con fecha, commits, número de pruebas y los límites)

- [ ] **Paso 1: escribir la documentación.** El guion de 2 minutos: `php artisan db:seed --class=DemoSeeder` → entrar como `luis@mesaviva.test` → `/reservar` con la fecha y el turno que imprime el seeder y 4 personas → «Avisarme si se libera» → salir → entrar como `lleno01@mesaviva.test` → «Mis reservas» → cancelar → entrar otra vez como Luis → el panel muestra «Se liberó una mesa» → «Reservar ahora» → reservar.
- [ ] **Paso 2: compilar y correr todo.** `npm run build` (sin errores) y `php artisan test` (unos 6 minutos; pasan las 559 anteriores y las nuevas).
- [ ] **Paso 3: recorrer el guion en el navegador** (`php artisan serve` y `npm run dev` o el build): las zonas de `/reservar` y del panel se ven con el tema claro y el oscuro, en un ancho de 390 px y en escritorio; la consola no muestra errores; la página no se ensancha en el celular. Anotar en `CLAUDE.md` lo que no se pudo verificar (el celular real queda para Favio).
- [ ] **Paso 4: commit.** `git add docs README.md CLAUDE.md && git commit -m "docs: lista de espera y guion de la demostración"`

---

## Autorrevisión

- **Cobertura del diseño:** datos (T1); anotarse, salir y ver (T2); avisar, cerrar y fallo sin deshacer (T3); rutas, policy y limitador (T4); `/reservar` (T5); panel (T6); demostración (T7); documentación (T8). Las anti-metas están en pruebas: «no cabe» y «salta al que no cabe» (T2, T3), fila FIFO (T3), fallo al avisar (T3), mesa libre o reserva activa (T2).
- **Mis decisiones del diseño:** avisar a uno (T3), aviso único (T3: una espera `avisada` no vuelve a estar `esperando`), estados con CHECK (T1), sin tope por cliente (no hay tarea), el que canceló no entra solo (prueba de T3).
- **Un agregado al diseño:** `NoTableFits` (un grupo que no cabe en ninguna mesa no se anota). Es de este plan, no del diseño; está en «Qué mirar».
- **Consistencia de nombres:** `join`, `leave`, `pendientesDe`, `notifyOnCancellation`, `resolveOnBooking`, `ensureBookable`, `isBookable`, `scopeVigentes`, `espera.store`/`espera.destroy` se usan igual en todas las tareas.
