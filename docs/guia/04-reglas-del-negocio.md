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

Reglas de reserva: el grupo debe estar entre «capacidad menos 1» y la capacidad de la mesa (ver más abajo); fecha entre hoy y 30 días; no un turno que ya empezó; solo días con `abierto = true` (un día sin configurar cuenta como cerrado). `seat` y `markNoShow` solo se aplican a una reserva `confirmada`.

### Excepciones propias

En vez de devolver `false`, cada regla rota lanza una excepción con nombre y un mensaje en español (`app/Exceptions/Reservation/`):

| Excepción | Cuándo |
| --- | --- |
| `TableAlreadyBooked` | La mesa ya tiene reserva activa en ese turno |
| `InvalidPartySize` | El grupo no está entre el mínimo y la capacidad de la mesa (el mensaje dice el rango, por ejemplo «de 3 a 4 personas») |
| `RestaurantClosed` | Día cerrado |
| `OutsideBookingWindow` | Fecha pasada, turno ya empezado o más de 30 días |
| `CancellationTooLate` | Faltan menos de 2 horas, o la reserva ya no está confirmada |
| `UserAlreadyBooked` | El cliente ya tiene una reserva activa en esa fecha y turno |

Así el controlador puede mostrar el mensaje exacto con `catch`.

### Cosas que conviene entender (y que se preguntan en la defensa)

1. **La base decide el choque, no PHP.** `book` *intenta* insertar; si el índice único rechaza, lo traducimos a `TableAlreadyBooked`. Comprobar antes con un `if` no bastaría: dos personas podrían reservar a la vez y las dos pasarían el `if`.
2. **Solo se traduce el error 1062 de nuestro índice** (`reservas_sin_choques_unique`). Cualquier otro error de la base (clave foránea, `CHECK`) se relanza para no disfrazarlo de «mesa ocupada». Hay una prueba que lo comprueba.
3. **Un solo `UPDATE` al cambiar de estado.** `estado_id` y `activa` cambian juntos; si fueran dos pasos, una caída entre ambos dejaría una reserva «cancelada» bloqueando la mesa.
4. **Mensaje por defecto de una excepción:** se define como valor por defecto del constructor (`string $message = '...'`). Con `protected $message` y `new Excepcion(previous: $e)` el mensaje salía vacío; lo detectó una prueba.

## Reglas que salieron de la revisión del Hito 2

Tres decisiones de Favio (2026-12-02) que cambiaron el servicio de reservas:

1. **Un cliente, una reserva activa por fecha y turno.** Sin esto, alguien podía reservar las 19 mesas de un sábado en un par de minutos (el límite de 10 peticiones por minuto solo frena el ritmo). Hay **dos defensas**, igual que con el choque de mesas:
   - el servicio mira antes si ya tiene una y lanza `UserAlreadyBooked` con un mensaje amable (HTTP 409);
   - el índice único `reservas_un_cliente_por_turno_unique` (`user_id`, `fecha_reserva`, `turno_id`, `activa`) lo garantiza aunque dos peticiones lleguen a la vez, porque entre «mirar» e «insertar» siempre hay un instante. Es la misma idea de `activa = NULL` al cancelar, así que cancelar libera al cliente.
2. **«No se presentó» solo el mismo día y con el turno ya empezado.** Libera la mesa y no se puede deshacer; a las 12:00 la pantalla abre el turno de las 19:00 y un toque equivocado anularía la cena de un cliente. Ahora el servicio lo rechaza (`DomainException`, 409) y la pantalla oculta el botón hasta que empieza el turno.
3. **Los cambios de estado son un `UPDATE` condicional.** Este es el cambio más técnico:
   - *El problema* (una «condición de carrera»): dos mozos con la misma pantalla abierta pulsan «Sentar» y «No se presentó» casi a la vez. Las dos peticiones leen «confirmada», las dos pasan la verificación, y cada una escribe lo suyo. Eloquent solo escribe las columnas que cambiaron, así que el resultado podía ser `sentada` con `activa = NULL`: la mesa sale libre mientras hay gente sentada.
   - *La solución:* `UPDATE reservas SET estado_id = ... WHERE id = ? AND estado_id = <confirmada>` y mirar cuántas filas cambió. Si cambió 0, otra persona se adelantó y se lanza el error (409 o `CancellationTooLate`). Es la base de datos quien decide quién gana, no PHP.
   - Se prueba sin concurrencia real: se carga una «copia vieja» de la reserva, se cambia su estado con otra instancia y se intenta actuar con la copia (`ReservationServiceTest`, «stale copy»).

## Cuántas personas admite cada mesa

Regla de Favio (2026-12-02): cada mesa admite desde **su capacidad menos 1** hasta su capacidad.

| Mesa | Admite |
| --- | --- |
| de 2 | 1 a 2 |
| de 4 | 3 a 4 |
| de 6 | 5 a 6 |
| de 8 | 7 a 8 |

El efecto es que **cada tamaño de grupo tiene un solo tipo de mesa** (hay una prueba que lo comprueba para 1 a 8). Una pareja no puede reservar la mesa del chef ni el salón privado, que son de 8. La otra cara: si todas las mesas de 2 están tomadas, una pareja no puede usar una de 4.

Cómo está hecho:

1. **Una sola regla, en el modelo.** `Mesa::capacidadMinima()` calcula `max(1, capacidad - 1)` y `Mesa::admite($personas)` dice si el grupo encaja. Los dos servicios la usan: `ReservationService.book` (lanza `InvalidPartySize`) y `AvailabilityService` (pinta la mesa `no_cabe`). Si la regla cambia, se cambia en un solo sitio.
2. **El mínimo se calcula, no se guarda.** No hay una columna nueva: si el administrador cambia la capacidad de una mesa en T13, su mínimo se ajusta solo. Si algún día hace falta una excepción por mesa, se agrega la columna entonces.
3. **El estado se sigue llamando `no_cabe`** aunque ahora también cubra «sobra mesa» (un grupo muy chico). Para el mapa son lo mismo: la mesa gris no se puede elegir para ese grupo.
4. **El mensaje de error dice el rango:** `InvalidPartySize::paraMesa($mesa)` arma «Esta mesa admite de 3 a 4 personas.» (un *constructor con nombre*: un método estático que crea la excepción ya con su texto).
5. La base **no** impone esta regla (no sería un `CHECK` simple porque depende de la capacidad de la mesa y de las personas de otra tabla). Sigue habiendo `CHECK` de 1 a 8 personas.

## Disponibilidad de mesas (T8)

`AvailabilityService::forSlot(fecha, turno, personas)` devuelve, para cada mesa activa, su estado en ese día y turno (con `personas = null` no se mira el grupo y nunca sale `no_cabe`: es la vista general del inicio). `resumen(fecha, turno)` cuenta las mesas libres, reservadas y ocupadas, y `proximosServicios(ahora, n)` busca los próximos `n` días abiertos con sus turnos (hoy solo los que no terminaron; `proximoServicio` es el primero) y alimenta «Esta noche» del inicio y «Reserva tu próxima visita» del panel (hoy si el local abre y queda algún turno por terminar; si no, el próximo día abierto). La ruta `GET /reservas/disponibilidad` (exige sesión) lo entrega en JSON; la usarán el plano 2D (T14) y el mapa 3D (T18). Ejemplo de consulta: `/reservas/disponibilidad?fecha=2027-01-11&turno_id=1&personas=4`.

Cada elemento trae exactamente `id`, `numero`, `zona`, `piso`, `capacidad`, `pos_x`, `pos_z` y `estado`. El estado **no se guarda**: se deriva de las reservas activas de ese turno.

| Estado | Cuándo | Prioridad |
| --- | --- | --- |
| `no_cabe` | El grupo no encaja: es más grande que la capacidad o más chico que el mínimo de la mesa | 1.ª: manda sobre todo |
| `ocupada` | Reserva activa `sentada` (o `completada`: sigue bloqueando el turno) | 2.ª |
| `apartada` | Reserva activa `confirmada` | 3.ª |
| `libre` | Sin reserva activa | |

Cosas que conviene entender:

1. **Una sola consulta para todas las mesas.** `with(['zona', 'reservas' => ...])` es *eager loading*: Laravel trae las mesas, sus zonas y sus reservas del turno en pocas consultas. Sin eso haría una consulta por mesa (el problema «N+1»), que se nota con 30 mesas y refrescando cada 10 segundos.
2. **Por qué `libre` es «no hay reserva activa».** Las canceladas y las «no presentado» tienen `activa = NULL`, así que el filtro `where('activa', 1)` ya las deja fuera. La misma columna que garantiza «sin choques» sirve para calcular el color del mapa.
3. **Validación en el controlador.** `$request->validate([...])` revisa `fecha` (`Y-m-d`), `turno_id` (debe existir en `turnos`) y `personas` (1 a 8); si algo falla responde **422** con el detalle de los errores en JSON.
4. **Controlador de una sola acción.** `AvailabilityController` usa `__invoke`, así la ruta se declara solo con la clase.
5. La consulta no aplica el margen de 30 días ni el turno ya iniciado: eso lo valida `book`. Aquí solo se muestra el estado.

## Reservas por HTTP (T9)

El cliente reserva y cancela a través de tres rutas, todas con sesión iniciada:

| Ruta | Qué hace | Respuesta |
| --- | --- | --- |
| `POST /reservas` | Crea una reserva | JSON, **201** |
| `DELETE /reservas/{reserva}` | Cancela una reserva | JSON 200 (o redirección si viene de un formulario) |
| `GET /mis-reservas` | Pantalla con mis reservas | HTML |

Piezas nuevas y para qué sirve cada una:

- **`StoreReservationRequest`** (`app/Http/Requests/`): un *Form Request* guarda las reglas de validación de un formulario fuera del controlador. Pide `mesa_id`, `turno_id`, `fecha` y `personas`, y comprueba que la mesa y el turno **existan y estén activos** (`Rule::exists(...)->where('activa', true)`). Cierra el pendiente de la revisión: `book` ya no recibe mesas ni turnos desactivados.
- **`ReservaPolicy`** (`app/Policies/`): una *policy* responde «¿este usuario puede hacer esto con esta reserva?». `cancel` permite al dueño o a un administrador. Laravel la encuentra sola por el nombre (`Reserva` + `Policy`), y el controlador la consulta con `Gate::authorize('cancel', $reserva)`; si no puede, responde **403**.
- **`ReservationController`**: solo valida y traduce. Las reglas siguen en `ReservationService`, y el controlador convierte cada excepción en un código HTTP:

| Excepción | Código |
| --- | --- |
| `TableAlreadyBooked` | **409** (conflicto) |
| `InvalidPartySize`, `RestaurantClosed`, `OutsideBookingWindow`, `CancellationTooLate` | **422** (no cumple una regla) |
| El usuario no es dueño de la reserva | **403** |

- **Límite de peticiones:** `throttle:reservas` permite 10 `POST /reservas` por minuto y por usuario; el 11.º recibe **429**. Se define en `AppServiceProvider` con `RateLimiter::for(...)`.

Cosas que conviene entender:

1. **El usuario nunca viene del formulario.** El controlador usa `$request->user()`. Si alguien envía `user_id` de otra persona, se ignora (hay una prueba). Es la misma idea de `rol_id` fuera de `Fillable`.
2. **Dos defensas para cancelar.** La *policy* frena en la puerta HTTP y el servicio vuelve a comprobar al dueño. Si mañana otro código llama al servicio sin pasar por la web, la regla sigue ahí.
3. **Una misma ruta para JavaScript y para formularios.** `$request->expectsJson()` dice si quien pide espera JSON (el mapa de T14 hará `fetch`) o una página (el botón de «Mis reservas» es un formulario HTML con `@method('DELETE')`).
4. **`GET /mis-reservas` usa `with(['mesa.zona', 'turno', 'estado'])`:** trae todo junto y evita una consulta por reserva.
5. La pantalla sigue el estilo de Breeze (`x-app-layout`, tarjetas `bg-white shadow sm:rounded-lg`, `x-danger-button`) para que se vea igual que el resto.

## Vista y acciones del personal (T10)

El personal (y el administrador) trabaja desde `GET /mesas`, «Mesas de hoy»:

- Muestra las mesas de **hoy** para un turno, agrupadas por **piso**. Cada mesa lleva su estado (`libre`, `apartada` u `ocupada`) y, si tiene reserva, el nombre del cliente, las personas y la hora de llegada.
- **Qué turno se ve:** el que pidas con `?turno_id=`; si no, el que está en curso ahora; si no hay uno, el próximo de hoy; y si ya pasaron todos, el último. Los botones de arriba cambian de turno.
- Los botones **Sentar** (`PATCH /reservas/{reserva}/sentar`) y **No se presentó** (`PATCH /reservas/{reserva}/no-presentado`) aparecen solo si la reserva está `confirmada`. Llaman a `seat()` y `markNoShow()` de `ReservationService`.

Cosas que conviene entender:

1. **La mesa no guarda estado; lo que cambia es la reserva.** Sentar una reserva la pasa de `confirmada` a `sentada`, y por eso el color de la mesa cambia solo, porque se calcula a partir de las reservas. No hay nada que «actualizar» en la mesa.
2. **Un método para cada uso, una sola consulta.** `AvailabilityService::forSlot` sirve al cliente (con el tamaño del grupo, puede dar `no_cabe`) y `forStaff` sirve al personal (con la reserva de cada mesa, sin `no_cabe`). Los dos comparten `mesasDelTurno`, que trae mesas, zonas, reservas y clientes en pocas consultas.
3. **PATCH, no POST.** `PATCH` significa «cambiar una parte de algo que ya existe»; aquí, el estado de una reserva. Los formularios HTML solo saben `GET` y `POST`, por eso llevan `@method('PATCH')`: Laravel lo lee de un campo oculto.
4. **`DomainException` → 409.** Si la reserva ya no está confirmada (alguien la sentó un segundo antes), el servicio lanza `DomainException` y el controlador responde **409** en JSON o vuelve a la pantalla con el aviso.
5. **Permisos con el middleware `role:personal`.** El administrador pasa siempre; un cliente recibe 403. El enlace «Mesas de hoy» del menú solo se muestra a personal y administrador, pero lo que protege es el servidor, no el enlace.
6. **Solo se ven las reservas de hoy.** «Sentar» no revisa la fecha en el servicio: el personal es de confianza y la pantalla solo lista las de hoy. «No se presentó» sí es estricto (hoy y con el turno empezado), porque no se puede deshacer.
7. **El botón se desactiva al enviar.** Un doble clic no repite la acción: el formulario usa Alpine (`x-data="{ enviando: false }"`, `x-on:submit="enviando = true"` y `x-bind:disabled="enviando"` en el botón). Sin eso, el segundo envío mostraba un error aunque la acción sí se había hecho.

## Administración del menú (T11)

El administrador maneja el menú desde `/admin/menu` («Menú» en el menú de navegación): categorías, platos, fotos y alérgenos.

| Ruta | Qué hace |
| --- | --- |
| `GET /admin/menu` | Lista cada categoría con sus platos (los borrados no salen) |
| `GET /admin/menu/platos/create` y `POST /admin/menu/platos` | Crear un plato |
| `GET .../platos/{plato}/edit` y `PUT .../platos/{plato}` | Editar un plato |
| `DELETE .../platos/{plato}` | Quitar un plato del menú (borrado lógico) |
| `POST/PUT/DELETE .../categorias` | Crear, renombrar y borrar categorías |

Todas con el middleware `role:administrador`: el personal y el cliente reciben 403.

**Conceptos que conviene entender:**

1. **`Route::resource`** declara de una vez las 7 rutas típicas de un CRUD (crear, guardar, editar, actualizar, borrar...). Aquí se usa con `->except(['index', 'show'])` porque la lista es la pantalla principal. Y con `->prefix('admin/menu')->name('admin.menu.')` en el grupo, los nombres quedan `admin.menu.platos.store`, etc.
2. **Form Request** (`PlatoRequest`): una clase que guarda las reglas de validación de un formulario fuera del controlador. El controlador recibe `PlatoRequest $request` y, si los datos no cumplen, Laravel ya redirigió con los errores antes de entrar al método. Reglas útiles: `decimal:0,2` (máximo 2 decimales), `image` y `mimes:jpg,jpeg,png,webp` (tipo real del archivo, no solo la extensión), `max:4096` (4 MB), `exists:categorias,id`.
3. **Una casilla sin marcar no se envía.** El navegador solo manda las casillas marcadas, así que «Disponible» desmarcado sería un campo que *falta*. `prepareForValidation()` lo convierte en `false` con `$this->boolean('disponible')`.
4. **`$request->safe()->except([...])`** devuelve solo los datos validados (sin la foto ni los alérgenos) para llenar el modelo. Nunca se usa `$request->all()`: igual que `rol_id` fuera de `Fillable`, evita que alguien cuele campos que no debe.
5. **Alérgenos con `sync()`.** Un plato tiene muchos alérgenos (`belongsToMany`). `$plato->alergenos()->sync([1, 4])` deja exactamente esos: agrega los que faltan y quita los que sobran. Es lo que hace que desmarcar un alérgeno en el formulario lo quite de verdad.
6. **Subir una foto.** El formulario necesita `enctype="multipart/form-data"`. La foto se guarda con un disco propio, `menu`, definido en `config/filesystems.php`, que apunta a `public/images/menu`. Así las fotos viven dentro del repositorio y se ven sin `php artisan storage:link`. En la base solo se guarda la ruta (`ruta_imagen = images/menu/lomo-saltado-de-res-a1b2c3.webp`) y la vista la pinta con `asset(...)`. El nombre lleva el nombre del plato más 6 letras al azar, para que dos fotos nunca se pisen.
7. **Al editar sin foto nueva se conserva la actual,** y la foto vieja **no se borra del disco**: puede ser una del menú de demostración, que está en el repositorio, y borrarla dejaría un cambio sin commit.
8. **Borrado lógico (`SoftDeletes`).** «Eliminar» pone `deleted_at`: el plato sale del menú, pero un pedido o ticket antiguo lo sigue mostrando (`withTrashed()` en `ItemPedido::plato()`), con el precio que tenía (`precio_unitario`). Hay una prueba que lo comprueba.
9. **Una categoría con platos no se borra,** ni siquiera si todos sus platos están «borrados»: esas filas siguen en la tabla y la clave foránea las protege. En vez de un error 500, se muestra un aviso para mover los platos antes.

10. **Una seguridad que se aprendió con la revisión: el aviso «¿Borrar...?».** Los botones de borrar llevan `onsubmit="return confirm('...')"` con el nombre del plato dentro. `{{ $nombre }}` escapa el HTML (`'` pasa a `&#039;`), pero el navegador **vuelve a convertirlo en un apóstrofo antes de ejecutar** el JavaScript del atributo. Con un plato llamado `Pisco sour d'Autor` el JavaScript queda roto y el plato se borraba **sin pedir confirmación**; con un nombre armado a propósito se podía ejecutar código en el navegador de otro administrador (XSS). La solución es `@js(...)`: convierte el texto en una cadena de JavaScript segura (el apóstrofo viaja escrito como una barra invertida y `u0027`). Regla: un dato que va **dentro de JavaScript** se escribe con `@js`, no con `{{ }}`. Hay una prueba con un nombre con apóstrofo y otro con código.
11. **Errores en su propio formulario.** Cada categoría tiene su formulario de edición y la página tiene otro de «Nueva categoría». `validateWithBag("categoria{$id}", ...)` manda los errores a una «bolsa» con nombre; la vista los muestra con `$errors->getBag(...)` solo en el formulario correcto.
12. **Si no se puede guardar la foto, que avise.** El disco `menu` tiene `'throw' => true`: un permiso que falta lanza un error en vez de guardar un plato que apunta a una foto inexistente.
13. **Las fotos subidas no van a Git.** Una regla de `.gitignore` ignora `public/images/menu/*` salvo las 30 del menú de demostración (con `!` por cada una). Si se agrega otra foto de demostración, hay que sumarla ahí.

### El menú de demostración y las fotos

`MenuSeeder` carga la carta completa de Renzo: 30 platos peruanos en 5 categorías (6 frías, 6 calientes, 6 sopas y arroces, 7 fondos y 5 postres), con sus nombres, descripciones (R2) y fotos (R3). Antes eran 10; los otros 20 se cargaron en T16c.

- **Las fotos se convirtieron.** Renzo entregó 30 fotos de 1408 px que eran en realidad JPEG con extensión `.webP` (36 MB en total). En T11 se convirtieron 10 y en T16c las 30, a **WebP de verdad de 1200 px** (calidad 74): 1,3 MB en total. Hay una prueba que abre cada foto y comprueba que es WebP real, de 1200 px o menos y de menos de 120 KB, para que no vuelva a pasar.
- **Los precios son de ejemplo y los alérgenos son una deducción** a partir de los ingredientes de cada descripción (la carta de Renzo no trae ninguno). El restaurante debe confirmarlos: con alérgenos no hay que adivinar.
- **El seeder es de datos iniciales:** solo siembra si todavía no existe ningún plato (`Plato::withTrashed()->exists()`). Así, una vez que el administrador usa el menú, volver a sembrar no pisa su precio o su foto, no resucita un plato que borró y no recrea lo que renombró (buscar por nombre volvería a crear «Lomo saltado de res» si el administrador lo llamó «Lomo saltado»).

## La carta pública (T12)

`GET /menu` («Carta») es la única página abierta a todos: no pide iniciar sesión. Muestra los platos **disponibles** agrupados por categoría (en el orden de las categorías), con foto, precio, descripción y los alérgenos que contiene.

**El filtro de alérgenos:** una casilla por alérgeno y un botón «Aplicar filtro». Al elegir, por ejemplo, «gluten», desaparecen los platos que lo contienen; si eliges varios, desaparecen los que tengan **cualquiera** de ellos. Si una categoría se queda sin platos, no se muestra.

**Conceptos que conviene entender:**

1. **Un formulario con `GET`** pone el filtro en la dirección: `/menu?sin[]=3&sin[]=5`. Así funciona sin JavaScript, se puede copiar el enlace y el botón «atrás» del navegador se comporta bien. (Un formulario que *cambia* algo usa `POST`; uno que solo *consulta* usa `GET`.)
2. **`whereDoesntHave`** pide «los platos que NO tengan ninguno de estos alérgenos»: `->whereDoesntHave('alergenos', fn ($a) => $a->whereIn('alergenos.id', $sin))`. Es el contrario de `whereHas`.
3. **Condiciones dentro de `with`.** `with(['platos' => fn ($q) => $q->where('disponible', true)...])` carga las categorías **y solo los platos que cumplen**, en pocas consultas. Hay una prueba que cuenta las consultas (`DB::enableQueryLog()`) y comprueba que no crecen con el número de platos (no hay «N+1»).
4. **No se confía en lo que llega en la dirección.** Cualquiera puede escribir lo que quiera en `?sin[]=...`. El controlador se queda solo con cadenas de dígitos (`is_string` y `ctype_digit`) que además sean ids de alérgenos que existen (`intersect`), así que la página nunca falla por un filtro raro. La revisión encontró un caso que daba error 500 sin iniciar sesión: `?sin[0][]=1` (un arreglo dentro del arreglo) hacía que `ctype_digit` recibiera un arreglo. Moraleja: validar el **tipo** antes del contenido.
5. **Una plantilla propia para páginas públicas** (`resources/views/components/public-layout.blade.php`). La plantilla de Breeze (`x-app-layout`) muestra el menú del usuario con sesión y fallaría sin ella. Es un *componente anónimo* de Blade: un archivo en `resources/views/components/` ya se usa como `<x-public-layout>`, y lo que se escribe dentro llega como `{{ $slot }}`. Muestra «Iniciar sesión» o «Mis reservas» según haya sesión (`@auth` / `@else`).
6. **Detalles para que cargue rápido y se lea bien en el celular:** las fotos llevan `loading="lazy"` (el navegador las baja al acercarse) y `width`/`height` (reservan su espacio y la página no «salta» al cargar), y la cuadrícula pasa de 1 a 2 y 3 columnas según el ancho (`sm:grid-cols-2 lg:grid-cols-3`).
7. **Aviso de alergias.** La carta dice «Si tienes una alergia grave, avísale al personal al reservar». Los alérgenos del menú de demostración son una deducción; la información real debe confirmarla el restaurante.

## Administración del local (T13)

El administrador maneja el local desde «Local» en el menú, con tres pestañas bajo `/admin/local`:

| Pestaña | Qué se hace |
| --- | --- |
| **Mesas** | Crear, editar y borrar mesas: número, piso (1 o 2), zona, capacidad (1 a 8), forma, posición en metros (x, z) y si está activa. Se ven agrupadas por piso, con el rango de personas que admite cada una |
| **Turnos** | Nombre, hora de inicio, hora de fin y si está activo |
| **Días de atención** | Los siete días en un solo formulario; un día cerrado no acepta reservas |

### La idea central: no cambiar nada «debajo» de una reserva

Si el administrador desactivara una mesa que tiene reservas, esas reservas desaparecerían de «Mesas de hoy» (que solo lista mesas activas) y nadie podría sentarlas. Por eso `LocalService` **bloquea** estos cambios mientras haya reservas *pendientes*: de hoy en adelante y todavía en juego, es decir `confirmada` (falta que lleguen) o `sentada` (están comiendo). Una reserva `completada` (ya pagada) **no** cuenta: sigue con `activa = 1` hasta la medianoche, pero ya no hay nadie a quien sentar, y contarla dejaría al administrador bloqueado sin salida (solo se pueden cancelar las confirmadas).

| Cambio | Se bloquea si... |
| --- | --- |
| Desactivar una mesa | tiene reservas pendientes |
| Cambiar la capacidad de una mesa | alguna reserva pendiente dejaría de encajar en el nuevo rango (por ejemplo, 4 personas en una mesa que pasa a ser de 2) |
| Desactivar un turno | tiene reservas pendientes |
| Cambiar la hora de **inicio** de un turno | tiene reservas pendientes (movería, en silencio, la hora de todas ellas). El nombre y la hora de fin sí se pueden cambiar |
| Cerrar un día de la semana | hay reservas pendientes en ese día de la semana |
| Borrar una mesa o un turno | tuvo **alguna** reserva, aunque sea antigua o cancelada (son historial y la clave foránea las protege); se puede desactivar en su lugar |

El aviso dice cuántas son («tiene 2 reservas pendientes. Cancélalas antes»). Si alguna está sentada, dice que hay que esperar a que termine el servicio, porque a una mesa con gente comiendo no se la cancela. Después de resolverlas, el cambio se permite.

**Limitación conocida:** estas reglas leen y después escriben, sin bloquear la fila. Si un cliente reserva en el mismo instante (cuestión de milisegundos) en que el administrador desactiva esa mesa, la reserva podría quedar en una mesa inactiva. La solución completa es una transacción con `lockForUpdate` tanto en `LocalService` como en `ReservationService::book`; se dejó fuera a propósito (decisión de Favio, 2026-12-02) porque la probabilidad es muy baja y el efecto es leve.

**Conceptos que conviene entender:**

1. **Las reglas viven en un servicio** (`app/Services/LocalService.php`), no en los controladores, igual que las de reservas. El servicio lanza una excepción propia, `LocalChangeBlocked`, que lleva el nombre del campo; el controlador la atrapa y muestra el aviso junto a ese campo con `back()->withInput()->withErrors([$e->campo => $e->getMessage()])`. `withInput()` conserva lo que el administrador había escrito.
2. **Un *scope* de Eloquent** (`Reserva::pendientes()`): una condición con nombre que se reutiliza (`$mesa->reservas()->pendientes()->count()`). Se define como `scopePendientes` en el modelo y se llama sin el prefijo `scope`.
3. **Los siete días en un solo formulario.** Cada casilla se llama `abierto[1]`, `abierto[2]`...; PHP las agrupa en un arreglo. Una casilla sin marcar no se envía, así que el día que *falta* en `abierto` queda cerrado. `guardarDias` revisa **todos** antes de guardar y guarda dentro de una transacción (`DB::transaction`): si un día está bloqueado, no se guarda ninguno.
4. **`DAYOFWEEK` de MySQL** devuelve 1 para el domingo hasta 7 para el sábado; en `dias_atencion` el domingo es 0. Por eso se compara con `dia_semana + 1`.
5. **Validar que el turno no cruce la medianoche.** `hora_fin` lleva la regla `after:hora_inicio`, que compara las dos horas **del mismo día**: `23:00` a `00:30` se rechaza. Además, un `CHECK (hora_fin > hora_inicio)` en la base lo garantiza aunque alguien inserte un turno por otro camino (migración `add_horas_validas_to_turnos_table`).
6. **El número de mesa único, pero editable.** `Rule::unique('mesas', 'numero')->ignore($this->route('mesa'))` permite que una mesa conserve su propio número al editarla.
7. **`User::tieneRol(...)`** (y `esAdministrador()`) reemplazó la comparación `rol?->codigo === 'administrador'` que estaba repetida en cuatro sitios (`EnsureRole`, `ReservaPolicy`, `ReservationService` y el menú). Es la regla de «una sola regla en un solo lugar» aplicada a los roles: `$user->tieneRol('personal', 'administrador')`.
8. **`Route::redirect('/', '/admin/local/mesas')`** declara un redireccionamiento sin escribir un controlador.
9. **`withCount` con condición:** la lista de turnos usa `withCount(['reservas as pendientes' => fn ($q) => $q->pendientes()])` para traer, en una sola consulta, cuántas reservas pendientes tiene cada turno.

10. **Los seeders no deben pisar lo que el administrador configuró.** `TurnoSeeder` solo siembra si no hay ningún turno y `DiaAtencionSeeder` usa `insertOrIgnore`. Antes usaban `updateOrInsert`, que habría devuelto los turnos a las 19:00 y reabierto los lunes en cada `db:seed` (por ejemplo en el despliegue), pasando por encima de las reglas de este servicio. Regla práctica: un seeder pone datos **iniciales**, no restablece nada.

Lo que **no** se valida: que dos turnos no se superpongan. Si se superponen, «Mesas de hoy» elige el primero que esté en curso.

## La página de reservar y el plano 2D (T14)

`GET /reservar` es la primera pantalla donde el cliente reserva de punta a punta: elige **fecha, turno y personas**, elige un **piso**, ve el plano del salón y toca una mesa libre.

**Cómo se reparte el trabajo** (un ejemplo con una reserva de la mesa 9):

1. `ReservationController::create` arma la página y le entrega a JavaScript una «ficha» (`data-config`): el tamaño del salón, los turnos activos, los días abiertos, la ventana de fechas y las rutas.
2. `resources/js/reserve-map-2d.js` lee la ficha y pide a `GET /reservas/disponibilidad` el estado de cada mesa para esa fecha, turno y grupo. Repite la pregunta **cada 10 segundos** (y al volver a la pestaña), así el plano refleja lo que reservan otros.
3. El cliente toca la mesa 9 → el panel muestra los datos → «Reservar esta mesa» envía `POST /reservas`.
4. El servidor responde y el plano lo explica: 201 (reservada), 409 (otra persona se la llevó, o ya tienes una reserva en ese turno), 422 (regla rota: día cerrado, fuera de la ventana...), 429 (demasiados intentos).

**Colores y estados:** verde = libre, ámbar = reservada, rojo = ocupada, gris = «no cabe tu grupo», azul = tu elección. Solo las verdes se pueden elegir. Cada mesa también dice su estado en texto (`<title>` y `aria-label`) para quien no distingue colores, y se puede elegir con el teclado (Tab y Enter).

**`config/salon.php`:** el tamaño del salón (26 × 18 m), el nombre de cada piso, la posición de la escalera y el tamaño de las mesas **no están en la base de datos**. Son el edificio, no algo que el administrador cambie a diario. Lo que sí cambia (las mesas y su posición) vive en la tabla `mesas`. El mapa 3D (T18) leerá el mismo archivo para dibujar el mismo salón.

**Reglas nuevas de este paso:**

- **Un día cerrado se rechaza en la disponibilidad** con `422 «El restaurante no atiende ese día.»`. Antes el plano habría pintado todas las mesas libres y el error saldría recién al reservar. La pregunta «¿abre ese día?» vive ahora en `DiaAtencion::estaAbierto($fecha)`, y la usan la reserva y la disponibilidad (una sola regla en un solo lugar).
- **Una mesa no puede quedar fuera del salón:** `pos_x` va de 0 a `config('salon.ancho')` y `pos_z` de 0 a `config('salon.fondo')`. Si algún día se agranda el salón, el límite se mueve solo.
- **El JSON de disponibilidad trae la `forma`** de cada mesa (redonda, cuadrada o rectangular), porque el plano la dibuja distinta.
- **Los turnos de hoy que ya empezaron** salen desactivados en el selector (la página recibe la hora del servidor). El servidor igual lo vuelve a comprobar: lo de la pantalla es comodidad, no seguridad.
- **Un solo clic cuenta:** el botón se desactiva mientras se envía la reserva, así un doble clic no la repite.

**Arreglos de la revisión del Hito 4:**

- **El aviso de éxito habla de lo que se envió, no de lo que hay en pantalla al llegar la respuesta.** Con red lenta, el cliente podía cambiar el día mientras esperaba y leer «reservaste el sábado» cuando la reserva era del viernes. Ahora `reservar()` guarda `{fecha, turno, personas}` antes del `fetch`, arma el mensaje con eso y desactiva los tres campos mientras dura el envío.
- **Las respuestas viejas se descartan.** Cada consulta lleva un número; si llega otra más nueva (o el cliente reserva), la vieja se aborta y, si ya venía en camino, se ignora aunque su cuerpo se esté leyendo.
- **Respuestas raras no rompen el plano:** un 422 que no es JSON o un 200 que no es una lista se tratan como error con mensaje, un 500 al reservar dice «el servidor tuvo un problema» y tras un 401 o 419 se deja de preguntar cada 10 s.
- **El estado ya no depende solo del color:** libre tiene borde fino, reservada punteado, ocupada grueso y «no cabe» fino y apagado. La leyenda muestra los mismos bordes.
- **La página no arranca en un día sin salida:** si ya empezaron todos los turnos de hoy, abre en el primer día abierto que aún tenga turnos; sin turnos activos dice que no hay turnos.
- **El formulario de mesas** (`max` de x y z) usa el tamaño del salón de `config/salon.php`, igual que el servidor.
- **`AvailabilityTest` ya no depende del seeder:** abre los siete días en su `beforeEach` (si R1 cierra los lunes, la suite no se rompe) y una prueba nueva comprueba que un día sin fila cuenta como cerrado.

**Limitaciones conocidas (anotadas, no arregladas):**

- `MesaRequest` solo valida el **centro** de la mesa: una mesa en (26, 18) queda con tres cuartos fuera de las paredes. Tampoco impide ponerla sobre la escalera.
- La disponibilidad no rechaza fechas pasadas ni turnos ya empezados; con la pestaña abierta durante horas, el reloj de la página queda atrasado y el error sale recién al reservar (422 claro).
- El máximo de 8 personas está escrito en varios sitios (vista, tres validaciones, `tamano_mesa`); y `rango()` del JavaScript copia `Mesa::capacidadMinima()`.
- Los pisos 1 y 2 están fijos en el JavaScript, en `MesaRequest` y en el CHECK de la migración: quitar uno de `config/salon.php` rompería el plano.
- Una mesa de 2 personas mide unos 25 px en el celular (justo el mínimo recomendado para tocar).

**Qué se aprendió en el navegador:** el SVG está dibujado en **metros** (`viewBox="0 0 26 18"`), así que cualquier medida «en píxeles» se escala unas 28 veces. El contorno de foco que el navegador pone a un elemento enfocado (`outline: auto 4.8px`) se convirtió en una mancha negra que tapaba la mesa. Se le quitó el contorno y se dibujó un foco propio con CSS (`:focus-visible`). En el celular el plano conserva su tamaño (`min-w-[720px]`) y se desliza hacia los lados: así las mesas siguen siendo fáciles de tocar.

## El mapa 3D (T18) y su nuevo estilo

La misma página `GET /reservar` abre un **mapa 3D** del salón si el navegador puede dibujar en 3D (WebGL). Arriba a la derecha del plano hay dos botones, **3D** y **Plano 2D**; la elección se recuerda en el navegador (`localStorage`, clave `mesaviva.vista`). Sin WebGL los botones no aparecen y queda el plano 2D de siempre. Desde el 2026-12-09 el 3D y el 2D tienen el estilo del prototipo «Casa Alba» (dos pisos a la vez, escena nocturna, calidad ligera para celulares): **todo está explicado en [`10-mapa-estilo-casa-alba.md`](10-mapa-estilo-casa-alba.md)**.

**Quién hace qué.** `reserve-map-2d.js` sigue siendo el que manda: consulta la disponibilidad cada 10 s, decide qué mesa se puede elegir, muestra los avisos y reserva con `POST /reservas`. El 3D (`resources/js/map3d.js` y los módulos de `resources/js/map3d/`) **solo dibuja** y avisa cuando tocan una mesa. Así las reglas no se escriben dos veces:

```js
// reserve-map-2d.js: cada vez que redibuja el plano 2D, le pasa lo mismo al 3D
mapa3d?.update({ mesas: estado.mesas, piso: estado.piso, seleccionada: estado.seleccionada }); // piso: 1, 2 o 'ambos'

// y al crearlo le dice qué hacer con un toque: lo mismo que un clic en el plano 2D
createMap3D(contenedor, { salon: cfg.salon, onSelect: elegirPorId, onError: ponerVista2D, describirMesa });
```

**Three.js se descarga solo si hace falta.** El 3D se carga con `import('./map3d.js')` (importación dinámica): Vite lo separa en su propio archivo. Solo se descarga si el navegador tiene WebGL 2 y la persona no eligió antes el plano 2D.

**Cómo se mueve.** Con `OrbitControls`: arrastrar gira, la rueda o el pellizco acercan, dos dedos deslizan (sin salirse del salón). Al elegir una mesa la cámara se acerca a ella en 0,7 s (de golpe si el sistema pide menos movimiento); «Ver todo el salón» vuelve a la vista general. Un toque que se movió más de 6 píxeles cuenta como giro y no elige nada. Para saber qué mesa se tocó se usa un `Raycaster`.

**Detalles que importan:** solo se dibuja cuando algo cambia (el celular no gasta batería con el mapa quieto, salvo los 4 s iniciales en que se mide la velocidad); si el navegador pierde el contexto 3D o no se puede descargar `map3d.js`, la página vuelve sola al plano 2D con un aviso; `destroy()` cancela el cuadro pendiente y cierra el contexto WebGL (`forceContextLoss`), porque el navegador admite pocos a la vez; la mesa elegida se dibuja verde con doble anillo; una mesa del **piso 2** solo se puede guardar sobre la losa y fuera de la escalera (`App\Support\Losa`, regla en `MesaRequest`); la sonda de WebGL pide `webgl2`.

**Límites conocidos:** el 3D no se maneja con teclado (para eso está «Plano 2D»); una mesa `cuadrada` se dibuja redonda en el 2D y cuadrada en el 3D (pendiente); no se probó en un celular real.

## Pedidos por rondas: `OrderService` (T15)

Un **pedido es una ronda**: la mesa pide entradas, después los fondos, después el postre; cada tanda es un `Pedido` con sus líneas (`items_pedido`). Una reserva puede tener todas las rondas que haga falta. `OrderService` tiene dos métodos, igual que `ReservationService` tiene los suyos:

```php
place(Reserva $reserva, User $actor, array $items): Pedido   // crear una ronda
advance(Pedido $pedido): Pedido                              // recibido → preparando → listo → entregado
```

**Quién puede pedir** (decidido por Favio el 2026-12-02):

| Quien pide | Reserva `confirmada` | Reserva `sentada` | Cancelada, no se presentó o completada |
| --- | --- | --- | --- |
| Cliente dueño de la reserva | `ReservationNotSeated` | Sí | `ReservationClosed` |
| Cliente que NO es el dueño | `AuthorizationException` | `AuthorizationException` | `ReservationClosed` |
| Personal o administrador | Sí | Sí | `ReservationClosed` |

La lógica está en `verificarQuienPuedePedir`. Ejemplo: Ana reserva la mesa 9. Mientras su reserva sigue «confirmada» (todavía no llegó), el mozo puede tomar el pedido de bebidas pero Ana, desde su celular, no. Cuando el mozo la sienta, Ana ya puede pedir ella misma.

**Qué se valida en el pedido** (`InvalidOrder` y `DishNotAvailable`): al menos una línea; cantidad entre 1 y 20; nota de hasta 255 caracteres (es el largo de la columna: sin esta revisión, la base lanzaría un error genérico); plato que existe, no retirado de la carta (borrado lógico) y marcado como disponible. Los mensajes están en español y dicen el nombre del plato cuando se conoce.

**Todo o nada.** `place` abre una transacción (`DB::transaction`): se crea el pedido y todas sus líneas, o nada. Si el plato 3 de la lista falla, no queda un pedido sin líneas ni con la mitad.

**El precio se copia.** Cada línea guarda `precio_unitario` con el precio del plato **en ese momento**. Si el lomo sube de 58,50 a 70, los pedidos ya hechos siguen valiendo 58,50 y el ticket (T19) no cambia solo.

**Dos protecciones contra carreras** (las mismas ideas del Hito 2):

1. **`lockForUpdate` sobre la reserva.** Dentro de la transacción, `place` vuelve a leer la reserva y la **bloquea** hasta terminar. Si en ese instante alguien la cancela, `cancel()` (un `UPDATE`) espera a que termine el pedido; sin el bloqueo se podía crear un pedido en una reserva que acababa de cancelarse.
2. **`UPDATE` condicionado en `advance`.** Dos pantallas de cocina tienen el mismo pedido en «recibido»; las dos pulsan «siguiente». La primera lo pasa a «preparando». La segunda ejecuta `UPDATE ... WHERE estado_id = <recibido>`, no encuentra ninguna fila y lanza `InvalidOrderTransition::yaCambio()`: no se salta un paso.

**Solo hacia adelante.** `advance` recorre `SECUENCIA = ['recibido', 'preparando', 'listo', 'entregado']`; desde «entregado» lanza `InvalidOrderTransition::yaEntregado()`. **No existe un estado «cancelado»** (decisión del 2026-12-02): un error se corrige hablando con cocina, y el ticket suma todos los pedidos.

**Lo que `OrderService` no hace:** no revisa permisos HTTP ni quién puede pulsar «siguiente» en cocina (eso es de T16, con el middleware `role:personal`), ni hay rutas ni pantalla todavía.

## La pantalla de cocina (T16)

`GET /cocina` muestra una **tarjeta por pedido abierto**, del que llegó primero al último. La ven el personal y el administrador (grupo `role:personal`); un cliente recibe 403 y quien no inició sesión va al login. `KitchenController` no tiene reglas de negocio: pide los datos, llama a `OrderService` y traduce el resultado a JSON.

| Ruta | Para qué |
| --- | --- |
| `GET /cocina` | La pantalla. La primera carga ya trae los pedidos dentro de `data-config` (no arranca vacía). |
| `GET /cocina/pedidos` | La misma lista en JSON; `resources/js/kitchen.js` la pide cada 10 segundos. |
| `PATCH /pedidos/{pedido}/estado` | El botón «Pasar a: …». Llama a `OrderService::advance`. |

**Qué pedidos aparecen** (decidido por Favio el 2026-12-02): los que **no están entregados**, de reservas **de hoy** y que **no estén canceladas ni marcadas como «no se presentó»**. Una reserva `confirmada` de hoy a la que el personal ya le tomó un pedido sí cuenta. Al pasar a «entregado» la tarjeta desaparece; no hay historial en esta pantalla.

**Qué lleva cada tarjeta:** mesa, piso y zona; hora de llegada y «hace N min»; los platos con su cantidad y su nota en negrita (el cocinero no debe pasarla por alto); la etiqueta del estado; y el botón con el estado al que va a pasar (`Pasar a: Listo`). Desde **15 minutos** esperando, la tarjeta se marca con borde rojo **y** con el texto «lleva N min esperando» (no solo color).

**El caso de las dos pantallas.** `OrderService::advance` ya se protegía con un `UPDATE` condicionado, pero eso solo cubre una *copia vieja del pedido dentro de PHP*. Por HTTP, el controlador siempre carga el pedido fresco de la base: si dos pantallas ven «recibido» y las dos pulsan «siguiente», la segunda petición encontraría «preparando» y lo pasaría a «listo», saltándose un paso. Por eso el botón manda también **`desde`: el estado que la pantalla veía**. El controlador pone ese estado en la copia del pedido antes de llamar a `advance`, y el `UPDATE ... WHERE estado_id = <desde>` comprueba de forma atómica que nadie lo movió:

```php
$pedido->estado_id = EstadoPedido::where('codigo', $datos['desde'])->value('id'); // «como lo vio la pantalla»
$pedido = $this->pedidos->advance($pedido);                                     // UPDATE condicionado
```

Si el estado ya cambió, responde **422** «El estado de este pedido ya cambió (alguien más lo avanzó). Actualiza la pantalla.» y la pantalla muestra ese aviso y se refresca sola. Un pedido ya entregado también devuelve 422. Los dos casos usan 422, como pide el plan.

**El texto de los clientes se escribe como texto, nunca como HTML.** Las notas ("sin ají") las escribe un cliente. En `kitchen.js` todo se pone con `textContent`, así que una nota como `<b>hola</b>` se ve tal cual y no se interpreta (si se usara `innerHTML` se podría ejecutar código en la pantalla de cocina, un XSS). Se comprobó a mano en el navegador.

**Detalles de la pantalla:** el botón se desactiva mientras viaja la petición; una respuesta vieja se descarta con un contador de consultas; si la sesión vence (401/419) se detiene la consulta y avisa; el contador «N pedidos abiertos» se anuncia con `aria-live`. Además, `tailwind.config.js` ahora también mira `resources/js/` para generar las clases que `kitchen.js` escribe en el DOM (si no, Tailwind no las vería y la tarjeta saldría sin estilos).

**Límites conocidos:** nadie puede crear pedidos desde la web todavía (llega en T17), así que por ahora se prueban con datos creados a mano; no suena ni parpadea al llegar un pedido nuevo; `PATCH /pedidos/{id}/estado` no comprueba que la reserva siga abierta (la pantalla ya no muestra pedidos de reservas canceladas, pero una petición directa sí podría avanzarlos).

## Pedir desde la carta (T17)

Cada vez que alguien pulsa «Enviar a la cocina» se crea **una ronda nueva** de la reserva. El carrito vive en la carta pública (`/menu`); la cocina la ve en su pantalla (T16).

| Ruta | Para qué |
| --- | --- |
| `POST /reservas/{reserva}/pedidos` | Crea la ronda. Valida la forma (`StoreOrderRequest`) y llama a `OrderService::place` |
| `GET /reservas/{reserva}/pedidos` | Las rondas de esa reserva, de la primera a la última, con su estado. La ve quien hizo la reserva y el personal |

**Quién ve el carrito** (lo decide `MenuController::contextoDePedido`, pero lo que manda es `OrderService`, que lo vuelve a comprobar al enviar):

| Quién | Qué ve en la carta |
| --- | --- |
| Visitante | La carta de siempre, sin carrito |
| Cliente con su reserva **sentada** | Botones «Agregar» y el carrito, con su mesa fija |
| Cliente con reserva confirmada para hoy | Un aviso: «Podrás pedir desde aquí cuando te sienten en tu mesa» |
| Personal y administrador | El carrito con un selector de **mesa** (las reservas abiertas de hoy). Queda en «Elige la mesa» a propósito, para que no mande un pedido a la mesa equivocada |

**Respuestas del servidor** (las traduce `OrderController`; el JavaScript muestra el mensaje):

| Situación | Código |
| --- | --- |
| Ronda creada | 201, con la ronda, su estado y su total |
| Cliente sin estar sentado (`ReservationNotSeated`) o pidiendo en la reserva de otro | 403 |
| Reserva cerrada, plato no disponible o pedido mal armado (`ReservationClosed`, `DishNotAvailable`, `InvalidOrder`) | 422 con `message` |
| Forma incorrecta (sin platos, cantidad 0 o 21, nota de más de 255) | 422 con `errors` |
| Más de 20 envíos por minuto (limitador `pedidos`) | 429 |
| Sin sesión | 401 |

**El carrito** es un componente de Alpine (`resources/js/carrito.js`, se monta con `x-data="carrito(...)"`):

- Cantidad de 1 a 20 por plato y una nota opcional por plato (`maxlength` 255), igual que `OrderService`.
- Mientras viaja la petición el botón se desactiva (no se envía dos veces).
- Las rondas ya enviadas se vuelven a leer cada 10 segundos (con un contador de consultas para descartar respuestas viejas) y muestran su estado: Recibido, En preparación, Listo, Entregado. Cuando la cocina avanza el pedido, el cliente lo ve cambiar.
- Los nombres y las notas se escriben con `x-text` (texto), nunca como HTML; el contexto se entrega con `@js(...)`, que escapa el texto para que un nombre hostil no rompa la página.
- 401/419: se detiene la consulta y avisa que la sesión venció.

> El **precio** se copia a `items_pedido.precio_unitario` al crear la ronda (regla de T15): si mañana sube el plato, los pedidos de hoy no cambian. El **total** de la ronda lo calcula el servidor; el del carrito en pantalla es solo una ayuda.

**Arreglos de la revisión de código del Hito 5** (Opus, 2026-12-07):

1. **Solo se pide para reservas de hoy.** La cocina solo muestra pedidos de hoy; antes el servidor aceptaba una ronda de una reserva de ayer o de la semana que viene y nadie la veía. Ahora `OrderService` lanza `ReservationClosed::deOtroDia()` («Solo se piden platos para las reservas de hoy»). Por eso la fábrica `Reserva::factory()->sentada()` pone la fecha de hoy.
2. **El carrito del cliente usa la reserva sentada de hoy que llegó más tarde.** Si almorzó (mesa 3) y volvió a cenar (mesa 7), el carrito apuntaba a una u otra sin orden y el pedido podía ir a la mesa equivocada.
3. **No se revela el estado de reservas ajenas.** La comprobación «¿es tu reserva?» va primero: ya no se puede probar ids para averiguar qué reservas de otros están canceladas (antes daba 422 en vez de 403).
4. **Carrito**: el selector de mesa se bloquea mientras se envía, una respuesta tardía no se anota en otra mesa, una consulta vieja de rondas no pisa la ronda recién creada, y el botón del personal dice a qué mesa va («Enviar a la cocina · Mesa 5»).
5. **Un error de red no duplica la ronda.** Si el servidor guardó el pedido pero la respuesta se perdió, el carrito vuelve a leer las rondas y pide mirar «Lo que ya pediste» antes de reenviar.
6. **Accesibilidad**: el aviso del carrito se ve (y se anuncia) aunque el panel esté cerrado, «Quitar» devuelve el foco a la barra, y la pantalla de cocina conserva el foco del teclado al redibujarse cada 10 segundos.
7. **Los topes salen del servidor.** Cantidad por plato (20), largo de la nota (255) y platos por ronda (30, `OrderService::LINEAS_MAXIMAS`) llegan al carrito dentro de `$pedido['limites']`; ya no están copiados a mano en JavaScript, y con 31 platos el carrito avisa en vez de recibir un 422.

**Límites conocidos:** no se puede cancelar ni modificar una ronda ya enviada (decisión de T15: no existe el estado «cancelado»); si el personal quita un plato por falta, lo hace hablando con la cocina; el carrito se pierde si se recarga la página antes de enviar.

## Ticket y pago simulado (T19)

Al terminar de comer, el administrador abre **«Mesas de hoy»**, pulsa **«Cuenta»** en la tarjeta de la mesa sentada y llega a `GET /reservas/{reserva}/ticket`. Ahí ve el ticket (todas las rondas, cada plato con su cantidad, su precio y su importe, y el total), lo puede imprimir y, abajo, elige el método (efectivo, tarjeta o billetera) y pulsa **«Cobrar»** (`POST /reservas/{reserva}/pago`). Las dos rutas están en el grupo `role:administrador`: **solo el administrador** ve el ticket y cobra, como dice el diseño (confirmado por Renzo el 2026-12-08). El personal y el cliente reciben 403, y en «Mesas de hoy» el personal no ve los botones «Cuenta» ni «Ver ticket». Las dos reglas de la tabla de abajo (no cobrar con rondas sin entregar y cobrar S/ 0.00 a una mesa que no pidió nada) también quedaron confirmadas ese día.

**No hay tabla de tickets.** El ticket se calcula cada vez con las líneas de los pedidos. `TicketService::total()` lo suma en MySQL:

```php
ItemPedido::query()
    ->join('pedidos', 'pedidos.id', '=', 'items_pedido.pedido_id')
    ->where('pedidos.reserva_id', $reserva->id)
    ->sum(DB::raw('items_pedido.cantidad * items_pedido.precio_unitario'));
```

Usa `precio_unitario`, el precio **copiado al pedir** (T15), no el precio actual del plato: si el lomo sube de 58,50 a 70 o sale del menú, el ticket lo sigue cobrando a 58,50 y lo sigue mostrando (`withTrashed()` en `ItemPedido::plato()`). La prueba `keeps showing and charging a soft-deleted dish with its original price` lo comprueba. Devuelve un texto con dos decimales y punto (`'243.00'`), igual que guarda MySQL una columna `DECIMAL`: así no aparecen errores de coma flotante como `242.99999`.

**Cobrar (`TicketService::pay`).** Registra una fila en `pagos` por el total y pasa la reserva a `completada`. Reglas:

| Situación | Resultado |
|---|---|
| Reserva `sentada` y todas sus rondas `entregado` | Se cobra: `pagos` + reserva `completada` |
| Una ronda todavía `recibido`, `preparando` o `listo` | `OrdersStillPending`: primero se entrega desde la cocina |
| Reserva `confirmada`, `cancelada`, `no_presentado` o `completada` (ya pagada) | `ReservationNotPayable` |
| Mesa sentada que no pidió nada | Se cobra S/ 0.00 (así la reserva se cierra y no queda «sentada» para siempre) |

El monto que se cobra **no sale del formulario**: lo calcula el servidor, así nadie lo cambia desde el navegador. El formulario sí manda `total_visto`, la cifra que el administrador tenía en pantalla; `pay` la compara con el total real *después* de bloquear la reserva y, si ya no coincide (por ejemplo la cocina entregó una ronda más mientras tenía la cuenta abierta), lanza `TicketChanged` y no cobra: se vuelve al ticket con el total nuevo. El controlador traduce las tres excepciones a una redirección al ticket con el mensaje en rojo. Si la reserva ya está `completada`, el mensaje es «Esta cuenta ya se cobró» (el segundo administrador que cobra a la vez).

**Para no cobrar dos veces** se usan las mismas dos defensas que en las reservas y los pedidos:

1. Todo va en `DB::transaction` y empieza con `lockForUpdate()` sobre la fila de la reserva. `OrderService::place` bloquea la **misma** fila, así que si una ronda llega justo mientras se cobra, una de las dos espera a la otra: o la ronda entra antes (y entonces está sin entregar y no se puede cobrar) o llega después y la reserva ya está `completada` (y `place` la rechaza con 422).
2. Lo que impide cobrar dos veces con una copia vieja es la **relectura de la reserva bajo el bloqueo**: si ya está `completada`, se rechaza con `ReservationNotPayable`. El `UPDATE ... WHERE estado_id = sentada` queda como defensa extra (con la fila bloqueada nadie puede cambiar el estado entre la relectura y el `UPDATE`, así que hoy no llega a fallar). La prueba `does not charge twice even from an old copy of the reservation` comprueba la relectura.
3. La base de datos también lo exige: `pagos.reserva_id` tiene un índice único (`pagos_una_por_reserva_unique`), así ni un seeder ni una ruta futura pueden registrar dos pagos de una misma cuenta, y el reporte de ventas nunca cuenta dos veces los platos de una cuenta. Si algún día se divide la cuenta, esta regla se revisa.

**Después de pagar**, la reserva sigue con `activa = 1`: la mesa se ve **ocupada** hasta que termine el turno (la gente puede quedarse a conversar) y en «Mesas de hoy» la tarjeta dice «Pagada» con el botón «Ver ticket». Una reserva `completada` ya no admite rondas (`ReservationClosed`) y no cuenta como «pendiente» para el administrador del local (T13).

**Imprimir.** El botón llama a `window.print()`. Con la variante `print:` de Tailwind (`print:hidden`) el menú, el encabezado, los botones y el formulario no salen en el papel, y la clase `.ticket-papel` (en `app.css`, dentro de `@media print`) fuerza tinta negra sobre blanco aunque la pantalla esté en tema oscuro. El ticket avisa que el pago es simulado y no es un comprobante.

Límites: no hay propina, descuento, división de la cuenta ni anulación de un pago; los precios incluyen impuestos y el ticket no los desglosa.

## Reporte de ventas (T20)

**Qué es.** La página `GET /reportes` (solo el administrador, enlace «Reportes» en el menú) muestra, entre dos fechas: lo vendido, las cuentas cobradas, el ticket promedio, la ocupación media y tres gráficas de Chart.js (ventas por día, platos más vendidos y ocupación por día). Sin fechas abre los últimos 14 días, hoy incluido; hay atajos de 7, 14 y 30 días y «Este mes». El rango puede tener hasta 92 días y «hasta» no puede ser antes que «desde» (si no, vuelve con el error).

**De dónde salen los números (`App\Services\SalesReport`).** No hay tablas de reportes: se calcula al abrir la página.

| Método | Qué devuelve | Cómo |
|---|---|---|
| `daily($desde, $hasta)` | `[{fecha: '2026-12-03', total: '150.00'}, ...]`, un elemento por día | Suma `pagos.monto` agrupado por `DATE(fecha_pago)`. Un día sin cobros sale con `'0.00'` para que la gráfica no se salte días. |
| `topItems($limite, $desde = null, $hasta = null)` | `[{nombre: 'Lomo saltado', cantidad: 5}, ...]` | Suma `items_pedido.cantidad` por plato, **solo de cuentas pagadas** (se une con `pagos`) y, con fechas, pagadas entre esos días. Empate: por nombre. Un plato borrado sigue saliendo con su nombre. |
| `occupancy($dia)` | Un número entre 0 y 1 | Reservas de ese día `sentada` o `completada` ÷ (mesas activas × turnos activos). Sin mesas o sin turnos da 0. |
| `accounts($desde, $hasta)` | Cuántos pagos hubo | Cuenta filas de `pagos`, incluidas las de S/ 0.00. |

Ejemplo con la prueba `computes occupancy between 0 and 1`: 2 mesas activas y 2 turnos dan 4 lugares; llegaron 2 reservas (una sentada y una completada) y las confirmadas, canceladas o de otro día no cuentan, así que la ocupación es 2 ÷ 4 = `0.5`.

**Por qué las ventas salen de `pagos` y no de sumar los pedidos.** El pago guarda el monto que se cobró en T19 (el total congelado en ese momento). Una mesa sentada que todavía no paga no es una venta; por la misma razón el ranking de platos solo cuenta cuentas pagadas, así las dos gráficas hablan de lo mismo.

**Ocupación en la página.** `ReportController` llama a `occupancy` día por día, pero solo para los días que el local abre (`DiaAtencion::estaAbierto`) y que ya llegaron: un día cerrado o futuro va como `null` (la línea se corta y no baja el promedio a 0 %).

**Las gráficas (`resources/js/report-chart.js`).** El controlador arma los datos y la vista los pone en `data-reporte` (JSON); el JS solo dibuja. Importa solo las piezas de Chart.js que usa (`Chart.register(BarController, ...)`), no `chart.js/auto`. Los colores salen de las variables del tema (`--c-primary`, `--c-brass`, `--c-libre`...) con el mismo truco del mapa 3D (un elemento de muestra y `getComputedStyle`), y se redibuja al cambiar el tema. En pantallas angostas el ranking pone el puesto (1., 2., ...) en vez del nombre, que está en la lista de abajo. Cada gráfica tiene su tabla o lista con los mismos números, para quien usa lector de pantalla.

**Cómo se calcula la ocupación por día** (`SalesReport::occupancyByDay`, con 4 consultas para todo el rango): *hoy* se cuenta solo contra los turnos que ya empezaron (si no, marcaría 0 % hasta la primera hora y bajaría el promedio); un día **pasado con llegadas cuenta como abierto** aunque hoy el local ya no abra ese día de la semana (cerrar los lunes no borra los lunes con ventas); un día cerrado y sin llegadas, o futuro, o hoy antes del primer turno, no tiene dato (`null` con su `motivo`: la línea de la gráfica se corta en vez de caer a 0 %). Las llegadas se cuentan solo en mesas y turnos **activos**, los mismos que forman los lugares.

Si las fechas del reporte no son válidas (al revés, más de 92 días, texto), la página **no redirige**: muestra los últimos 14 días, el motivo en un aviso y conserva lo escrito en los campos.

Límites: la ocupación usa las mesas y turnos activos **de hoy** (si se desactiva una mesa, los días pasados se recalculan con una menos); las ventas se agrupan por la fecha del pago y la ocupación por la fecha de la reserva (un pago pasada la medianoche cae al día siguiente); no hay exportación a Excel o PDF (se puede imprimir la página); las horas son las de `America/Lima`.

## Reglas que ya están decididas (de la revisión de código)

- Borrar una cuenta que tiene reservas no se permite: se muestra un aviso (las reservas son historial de pagos y reportes).
- Categorías, mesas y turnos con datos se **desactivan**, no se borran (se aplica en T11 y T13).

## Solo reservas: el interruptor de pedidos

**Decisión de Favio (2026-12-09):** el sistema se usa para **reservar** y para **saber si el cliente llegó**; pedir del menú dentro del sistema se consideró innecesario. Para no perder el trabajo ya hecho y revisado (T15 a T20), no se borró nada: se puso un interruptor.

`config/mesaviva.php` tiene `'pedidos' => env('PEDIDOS_ACTIVOS', false)`. En el `.env` basta `PEDIDOS_ACTIVOS=true` para volver al sistema completo; en `phpunit.xml` vale `true`, así las pruebas de pedidos, cocina y ticket siguen corriendo tal cual, y las pruebas del modo «solo reservas» lo apagan con `config(['mesaviva.pedidos' => false])`.

| | Pedidos apagados (lo normal) | Pedidos prendidos |
| :--- | :--- | :--- |
| Rutas de pedidos, cocina, ticket y pago | `404` (middleware `pedidos`, `EnsureOrdersEnabled`) | funcionan |
| Carta | Solo para leer, sin carrito | Con carrito para quien puede pedir |
| Menú y panel | Sin «Cocina» ni «Pedir a la cocina»; el cliente sentado ve «Ver la carta» | Con ellos |
| Inicio | 4 pasos: reservas, cambio de planes, llegas, disfrutas | 4 pasos con rondas y ticket |
| «Mesas de hoy» | Una mesa sentada tiene **«Terminó»**; una completada dice «Visita terminada» | «Cuenta» (administrador) y «Pagada · Ver ticket» |
| Cómo termina la visita | El personal pulsa «Terminó» (`ReservationService::complete`) | El cobro del ticket (`TicketService::pay`) |
| `/reportes` | «Reporte de reservas»: reservas, llegaron, no se presentaron, asistencia y ocupación | «Reporte de ventas»: ventas, platos y ocupación |

**Cómo se cierra la visita sin cobrar.** `complete` es un `UPDATE ... WHERE estado = sentada`: una copia vieja de la reserva no la completa dos veces y una reserva que no está sentada lanza `DomainException` (el controlador lo muestra como aviso). Igual que al pagar, la reserva queda con `activa = 1`: la mesa sigue ocupada hasta que termine el turno. Con los pedidos prendidos, `PATCH /reservas/{reserva}/terminar` responde 404 para que nadie cierre una cuenta sin cobrarla.

**La asistencia** (`SalesReport::attendance`) cuenta las reservas del rango por su fecha: `llegaron` (sentadas o completadas), `no_presentado`, `canceladas` y `por_llegar` (confirmadas). La tasa es `llegaron ÷ (llegaron + no se presentaron)`; las canceladas no cuentan porque el cliente avisó y la mesa se liberó. Si nadie tenía que llegar, no hay tasa (`null`, se muestra «—»).

**Qué quedó sin tocar:** las tablas `pedidos`, `items_pedido` y `pagos`, `OrderService`, `TicketService`, la cocina y sus pruebas. Quedan dormidos, no borrados.

## Buscar a un cliente en «Mesas de hoy»

Cuando alguien llega, el personal no tiene por qué saber en qué piso ni en qué turno está su mesa: en «Mesas de hoy» hay un buscador, **«Buscar a un cliente de hoy»**. Se escribe una parte del nombre o del apellido (`ana`, `quispe`, `qui`) y aparecen **sus reservas de hoy** con la mesa, la zona, el piso, el turno y su estado, y el botón **Sentar** (o **Terminó**, si ya está sentada y los pedidos están apagados) en la misma tarjeta.

- **Qué encuentra** (`AvailabilityService::buscarReservas`): las reservas de **hoy** que están `confirmada`, `sentada` o `completada`, de un cliente cuyo nombre contiene lo escrito. No aparecen las canceladas ni las «no se presentó», ni las de otros días. Sin importar mayúsculas ni tildes (`aná` encuentra a Ana), porque la comparación de MySQL (`utf8mb4_unicode_ci`) las ignora. Ordenadas por turno y número de mesa: si Ana almuerza y cena, salen las dos.
- **Lo que se escribe se busca tal cual:** los comodines del `LIKE` (`%`, `_`) y la barra se escapan, así que `%%` no lista a todo el mundo. Hacen falta **2 letras como mínimo** (con una sola, avisa) y el texto se recorta a 60 letras; un `?buscar[]=x` raro en la dirección se ignora en vez de dar error. Lo que se escribe y el nombre del cliente salen siempre como **texto**, nunca como HTML.
- **Después de sentar o terminar, se vuelve a la misma pantalla:** los formularios mandan escondidos `buscar` y `turno_id` (componente `<x-volver-a-mesas>`) y el controlador redirige a `mesas.index` con esos dos valores (`StaffTableController::volverA`). Solo acepta un texto corto y un número, y la dirección es siempre la de esta pantalla (no hay redirección abierta). Antes, al sentar desde una tarjeta se perdía el turno elegido; ahora se conserva.
- **Quién puede:** el personal y el administrador (es la misma ruta de «Mesas de hoy», con `role:personal`); un cliente recibe 403.

Pruebas: `tests/Feature/StaffSearchTest.php` (22).

## Lista de espera para turnos llenos

Un restaurante que solo atiende con reserva pierde una venta cada vez que un turno está lleno, y las cancelaciones dejan mesas libres que nadie sabe que existen. La **lista de espera** une las dos cosas: el cliente se anota cuando no hay mesa para su grupo y, si alguien cancela, el sistema le avisa. Diseño: `docs/superpowers/specs/2026-12-12-lista-de-espera-design.md`; plan: `docs/superpowers/plans/2026-12-12-lista-de-espera.md`.

**Cómo se ve para el cliente**
- En `/reservar`, si con el grupo elegido no queda ninguna mesa libre en ese turno, aparece «No quedan mesas libres para N personas en este turno» con el botón **«Avisarme si se libera»**. Ya anotado, la página dice «Estás en la lista de espera» y deja **«Salir de la lista»**.
- En el inicio (`/dashboard`), cuando se libera una mesa, aparece **«Se liberó una mesa»** con el día, el turno, el grupo y el botón «Reservar ahora» (lleva a `/reservar?fecha=…&turno=…`, igual que «Reserva tu próxima visita»). Más abajo, «Tus esperas» lista las que siguen esperando.

**Las reglas (todas en `WaitlistService`, `app/Services/WaitlistService.php`)**

| Método | Qué hace |
| --- | --- |
| `join` | Anota al cliente. Exige que se pueda reservar ese día y turno (la misma comprobación de `ReservationService::ensureBookable`), que el cliente **no tenga ya una reserva** en ese turno, que **alguna mesa admita al grupo** (si no, `NoTableFits`: esperar no serviría nunca) y que **no haya ninguna mesa libre** (si la hay, `TableStillAvailable`: debe reservar). Que **no tenga ya su máximo de reservas pendientes** (`TooManyActiveReservations`): si no, recibiría el aviso sin poder reservar. Una sola espera viva por cliente, fecha y turno (`AlreadyOnWaitlist`); si la anterior ya estaba `avisada` (la mesa se la llevó otra persona), se cierra y la nueva queda al final de la fila |
| `leave` | Sale de la lista. Solo su dueño; es un `UPDATE` condicionado a `activa = 1` |
| `notifyOnCancellation` | Al cancelarse una reserva, avisa a **una sola persona**: la primera de la fila (por orden de llegada) a la que le **quepa** la mesa liberada (`Mesa::admite`) , que **no tenga ya reserva** en ese turno y que **no haya llegado al tope de reservas pendientes**. Si el turno ya empezó, no avisa a nadie |
| `resolveOnBooking` | Cuando el cliente reserva ese turno (por el aviso o por su cuenta), su espera pasa a `atendida` |
| `pendientesDe` | Las esperas vivas de un cliente cuyo turno todavía se puede reservar (lo que muestran `/reservar` y el inicio) |

**Estados** (tabla `lista_espera`, columna `estado` con CHECK): `esperando` → `avisada` → `atendida`; o `cancelada` si el cliente sale. `activa` vale `1` mientras la espera vive (`esperando` o `avisada`) y `NULL` al cerrarse: el índice único `lista_espera_una_viva_unique` sobre `(user_id, fecha_reserva, turno_id, activa)` es el mismo truco que ya usan las reservas.

**Por qué es así**
- **Se avisa a uno, no a todos.** Avisar a cinco personas de una sola mesa genera cuatro decepciones. Si el avisado no reacciona, la mesa sigue libre en el mapa para quien la vea.
- **No se guarda la mesa.** Gana quien reserve primero. Guardarla un rato exigiría un proceso programado y más estados.
- **El aviso es dentro del sitio**, no por correo: hoy el correo solo escribe al log y no se vería en la demostración.
- **Cancelar nunca falla por la lista.** `ReservationService::cancel` llama a `notifyOnCancellation` **después** de guardar la cancelación y, si avisar falla, solo registra el error (`report`). Resuelve `WaitlistService` con `app()` al usarlo y no en el constructor, para que `new ReservationService` de las pruebas viejas siga funcionando.
- **El cambio `esperando → avisada` es un `UPDATE` condicionado** (`WHERE estado = 'esperando'`): dos cancelaciones casi a la vez no avisan dos veces a la misma persona, y la segunda sigue con la siguiente de la fila.

**Límites conocidos**
- Una espera `avisada` no vuelve a avisar: si el cliente no alcanza la mesa, `/reservar` le dice que la tomó otra persona y le deja **volver a anotarse** (queda al final de la fila). El tarjeta «Se liberó una mesa» del inicio no comprueba si la mesa sigue libre: «Reservar ahora» lleva a `/reservar`, que sí lo dice.
- No hay tope de esperas por cliente (la restricción por fecha y turno ya limita el abuso).
- El cliente que cancela su reserva **no entra solo** en la lista del mismo turno.
- No hay pantalla de administración de la lista ni reporte de «demanda no atendida».

**Accesibilidad (2026-12-12).** En `/reservar`, el texto de la zona (`data-espera-texto`) es una región `role="status"`: al anotarse o salir, el botón pulsado se oculta y el lector de pantalla anuncia el texto nuevo; además el foco pasa a «Salir de la lista» (al anotarse) o a «Avisarme si se libera» (al salir), así quien usa teclado no se queda sin lugar. En el inicio, cada botón «Reservar ahora», «Descartar» y «Salir de la lista» lleva un `aria-label` que empieza por su texto visible y añade el día y el turno («Descartar aviso: Mañana, cena»), porque varios iguales en la página no se distinguían.

Pruebas: `tests/Feature/Models/ListaEsperaTest.php` (tabla y modelo), `WaitlistServiceTest.php`, `WaitlistNotifyTest.php`, `WaitlistHttpTest.php`, y los casos de la lista de espera en `ReservePageTest.php`, `DashboardTest.php` y `Database/EsperaDemoSeederTest.php`.

## Revisión final del backend (Hito 8): lo que cambió

Tres revisores Opus (código nuevo, seguridad y permisos, integridad y rendimiento) revisaron el backend el 2026-12-09. No hubo nada crítico. Lo que se aplicó:

**Reglas nuevas**
- **Tope de reservas pendientes por cliente** (`config('mesaviva.max_reservas_activas')`, por defecto **2**, variable `MAX_RESERVAS_ACTIVAS`). Sin él, una cuenta recién creada podía apartar unas 90 mesas (3 turnos × 30 días) y varias cuentas, todo el restaurante durante un mes. Cuentan las reservas `confirmada` de hoy en adelante; no las canceladas, sentadas, no presentadas ni pasadas. Si se pasa, `TooManyActiveReservations` (422) con un mensaje que dice el máximo. `book` bloquea la fila del cliente dentro de una transacción mientras cuenta y crea, así dos peticiones suyas a la vez no pueden pasarse del tope. Quien deba tener más a la vez cambia el valor en el `.env`. En la demostración, `ana@` ya tiene 2 (es el máximo) y `luis@` ninguna: sirven para mostrar el aviso y para mostrar cómo se reserva.
- **Solo se puede sentar una reserva de hoy** (`seat`, igual que «no se presentó»). Antes, un `PATCH` a mano sentaba una reserva de otro día y la dejaba trabada: nadie podía cancelarla ni cerrarla, aparecía en el panel del cliente y bloqueaba al administrador. Sentar antes de que empiece el turno, el mismo día, sigue permitido.

**Seguridad**
- **Registro y «olvidé mi contraseña»** tienen un límite de **6 por minuto y por dirección** (limitadores `registro` y `recuperar-clave`). Sin esto, un guion podía crear cuentas sin parar.
- **«Olvidé mi contraseña» responde igual exista o no el correo**, para que nadie averigüe quién tiene cuenta.
- **Cabeceras de seguridad** en todas las respuestas (`SecurityHeaders`): `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff` y `Referrer-Policy`. Nginx pone las mismas en el despliegue con Docker.
- **`.env.example`** avisa qué cambiar al desplegar (`APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE`).

**Cierre de visitas**
- **Cierre de días pasados** (`reservas:cerrar-dias-pasados`, ver arriba): las confirmadas de días anteriores pasan a «no se presentó» y las sentadas a «completada», así la asistencia del reporte no queda con reservas «por llegar» que ya nunca llegarán.
- **Una mesa sentada cuyo turno ya terminó** deja de aparecer como «Estás en la mesa N» en el panel del cliente (sin pedidos), y no tapa el boleto de su siguiente reserva.
- **El aviso al administrador** cuando una reserva sentada bloquea un cambio dice «pulsa “Terminó” en Mesas de hoy» (sin pedidos) en vez de «espera a que termine el servicio».
- **«Terminó» pide confirmación** (no se puede deshacer). Los enlaces de turno de los resultados conservan la búsqueda. La etiqueta «Visita terminada» tiene su estilo.

**Seeders y pruebas**
- **`MesaSeeder` solo siembra si no hay ninguna mesa** (como `MenuSeeder`): ya no vuelve a crear una mesa que el administrador borró ni duplica una que renumeró.
- **`UsuariosDemoSeeder`** va en una transacción, borra también los pagos de las cuentas de demostración (si un administrador había cobrado a Carla, ya no falla) y omite un escenario si el cliente ya tiene una reserva real en ese día y turno.
- `phpunit.xml` fuerza `PEDIDOS_ACTIVOS=true` (`force="true"`): una variable real del sistema ya no lo pisa. `AvailabilityTest` congela el reloj. `whereDate` sobre columnas `DATE` pasó a `where` (usa el índice).

**Lo que quedó como límite conocido** (no se arregló, con motivo)
- **El panel del cliente y el inicio hacen muchas consultas** (unas 80 en `/dashboard`, una por día y por turno en «Reserva tu próxima visita»). A esta escala no se nota; si crece, hay que agrupar por fecha y turno en una sola consulta.
- **«Mis reservas» no pagina** (carga todo el historial del cliente).
- **Turnos que se superponen** no se validan (ya estaba anotado).
- **Cambiar la contraseña no cierra las otras sesiones; cambiar el correo no pide la contraseña ni verifica el correo** (es el comportamiento de Breeze). Para un sitio público convendría verificar el correo.
- **Cada consulta de 10 s escribe la sesión** (`SESSION_DRIVER=database`): despreciable a esta escala.
- **La asistencia cuenta reservas en cualquier mesa o turno; la ocupación, solo en los activos.** Con una mesa desactivada las dos cifras pueden no cuadrar exactamente.
- **Si se prenden de nuevo los pedidos**, las visitas cerradas con «Terminó» aparecen como «Pagada» (sin pago) y las rondas sin entregar de esas reservas reaparecen en la cocina ese mismo día.

Pruebas: `tests/Feature/HardeningTest.php` (19) y los ajustes en `StaffSearchTest`, `DemoSeederTest` y `AvailabilityTest`.

