# 2. Mapa de carpetas

Raíz del repositorio: `mesaviva-app/`. El proyecto Laravel, `CLAUDE.md` y `docs/` conviven aquí.

```
mesaviva-app/
├── app/                  ← NUESTRO CÓDIGO PHP (la lógica)
│   ├── Exceptions/Reservation/   excepciones propias de las reservas
│   ├── Http/
│   │   ├── Controllers/  reciben la petición (Auth/ y Profile los trajo Breeze; Admin/ es del administrador)
│   │   ├── Middleware/   filtros previos (EnsureRole)
│   │   └── Requests/     validación de formularios
│   ├── Models/           una clase por tabla
│   ├── Policies/         permisos sobre un modelo (ReservaPolicy)
│   ├── Providers/        arranque de la aplicación (límites de peticiones, etc.)
│   ├── Services/         reglas del negocio (ReservationService, OrderService, TicketService...)
│   ├── Support/          ayudas sin reglas de negocio (GeometriaMesa: medidas y sillas de una mesa)
│   └── View/Components/  clases de los layouts de Blade
├── bootstrap/            arranque de Laravel
│   └── app.php           configura rutas y middleware (aquí vive el alias `role`)
├── config/               configuración por temas (app, auth, database, mail...); `salon.php` es nuestro: medidas del salón y escalera
├── database/
│   ├── migrations/       crean y modifican las tablas
│   ├── seeders/          cargan datos iniciales
│   └── factories/        fabrican datos falsos para pruebas
├── docs/                 diseño, plan y esta guía
├── lang/                 textos en español (`es.json` y `es/`), del paquete laravel-lang
├── public/               lo único accesible desde el navegador
│   ├── index.php         puerta de entrada de todas las peticiones
│   ├── images/menu/      fotos de los platos (sí se suben a Git, ya convertidas a WebP)
│   └── build/            CSS y JS compilados por Vite (no se sube a Git)
├── resources/
│   ├── css/ y js/        código fuente del front-end (Tailwind, Alpine; `reserve-map-2d.js` dibuja el plano de reservar, `map3d.js` el mapa 3D (Three.js, ver `04`), `geometria-mesa.js` las medidas de mesas y sillas que comparten los dos y `kitchen.js` la pantalla de cocina y `theme.js` el botón de tema; los colores y piezas visuales están en `css/app.css`, ver `08`)
│   └── views/            plantillas Blade (pantallas); `partials/head` es la cabecera común, `components/` las piezas (logo, botones, etiquetas)
├── routes/
│   ├── web.php           TODAS nuestras rutas
│   ├── auth.php          rutas de login y registro (de Breeze)
│   └── console.php       comandos de artisan propios
├── storage/              archivos que Laravel genera (logs, caché, sesiones, subidas)
├── tests/                pruebas automáticas
│   ├── Feature/          pruebas que usan la base de datos y rutas
│   └── Unit/             pruebas de piezas aisladas
├── vendor/               librerías de PHP (Composer). No se edita ni se sube a Git
├── node_modules/         librerías de JS (npm). No se edita ni se sube a Git
└── (archivos sueltos)    ver tabla de abajo
```

## Archivos sueltos importantes

| Archivo | Para qué sirve |
| --- | --- |
| `.env` | Configuración **local y secreta** (contraseña de MySQL). No se sube a Git. |
| `.env.example` | Plantilla del `.env` sin secretos. Sí se sube. |
| `artisan` | El programa de comandos (`php artisan ...`). |
| `composer.json` / `composer.lock` | Librerías PHP que usamos y las versiones exactas instaladas. |
| `package.json` / `package-lock.json` | Lo mismo para JavaScript. |
| `vite.config.js`, `tailwind.config.js`, `postcss.config.js` | Configuración de la compilación del front-end. |
| `phpunit.xml` | Configuración de pruebas (usa la base `mesaviva_testing`). |
| `.gitignore` | Lista de lo que Git ignora (`.env`, `vendor/`, `node_modules/`...). |
| `CLAUDE.md` | Reglas y estado del proyecto para el asistente. |
| `README.md` | Todavía es el de Laravel por defecto; se reescribe en T23. |

## Por qué algunas carpetas no se suben a Git

`vendor/` y `node_modules/` se pueden **regenerar** con `composer install` y `npm install`; subirlas haría el repositorio enorme y lleno de código ajeno. `public/build/` se regenera con `npm run build`. `.env` tiene secretos.

## Dónde va cada cosa nueva

| Quiero crear... | Va en... |
| --- | --- |
| Una tabla nueva | `database/migrations/` (+ modelo en `app/Models/`) |
| Datos iniciales | `database/seeders/` |
| Una regla de negocio | `app/Services/` |
| Un error propio | `app/Exceptions/` |
| Una pantalla | `resources/views/` (por ejemplo `reservas/` para el cliente y `staff/` para el personal) |
| Una ruta | `routes/web.php` |
| Un permiso por rol | `app/Http/Middleware/` o `app/Policies/` |
| La validación de un formulario | `app/Http/Requests/` |
| Una prueba | `tests/Feature/` (si usa la base) |

## Cómo se encuentran las clases (autoload)

PHP necesita saber dónde está cada clase. Composer lo resuelve con una convención: el espacio de nombres `App\` apunta a la carpeta `app/`. Así `App\Services\ReservationService` es el archivo `app/Services/ReservationService.php`. Por eso el nombre del archivo debe coincidir con el de la clase.
