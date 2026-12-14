# MesaViva

Plataforma web de reservas para un restaurante fino de dos pisos que **solo atiende con reserva**. El cliente elige fecha, turno y la mesa exacta en un mapa 3D o en una lista de mesas por piso; el personal sabe quién llegó, quién no se presentó y cuándo termina cada visita; el administrador gestiona el local y lee un reporte de asistencia y ocupación.

Proyecto final de **Programación Web 1**, hecho por Favio y Renzo (equipo de 2).

## Qué hace

| Rol | Qué puede hacer |
| --- | --- |
| **Visitante** | Ver el inicio y la **carta** (30 platos con foto, filtro por categoría y por alérgenos). |
| **Cliente** | Reservar una mesa en un mapa 3D o en una lista de mesas por piso (los colores muestran si está libre, apartada, ocupada o si no cabe su grupo), ver y cancelar sus reservas (hasta 2 horas antes del turno) y ver su mesa cuando lo sientan. Si un turno está lleno para su grupo, se anota en la **lista de espera** y el inicio le avisa cuando alguien cancela y se libera una mesa. |
| **Personal** | «Mesas de hoy», por piso y turno: **sentar** a quien llega, marcar **«no se presentó»** y cerrar la visita con **«Terminó»**. |
| **Administrador** | Todo lo del personal, más: administrar el menú (platos, categorías, alérgenos, fotos), el local (mesas, turnos, días de atención) y el **reporte de reservas** (reservas, llegaron, no se presentaron, asistencia y ocupación por día). |

Los permisos se verifican en el servidor (middleware y políticas), no solo ocultando botones.

> **Decisión de alcance (9 de diciembre de 2026):** el sistema sirve para reservar y saber si el cliente llegó. Pedir el menú dentro del sistema, la pantalla de cocina, el ticket y el pago simulado **están hechos, pero apagados** (`PEDIDOS_ACTIVOS=false`). Se reactivan con una línea en el `.env`; ver [Interruptor de pedidos](#interruptor-de-pedidos).

## Tecnología

Versiones fijadas en `composer.lock` y `package-lock.json`.

| | |
| --- | --- |
| Backend | PHP 8.4 · Laravel 13.46 · MySQL 8.0.46 · Breeze (Blade) |
| Front-end | Blade · Tailwind 3 · Alpine.js 3 · Vite 7 · plano SVG propio · Three.js 0.187 (mapa 3D) · Chart.js 4.6 (gráficas) |
| Pruebas | Pest 5.3 sobre MySQL (`mesaviva_testing`), **636 pruebas** |
| Herramientas | Git y GitHub · Trello · Node 24 |

Sin `api.php`, sin Sanctum y sin tiempo real (Reverb): todo va en `routes/web.php` con sesión y CSRF, y el mapa consulta la disponibilidad cada 10 segundos.

## Instalación

Requisitos: **PHP 8.4**, **Composer**, **Node 24** y **MySQL 8**.

```bash
git clone https://github.com/Itsfavi0/mesaviva.git
cd mesaviva
composer install
npm install
copy .env.example .env          # en Linux o macOS: cp .env.example .env
php artisan key:generate
```

1. Crea dos bases vacías en MySQL: `mesaviva` (para trabajar) y `mesaviva_testing` (para las pruebas).
2. Edita `.env` y pon tu contraseña en `DB_PASSWORD` (el `.env` no se sube a GitHub).
3. Carga todo para la demostración con **un solo comando**:

```bash
php artisan migrate:fresh --seeder=DemoSeeder
```

4. Compila el front-end y levanta el servidor:

```bash
npm run build
php artisan serve               # http://localhost:8000
```

Para desarrollar con recarga automática, en otra terminal: `npm run dev`.

### Qué carga `DemoSeeder`

| Seeder | Deja |
| --- | --- |
| `DatabaseSeeder` | Roles, estados, métodos de pago, zonas, 3 turnos de 90 minutos, 7 días abiertos, alérgenos y la carta de 30 platos con sus fotos. |
| `MesaSeeder` | Las 19 mesas de los dos pisos (11 en el piso 1 y 8 en el 2; de 2, 4, 6 y 8 personas), con zona, forma y posición. |
| `UsuariosDemoSeeder` | Las 6 cuentas de abajo, con reservas con las fechas de **hoy**. |
| `EsperaDemoSeeder` | Un **turno lleno** (clientes `lleno01@…`, una reserva por mesa) para demostrar la lista de espera. |
| `ReservasDemoSeeder` | Unas 130 reservas de relleno (clientes `cliente01@…` a `cliente30@…`) repartidas por hoy, los próximos días y los últimos, para que el mapa y el reporte no se vean vacíos. |

Se puede repetir sin duplicar nada. Sin ningún seeder (`php artisan migrate` a secas), **registrarse falla**: el registro busca el rol `cliente`. En un local real se usan `DatabaseSeeder` y `MesaSeeder`; las cuentas de demostración tienen una clave conocida y se niegan a crearse en producción.

## Correo (recuperar contraseña)

Por defecto `MAIL_MAILER=log`: no se envía ningún correo y la pantalla de «olvidé mi contraseña» lo avisa. Para enviar de verdad (por ejemplo con Gmail y una contraseña de aplicación) rellena las variables `MAIL_*`; los pasos están en [`docs/guia/06-herramientas-y-flujo.md`](docs/guia/06-herramientas-y-flujo.md).

## Cuentas de prueba

La clave de **todas** es `mesaviva-demo`.

| Correo | Rol | Qué se ve |
| --- | --- | --- |
| `admin@mesaviva.test` | administrador | Menú, local, mesas de hoy y reporte |
| `personal@mesaviva.test` | personal | Mesas de hoy: sentar, «no se presentó» y «terminó» |
| `ana@mesaviva.test` | cliente | 2 reservas próximas (el máximo por cliente: no puede reservar más) y 1 visita ya hecha |
| `carla@mesaviva.test` | cliente | Sentada hoy: «Estás en la mesa N» |
| `bruno@mesaviva.test` | cliente | Reserva de hoy sin sentar (el personal puede sentarlo) |
| `luis@mesaviva.test` | cliente | Sin reservas: la cuenta para mostrar cómo se reserva |

**En el inicio de sesión** (`/login`) aparece el recuadro «Cuentas de prueba»: tocas una y rellena correo y clave. Solo lista las cuentas que existen en la base, nunca se muestra con `APP_ENV=production` y se apaga con `MOSTRAR_CUENTAS_DEMO=false`.

**Guion para mostrar el sistema:** inicio y carta → `luis@` (sin reservas) reserva en `/reservar` (mapa 3D y lista de mesas) → `ana@` ya tiene el máximo de 2 reservas: al intentar otra, el sistema se lo dice, y cancela una → `personal@` en «Mesas de hoy» sienta a Bruno, marca un «no se presentó» y pulsa «Terminó» en la mesa de Carla → `carla@` ve «Estás en la mesa N» → `admin@` administra el local y abre `/reportes`. Más detalle en [`docs/guia/06-herramientas-y-flujo.md`](docs/guia/06-herramientas-y-flujo.md).

**Guion de la lista de espera** (el seeder deja un turno lleno y escribe su fecha y turno en la consola): `luis@` pide 4 personas en ese turno y pulsa «Avisarme si se libera» → `lleno01@` cancela su reserva en «Mis reservas» → `luis@` ve «Se liberó una mesa» en su inicio y reserva. Las cuentas `lleno01@` a `lleno19@mesaviva.test` (una por mesa) tienen la misma clave.

## Pruebas

```bash
php artisan test
```

Corren en MySQL (`mesaviva_testing`), no en SQLite, para que se comporten igual que el sistema real. Tras bajar código nuevo hay que correr antes `npm run build`: algunas pruebas renderizan páginas que cargan los archivos compilados. `tests/Feature/FullJourneyTest.php` es el ensayo de la demostración escrito como prueba: tres clientes reservan, una cancela, otra llega y termina, a otra se la marca «no se presentó», y el administrador lee la asistencia.

## Cómo está hecho

```
Navegador (Blade + Tailwind + Alpine, plano SVG, Three.js)
   ↓
Rutas y middleware        routes/web.php · auth, role:…, pedidos
   ↓
Controladores             validan y llaman al servicio
   ↓
Servicios                 app/Services: ReservationService, AvailabilityService, SalesReport…
   ↓
Modelos y MySQL           app/Models · database/migrations (la base tiene la última palabra)
```

Las reglas del negocio viven en `app/Services` y cada regla rota lanza una excepción con nombre y mensaje en español (`TableAlreadyBooked`, `CancellationTooLate`...). Los nombres de tablas, columnas y modelos están **en español** (`Reserva`, `Mesa`, `reservas`, `fecha_reserva`...); se quedan en inglés las tablas de Laravel y los servicios, excepciones y títulos de pruebas.

### Base de datos (18 tablas del negocio)

```mermaid
erDiagram
  roles ||--o{ users : "tiene"
  users ||--o{ reservas : "hace"
  zonas ||--o{ mesas : "agrupa"
  mesas ||--o{ reservas : "se asigna"
  turnos ||--o{ reservas : "define"
  estados_reserva ||--o{ reservas : "estado"
  reservas ||--o{ pedidos : "tiene rondas"
  estados_pedido ||--o{ pedidos : "estado"
  pedidos ||--|{ items_pedido : "contiene"
  platos ||--o{ items_pedido : "se pide en"
  categorias ||--o{ platos : "agrupa"
  platos ||--o{ plato_alergeno : "tiene"
  alergenos ||--o{ plato_alergeno : "aplica a"
  reservas ||--o| pagos : "se paga con"
  metodos_pago ||--o{ pagos : "método"
  users ||--o{ lista_espera : "espera una mesa"
  turnos ||--o{ lista_espera : "turno lleno"
```

Además: `dias_atencion` (qué días abre el local). `pedidos`, `items_pedido` y `pagos` existen pero hoy están dormidas (ver el interruptor).

### Decisiones de diseño

- **Una mesa, un turno, una reserva: lo garantiza la base de datos.** Un índice único `(mesa_id, fecha_reserva, turno_id, activa)` rechaza una segunda reserva igual aunque dos personas reserven a la vez; al cancelar, `activa` pasa a `NULL` y la mesa queda libre sin perder el historial. Un segundo índice impide que un cliente tenga dos reservas en el mismo turno.
- **Las mesas no guardan estado.** El color del mapa (libre, apartada, ocupada, no cabe) se calcula con las reservas del día y el turno, así no hay un dato que pueda quedar desactualizado.
- **Cuántas personas admite cada mesa:** de su capacidad menos 1 a su capacidad (una mesa de 4 admite 3 o 4), para no sentar a una pareja en una mesa de 8.
- **Los cambios de estado son un `UPDATE` condicional** (`WHERE estado = confirmada`): una pantalla desactualizada no pisa un estado más nuevo.
- **Turnos fijos de 90 minutos**, reservas hasta 30 días antes y cancelación hasta 2 horas antes del turno.
- **Un solo repositorio** (monolito Laravel) y mapa 3D con una lista de mesas como respaldo: si el navegador no tiene WebGL 2, o se usa el teclado, queda la lista.
- **Mapa con el estilo de «Casa Alba»** (3D y 2D): un local nocturno de dos pisos que se ven a la vez («Ambos pisos»), con calidad ligera automática en celulares. `?calidad=alta|ligera` fuerza una calidad y `?diagnostico=1` muestra cifras en la consola (`window.__mapa3d.estadisticas()`). Detalle en [`docs/guia/10-mapa-estilo-casa-alba.md`](docs/guia/10-mapa-estilo-casa-alba.md).
- **Textos de personas siempre como texto** (nunca como HTML) y avisos de confirmación con `@js`, para que un nombre como `</script>` no rompa la página.
- **Identidad visual «Casa Alba»**, con tema claro y oscuro (el del dispositivo por defecto); detalle en [`DESIGN.md`](DESIGN.md).

### Cierre de días pasados

Si el personal olvida pulsar «Terminó» o «No se presentó», el comando `php artisan reservas:cerrar-dias-pasados` cierra las reservas de **días que ya pasaron**: las sentadas pasan a «completada» y las confirmadas que nunca llegaron, a «no se presentó» (hoy y el futuro no se tocan). Está programado todos los días a las 4:00 (hora de Lima) en `routes/console.php`; para que corra solo hace falta el programador de Laravel (`php artisan schedule:work` en otra terminal, o el servicio `scheduler` de Docker). Con los pedidos prendidos, las sentadas se dejan como están: todavía tienen una cuenta que cobrar.

### Interruptor de pedidos

`config/mesaviva.php` lee `PEDIDOS_ACTIVOS` del `.env` (apagado por defecto). Con él apagado, las rutas de pedidos, cocina, ticket y pago responden 404, la carta es solo de lectura y el reporte mide asistencia. Con `PEDIDOS_ACTIVOS=true` vuelve el sistema completo: carrito por rondas, pantalla de cocina, ticket imprimible, pago simulado y reporte de ventas. En las pruebas vale `true` (`phpunit.xml`).

## Qué quedó fuera

Tiempo real con Reverb, códigos QR, clima, programa de fidelidad, recomendador de platos, plato en 3D, varios restaurantes, pagos reales y el asistente de IA (opcional). La demostración corre en la computadora, con los datos ya cargados. Para un servidor hay un despliegue con Docker, descrito abajo.

## Despliegue con Docker

Solo para el servidor; para desarrollar no hace falta. `docker compose --env-file docker/.env up -d --build` levanta Nginx, PHP-FPM, MySQL 8.4 y el programador de tareas (copia `docker/env.example` a `docker/.env` y rellena `APP_KEY` y las claves). Los pasos, los datos que puede cargar y lo que **no** incluye (HTTPS, copias de seguridad) están en [`docs/guia/09-despliegue-con-docker.md`](docs/guia/09-despliegue-con-docker.md). Está probado en una laptop (imágenes, migraciones en MySQL 8.4, sitio, login y datos que sobreviven a reiniciar); no se probó en un servidor real ni con HTTPS.

## Despliegue gratis en Wasmer

La alternativa sin servidor propio: https://mesaviva.wasmer.app (plan Hobby gratis, MySQL de Wasmer, datos de demostración). Wasmer solo ofrece PHP 8.3, así que `deploy/wasmer/preparar.ps1` arma una carpeta limpia (sin `.env`) con las dependencias regeneradas para 8.3, y `deploy/wasmer/cargar-datos.ps1` migra y siembra la base desde esta computadora. Pasos, límites y lo que **no** funciona (tareas programadas, subida de fotos; el correo de «olvidé mi contraseña» sí funciona con Gmail) en [`docs/guia/11-despliegue-en-wasmer.md`](docs/guia/11-despliegue-en-wasmer.md).

## Documentación

- [`docs/guia/`](docs/guia/README.md): guía para entender el proyecto (Laravel básico, mapa de carpetas, base de datos, reglas, pruebas, herramientas, decisiones y glosario).
- [`docs/Diseno final - MesaViva.md`](docs/Diseno%20final%20-%20MesaViva.md): el diseño aprobado.
- [`docs/Plan de implementacion - MesaViva.md`](docs/Plan%20de%20implementacion%20-%20MesaViva.md): las tareas del plan.
- [`PRODUCT.md`](PRODUCT.md) y [`DESIGN.md`](DESIGN.md): producto e identidad visual.
- Tablero de tareas: <https://trello.com/b/DmGZBoTR/mesaviva>

## Autores

Favio y Renzo, para el curso de Programación Web 1.
