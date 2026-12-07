# 5. Pruebas con Pest

Una prueba automática es código que ejecuta otra parte del código y comprueba el resultado. Sirve para saber, en segundos, si un cambio rompió algo.

```
php artisan test                                    # todas
php artisan test --filter=Seeders                   # solo las que coinciden con el nombre
php artisan test tests/Feature/RolesTest.php        # un archivo
```

## Cómo se ve una prueba

```php
beforeEach(function () { $this->seed(); });      // antes de CADA prueba: cargar los seeders

it('rejects a second active reservation ...', function () {
    crearReserva();
    expect(fn () => crearReserva())->toThrow(QueryException::class);
});
```

- `it('...', función)`: define una prueba (`test('...')` es lo mismo).
- `expect(valor)->toBe(...)`: afirma algo; `toBe`, `toHaveCount`, `toBeNull`, `toThrow`, `toBeTrue` son los «verbos».
- `beforeEach`: preparación que se repite antes de cada prueba.
- `RefreshDatabase` (activo en `tests/Pest.php` para `Feature`): recrea `mesaviva_testing` con las migraciones al empezar y luego **deshace** cada prueba (con una transacción), así cada una empieza de cero y es rápida.
- **Feature vs Unit:** `Feature` usa la base y las rutas; `Unit` es para piezas aisladas sin base. Casi todo lo nuestro va en `Feature`.

## El ciclo rojo → verde

1. Escribir la prueba **primero** y verla **fallar** (rojo). Así sabes que la prueba sirve: si nunca falla, no sabes si comprueba algo.
2. Implementar lo mínimo para que pase (verde).
3. Correr **toda** la suite para ver que no se rompió nada más.
4. Commit.

Ejemplo real: `RolesTest` falló primero con `404` (las rutas no existían) y pasó después de crear el middleware y las rutas.

## Técnicas útiles que ya usamos

- **`travelTo(fecha)`**: «viaja» a otra fecha y hora para probar reglas de tiempo (como «cancelar 2 horas antes») sin esperar.
- **Factories con estados**: `User::factory()->administrador()->create()` crea un usuario con ese rol.
- **`actingAs($usuario)`**: simula que ese usuario inició sesión.
- **`assertForbidden()`, `assertRedirect(...)`, `assertOk()`**: comprueban la respuesta HTTP (403, 302, 200).
- **`getJson(...)` y `assertJsonValidationErrors('campo')`**: piden una ruta como lo haría JavaScript y comprueban que el 422 nombre el campo con error. Sin sesión, `getJson` recibe **401** (con `get` normal sería una redirección al login).
- **`postJson`, `deleteJson` y los `assert...`**: `assertCreated` (201), `assertConflict` (409), `assertUnprocessable` (422), `assertForbidden` (403), `assertTooManyRequests` (429). Para JSON se puede mirar un campo con `assertJsonPath('estado', 'confirmada')`.
- **Probar el límite de peticiones:** repetir la petición 10 veces y comprobar que la 11.ª da 429. Las peticiones fallidas también cuentan.
- **`assertSeeInOrder([...])`** comprueba que varios textos aparecen en ese orden en la página; sirve para ver que «Piso 1» sale antes que «Mesa 1» y «Piso 2» después.
- **`assertSee` / `assertDontSee`** miran el HTML de la respuesta. `assertDontSee('No se presentó')` comprueba que un botón no se ofrece.
- **`patch(...)` y `patchJson(...)`:** igual que `post`, pero con el método PATCH. Con el segundo se comprueba la respuesta JSON y con el primero la redirección.
- **Probar una carrera sin concurrencia real («copia vieja»):** se carga la misma fila en dos variables, se cambia una y se actúa con la otra. Si el código no protege, escribe encima del cambio más nuevo. Es más estable que lanzar dos peticiones a la vez.
- **Datos de la prueba, no del seeder:** las pruebas del reloj crean sus propios turnos con horas fijas (`Turno::factory()->create(['hora_inicio' => '19:00:00', ...])`). Si usaran los turnos que siembra `TurnoSeeder`, se romperían cuando Renzo entregue los definitivos (R1).
- **Contador en vez de azar en una factory:** `MesaFactory` numera las mesas con un contador (`private static int $siguienteNumero = 1000`). Con números al azar, una prueba que fija «mesa 31» fallaba una de cada 5.000 corridas: las pruebas que fallan solas de vez en cuando son de las peores.
- **Probar una migración:** `(require database_path('migrations/archivo.php'))->up();` ejecuta una migración dentro de una prueba (las migraciones son clases anónimas).
- **Contar las consultas a la base (detectar el problema «N+1»):** `DB::enableQueryLog()`, pedir la página y `count(DB::getQueryLog())`. Si crece con el número de filas, falta un `with(...)`. La prueba crea 12 platos y exige pocas consultas.
- **`assertSee('...', false)`:** por defecto `assertSee` escapa el texto (convierte `"` en `&quot;`); con `false` busca el HTML tal cual, por ejemplo `alt="Foto de Lomo saltado"`.
- **`assertSeeInOrder([...])`** también sirve para el orden de las categorías y los platos de la carta.
- **Probar con cada rol de una vez:** un `foreach` sobre `[User::factory()->cliente(), ...->personal(), ...->administrador()]` repite la misma comprobación para los tres.
- **Probar que un dato no rompe el JavaScript de la página:** se crea un registro con un nombre malicioso (`Pisco sour d'Autor`, `x');alert(1);('`), se pide la página y se busca el atributo con una expresión regular (`preg_match_all('/onsubmit="return confirm\((.*?)\)"/s', ...)`) para comprobar que el apóstrofo viaja escapado. Es una prueba de seguridad escrita como cualquier otra.
- **`assertSessionHasErrorsIn('bolsa', 'campo')`** comprueba los errores de una «bolsa» con nombre (`validateWithBag`); `assertSessionDoesntHaveErrors('campo')` comprueba que el formulario de al lado quedó limpio.
- **Pruebas que no dependen de los seeders:** una prueba débil buscaba «19:00», que ya siembra `TurnoSeeder`, así que habría pasado aunque el turno de la prueba no saliera en la lista. Se arregló con un turno de nombre y horas que ningún seeder usa («Turno de prueba», 17:10).
- **Probar que volver a sembrar no pisa nada:** se cambia un dato a mano, se corre el seeder otra vez y se comprueba que el cambio sigue ahí y que no se crearon duplicados.
- **Probar subidas de archivos sin ensuciar el disco:** `Storage::fake('menu')` reemplaza el disco `menu` por una carpeta temporal y `UploadedFile::fake()->image('lomo.jpg', 1200, 800)` crea una imagen falsa. Después, `Storage::disk('menu')->assertExists(...)` comprueba que se guardó.
- **`assertSessionHasErrors('campo')`** comprueba que la validación de un formulario HTML falló en ese campo (para JSON se usa `assertJsonValidationErrors`). `assertSessionDoesntHaveErrors()` comprueba lo contrario.
- **Mirar el texto de un error de validación:** `assertSessionHasErrors('activa')` solo comprueba que hay un error en ese campo. Si pasas `['activa' => 'texto']`, el mensaje debe ser **idéntico**. Para comprobar solo un fragmento: `expect(session('errors')->first('activa'))->toContain('1 reserva pendiente')`.
- **Probar el mismo cambio en tres situaciones:** una prueba puede mostrar que algo se bloquea, se cancelan las reservas y entonces se permite (`Reserva::query()->update(['activa' => null])` las «cancela» de golpe), y que las reservas pasadas no cuentan.
- **Las reglas se prueban también de punta a punta:** cerrar un día desde el panel y comprobar que `ReservationService::book` lanza `RestaurantClosed` demuestra que las dos mitades están conectadas.
- **`assertSoftDeleted($modelo)`** comprueba que la fila sigue en la tabla pero con `deleted_at`.
- **Un seeder con datos propios cambia las demás pruebas:** al agregar `MenuSeeder` al `DatabaseSeeder`, `$this->seed()` empezó a cargar los platos del menú y algunas pruebas esperaban un menú vacío. Las pruebas del menú siembran solo lo que necesitan (`$this->seed(AlergenoSeeder::class)`).
- **Probar lo que se le entrega a JavaScript:** la página mete su configuración en `data-config="..."` (JSON). La prueba la saca con `preg_match`, la decodifica (`html_entity_decode` + `json_decode`) y comprueba el contenido: turnos activos, días abiertos, fechas. Así se prueba el servidor sin abrir un navegador.
- **`config(['salon.ancho' => 30])` dentro de una prueba** cambia la configuración solo durante esa prueba; sirve para demostrar que un valor sale del archivo y no está escrito a mano.
- **Probar el borde de un límite:** `26` se acepta y `26.01` se rechaza (el salón mide 26 m). Probar justo en el borde y justo después atrapa los errores de «menor» contra «menor o igual».
- **Lo que no se prueba con Pest se mira a mano:** el dibujo del plano es JavaScript y no tiene prueba automática. Se verificó en el navegador (dibujo, elegir mesa, reservar, errores) y se anotó qué se vio.
- **Probar «todo o nada»:** se pide una lista con un plato válido y otro no disponible, se espera la excepción y se comprueba que `Pedido::count()` y `ItemPedido::count()` siguen en 0. Si la transacción faltara, quedaría el pedido a medias.
- **Probar el precio copiado:** se pide, se cambia el precio del plato (`$plato->update(['precio' => 70])`) y se pide otra vez; la primera línea sigue en `'58.50'` y la segunda en `'70.00'`. Los `decimal` llegan como texto con dos decimales.
- **Probar una tabla de permisos con bucles:** quién pide en qué estado de reserva (cliente, personal, administrador contra confirmada, sentada, cancelada, no se presentó, completada) se escribe con dos `foreach` y una sola afirmación, en vez de repetir quince pruebas.
- **`toThrow(Clase::class, 'fragmento')`** comprueba la clase **y** que el mensaje contenga ese texto, así la prueba distingue «ya entregado» de «ya cambió», que son la misma excepción con distinto motivo.
- **Probar el borde de un rango:** `0`, `-1` y `21` se rechazan y `20` se acepta; un mensaje con «1 y 20» confirma que el texto sale de las constantes.
- **Pruebas que no necesitan un navegador:** `OrderService` se prueba con `new OrderService` y sin rutas; las pantallas llegan en T16 y T17.
- **Probar la «pantalla vieja» por HTTP:** se hace un `PATCH` con `desde: recibido` (funciona) y otro igual (devuelve 422 y el pedido sigue en «preparando»). Así se reproduce con dos peticiones lo que ocurre con dos pantallas, sin navegador.
- **Probar el orden de una lista:** se crean los pedidos en desorden (hace 2, 30 y 10 minutos) y se comprueba con `assertJsonPath('0.id', ...)` quién queda primero. Cuidado con confundirse: el más antiguo va primero.
- **Mirar los datos de la vista en vez del HTML:** `$respuesta->viewData('configuracion')` devuelve lo que el controlador le pasó a la vista. Sirve cuando el HTML esconde el dato (el JSON de `data-config` lleva las tildes escapadas y `assertSee('clásico')` no lo encontraría).
- **Probar permisos de tres rutas a la vez:** una prueba recorre la pantalla, el JSON y el `PATCH` con un cliente (403) y con un visitante (redirección o 401 si pide JSON).
- **Escribir un script para `tinker`:** para crear datos de prueba en la base local se guarda un archivo `.php` y se incluye con `php artisan tinker --execute="include '...';"`; evita problemas de comillas en la terminal.
- **Datasets con `->with([...])`**: ejecutan la misma prueba con varios datos (`'mesa de 4' => [4, 3]`) y cada caso aparece por separado, con nombre, en el resultado.
- **Mensaje en una expectativa:** `expect(...)->toBeTrue('mensaje')` muestra ese texto si falla, útil en bucles.
- **Ayudantes dentro de `beforeEach`**: se guardan como funciones en `$this` (`$this->mesa = fn (...) => ...`) y se llaman `($this->mesa)(1)`. Así no se declaran funciones globales que puedan chocar con otro archivo de pruebas.
- **Comprobar el error esperado**: `toThrow(Clase::class, 'texto del mensaje')`.

## Dónde están

| Archivo | Qué prueba |
| --- | --- |
| `tests/Feature/Auth/*` | Login, registro y contraseñas (de Breeze) |
| `tests/Feature/Database/SeedersTest.php` | Que los seeders cargan lo esperado y son repetibles |
| `tests/Feature/Database/ReservationUniquenessTest.php` | Índice único y `CHECK` de la base |
| `tests/Feature/Database/MesaPisoTest.php` | Piso 1 o 2, forma rectangular y el reemplazo de zonas del `ZonaSeeder` |
| `tests/Feature/Models/RelationshipsTest.php` | Relaciones entre modelos |
| `tests/Feature/Models/MesaCapacityTest.php` | Cuántas personas admite cada mesa (capacidad menos 1 a capacidad) |
| `tests/Feature/RolesTest.php` | Permisos por rol |
| `tests/Feature/ReservationServiceTest.php` | Reglas de reserva |
| `tests/Feature/AvailabilityTest.php` | Estado de cada mesa y el JSON del mapa |
| `tests/Feature/ReservationHttpTest.php` | Reservar y cancelar por HTTP, permisos, límite de peticiones y «Mis reservas» |
| `tests/Feature/MenuPageTest.php` | La carta pública: platos disponibles, filtro de alérgenos, categorías vacías y número de consultas |
| `tests/Feature/Admin/LocalSetupTest.php` | Crear y editar mesas, turnos y días, y las reglas que bloquean un cambio con reservas pendientes |
| `tests/Feature/UserRoleTest.php` | `tieneRol()` y `esAdministrador()` |
| `tests/Feature/Admin/PlatoTest.php` | Crear, editar y quitar platos, categorías, fotos, alérgenos y permisos del administrador |
| `tests/Feature/Database/MenuSeederTest.php` | El menú de demostración (30 platos, una foto cada uno) y que sus fotos sean WebP reales |
| `tests/Feature/Database/UsuariosDemoSeederTest.php` | Las cuentas de demostración: un rol por cuenta, que se pueda repetir sin duplicar, los escenarios de Ana, Carla, Bruno y Luis, que las fechas se renueven cada día, que respete reservas ajenas y mesas ocupadas, que se niegue en producción y que cada cuenta pueda iniciar sesión |
| `tests/Feature/OrderHttpTest.php` | Pedir por HTTP: crear una ronda (201 y total), numerar rondas, que llegue a la cocina, 403 sin estar sentado o en la reserva de otro, personal y administrador, 422 por reserva cerrada o plato agotado, validación de la forma, límite por minuto y listar rondas |
| `tests/Feature/MenuOrderingTest.php` | La carta con carrito: quién lo ve (cliente sentado, personal), el aviso para quien aún no está sentado y que un nombre hostil no rompe la página |
| `tests/Feature/HomeTest.php` | El inicio: «Esta noche» con el conteo real por turno, turnos que ya terminaron, días cerrados, enlaces con fecha y turno, la carta con fotos y el plano con el estado de las mesas |
| `tests/Unit/SalonConfigTest.php` | Que la decoración de `config/salon.php` (ventanas, puerta, barra, muebles...) quede dentro del salón |
| `tests/Unit/GeometriaMesaTest.php` | Una silla por persona y dónde van (redondas y rectangulares) |
| `tests/Feature/ReservePageTest.php` | La página de reservar: la ficha que recibe JavaScript (turnos, días abiertos, ventana de fechas) y el archivo `config/salon.php` |
| `tests/Feature/DashboardTest.php` | El panel de inicio por rol: saludo, el boleto de la próxima reserva (cuenta atrás, sentada), las reservas siguientes, las visitas, los platos sugeridos (4, cambian por día), «Esta noche», los horarios y reglas, y los accesos de personal y administrador |
| `tests/Feature/KitchenTest.php` | La pantalla de cocina: lista abierta por orden de llegada, avanzar el estado, 422 con pantalla vieja, permisos y enlace del menú |
| `tests/Feature/OrderServiceTest.php` | Pedir (precio copiado, quién puede, validaciones, todo o nada) y avanzar el estado sin saltos ni retrocesos |
| `tests/Feature/StaffTablesTest.php` | Mesas de hoy, turno por defecto, sentar, no presentado y permisos del personal |
| `tests/Feature/ProfileTest.php` | Perfil y eliminar cuenta |

## Detalle técnico: las pruebas no tocan tus datos

`phpunit.xml` apunta a la base `mesaviva_testing`. Aunque `RefreshDatabase` borra y recrea las tablas de esa base, tu base de trabajo `mesaviva` no se toca.
