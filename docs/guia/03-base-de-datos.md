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

### Cambiar una tabla que ya existe: el caso del piso

El local resultó tener **dos pisos** y mesas **rectangulares**. En vez de editar `create_mesas_table` (que ya se había aplicado en las bases de todos), se creó una migración nueva: `2026_12_02_120000_add_piso_y_forma_rectangular_to_mesas_table`. Así cada base, la tuya y la de Renzo, solo corre la migración que le falta.

```php
Schema::table('mesas', function (Blueprint $table) {          // Schema::table cambia; Schema::create crea
    $table->unsignedTinyInteger('piso')->default(1)->after('numero');
});
DB::statement('ALTER TABLE mesas ADD CONSTRAINT mesas_piso_valido CHECK (piso IN (1, 2))');
```

Cosas que enseña:

1. **`default(1)`:** las mesas que ya existían (y las fábricas de pruebas) quedan en el piso 1 sin romperse.
2. **Cambiar un `CHECK`:** no se edita; se borra con `DROP CHECK` y se vuelve a crear con la lista nueva (`redonda`, `cuadrada`, `rectangular`).
3. **`down()` en el orden inverso:** primero se quita la restricción y después la columna, porque MySQL no deja borrar una columna que una restricción usa. Y las mesas `rectangular` pasan a `cuadrada` antes de volver a la restricción vieja, o esta fallaría.
4. **Por qué el piso es una columna y no parte de la zona:** «Ventanal» existe en los dos pisos. Con el piso aparte se puede filtrar y dibujar cada piso. Lo que **no** cambia: reservas, índice único y turnos, porque una mesa se reserva igual esté en el piso que esté.

### Un segundo índice único: un cliente, una reserva por turno

`reservas` tiene ahora dos índices únicos con la misma idea (`activa` vale 1 o `NULL`):

| Índice | Garantiza |
| --- | --- |
| `reservas_sin_choques_unique` (mesa, fecha, turno, activa) | Una mesa, una reserva viva por turno |
| `reservas_un_cliente_por_turno_unique` (user, fecha, turno, activa) | Un cliente, una reserva viva por turno |

Cuando una base de datos tiene varios índices únicos, el error 1062 dice cuál se rompió, y así `ReservationService` sabe si lanzar `TableAlreadyBooked` o `UserAlreadyBooked`.

Un detalle de MySQL que apareció al escribir el `down()`: como el índice nuevo empieza por `user_id`, MySQL dejó de usar el índice propio de la clave foránea y usa este. Por eso borrarlo directamente falla («needed in a foreign key constraint»), y el `down()` primero crea un índice normal sobre `user_id` y después quita el único. Es un ejemplo de por qué conviene probar el `migrate:rollback`.

### Datos que cambian: migración o seeder

La limpieza de las zonas viejas (interior, terraza y ventana) está en una **migración** (`remove_old_zonas`) y no en el seeder. Una migración corre **una sola vez en cada base**; un seeder puede correr cuantas veces se quiera. Si la limpieza estuviera en el seeder, volver a sembrar borraría una zona «Terraza» que el administrador creara después (la base ignora mayúsculas y tildes al comparar). Regla práctica: el seeder agrega datos iniciales; lo que corrige datos viejos una vez va en una migración.

**Un seeder que usa `insertOrIgnore` agrega, pero no borra.** Al cambiar las zonas (interior, terraza y ventana pasaron a Salón, Ventanal, Barra, Mezzanine y Salón privado), una base ya existente habría quedado con las 8. Por eso la migración `remove_old_zonas` retira las zonas viejas, pero solo las que ninguna mesa use (`whereNotIn('id', mesas.zona_id)`), así no rompe una clave foránea. Después se corre `php artisan migrate --seed`: la migración limpia y el seeder agrega las nuevas.

### ¿Por qué tantas restricciones en la base y no solo en PHP?

El código puede tener un error, o alguien puede insertar datos por otro camino. La base de datos es la última barrera y no se salta. Las que usamos:

- **Clave foránea** (`constrained`): no se puede reservar una mesa que no existe.
- **`CHECK`**: capacidad de mesa 1 a 8, piso 1 o 2, forma redonda, cuadrada o rectangular, `hora_fin > hora_inicio` en los turnos, personas 1 a 8, cantidad ≥ 1, precio ≥ 0, día de la semana 0 a 6.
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
