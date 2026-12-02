# Guía de estudio - MesaViva

Guía para **Favio y Renzo**: qué tiene el proyecto, por qué está hecho así y qué significa cada pieza. Sirve para ponerse al día y para la defensa. Se amplía al terminar cada tarea.

**Estado de la guía:** cubre T1 a T5 (configuración, base de datos, modelos, factories y pruebas). Falta T6 en adelante.

---

## 1. Arrancar el proyecto en otro equipo (Renzo)

Requisitos: PHP 8.4, Composer, Node 24, MySQL 8 y Git.

```
git clone https://github.com/Itsfavi0/mesaviva.git
cd mesaviva
composer install
npm install
copy .env.example .env
php artisan key:generate
```

Después, edita `.env` (cada quien tiene el suyo; **nunca se sube a GitHub**):

```
APP_NAME=MesaViva
APP_TIMEZONE=America/Lima
APP_LOCALE=es
DB_CONNECTION=mysql
DB_DATABASE=mesaviva
DB_USERNAME=root
DB_PASSWORD=<tu contraseña de MySQL>
```

Crea dos bases vacías en MySQL: `mesaviva` (para trabajar) y `mesaviva_testing` (para las pruebas). Luego:

```
php artisan migrate --seed     # crea las tablas y carga los datos iniciales
php artisan test               # debe pasar todo
php artisan serve              # http://localhost:8000
npm run dev                    # en otra terminal; compila CSS y JS
```

> `.env.example` ya trae MySQL, `APP_NAME=MesaViva`, zona horaria de Lima e idioma español; solo falta poner tu contraseña de MySQL en `DB_PASSWORD`.

---

## 2. Mapa del proyecto

```
mesaviva-app/
├── .env                  configuración local y secreta (no se sube)
├── config/app.php        configuración general (zona horaria, idioma)
├── database/
│   ├── migrations/       crean las TABLAS
│   ├── seeders/          cargan datos iniciales
│   └── factories/        fabrican datos falsos para pruebas
├── app/Models/           una clase PHP por tabla
├── tests/                pruebas automáticas
└── docs/                 diseño, plan y esta guía
```

Todavía no hay rutas, controladores ni vistas propias: empiezan con T6 y T9.

---

## 3. Configuración (T1)

| Pieza | Para qué sirve |
| --- | --- |
| `.env` | Valores que cambian por equipo o son secretos (base de datos, contraseña). Se sube `.env.example` como plantilla sin secretos. |
| `config/app.php` | Lee del `.env` con `env('APP_TIMEZONE', 'America/Lima')`: «usa el `.env` y, si no hay nada, este valor por defecto». |
| `phpunit.xml` | Configura las pruebas. Usan `mesaviva_testing` para **no tocar los datos reales**. |
| Breeze | Paquete que trae login, registro y recuperar contraseña ya hechos (con Blade, Tailwind y Alpine). |
| Pest | Herramienta para escribir pruebas con sintaxis legible: `it('hace algo', ...)`. |

---

## 4. Migraciones (T3 y T4): crear la estructura

Una migración es un archivo PHP que describe un cambio en la base de datos. Es mejor que un `.sql` suelto porque:

- Cada cambio queda **versionado en Git**, igual que el código.
- Cualquiera (Renzo, el profesor) recrea la base idéntica con un comando.
- Cada migración sabe **deshacerse**.

Tiene dos funciones:

```php
public function up(): void     // lo que hace al aplicarse (crear la tabla)
public function down(): void   // cómo se deshace (borrarla)
```

Dentro de `up()`: `Schema::create('turnos', function (Blueprint $table) { ... })`. El `$table` es el «pincel» con el que se declaran las columnas:

| Código | Qué hace |
| --- | --- |
| `$table->id()` | Columna `id`, número que crece solo, clave primaria |
| `$table->string('nombre', 60)` | Texto de hasta 60 caracteres |
| `->unique()` | MySQL no permite repetir ese valor |
| `->nullable()` | La columna puede quedar vacía (`NULL`) |
| `->default(true)` | Valor por defecto |
| `$table->time('hora_inicio')` | Una hora (19:00:00) |
| `$table->decimal('precio', 8, 2)` | Número con 2 decimales, hasta 999999.99 |
| `$table->timestamps()` | Crea `created_at` y `updated_at`; Laravel los llena solo |
| `$table->softDeletes()` | Crea `deleted_at` para el borrado lógico |
| `$table->foreignId('mesa_id')->constrained('mesas')` | Columna `mesa_id` **más** una regla: solo acepta ids que existan en `mesas` |
| `$table->unique([...])` | La **combinación** de columnas no puede repetirse |
| `DB::statement('... CHECK (...)')` | SQL directo para reglas que Laravel no trae, como «capacidad entre 1 y 8» |

**¿Por qué tantas restricciones en la base y no solo en PHP?** El código puede tener un error, o alguien puede insertar datos por otro camino. La base de datos es la última barrera y no se salta.

**El orden importa.** Por eso los nombres llevan fecha y número (`2026_12_01_210009_...`): `reservas` se crea **después** de `mesas`, porque apunta a ella.

### La regla de «sin choques» (la más importante del proyecto)

Dos personas no pueden tener la misma mesa, el mismo día y el mismo turno. La garantiza un índice único:

```
unique (mesa_id, fecha_reserva, turno_id, activa)
```

- Mientras la reserva está viva, `activa = 1`: una segunda con la misma combinación se rechaza.
- Al cancelar, `activa` pasa a `NULL`. MySQL permite varios `NULL` en un índice único, así que la mesa **vuelve a quedar libre** y el historial se conserva.
- `CHECK (activa IS NULL OR activa = 1)` impide valores raros como `0` o `2`.

Esto se prueba en `tests/Feature/Database/ReservationUniquenessTest.php`.

---

## 5. Seeders (T3): datos iniciales

Son los datos que el sistema necesita para funcionar (roles, estados, métodos de pago, turnos). Se cargan con `php artisan db:seed`. Están hechos para **poder correrse varias veces sin duplicar**:

- `upsert(filas, ['codigo'], ['etiqueta'])`: si ya existe esa fila (por `codigo`), actualiza la etiqueta; si no, la crea.
- `insertOrIgnore`: inserta y, si ya está, lo ignora.
- `updateOrInsert`: busca por una condición, actualiza si existe e inserta si no.

`DatabaseSeeder` es el director: su `run()` llama a los 8 seeders. `php artisan migrate:fresh --seed` borra todo, recrea las tablas y los ejecuta.

Los turnos (19:00, 20:30, 22:00) y los 7 días abiertos son **provisionales** hasta que Renzo entregue R1.

---

## 6. Modelos (T5): cada tabla como una clase

El modelo es el «traductor» entre una fila de la tabla y un objeto PHP.

```php
#[Table(name: 'reservas')]                       // qué tabla usa
#[Fillable(['user_id', 'mesa_id', ...])]         // columnas que se pueden llenar en bloque
class Reserva extends Model
```

- **`casts()`**: convierte el tipo al leer (texto → fecha, texto → número).
- **Relaciones**: funciones que dicen cómo se enlaza un modelo con otro. `belongsTo` (una reserva pertenece a una mesa), `hasMany` (una mesa tiene muchas reservas), `belongsToMany` (platos y alérgenos, por la tabla intermedia `plato_alergeno`). Se usan sin paréntesis: `$reserva->mesa`.
- **`SoftDeletes`** (en `Plato`): borrar solo pone `deleted_at`; la fila sigue, para que los tickets viejos muestren el plato.
- **`withTrashed()`**: hace que una relación incluya esos platos «borrados».

**Por qué nombres en español:** decisión de Favio (2026-12-01). Tablas, columnas, modelos y códigos guardados van en español; se quedan en inglés las tablas de Laravel (`users`, `sessions`...), `created_at`/`updated_at`/`deleted_at`, los servicios, las excepciones y los títulos de pruebas.

---

## 7. Factories (T5): datos falsos para pruebas

- `definition()`: los valores por defecto de una fila. `fake()->...` genera nombres y números creíbles.
- `'mesa_id' => Mesa::factory()`: «si no me das una mesa, fabrica una».
- `state(...)` / estados con nombre: variantes como `->sentada()` o `->cancelada()`.
- `firstOrCreate`: busca el estado y, si no existe, lo crea.

---

## 8. Pruebas con Pest

```php
beforeEach(function () { $this->seed(); });      // antes de CADA prueba: cargar los seeders

it('rejects a second active reservation ...', function () {
    crearReserva();
    expect(fn () => crearReserva())->toThrow(QueryException::class);
});
```

- `it('...', función)`: define una prueba.
- `expect(valor)->toBe(...)`: afirma algo; `toBe`, `toHaveCount`, `toBeNull`, `toThrow` son los verbos.
- `RefreshDatabase`: deja `mesaviva_testing` limpia entre pruebas.
- **Ciclo rojo → verde:** primero la prueba falla (todavía no existe lo que prueba), luego se implementa y pasa. Si nunca la viste fallar, no sabes si sirve.

---

## 8b. Roles y permisos (T6)

- **Middleware** = filtro que corre *antes* de la ruta. `EnsureRole` mira el rol del usuario y, si no corresponde, responde **403** (prohibido). Se registra con el alias `role` en `bootstrap/app.php` y se usa así: `Route::middleware(['auth', 'role:personal'])`.
- El **administrador** pasa siempre; `personal` entra a `/cocina`; `cliente` solo a lo suyo.
- El registro asigna el rol `cliente` con `$user->rol()->associate(...)`.
- **Por qué `rol_id` no está en `#[Fillable]`:** `Fillable` es la lista de columnas que se pueden llenar «en bloque» con datos de un formulario. Si `rol_id` estuviera ahí, un cliente podría enviar `rol_id=3` y volverse administrador. Así, el rol solo lo asigna el código del servidor (hay una prueba que lo comprueba).
- **Por qué `users.rol_id` es obligatorio** (migración `210018`): ningún usuario puede existir sin rol; la factory de usuarios crea `cliente` por defecto.
- Las rutas `/admin/menu` y `/cocina` son provisionales; las pantallas reales llegan en T11 y T16.

---

## 8c. El servicio de reservas (T7)

**¿Qué es un servicio?** Una clase que concentra las *reglas de negocio* («¿se puede reservar esto?»). Los controladores (T9) solo reciben la petición y llaman al servicio; así las reglas viven en un solo lugar y se prueban sin pantallas.

`app/Services/ReservationService.php` tiene cuatro métodos:

| Método | Qué hace |
| --- | --- |
| `book(...)` | Valida ventana de fechas, día abierto y personas; crea la reserva `confirmada` con `activa = 1` |
| `cancel(...)` | Solo el dueño o un administrador; con 2 horas de margen (el administrador sin margen); deja `activa = null` |
| `seat(...)` | Pasa a `sentada` y guarda `hora_llegada` |
| `markNoShow(...)` | Pasa a `no_presentado` y deja `activa = null` |

**Excepciones propias** (`app/Exceptions/Reservation/`): en vez de devolver `false`, cada regla rota lanza una excepción con nombre y un mensaje en español: `TableAlreadyBooked`, `InvalidPartySize`, `RestaurantClosed`, `OutsideBookingWindow`, `CancellationTooLate`. Así el controlador puede mostrar el mensaje exacto.

**Cosas que conviene entender (y que se preguntan en la defensa):**

1. **La base decide el choque, no PHP.** `book` *intenta* insertar; si el índice único rechaza, lo traducimos a `TableAlreadyBooked`. Comprobar antes con un `if` no bastaría: dos personas podrían reservar a la vez y las dos pasarían el `if`.
2. **Solo se traduce el error 1062 de nuestro índice** (`reservas_sin_choques_unique`). Cualquier otro error de la base (clave foránea, `CHECK`) se relanza para no disfrazarlo de «mesa ocupada». Hay una prueba que lo comprueba.
3. **Un solo `UPDATE` al cambiar de estado.** `estado_id` y `activa` cambian juntos; si fueran dos pasos, una caída entre ambos dejaría una reserva «cancelada» bloqueando la mesa.
4. **El tiempo en las pruebas:** `$this->travelTo(...)` «viaja» a otra fecha y hora, y así se prueban reglas como «2 horas antes» sin esperar.
5. **Mensaje por defecto de una excepción:** se define como valor por defecto del constructor (`string $message = '...'`). Con `protected $message` y `new Excepcion(previous: $e)` el mensaje salía vacío; lo detectó una prueba.

---

## 9. Flujo de trabajo del equipo

1. Se toma **una tarjeta de Trello** (T1 a T24 son del plan; R1 a R4 son de Renzo).
2. Se mueve a **En curso**; se escribe la prueba, se ve fallar, se implementa, se ve pasar.
3. Un **commit** con el mensaje de la tarjeta; `git push`.
4. La tarjeta pasa a **En revisión**; quien revisa la pasa a **Hecho**.
5. Se marcan los pasos de la lista «Pasos» de la tarjeta.

---

## 10. Comandos para explorar sin romper nada

```
php artisan migrate:status          # migraciones y si ya se aplicaron
php artisan model:show Reserva      # columnas, relaciones y casts de un modelo
php artisan test                    # todas las pruebas
php artisan test --filter=Seeders   # solo un grupo
php artisan route:list              # rutas (cuando existan)
```

`model:show Reserva` muestra casi todo el punto 6 en una sola pantalla.

---

## 11. Glosario rápido

| Término | Significado |
| --- | --- |
| Migración | Archivo que crea o cambia tablas de forma versionada |
| Seeder | Archivo que carga datos iniciales |
| Factory | Fábrica de datos falsos para pruebas |
| Modelo | Clase PHP que representa una tabla |
| Relación | Enlace entre modelos (`belongsTo`, `hasMany`...) |
| Clave foránea (FK) | Columna que apunta al `id` de otra tabla |
| Índice único | Regla de la base: ese valor o combinación no se repite |
| `CHECK` | Regla de la base sobre los valores permitidos de una columna |
| `NULL` | «Sin valor» |
| Soft delete | Borrado lógico: se marca, no se elimina |
| Idempotente | Se puede ejecutar varias veces con el mismo resultado |
| Middleware | Filtro que se ejecuta antes de una ruta (T6: controla roles) |
