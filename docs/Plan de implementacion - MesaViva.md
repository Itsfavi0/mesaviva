# MesaViva: plan de implementación

> **Para quien ejecute el plan:** REQUIRED SUB-SKILL: usar `superpowers:subagent-driven-development` (recomendado) o `superpowers:executing-plans`. Cada tarea tiene casillas `- [ ]`; el mismo contenido se carga en Trello, donde se reordena según el avance. Los días son una referencia, no un compromiso.

**Objetivo:** construir MesaViva, la plataforma de reservas con mapa 3D para un restaurante fino que solo atiende con reserva.

**Arquitectura:** Laravel 13 con MVC y una capa de servicios (`app/Services`). La regla de «sin choques» la garantiza un índice único en MySQL. El mapa (primero SVG 2D, después Three.js) consume un único endpoint JSON de disponibilidad. Todo va en `routes/web.php` con sesión y CSRF.

**Tech stack:** PHP 8.4, Laravel 13, MySQL 8.0.46 (desarrollo), Breeze (Blade), Tailwind (el que instale Breeze), Alpine.js, Vite, Three.js, Chart.js, Pest 5. Docker solo para el despliegue.

**Spec:** `Diseno final - MesaViva.md` (en esta misma carpeta).

## Restricciones globales

- Laravel `^13.0`, PHP 8.3 o superior (local: 8.4.28), Node 24.20.0, Composer 2.11.3.
- MySQL 8.0.46 para desarrollar; las migraciones también deben correr en MySQL 8.4 (prueba con Docker).
- 3 roles con estos códigos: `cliente`, `personal`, `administrador`. Sin Sanctum, sin `api.php`, sin Reverb: el mapa y la cocina consultan cada 10 segundos.
- 17 tablas con los nombres exactos del diseño: `roles`, `users`, `zonas`, `mesas`, `turnos`, `dias_atencion`, `estados_reserva`, `reservas`, `categorias`, `platos`, `alergenos`, `plato_alergeno`, `estados_pedido`, `pedidos`, `items_pedido`, `metodos_pago`, `pagos`.
- Estados de reserva (código): `confirmada`, `sentada`, `completada`, `cancelada`, `no_presentado`. Estados de pedido: `recibido`, `preparando`, `listo`, `entregado`.
- Una reserva usa una sola mesa, de 1 a 8 personas; reserva hasta 30 días antes; cancelación hasta 2 horas antes del turno; el cliente solo pide cuando su reserva está `sentada`.
- Zona horaria `America/Lima`, idioma `es`, precios en soles (`decimal(8,2)`), precio del plato copiado en `items_pedido.precio_unitario`.
- Turnos provisionales (los define el equipo después): 3 turnos de 90 minutos. Fotos del menú dentro del repositorio.
- Proyecto en `C:\Users\favio\Documents\PROYECTOS\mesaviva\mesaviva-app` (decisión de este plan); los dos documentos se copian a su carpeta `docs/`.
- **Nombres en español (decisión de Favio, 2026-12-01):** tablas, columnas y modelos Eloquent van en español (`mesas`, `fecha_reserva`, `Reserva`, `Mesa`...). Se quedan en inglés: las tablas de Laravel y Breeze (`users`, `sessions`, `cache`, `jobs`, `password_reset_tokens`) con sus columnas (`name`, `email`, `password`), las marcas `created_at`, `updated_at` y `deleted_at`, y las clases de flujo (servicios, controladores de reservas, pedidos y cocina, excepciones y pruebas). Los códigos guardados también van en español (`confirmada`, `sentada`, `recibido`, `listo`...). Los modelos declaran su tabla con el atributo `#[Table]` de Laravel 13, porque el plural automático de Laravel solo funciona en inglés.

## Casos que el diseño no menciona y se prueban (Review Focus)

1. Reservar un turno que ya empezó hoy, o una fecha pasada: se rechaza.
2. Reservar un día en que el local está cerrado (`dias_atencion.abierto = false`): se rechaza.
3. Grupo de 0 personas o mayor que la capacidad de la mesa: se rechaza.
4. Cancelar la reserva de otra persona, o una ya sentada: se rechaza.
5. Un plato retirado del menú (borrado lógico) que aparece en un pedido antiguo: el ticket sigue mostrándolo y sumando su precio original.

Cada caso tiene su prueba en la tarea que dice «Review Focus».

---

## Preparación de datos (a cargo de Renzo, en paralelo al código)

Estas cuatro tareas no dependen del código y alimentan los *seeders* y las pantallas. Están en Trello como tarjetas R1 a R4.

| Tarjeta | Qué entrega | Hace falta antes de |
| --- | --- | --- |
| R1 · Turnos de reserva | Lista de turnos (nombre, inicio, fin; 90 minutos, sin solaparse) y días abiertos o cerrados | T13 |
| R2 · Restaurante ficticio y menú peruano | Nombre del restaurante y tabla de 8 a 12 platos (categoría, nombre, descripción, precio en soles, alérgenos, disponible) | T11 |
| R3 · Fotos de los platos | Una foto por plato, ~1200 px, WebP, nombre en minúsculas con guiones, para `public/images/menu/` | T11 (después de R2) |
| R4 · Plano del local | Plano visto desde arriba de los dos pisos, con unas 19 mesas, y tabla (número, piso, zona, capacidad, forma, x, z); hay un borrador en `docs/Nota - Dos pisos y plano del local.md`; origen en la esquina superior izquierda, x a la derecha, z hacia abajo, en metros | T14 (también T13 y T21) |

## Hito 0: preparación (día 1)

### Tarea 1: proyecto base

**Archivos:** crear `mesaviva-app/` con `composer create-project laravel/laravel`; modificar `.env`, `config/app.php`; copiar los documentos a `docs/`.

**Produce:** aplicación Laravel con login/registro de Breeze (Blade), Pest funcionando, base de datos `mesaviva` conectada, repositorio Git inicial.

- [ ] Crear el proyecto, `git init`, instalar Breeze (Blade) y Pest 5. Si Breeze no instala en Laravel 13, usar el starter kit con Livewire del instalador y anotarlo en el README.
- [ ] Configurar `.env` (`DB_DATABASE=mesaviva`, MySQL local), `APP_TIMEZONE=America/Lima`, `APP_LOCALE=es`.
- [ ] Verificar: `php artisan migrate` termina sin errores y `php artisan test` pasa (pruebas de login que trae Breeze).
- [ ] Commit: `chore: proyecto base con Breeze, Pest y MySQL`.

### Tarea 2 (opcional): prueba de despliegue en Wasmer

- [x] (Hecho el 2026-12-12 con el proyecto completo: ver `docs/guia/11-despliegue-en-wasmer.md`.) Subir el proyecto vacío a Wasmer y anotar en el README: versión de PHP que ofrece, si la base es MySQL, si `artisan` funciona, si las fotos del repositorio se sirven. Si algo falla, queda como pendiente de Docker (Tarea 22).

## Hito 1: base de datos y acceso (días 1-3)

### Tarea 3: tablas de apoyo y *seeders*

**Archivos:** migraciones y *seeders* de `roles`, `zonas`, `turnos`, `dias_atencion`, `estados_reserva`, `estados_pedido`, `alergenos`, `metodos_pago`; `database/seeders/DatabaseSeeder.php`.

**Produce:** columnas `codigo` (única) y `etiqueta` en `roles`, `estados_reserva`, `estados_pedido`, `metodos_pago`; `turnos(nombre, hora_inicio time, hora_fin time, activo)`; `dias_atencion(dia_semana unique 0-6, abierto)` (0 = domingo ... 6 = sábado); `zonas(nombre unique)` con Salón, Ventanal, Barra, Mezzanine y Salón privado (el piso no va en la zona: es una columna de `mesas`; la migración `remove_old_zonas` retira las zonas del diseño anterior que ninguna mesa use); `alergenos(nombre unique)`.

- [ ] Prueba `tests/Feature/Database/SeedersTest.php`: `it('seeds the three roles')` espera los `codigo` de `roles` (con `Rol::pluck('codigo')`; en T3 se usa `DB::table('roles')` porque los modelos llegan en T5) iguales a `['cliente','personal','administrador']`; `it('seeds 3 provisional shifts of 90 minutes')`; `it('seeds 7 business days')`.
- [ ] Ejecutarla y verificar que falla; crear migraciones y *seeders*; ejecutarla y verificar que pasa.
- [ ] Commit: `feat: tablas de apoyo y seeders`.

### Tarea 4: tablas principales e índice único de reservas

**Archivos:** migraciones de `mesas`, `reservas`, `categorias`, `platos`, `plato_alergeno`, `pedidos`, `items_pedido`, `pagos`; añadir `rol_id` a `users`.

**Produce:** `reservas(user_id, mesa_id, turno_id, fecha_reserva, personas, estado_id, notas, hora_llegada nullable, activa nullable)`; `mesas(zona_id, numero, piso, capacidad, pos_x, pos_z, forma, activa)` (el `piso` y la forma `rectangular` llegaron con la migración `2026_12_02_120000`: `piso` es 1 o 2 con `CHECK`, por defecto 1; `forma` es redonda, cuadrada o rectangular) con índice único `(mesa_id, fecha_reserva, turno_id, activa)`; `platos` con borrado lógico; claves foráneas en todas las relaciones. Además, restricciones `CHECK` en MySQL: capacidad de la mesa y personas de 1 a 8, `activa` solo `NULL` o 1 (un 0 dejaría la mesa bloqueada), cantidad mayor o igual que 1 y precios no negativos. `users.rol_id` queda **nullable** hasta T6 (el registro de Breeze todavía no asigna rol) y se agrega `users.telefono` (opcional).

- [ ] Prueba `tests/Feature/Database/ReservationUniquenessTest.php`: `it('rejects a second active reservation for the same table, date and shift')` espera `QueryException`; `it('allows a new reservation after the first one is cancelled')` (la primera con `activa = null`) espera éxito.
- [ ] Ejecutarla y verificar que falla; crear migraciones; ejecutarla y verificar que pasa.
- [ ] Commit: `feat: tablas principales e índice único de reservas`.

### Tarea 5: modelos, relaciones y *factories*

**Archivos:** `app/Models/` (`Rol`, `User`, `Zona`, `Mesa`, `Turno`, `DiaAtencion`, `EstadoReserva`, `Reserva`, `Categoria`, `Plato`, `Alergeno`, `EstadoPedido`, `Pedido`, `ItemPedido`, `MetodoPago`, `Pago`) y `database/factories/`.

**Produce:** relaciones Eloquent (por ejemplo `Reserva::mesa()`, `Reserva::pedidos()`, `Pedido::items()`, `Plato::alergenos()`), y un *factory* por modelo de negocio.

- [ ] Prueba `tests/Feature/Models/RelationshipsTest.php` (va en `Feature`, no en `Unit`, porque usa MySQL): `it('links a reservation to its table, shift and orders')` y `it('lists the allergens of a menu item')`, más las relaciones restantes, `ItemPedido::plato()` con `withTrashed()` y los estados del factory de `Reserva`.
- [ ] Los *factories* cubren los modelos de negocio (`Zona`, `Mesa`, `Turno`, `Reserva`, `Categoria`, `Plato`, `Alergeno`, `Pedido`, `ItemPedido`, `Pago`; `User` ya tenía el suyo). Los modelos de catálogo (`Rol`, `EstadoReserva`, `EstadoPedido`, `MetodoPago`, `DiaAtencion`) se cargan con los *seeders*; los factories buscan sus estados con `firstOrCreate`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: modelos y factories`.

### Tarea 6: roles y permisos

**Archivos:** `app/Http/Middleware/EnsureRole.php`, `bootstrap/app.php` (alias `role`), `routes/web.php`, ajuste del registro para asignar el rol `cliente`.

**Produce:** middleware `role:cliente`, `role:personal`, `role:administrador`; el administrador accede a todo.

- [ ] Prueba `tests/Feature/RolesTest.php`: `it('assigns the cliente role on registration')`; `it('returns 403 when a cliente opens /admin/menu')`; `it('lets personal open /cocina')`; `it('lets an administrador open /admin/menu and /cocina')`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: roles y permisos por middleware`.
- [ ] Tras la revisión del Hito 1: migración `make_rol_id_required_on_users_table` (rol obligatorio), `rol_id` fuera de `#[Fillable]` y pruebas de permisos adicionales. Commit: `fix: rol obligatorio y pruebas de permisos tras la revisión`.

## Hito 2: reservas (días 4-6)

### Tarea 7: `ReservationService`

**Archivos:** `app/Services/ReservationService.php`; excepciones en `app/Exceptions/Reservation/` (`TableAlreadyBooked`, `InvalidPartySize`, `RestaurantClosed`, `OutsideBookingWindow`, `CancellationTooLate`, y `UserAlreadyBooked` añadida tras la revisión del Hito 2).

**Produce:**
```php
public function book(User $user, Mesa $mesa, Turno $turno, CarbonImmutable $date, int $personas): Reserva;
public function cancel(Reserva $reserva, User $actor): Reserva;
public function seat(Reserva $reserva): Reserva;
public function markNoShow(Reserva $reserva): Reserva;
```
`book` crea la reserva en estado `confirmada` con `activa = 1` y captura el error del índice único para lanzar `TableAlreadyBooked`. `cancel` y `markNoShow` ponen `activa = null`.

Reglas añadidas tras la revisión del Hito 2 (decisiones de Favio, 2026-12-02): (1) **un cliente, una reserva activa por fecha y turno** (`UserAlreadyBooked`; lo garantiza el índice único `reservas_un_cliente_por_turno_unique` y el servicio da el error amable); (2) **`markNoShow` solo para una reserva de hoy y cuando el turno ya empezó** (si no, `DomainException`); (3) **los cambios de estado son un `UPDATE` condicional** (`WHERE estado = confirmada`): una copia vieja de la reserva no puede pisar un estado más nuevo (dos mozos con la pantalla abierta).

- [ ] Pruebas `tests/Feature/ReservationServiceTest.php`: `it('books a free table')`; `it('throws TableAlreadyBooked on the second booking of the same slot')`; `it('frees the slot after cancel')`; `it('cancels at least 2 hours before the shift, otherwise throws CancellationTooLate')`; `it('seat sets hora_llegada and status sentada')`.
- [ ] **Review Focus:** `it('rejects a shift that already started today or a past date')` espera `OutsideBookingWindow`; `it('rejects a closed business day')` espera `RestaurantClosed`; `it('rejects a party size outside the table range, from capacity minus 1 up to capacity')` espera `InvalidPartySize` (mesa de 2: 1 a 2; de 4: 3 a 4; de 6: 5 a 6; de 8: 7 a 8; la regla vive en `Mesa::admite()`); `it('does not let another user cancel or cancel a seated reservation')` espera `AuthorizationException`/`CancellationTooLate`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: ReservationService con reglas de reserva`.

### Tarea 8: disponibilidad

**Archivos:** `app/Services/AvailabilityService.php`, `app/Http/Controllers/AvailabilityController.php`, ruta `GET /reservas/disponibilidad`.

**Produce:** `AvailabilityService::forSlot(CarbonImmutable $date, Turno $turno, int $personas): Collection` con elementos `{id, numero, zona, piso, capacidad, pos_x, pos_z, estado}`; `estado` es `libre`, `apartada` (reserva `confirmada`), `ocupada` (reserva `sentada`) o `no_cabe` (el grupo no encaja: `personas` es mayor que la capacidad o menor que su mínimo, capacidad menos 1; tiene prioridad).

- [ ] Prueba `tests/Feature/AvailabilityTest.php`: `it('returns the four states for a slot')` y `it('returns JSON with the keys id, numero, zona, piso, capacidad, pos_x, pos_z, estado')`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: endpoint de disponibilidad`.

### Tarea 9: reservas por HTTP (cliente)

**Archivos:** `app/Http/Controllers/ReservationController.php`, `app/Http/Requests/StoreReservationRequest.php`, `app/Policies/ReservaPolicy.php`, rutas `POST /reservas`, `DELETE /reservas/{reserva}`, `GET /mis-reservas`, con límite de peticiones.

- [ ] Prueba `tests/Feature/ReservationHttpTest.php`: `it('creates a reservation and returns 201')`; `it('returns 409 when the table is already booked')`; `it('returns 409 when the client already has a reservation in that date and shift')`; `it('returns 422 for an invalid party size')` (incluye un grupo muy chico para la mesa); `it('forbids cancelling another user reservation')` espera 403.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: reservas por HTTP`.

### Tarea 10: operaciones del personal

**Archivos:** `app/Http/Controllers/StaffTableController.php`, `resources/views/staff/mesas.blade.php`, rutas `GET /mesas`, `PATCH /reservas/{reserva}/sentar`, `PATCH /reservas/{reserva}/no-presentado`; `AvailabilityService::forStaff` (mesas con la reserva de cada una, sin `no_cabe`). «No se presentó» solo se ofrece (y el servicio solo lo permite) cuando el turno ya empezó. `GET /mesas` muestra las mesas de hoy agrupadas por piso para un turno (`?turno_id=`; por defecto el turno en curso, o el próximo, o el último).

- [ ] Prueba `tests/Feature/StaffTablesTest.php`: `it('lists today tables with their state for personal')`; `it('seats a confirmed reservation')`; `it('forbids a cliente to seat')` espera 403.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: vista y acciones del personal`.

## Hito 3: menú y administración (días 4-6, en paralelo al hito 2)

### Tarea 11: CRUD de categorías y platos

**Archivos:** `app/Http/Controllers/Admin/CategoriaController.php`, `PlatoController.php`, `app/Http/Requests/PlatoRequest.php`, vistas `resources/views/admin/menu/`, *seeder* del menú, fotos en `public/images/menu/` (8 a 12 platos, 1200 px, WebP).

Rutas bajo `/admin/menu` (solo `administrador`): `GET /` (lista), `platos` (crear, guardar, editar, actualizar, borrar) y `categorias` (guardar, actualizar, borrar). Las fotos subidas van al disco `menu` (`public/images/menu`). `MenuSeeder` carga 10 platos de la carta de Renzo (2 por categoría) con fotos convertidas a WebP real de 1200 px; **los precios y los alérgenos son provisionales** (R2 no los trae) y el restaurante debe confirmarlos. Una categoría con platos (aunque estén borrados) no se borra: se avisa.

- [ ] Prueba `tests/Feature/Admin/PlatoTest.php`: `it('creates a dish with price, photo and allergens')`; `it('soft deletes a dish without breaking old order items')`; `it('forbids personal and cliente')`.
- [ ] Verificar que falla, implementar, verificar que pasa. Cargar el menú peruano de demostración.
- [ ] Commit: `feat: administración del menú`.

### Tarea 12: carta pública

La carta es la única página abierta a todos (sin sesión): usa la plantilla `x-public-layout`. El filtro es un formulario `GET` (`?sin[]=id`) que oculta los platos con cualquiera de los alérgenos elegidos y las categorías que se quedan vacías; los valores que no son un número se ignoran.

**Archivos:** `app/Http/Controllers/MenuController.php`, ruta `GET /menu`, vista con filtro por alérgeno.

- [ ] Prueba `tests/Feature/MenuPageTest.php`: `it('lists only available dishes by category')`; `it('hides dishes with the selected allergen')`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: carta pública con filtro de alérgenos`.

### Tarea 13: administración de mesas, turnos y días

Pantallas bajo `/admin/local` (solo `administrador`): `mesas`, `turnos` y `dias`. Las reglas de cambio viven en `LocalService`: no se puede desactivar una mesa o un turno, cambiar la capacidad de una mesa de modo que una reserva pendiente deje de encajar, mover la hora de inicio de un turno ni cerrar un día mientras haya reservas pendientes (confirmadas o sentadas, de hoy en adelante; una completada no cuenta); mesas y turnos con alguna reserva no se borran. Un `CHECK` garantiza `hora_fin > hora_inicio` (ningún turno cruza la medianoche). Se añade `User::tieneRol()`. Los turnos que se superponen no se validan.

**Archivos:** `app/Http/Controllers/Admin/MesaController.php`, `TurnoController.php`, `DiaAtencionController.php` y vistas.

- [ ] Prueba `tests/Feature/Admin/LocalSetupTest.php`: `it('creates a table with zone, floor 1 or 2, shape, capacity 1 to 8 and position')`; `it('rejects capacity above 8 and a floor other than 1 or 2')`; `it('edits shifts and business days')`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: administración de mesas, turnos y días`.

## Hito 4: plano 2D (días 7-8)

### Tarea 14: página de reservar con plano SVG

**Archivos:** `resources/views/reservas/create.blade.php`, `resources/js/reserve-map-2d.js`, ruta `GET /reservar`.

**Consume:** `GET /reservas/disponibilidad` (Tarea 8), `POST /reservas` (Tarea 9).
**Produce:** selector de fecha, turno y personas; selector de piso (un plano SVG por piso); plano con mesas clicables y colores por estado; panel con el botón de reservar; consulta cada 10 s. El tamaño del salón (26 × 18 m) y la posición de la escalera salen de un archivo de configuración, no de la base de datos.

- [ ] Prueba `tests/Feature/ReservePageTest.php`: `it('renders the reserve page for a cliente')`.
- [ ] Implementar el plano; verificar a mano en computadora y celular: reservar una mesa libre cambia su color y una mesa «no cabe» no se puede elegir.
- [ ] Commit: `feat: plano 2D de reservas`.

## Hito 5: pedidos y cocina (días 9-10)

### Tarea 15: `OrderService`

**Archivos:** `app/Services/OrderService.php`, `app/Exceptions/Order/ReservationNotSeated.php`.

**Produce:**
```php
public function place(Reserva $reserva, User $actor, array $items): Pedido; // items: [['plato_id'=>int,'cantidad'=>int,'notas'=>?string]]
public function advance(Pedido $pedido): Pedido; // recibido → preparando → listo → entregado
```
`place` copia el precio actual a `precio_unitario` y deja el pedido en `recibido`. Un `cliente` solo puede pedir si la reserva está `sentada`.

- [ ] Pruebas `tests/Feature/OrderServiceTest.php`: `it('copies the current price into precio_unitario')`; `it('lets a cliente order only when seated')` espera `ReservationNotSeated`; `it('lets personal order at any time')`; `it('allows several rounds per reservation')`; `it('advances only forward and rejects delivered → received')`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: OrderService`.

### Tarea 16: cocina

**Archivos:** `app/Http/Controllers/KitchenController.php`, rutas `GET /cocina`, `GET /cocina/pedidos` (JSON), `PATCH /pedidos/{pedido}/estado`, vista con tarjetas y actualización cada 10 s.

- [ ] Prueba `tests/Feature/KitchenTest.php`: `it('lists open orders in order of arrival')`; `it('moves an order to the next status')`; `it('returns 422 on an invalid transition')`; `it('forbids a cliente')`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: pantalla de cocina`.

### Tarea 17: pedir desde el celular y desde mesa

**Archivos:** `app/Http/Controllers/OrderController.php`, ruta `POST /reservas/{reserva}/pedidos`, carrito con Alpine.js en la carta.

- [ ] Prueba `tests/Feature/OrderHttpTest.php`: `it('creates an order for a seated reservation')`; `it('returns 403 to a cliente whose reservation is not seated')`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: pedidos desde la carta`.

## Hito 6: mapa 3D (días 11-12)

### Tarea 18: mapa con Three.js

**Archivos:** `resources/js/map3d.js`, `resources/js/reserve-page.js` (elige 3D o 2D), instalar `three` con npm.

**Consume:** el mismo JSON de disponibilidad (Tarea 8) y el mismo panel y `POST` de la Tarea 14.
**Produce:** `createMap3D(container: HTMLElement, tables: TableState[], onSelect: (id: number) => void): { update(tables: TableState[]): void; destroy(): void }`. Dos pisos con una escalera, paredes y cámara en perspectiva; una forma simple por mesa en `(pos_x, pos_z)` con la altura según su `piso` (y = 0 en el piso 1, la altura del entrepiso en el piso 2); el tamaño del salón y la escalera salen del mismo archivo de configuración que usa el plano 2D (el prototipo de Favio es más pesado de lo que pide esta tarea: se usan geometrías simples); `raycaster` para el clic; acercamiento animado; giro táctil y pellizco; colores por estado. Si no hay WebGL, la página usa el plano 2D.

- [ ] Verificar a mano: abre en computadora y en celular Android; clic en mesa libre abre el panel; mesas ocupadas cambian de color tras la actualización de 10 s; con WebGL desactivado aparece el plano 2D.
- [ ] Commit: `feat: mapa 3D con Three.js`.

## Hito 7: cierre de cuenta y reporte (día 13)

### Tarea 19: ticket y pago simulado

**Archivos:** `app/Services/TicketService.php`, `app/Http/Controllers/TicketController.php`, ruta `GET /reservas/{reserva}/ticket`, vista imprimible; registrar `pagos` y pasar la reserva a `completada`.

**Produce:** `TicketService::total(Reserva $reserva): string` con dos decimales, sumando todos los `items_pedido` (`cantidad * precio_unitario`).

- [x] Pruebas `tests/Feature/TicketTest.php`: `it('sums all rounds of the reservation')`; `it('registers a payment and completes the reservation')`.
- [x] **Review Focus:** `it('keeps showing and charging a soft-deleted dish with its original price')`.
- [x] Verificar que falla, implementar, verificar que pasa.
- [x] Commit: `feat: ticket y pago simulado`.

### Tarea 20: reporte de ventas

**Archivos:** `app/Services/SalesReport.php`, `app/Http/Controllers/Admin/ReportController.php`, ruta `GET /reportes`, `resources/js/report-chart.js` (Chart.js).

**Produce:** `daily(CarbonImmutable $from, CarbonImmutable $to): Collection` con `{fecha, total}`; `topItems(int $limit): Collection` con `{nombre, cantidad}`; `occupancy(CarbonImmutable $date): float` entre 0 y 1 (reservas `sentada` o `completada` entre mesas activas por turnos).

- [x] Pruebas `tests/Feature/SalesReportTest.php`: `it('groups payments by day')`; `it('ranks dishes by quantity')`; `it('computes occupancy between 0 and 1')`.
- [x] Verificar que falla, implementar, verificar que pasa.
- [x] Commit: `feat: reporte de ventas`.

## Hito 8: demostración y entrega (día 14)

### Tarea 21: datos de demostración y ensayo

- [ ] Completar los *seeders*: 3 usuarios de prueba (uno por rol), las 19 mesas de los dos pisos con su zona, piso, forma y posición (tabla de R4), menú con fotos, turnos.
- [ ] Ensayar el recorrido completo en tu portátil: reservar, cancelar, sentar, pedir, cocina, ticket, reporte. Anotar cualquier fallo como tarjeta nueva.
- [ ] Commit: `chore: datos de demostración`.

### Tarea 22 (opcional): Docker para el despliegue

**Archivos:** `Dockerfile`, `docker-compose.yml`, `docker/nginx.conf`.

- [ ] Levantar Nginx, PHP-FPM y MySQL 8.4 con `docker compose up`; correr `php artisan migrate --seed`; verificar que el recorrido de la Tarea 21 funciona.
- [ ] Si se despliega: servidor de DigitalOcean con el crédito estudiantil y el mismo `docker compose`.
- [ ] Commit: `chore: Docker para despliegue`.

### Tarea 23: README y documentación final

- [ ] README con: cómo instalar y correr, versiones fijadas (`composer.lock`, `package-lock.json`), usuarios de prueba, diagrama ER, decisiones del diseño y qué quedó fuera.
- [ ] Commit: `docs: README final`.

### Tarea 24 (solo si sobra tiempo): asistente de IA para reservar

- [ ] Se define y se planifica aparte, con proveedor y límites confirmados ese día.

## Autorrevisión

- **Cobertura del diseño:** reservas con turnos e índice único (T4, T7), estado derivado (T8), pedidos por rondas (T15), cocina (T16), ticket y reporte (T19, T20), mapa 2D y 3D (T14, T18), 3 roles (T6), hosting y Docker (T2, T22). Sin tarea: asistente de IA (T24, por decisión).
- **Consistencia de nombres:** `ReservationService`, `AvailabilityService::forSlot`, `OrderService::place/advance`, `TicketService::total`, `SalesReport::daily/topItems/occupancy` y los códigos de estado son los mismos en todas las tareas.
- **Proporción:** las tareas fijan firmas, nombres de prueba y valores; el cuerpo de cada método queda para quien implemente.
