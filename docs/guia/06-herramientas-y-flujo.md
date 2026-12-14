# 6. Herramientas y flujo de trabajo

## Arrancar el proyecto en otro equipo (Renzo)

Requisitos: PHP 8.4, Composer, Node 24, MySQL 8 y Git.

```
git clone https://github.com/Itsfavi0/mesaviva.git
cd mesaviva
composer install
npm install
copy .env.example .env
php artisan key:generate
```

Edita `.env` (cada quien tiene el suyo; **nunca se sube a GitHub**). La plantilla ya trae MySQL, `APP_NAME=MesaViva`, zona horaria de Lima e idioma español; solo falta poner tu contraseña en `DB_PASSWORD`.

Crea dos bases vacías en MySQL: `mesaviva` (para trabajar) y `mesaviva_testing` (para las pruebas). Luego:

```
php artisan migrate --seed     # crea las tablas y carga los datos iniciales
php artisan test               # debe pasar todo
php artisan serve              # http://localhost:8000
npm run dev                    # en otra terminal; compila CSS y JS
```

`--seed` es importante: sin los roles cargados, **registrarse falla** (el registro busca el rol `cliente`).

Eso deja solo los **datos de referencia** (roles, estados, turnos, días, la carta de 30 platos...). Para la demostración, con las 19 mesas y las cuentas de prueba, usa en su lugar el comando de la sección «La demostración en un solo comando» (más abajo).

## Variables del `.env` que importan

| Variable | Qué hace |
| --- | --- |
| `APP_KEY` | Clave de cifrado; la crea `key:generate`. |
| `APP_DEBUG` | `true` muestra errores detallados (solo en desarrollo). |
| `APP_TIMEZONE`, `APP_LOCALE` | Zona horaria (Lima) e idioma (español). |
| `DB_*` | Conexión a MySQL. |
| `MAIL_*` | Correo de «olvidé mi contraseña» (ver la sección siguiente). |

## Correo: «olvidé mi contraseña» con SMTP

**Cómo funciona.** El cliente escribe su correo; Laravel crea un enlace de un solo uso (vence en 60 minutos) y se **conecta por SMTP** a un servidor de correo, con un usuario y una clave, para que lo envíe. Todo eso ya está hecho; lo único que cambia entre «no llega nada» y «llega» es el `MAIL_MAILER`.

| `MAIL_MAILER` | Qué pasa |
| --- | --- |
| `log` (por defecto) | El correo se escribe en `storage/logs/laravel.log` y **no llega a nadie**. La pantalla de «olvidé mi contraseña» lo avisa: «En este entorno de demostración no se envían correos…». |
| `smtp` | Se envía de verdad por el servidor SMTP que configures. El aviso desaparece solo. |

**Configurarlo con Gmail** (lo hace quien tenga la cuenta, unos 5 minutos):

1. En la cuenta de Google, activa la **verificación en dos pasos**.
2. En «Contraseñas de aplicaciones» crea una llamada «MesaViva»; Google muestra una clave de 16 letras **una sola vez**. No es la clave de tu Gmail y se puede borrar cuando quieras.
3. Pon estos valores. **Con Docker**, en `docker/.env` (no se sube a Git); **en local**, en `.env`:

```
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=tucorreo@gmail.com
MAIL_PASSWORD=la-clave-de-16-letras
MAIL_FROM_ADDRESS=tucorreo@gmail.com
```

4. Reinicia (`docker compose --env-file docker/.env up -d`, o `php artisan config:clear` en local) y prueba pidiendo el enlace con una cuenta que tenga tu correo.

**Ojo:** esa clave es un secreto (nunca a Git ni a un chat); los correos salen con tu dirección como remitente; Gmail limita unos 500 envíos al día (de sobra aquí); y los primeros pueden caer en **spam**. Sin dominio propio no hay otra forma gratuita y simple de enviar a cualquier destinatario. Alternativa: Brevo (gratis, con remitente verificado). Mailtrap **no sirve** para esto: captura los correos y no los entrega.

Pruebas: `tests/Feature/Auth/PasswordResetTest.php` (el aviso aparece con `log` o `array` y no con `smtp`). El flujo de reinicio lo prueba Breeze con `Notification::fake()`; el envío por SMTP real no se puede probar sin una cuenta: se verifica a mano.

## Git y GitHub

- **Commit:** una «foto» de los cambios con un mensaje. Cada tarea termina en uno, con el mensaje de su tarjeta (por ejemplo `feat: roles y permisos por middleware`).
- **Prefijos:** `feat` (algo nuevo), `fix` (corrección), `docs` (documentación), `chore` (orden o mantenimiento), `refactor` (cambio interno sin cambiar el resultado).
- **`git push`:** sube los commits a GitHub (repositorio privado `Itsfavi0/mesaviva`, rama `main`).
- **Comandos de siempre:** `git status` (qué cambió), `git log --oneline` (historial), `git diff` (detalle de los cambios).
- **Nunca se sube** `.env`, `vendor/`, `node_modules/` ni `public/build/` (están en `.gitignore`).

## Trello: el tablero del equipo

https://trello.com/b/DmGZBoTR/mesaviva

- Una tarjeta por tarea: `T1` a `T24` son del plan; `R1` a `R4` son de Renzo (turnos, menú, fotos, plano).
- Las columnas son **Por hacer → En curso → En revisión → Hecho**. Quien construye mueve a «En revisión»; quien revisa pasa a «Hecho».
- Cada tarjeta tiene una lista **Pasos** que se marca al avanzar.

## Flujo de una tarea

1. Mover la tarjeta a **En curso**.
2. Escribir la prueba y verla **fallar**.
3. Implementar y verla **pasar**; correr toda la suite.
4. Marcar los pasos, hacer el commit y `git push`.
5. Mover la tarjeta a **En revisión**.
6. Al cerrar un hito: resumen de lo hecho y revisión de código.

## Comandos útiles

```
php artisan serve                    # servidor local
npm run dev                          # compilar CSS/JS con recarga automática
npm run build                        # compilar para producción
php artisan test                     # pruebas
php artisan route:list               # todas las rutas y sus middleware
php artisan migrate:status           # estado de las migraciones
php artisan model:show Reserva       # radiografía de un modelo
php artisan migrate:fresh --seed     # CUIDADO: borra y recrea la base de trabajo
```

## Dos terminales al desarrollar

Una con `php artisan serve` (el servidor de PHP, en el puerto 8000) y otra con `npm run dev` (Vite, en el 5173; solo sirve los archivos del front-end). El sitio se abre siempre en **http://localhost:8000**.

## La demostración en un solo comando (T21)

```
php artisan migrate:fresh --seeder=DemoSeeder     # base nueva, todo cargado
php artisan db:seed --class=DemoSeeder            # sobre una base que ya existe
```

`DemoSeeder` llama a cuatro seeders, en este orden:

| Seeder | Qué deja |
| --- | --- |
| `DatabaseSeeder` | Datos de referencia: roles, estados, métodos de pago, zonas, 3 turnos, 7 días abiertos, alérgenos y la carta de 30 platos con sus fotos |
| `MesaSeeder` | Las **19 mesas** de los dos pisos (11 en el piso 1 y 8 en el 2: 5 de 2 personas, 10 de 4, 2 de 6 y 2 de 8), con zona, forma y posición. Solo **crea las que faltan** por número de mesa: no deshace lo que el administrador movió o cambió |
| `UsuariosDemoSeeder` | Las 6 cuentas de demostración (abajo) con reservas con las fechas de **hoy** |
| `EsperaDemoSeeder` | Un **turno lleno** para mostrar la lista de espera (ver «Lista de espera de demostración») |
| `ReservasDemoSeeder` | Unas **130 reservas de relleno** (hoy, los próximos días y los últimos) para que el mapa y el reporte no se vean vacíos (ver «Reservas de relleno de demostración») |

Se puede correr cuantas veces se quiera. **`MesaSeeder` y `DatabaseSeeder` no incluyen cuentas**: en producción se usan esos dos y no `DemoSeeder` (los datos del local sí hacen falta; las cuentas con clave conocida, no, y `UsuariosDemoSeeder` se niega a correr ahí). Ninguno de los dos está en `DatabaseSeeder` por una razón de pruebas: cada prueba parte de una base **sin mesas ni usuarios** y crea los suyos. Pruebas: `tests/Feature/Database/DemoSeederTest.php`.

**El ensayo de la demostración** está escrito como prueba: `tests/Feature/FullJourneyTest.php` recorre el sistema de punta a punta con tres clientes (una reserva, una cancelación, una llegada con «Terminó», un «no se presentó») y lee la asistencia en el reporte. Si esa prueba pasa, el guion de la demostración funciona.

**Guion para mostrar en vivo** (con `DemoSeeder` ya corrido):

1. Inicio público (`/`) y la carta (`/menu`), con el filtro de alérgenos.
2. Entra como `luis@` (no tiene reservas) y reserva una mesa en `/reservar`: primero en el plano 2D y luego en el mapa 3D; mira «Mis reservas». Después entra como `ana@`, que ya tiene 2 reservas (el máximo): al intentar otra, el sistema le dice que cancele una; cancela una desde «Mis reservas».
3. Entra como `personal@`, abre «Mesas de hoy»: sienta a Bruno, marca «no se presentó» donde el turno ya empezó y pulsa «Terminó» en la mesa de Carla.
4. Vuelve a `carla@`: su panel dice «Estás en la mesa N».
5. Entra como `admin@`: administra el menú y el local (mesas, turnos, días) y abre `/reportes` para ver la asistencia y la ocupación.

## Usuarios de demostración

Para ver cada pantalla sin armar datos a mano hay un seeder con cuentas de prueba:

```
php artisan db:seed --class=UsuariosDemoSeeder
```

La clave de **todas** es `mesaviva-demo`.

| Correo | Rol | Qué se ve |
| --- | --- | --- |
| `admin@mesaviva.test` | administrador | Todo: menú, local, mesas de hoy y el reporte de asistencia (con los pedidos prendidos, también la cocina) |
| `personal@mesaviva.test` | personal | Mesas de hoy: sentar, «no se presentó» y «terminó» (con los pedidos prendidos, también la cocina y pedir por una mesa) |
| `ana@mesaviva.test` | cliente | 2 reservas próximas (mañana y en 5 días; es el máximo por cliente, así que si intenta reservar otra el sistema se lo dice) y 1 visita: el boleto, la lista de reservas y «Tus visitas» |
| `carla@mesaviva.test` | cliente | **Sentada hoy**: «Estás en la mesa N» y el personal puede cerrar su visita. Con los pedidos prendidos, además una ronda entregada y otra en preparación, el carrito y la cocina con pedidos |
| `bruno@mesaviva.test` | cliente | Reserva de hoy **sin sentar**: el aviso «cuando te sienten» y, desde «Mesas de hoy», se le puede sentar |
| `luis@mesaviva.test` | cliente | Sin reservas: el inicio vacío |

**Cómo funciona** (y por qué se puede correr cuantas veces se quiera):

- Las cuentas se crean o se actualizan por su correo (`@mesaviva.test` es un dominio reservado para pruebas: no existe de verdad).
- Las reservas y pedidos de los escenarios llevan la nota `DEMO`. Al volver a correr el seeder se **borran y se arman de nuevo con las fechas de hoy**: así «mañana» siempre es mañana y Carla siempre está sentada hoy. Las reservas sin esa marca (las de verdad) no se tocan.
- Para cada reserva busca una mesa libre que admita a ese grupo en ese día y turno; si no hay mesa, esa reserva se omite y el resto sigue.
- Los pedidos de Carla solo se crean con los pedidos prendidos (`PEDIDOS_ACTIVOS=true`); se hacen con `OrderService::place` y `advance`, como los haría ella, así que cumplen las mismas reglas.

**Seguridad:** todas las cuentas comparten una clave conocida, así que el seeder **se niega a correr en producción** (`app()->isProduction()`), y `db:seed` además pregunta «¿seguro?» en ese entorno. No está en `DatabaseSeeder` a propósito: las pruebas usan ese seeder y no deben encontrar usuarios que no crearon ellas. Lo incluye `DemoSeeder` (T21).

## Lista de espera de demostración

```
php artisan db:seed --class=EsperaDemoSeeder
```

Deja **lleno** el primer turno activo del primer día abierto desde mañana: reserva todas las mesas activas con clientes `lleno01@mesaviva.test`, `lleno02@…` (uno por mesa; clave `mesaviva-demo`, como las demás), cada uno con la capacidad completa de su mesa. `lleno01` se queda con una **mesa de 4**. Al terminar escribe en la consola la fecha y el turno. Se puede repetir (lo que lleva la nota `DEMO-ESPERA` se borra y se arma de nuevo con las fechas de hoy), no toca una mesa que ya tenga la reserva de otra persona y se niega a correr en producción. Lo incluye `DemoSeeder`.

**Guion de 2 minutos** (con la fecha y el turno que imprime el seeder):

1. Entra como `luis@mesaviva.test`, abre «Reservar una mesa», elige esa fecha, ese turno y **4 personas**: ninguna mesa está libre, así que aparece «No quedan mesas libres…». Pulsa **«Avisarme si se libera»** y la página dice «Estás en la lista de espera».
2. Sal y entra como `lleno01@mesaviva.test`. En «Mis reservas» cancela su reserva.
3. Vuelve a entrar como `luis@mesaviva.test`: el inicio abre con **«Se liberó una mesa»**. Pulsa «Reservar ahora» (llega a `/reservar` con la fecha y el turno ya elegidos), elige la mesa libre y reserva.
4. Opcional: en el inicio de Luis ya no aparece la espera, porque reservar la cerró.

Si no hay una mesa libre de 4 al correr el seeder (otra persona ya la tiene ese día y turno), `lleno01` toma la primera libre y el grupo de la demostración es el de esa mesa.

## Reservas de relleno de demostración (2026-12-13)

El demo solo traía 5 reservas con nombre y el turno lleno, así que el mapa se veía casi vacío. `ReservasDemoSeeder` (`php artisan db:seed --class=ReservasDemoSeeder`, y también dentro de `DemoSeeder`) agrega unas 130 reservas con la nota «DEMO-RESERVAS»:

- **Hoy:** 2 mesas sentadas, 1 visita terminada y varias por llegar (para «Mesas de hoy»).
- **Los próximos 4 días abiertos:** de 2 a 6 mesas por turno, distintas cada día y repartidas por los dos pisos.
- **Los últimos 7 días abiertos:** reservas ya cerradas (5 de cada 7 completadas, y el resto «no se presentó» y canceladas), para el reporte de asistencia (cerca del 83 %).

Los clientes son `cliente01@mesaviva.test` a `cliente30@…` (clave `mesaviva-demo`). Cada uno tiene como máximo 2 reservas pendientes, como manda la regla del sitio. No usa azar: dos corridas dan lo mismo, y se puede repetir (borra lo suyo y lo arma con las fechas de hoy). **Nunca toca el turno lleno** de la lista de espera, por eso en `DemoSeeder` va después de `EsperaDemoSeeder`. Se niega a correr en producción. Pruebas: `tests/Feature/Database/ReservasDemoSeederTest.php`.

## Ventas de demostración (para el reporte)

Solo sirve con los pedidos prendidos (`PEDIDOS_ACTIVOS=true`): el reporte de ventas (`/reportes`, T20) solo muestra cuentas **cobradas**. Con los pedidos apagados, `/reportes` muestra asistencia y ocupación a partir de las reservas, y no hace falta este seeder. Para ver el reporte de ventas con datos sin cobrar mesa por mesa:

```
php artisan db:seed --class=VentasDemoSeeder
```

- Crea cuentas cobradas en los **últimos 10 días que el local abrió** (sin contar hoy): cada una es una reserva `completada`, con una o dos rondas `entregado` (el precio se copia como en `OrderService`) y su pago por el total exacto (`TicketService::total`). Los viernes y sábados se llenan más.
- Usa las mesas, turnos y platos que **ya existen**: si no hay mesas activas o platos disponibles, avisa y no hace nada.
- Las reservas son de 12 clientes `comensal01@` … `comensal12@mesaviva.test` (clave `mesaviva-demo`), porque un cliente solo puede tener una reserva por fecha y turno.
- Se puede repetir: borra lo que creó antes (reservas con la nota `DEMO-VENTAS`, con sus pedidos y pagos) y lo arma otra vez con las fechas de hoy. No toca nada más. Con las mismas mesas, turnos y platos los números salen iguales (el azar tiene semilla fija).
- Como el otro, se niega a correr en producción y no está en `DatabaseSeeder`. Pruebas: `tests/Feature/Database/VentasDemoSeederTest.php`.



## Cuentas de prueba en el inicio de sesión

Para quien evalúa el sistema, `/login` muestra el panel **«Cuentas de prueba»** al **costado derecho** del formulario (desde pantallas `lg`; en celular y tablet va debajo). Lo dibuja el layout `guest` con su slot opcional `lateral` (`<aside data-panel-lateral>`): las seis cuentas de `UsuariosDemoSeeder` (administrador, personal y cuatro clientes) con su rol y qué se ve con cada una. Al tocar una se rellenan el correo y la clave y el foco queda en «Iniciar sesión».

- **Solo lista las que existen.** `AuthenticatedSessionController::cuentasDemo()` consulta la base y manda al recuadro únicamente las cuentas de `config('mesaviva.cuentas_demo')` que están creadas. En un servidor sin cuentas de demostración no aparece nada.
- **Nunca en producción.** Con `APP_ENV=production` el recuadro no se dibuja, y el seeder tampoco crea las cuentas. Es la misma regla de seguridad: una clave conocida no se anuncia donde no debe.
- **Se apaga** con `MOSTRAR_CUENTAS_DEMO=false` en el `.env` (o en `docker/.env`).
- **La clave** sale de `UsuariosDemoSeeder::CLAVE`, la misma con la que se crean las cuentas; una prueba inicia sesión con ella para que nunca se desincronicen.
- **Para añadir una cuenta** al recuadro: créala en el seeder y súmala a `cuentas_demo` en `config/mesaviva.php`.

**«Pasos a seguir» (2026-12-12).** En el mismo panel, encima de las cuentas, hay una guía numerada (Paso 1 a Paso 7) para quien no conoce el sistema: reservar como Luis, anotarse en la lista de espera, liberar la mesa como `lleno01@`, volver a entrar como Luis, ver «Mesas de hoy» como personal, ver el menú y el reporte como administrador, y recuperar la contraseña. Cada paso con cuenta trae un botón «Rellenar con…». Sigue las mismas reglas que las cuentas (solo donde existen cuentas de demostración, nunca en producción, se apaga con `MOSTRAR_CUENTAS_DEMO=false`). El paso 2 dice el día y el turno **lleno de verdad**: `AuthenticatedSessionController::turnoLleno()` busca la primera reserva futura con la nota «DEMO-ESPERA» (las que deja `EsperaDemoSeeder`) y arma el enlace `/reservar?fecha=…&turno=…&personas=4`; si ya pasó o no hay, el paso dice «Busca un turno que diga “0 mesas libres”». Por eso, si el turno lleno ya pasó, hay que volver a correr el seeder de demostración. Los textos de los pasos están en `resources/views/auth/login.blade.php`.

Pruebas: `tests/Feature/Auth/DemoAccountsLoginTest.php`.
