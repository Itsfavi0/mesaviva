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
- 17 tablas con los nombres exactos del diseño: `roles`, `users`, `zones`, `dining_tables`, `shifts`, `business_days`, `reservation_statuses`, `reservations`, `categories`, `menu_items`, `allergens`, `menu_item_allergen`, `order_statuses`, `orders`, `order_items`, `payment_methods`, `payments`.
- Estados de reserva (código): `confirmed`, `seated`, `completed`, `cancelled`, `no_show`. Estados de pedido: `received`, `preparing`, `ready`, `delivered`.
- Una reserva usa una sola mesa, de 1 a 8 personas; reserva hasta 30 días antes; cancelación hasta 2 horas antes del turno; el cliente solo pide cuando su reserva está `seated`.
- Zona horaria `America/Lima`, idioma `es`, precios en soles (`decimal(8,2)`), precio del plato copiado en `order_items.unit_price`.
- Turnos provisionales (los define el equipo después): 3 turnos de 90 minutos. Fotos del menú dentro del repositorio.
- Proyecto en `C:\Users\favio\Documents\PROYECTOS\mesaviva\mesaviva-app` (decisión de este plan); los dos documentos se copian a su carpeta `docs/`.

## Casos que el diseño no menciona y se prueban (Review Focus)

1. Reservar un turno que ya empezó hoy, o una fecha pasada: se rechaza.
2. Reservar un día en que el local está cerrado (`business_days.is_open = false`): se rechaza.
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
| R4 · Plano del local | Plano visto desde arriba con 10 a 14 mesas y tabla (número, zona, capacidad, forma, x, z); origen en la esquina superior izquierda, x a la derecha, z hacia abajo, en metros | T14 (también T13 y T21) |

## Hito 0: preparación (día 1)

### Tarea 1: proyecto base

**Archivos:** crear `mesaviva-app/` con `composer create-project laravel/laravel`; modificar `.env`, `config/app.php`; copiar los documentos a `docs/`.

**Produce:** aplicación Laravel con login/registro de Breeze (Blade), Pest funcionando, base de datos `mesaviva` conectada, repositorio Git inicial.

- [ ] Crear el proyecto, `git init`, instalar Breeze (Blade) y Pest 5. Si Breeze no instala en Laravel 13, usar el starter kit con Livewire del instalador y anotarlo en el README.
- [ ] Configurar `.env` (`DB_DATABASE=mesaviva`, MySQL local), `APP_TIMEZONE=America/Lima`, `APP_LOCALE=es`.
- [ ] Verificar: `php artisan migrate` termina sin errores y `php artisan test` pasa (pruebas de login que trae Breeze).
- [ ] Commit: `chore: proyecto base con Breeze, Pest y MySQL`.

### Tarea 2 (opcional): prueba de despliegue en Wasmer

- [ ] Subir el proyecto vacío a Wasmer y anotar en el README: versión de PHP que ofrece, si la base es MySQL, si `artisan` funciona, si las fotos del repositorio se sirven. Si algo falla, queda como pendiente de Docker (Tarea 22).

## Hito 1: base de datos y acceso (días 1-3)

### Tarea 3: tablas de apoyo y *seeders*

**Archivos:** migraciones y *seeders* de `roles`, `zones`, `shifts`, `business_days`, `reservation_statuses`, `order_statuses`, `allergens`, `payment_methods`; `database/seeders/DatabaseSeeder.php`.

**Produce:** columnas `code` (única) y `label` en `roles`, `reservation_statuses`, `order_statuses`, `payment_methods`; `shifts(name, starts_at time, ends_at time, is_active)`; `business_days(weekday unique 0-6, is_open)`.

- [ ] Prueba `tests/Feature/Database/SeedersTest.php`: `it('seeds the three roles')` espera `Role::pluck('code')` igual a `['cliente','personal','administrador']`; `it('seeds 3 provisional shifts of 90 minutes')`; `it('seeds 7 business days')`.
- [ ] Ejecutarla y verificar que falla; crear migraciones y *seeders*; ejecutarla y verificar que pasa.
- [ ] Commit: `feat: tablas de apoyo y seeders`.

### Tarea 4: tablas principales e índice único de reservas

**Archivos:** migraciones de `dining_tables`, `reservations`, `categories`, `menu_items`, `menu_item_allergen`, `orders`, `order_items`, `payments`; añadir `role_id` a `users`.

**Produce:** `reservations(user_id, dining_table_id, shift_id, reservation_date, party_size, reservation_status_id, notes, seated_at nullable, is_active nullable)` con índice único `(dining_table_id, reservation_date, shift_id, is_active)`; `menu_items` con borrado lógico; claves foráneas en todas las relaciones.

- [ ] Prueba `tests/Feature/Database/ReservationUniquenessTest.php`: `it('rejects a second active reservation for the same table, date and shift')` espera `QueryException`; `it('allows a new reservation after the first one is cancelled')` (la primera con `is_active = null`) espera éxito.
- [ ] Ejecutarla y verificar que falla; crear migraciones; ejecutarla y verificar que pasa.
- [ ] Commit: `feat: tablas principales e índice único de reservas`.

### Tarea 5: modelos, relaciones y *factories*

**Archivos:** `app/Models/` (`Role`, `User`, `Zone`, `DiningTable`, `Shift`, `BusinessDay`, `ReservationStatus`, `Reservation`, `Category`, `MenuItem`, `Allergen`, `OrderStatus`, `Order`, `OrderItem`, `PaymentMethod`, `Payment`) y `database/factories/`.

**Produce:** relaciones Eloquent (por ejemplo `Reservation::diningTable()`, `Reservation::orders()`, `Order::items()`, `MenuItem::allergens()`), y un *factory* por modelo de negocio.

- [ ] Prueba `tests/Unit/RelationshipsTest.php`: `it('links a reservation to its table, shift and orders')` y `it('lists the allergens of a menu item')`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: modelos y factories`.

### Tarea 6: roles y permisos

**Archivos:** `app/Http/Middleware/EnsureRole.php`, `bootstrap/app.php` (alias `role`), `routes/web.php`, ajuste del registro para asignar el rol `cliente`.

**Produce:** middleware `role:cliente`, `role:personal`, `role:administrador`; el administrador accede a todo.

- [ ] Prueba `tests/Feature/RolesTest.php`: `it('assigns the cliente role on registration')`; `it('returns 403 when a cliente opens /admin/menu')`; `it('lets personal open /cocina')`; `it('lets an administrador open /admin/menu and /cocina')`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: roles y permisos por middleware`.

## Hito 2: reservas (días 4-6)

### Tarea 7: `ReservationService`

**Archivos:** `app/Services/ReservationService.php`; excepciones en `app/Exceptions/Reservation/` (`TableAlreadyBooked`, `InvalidPartySize`, `RestaurantClosed`, `OutsideBookingWindow`, `CancellationTooLate`).

**Produce:**
```php
public function book(User $user, DiningTable $table, Shift $shift, CarbonImmutable $date, int $partySize): Reservation;
public function cancel(Reservation $reservation, User $actor): Reservation;
public function seat(Reservation $reservation): Reservation;
public function markNoShow(Reservation $reservation): Reservation;
```
`book` crea la reserva en estado `confirmed` con `is_active = 1` y captura el error del índice único para lanzar `TableAlreadyBooked`. `cancel` y `markNoShow` ponen `is_active = null`.

- [ ] Pruebas `tests/Feature/ReservationServiceTest.php`: `it('books a free table')`; `it('throws TableAlreadyBooked on the second booking of the same slot')`; `it('frees the slot after cancel')`; `it('cancels at least 2 hours before the shift, otherwise throws CancellationTooLate')`; `it('seat sets seated_at and status seated')`.
- [ ] **Review Focus:** `it('rejects a shift that already started today or a past date')` espera `OutsideBookingWindow`; `it('rejects a closed business day')` espera `RestaurantClosed`; `it('rejects party size 0 or above the table capacity')` espera `InvalidPartySize`; `it('does not let another user cancel or cancel a seated reservation')` espera `AuthorizationException`/`CancellationTooLate`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: ReservationService con reglas de reserva`.

### Tarea 8: disponibilidad

**Archivos:** `app/Services/AvailabilityService.php`, `app/Http/Controllers/AvailabilityController.php`, ruta `GET /reservas/disponibilidad`.

**Produce:** `AvailabilityService::forSlot(CarbonImmutable $date, Shift $shift, int $people): Collection` con elementos `{id, number, zone, capacity, pos_x, pos_z, state}`; `state` es `libre`, `apartada` (reserva `confirmed`), `ocupada` (reserva `seated`) o `no_cabe` (capacidad menor que `people`, tiene prioridad).

- [ ] Prueba `tests/Feature/AvailabilityTest.php`: `it('returns the four states for a slot')` y `it('returns JSON with the keys id, number, zone, capacity, pos_x, pos_z, state')`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: endpoint de disponibilidad`.

### Tarea 9: reservas por HTTP (cliente)

**Archivos:** `app/Http/Controllers/ReservationController.php`, `app/Http/Requests/StoreReservationRequest.php`, `app/Policies/ReservationPolicy.php`, rutas `POST /reservas`, `DELETE /reservas/{reservation}`, `GET /mis-reservas`, con límite de peticiones.

- [ ] Prueba `tests/Feature/ReservationHttpTest.php`: `it('creates a reservation and returns 201')`; `it('returns 409 when the table is already booked')`; `it('returns 422 for an invalid party size')`; `it('forbids cancelling another user reservation')` espera 403.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: reservas por HTTP`.

### Tarea 10: operaciones del personal

**Archivos:** `app/Http/Controllers/StaffTableController.php`, rutas `GET /mesas`, `PATCH /reservas/{reservation}/sentar`, `PATCH /reservas/{reservation}/no-presentado`.

- [ ] Prueba `tests/Feature/StaffTablesTest.php`: `it('lists today tables with their state for personal')`; `it('seats a confirmed reservation')`; `it('forbids a cliente to seat')` espera 403.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: vista y acciones del personal`.

## Hito 3: menú y administración (días 4-6, en paralelo al hito 2)

### Tarea 11: CRUD de categorías y platos

**Archivos:** `app/Http/Controllers/Admin/CategoryController.php`, `MenuItemController.php`, `app/Http/Requests/MenuItemRequest.php`, vistas `resources/views/admin/menu/`, *seeder* del menú, fotos en `public/images/menu/` (8 a 12 platos, 1200 px, WebP).

- [ ] Prueba `tests/Feature/Admin/MenuItemTest.php`: `it('creates a dish with price, photo and allergens')`; `it('soft deletes a dish without breaking old order items')`; `it('forbids personal and cliente')`.
- [ ] Verificar que falla, implementar, verificar que pasa. Cargar el menú peruano de demostración.
- [ ] Commit: `feat: administración del menú`.

### Tarea 12: carta pública

**Archivos:** `app/Http/Controllers/MenuController.php`, ruta `GET /menu`, vista con filtro por alérgeno.

- [ ] Prueba `tests/Feature/MenuPageTest.php`: `it('lists only available dishes by category')`; `it('hides dishes with the selected allergen')`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: carta pública con filtro de alérgenos`.

### Tarea 13: administración de mesas, turnos y días

**Archivos:** `app/Http/Controllers/Admin/DiningTableController.php`, `ShiftController.php`, `BusinessDayController.php` y vistas.

- [ ] Prueba `tests/Feature/Admin/LocalSetupTest.php`: `it('creates a table with zone, capacity 1 to 8 and position')`; `it('rejects capacity above 8')`; `it('edits shifts and business days')`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: administración de mesas, turnos y días`.

## Hito 4: plano 2D (días 7-8)

### Tarea 14: página de reservar con plano SVG

**Archivos:** `resources/views/reservations/create.blade.php`, `resources/js/reserve-map-2d.js`, ruta `GET /reservar`.

**Consume:** `GET /reservas/disponibilidad` (Tarea 8), `POST /reservas` (Tarea 9).
**Produce:** selector de fecha, turno y personas; plano SVG con mesas clicables y colores por estado; panel con el botón de reservar; consulta cada 10 s.

- [ ] Prueba `tests/Feature/ReservePageTest.php`: `it('renders the reserve page for a cliente')`.
- [ ] Implementar el plano; verificar a mano en computadora y celular: reservar una mesa libre cambia su color y una mesa «no cabe» no se puede elegir.
- [ ] Commit: `feat: plano 2D de reservas`.

## Hito 5: pedidos y cocina (días 9-10)

### Tarea 15: `OrderService`

**Archivos:** `app/Services/OrderService.php`, `app/Exceptions/Order/ReservationNotSeated.php`.

**Produce:**
```php
public function place(Reservation $reservation, User $actor, array $items): Order; // items: [['menu_item_id'=>int,'quantity'=>int,'notes'=>?string]]
public function advance(Order $order): Order; // received → preparing → ready → delivered
```
`place` copia el precio actual a `unit_price` y deja el pedido en `received`. Un `cliente` solo puede pedir si la reserva está `seated`.

- [ ] Pruebas `tests/Feature/OrderServiceTest.php`: `it('copies the current price into unit_price')`; `it('lets a cliente order only when seated')` espera `ReservationNotSeated`; `it('lets personal order at any time')`; `it('allows several rounds per reservation')`; `it('advances only forward and rejects delivered → received')`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: OrderService`.

### Tarea 16: cocina

**Archivos:** `app/Http/Controllers/KitchenController.php`, rutas `GET /cocina`, `GET /cocina/pedidos` (JSON), `PATCH /pedidos/{order}/estado`, vista con tarjetas y actualización cada 10 s.

- [ ] Prueba `tests/Feature/KitchenTest.php`: `it('lists open orders in order of arrival')`; `it('moves an order to the next status')`; `it('returns 422 on an invalid transition')`; `it('forbids a cliente')`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: pantalla de cocina`.

### Tarea 17: pedir desde el celular y desde mesa

**Archivos:** `app/Http/Controllers/OrderController.php`, ruta `POST /reservas/{reservation}/pedidos`, carrito con Alpine.js en la carta.

- [ ] Prueba `tests/Feature/OrderHttpTest.php`: `it('creates an order for a seated reservation')`; `it('returns 403 to a cliente whose reservation is not seated')`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: pedidos desde la carta`.

## Hito 6: mapa 3D (días 11-12)

### Tarea 18: mapa con Three.js

**Archivos:** `resources/js/map3d.js`, `resources/js/reserve-page.js` (elige 3D o 2D), instalar `three` con npm.

**Consume:** el mismo JSON de disponibilidad (Tarea 8) y el mismo panel y `POST` de la Tarea 14.
**Produce:** `createMap3D(container: HTMLElement, tables: TableState[], onSelect: (id: number) => void): { update(tables: TableState[]): void; destroy(): void }`. Piso, paredes y cámara en perspectiva; una forma simple por mesa en `(pos_x, pos_z)`; `raycaster` para el clic; acercamiento animado; giro táctil y pellizco; colores por estado. Si no hay WebGL, la página usa el plano 2D.

- [ ] Verificar a mano: abre en computadora y en celular Android; clic en mesa libre abre el panel; mesas ocupadas cambian de color tras la actualización de 10 s; con WebGL desactivado aparece el plano 2D.
- [ ] Commit: `feat: mapa 3D con Three.js`.

## Hito 7: cierre de cuenta y reporte (día 13)

### Tarea 19: ticket y pago simulado

**Archivos:** `app/Services/TicketService.php`, `app/Http/Controllers/TicketController.php`, ruta `GET /reservas/{reservation}/ticket`, vista imprimible; registrar `payments` y pasar la reserva a `completed`.

**Produce:** `TicketService::total(Reservation $reservation): string` con dos decimales, sumando todos los `order_items` (`quantity * unit_price`).

- [ ] Pruebas `tests/Feature/TicketTest.php`: `it('sums all rounds of the reservation')`; `it('registers a payment and completes the reservation')`.
- [ ] **Review Focus:** `it('keeps showing and charging a soft-deleted dish with its original price')`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: ticket y pago simulado`.

### Tarea 20: reporte de ventas

**Archivos:** `app/Services/SalesReport.php`, `app/Http/Controllers/Admin/ReportController.php`, ruta `GET /reportes`, `resources/js/report-chart.js` (Chart.js).

**Produce:** `daily(CarbonImmutable $from, CarbonImmutable $to): Collection` con `{date, total}`; `topItems(int $limit): Collection` con `{name, quantity}`; `occupancy(CarbonImmutable $date): float` entre 0 y 1 (reservas `seated` o `completed` entre mesas activas por turnos).

- [ ] Pruebas `tests/Feature/SalesReportTest.php`: `it('groups payments by day')`; `it('ranks dishes by quantity')`; `it('computes occupancy between 0 and 1')`.
- [ ] Verificar que falla, implementar, verificar que pasa.
- [ ] Commit: `feat: reporte de ventas`.

## Hito 8: demostración y entrega (día 14)

### Tarea 21: datos de demostración y ensayo

- [ ] Completar los *seeders*: 3 usuarios de prueba (uno por rol), mesas con zonas, menú con fotos, turnos.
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
