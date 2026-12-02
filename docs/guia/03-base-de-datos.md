# 3. Base de datos

La base de datos es MySQL 8. Hay dos: `mesaviva` (para trabajar) y `mesaviva_testing` (solo para las pruebas, que la borran y recrean sin avisar).

## Las 17 tablas del negocio

| Grupo | Tablas |
| --- | --- |
| Usuarios | `users` (con `rol_id` y `telefono`), `roles` |
| Local | `zonas`, `mesas`, `turnos`, `dias_atencion` |
| Reservas | `reservas`, `estados_reserva` |
| Menú | `categorias`, `platos`, `alergenos`, `plato_alergeno` (tabla intermedia) |
| Pedidos | `pedidos`, `estados_pedido`, `items_pedido` |
| Pagos | `pagos`, `metodos_pago` |

Laravel crea además sus propias tablas (`sessions`, `cache`, `jobs`, `password_reset_tokens`...) y esas se quedan con nombres en inglés.

Patrón que se repite: una **tabla de apoyo** (`roles`, `estados_reserva`, `metodos_pago`...) guarda los valores posibles con un `codigo` (`confirmada`, `efectivo`) y una `etiqueta` para mostrar. Las demás tablas apuntan a ellas con una clave foránea.

## Migraciones: crear la estructura

Una migración es un archivo PHP que describe **un cambio** en la base. Es mejor que un `.sql` suelto porque:

- Cada cambio queda **versionado en Git**, igual que el código.
- Cualquiera (Renzo, el profesor) recrea la base idéntica con un comando.
- Cada migración sabe **deshacerse**.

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

**El orden importa.** Por eso los nombres llevan fecha y número (`2026_12_01_210009_...`): `reservas` se crea **después** de `mesas`, porque apunta a ella.

**Una migración ya aplicada no se edita:** se crea otra nueva. Ejemplo real: `users.rol_id` nació opcional (`210017`) y una migración posterior (`210018`) lo volvió obligatorio.

### ¿Por qué tantas restricciones en la base y no solo en PHP?

El código puede tener un error, o alguien puede insertar datos por otro camino. La base de datos es la última barrera y no se salta. Las que usamos:

- **Clave foránea** (`constrained`): no se puede reservar una mesa que no existe.
- **`CHECK`**: capacidad de mesa 1 a 8, personas 1 a 8, cantidad ≥ 1, precio ≥ 0, día de la semana 0 a 6.
- **Índice único**: ver abajo.
- **Cascada o restricción** al borrar: al borrar un pedido se borran sus ítems (`cascade`); pero no se puede borrar un plato que ya está en un pedido ni un usuario que tiene reservas.

### La regla de «sin choques» (la más importante del proyecto)

Dos personas no pueden tener la misma mesa, el mismo día y el mismo turno. La garantiza un índice único:

```
unique (mesa_id, fecha_reserva, turno_id, activa)
```

- Mientras la reserva está viva, `activa = 1`: una segunda con la misma combinación se rechaza.
- Al cancelar, `activa` pasa a `NULL`. MySQL permite varios `NULL` en un índice único, así que la mesa **vuelve a quedar libre** y el historial se conserva.
- `CHECK (activa IS NULL OR activa = 1)` impide valores raros como `0` o `2`.

Se prueba en `tests/Feature/Database/ReservationUniquenessTest.php`.

## Seeders: datos iniciales

Son los datos que el sistema necesita para funcionar (roles, estados, métodos de pago, turnos). Se cargan con `php artisan db:seed`. Están hechos para **poder correrse varias veces sin duplicar** (se dice *idempotentes*):

- `upsert(filas, ['codigo'], ['etiqueta'])`: si ya existe esa fila (por `codigo`), actualiza la etiqueta; si no, la crea.
- `insertOrIgnore`: inserta y, si ya está, lo ignora.
- `updateOrInsert`: busca por una condición, actualiza si existe e inserta si no.

`DatabaseSeeder` es el director: su `run()` llama a los 8 seeders. `php artisan migrate:fresh --seed` borra todo, recrea las tablas y los ejecuta.

Los turnos (19:00, 20:30, 22:00) y los 7 días abiertos son **provisionales** hasta que Renzo entregue R1.

## Modelos: cada tabla como una clase

El modelo es el «traductor» entre una fila de la tabla y un objeto PHP (ORM: *Eloquent* en Laravel).

```php
#[Table(name: 'reservas')]                       // qué tabla usa
#[Fillable(['user_id', 'mesa_id', ...])]         // columnas que se pueden llenar en bloque
class Reserva extends Model
```

- **`casts()`**: convierte el tipo al leer (texto → fecha, texto → número).
- **Relaciones**: funciones que dicen cómo se enlaza un modelo con otro. `belongsTo` (una reserva pertenece a una mesa), `hasMany` (una mesa tiene muchas reservas), `belongsToMany` (platos y alérgenos, por la tabla intermedia `plato_alergeno`). Se usan sin paréntesis: `$reserva->mesa`.
- **`SoftDeletes`** (en `Plato`): borrar solo pone `deleted_at`; la fila sigue, para que los tickets viejos muestren el plato.
- **`withTrashed()`**: hace que una relación incluya esos platos «borrados».
- **`Fillable`**: lista de columnas que se pueden llenar «en bloque» con datos de un formulario. Lo que **no** esté ahí se ignora, y eso protege. Por eso `rol_id` no está en `User` (ver `04-reglas-del-negocio.md`).

Ejemplo de uso: `$reserva->mesa->zona->nombre` recorre reserva → mesa → zona sin escribir ningún SQL.

## Factories: datos falsos para pruebas

- `definition()`: los valores por defecto de una fila. `fake()->...` genera nombres y números creíbles (en español de Perú, `es_PE`).
- `'mesa_id' => Mesa::factory()`: «si no me das una mesa, fabrica una».
- **Estados con nombre**: variantes como `Reserva::factory()->sentada()` o `User::factory()->administrador()`.
- `firstOrCreate`: busca el estado o rol y, si no existe, lo crea.

## Comandos para explorar

```
php artisan migrate:status          # migraciones y si ya se aplicaron
php artisan model:show Reserva      # columnas, relaciones y casts de un modelo
php artisan migrate:fresh --seed    # CUIDADO: borra y recrea la base de trabajo
```
