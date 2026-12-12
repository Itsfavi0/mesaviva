# 09 · Despliegue con Docker (T22)

> **Estado: probado el 2026-12-09 en la laptop de Favio** (Docker 29.9 y Compose 5.7). Las imágenes se construyen, los cuatro servicios arrancan, MySQL 8.4 corre todas las migraciones, el sitio responde con estilos, JavaScript y fotos, el login y la búsqueda del personal funcionan, la cocina da 404 (pedidos apagados), el comando de cierre de días corre y **los datos siguen ahí después de `docker compose down` y `up`**. Lo que **no** se probó: un servidor real, HTTPS ni las copias de seguridad.

**Lo que salió de la prueba:** con la clave generada desde un script, `APP_KEY` capturó los códigos de color de la terminal y *todas* las páginas daban error 500 («Unsupported cipher»). Ahora el contenedor se niega a arrancar con una clave mal formada y dice por qué, y los pasos piden `php artisan key:generate --show --no-ansi`.

Docker se usa **solo para el despliegue**, no para desarrollar. En la laptop se sigue trabajando con `php artisan serve` y `npm run dev`. La demostración principal corre en la laptop con los datos ya cargados; esto sirve para levantar el mismo entorno en un servidor (por ejemplo, el servidor virtual del crédito de DigitalOcean del GitHub Student Developer Pack) con un solo comando, sin instalar PHP, Nginx ni MySQL a mano.

## Qué se levanta

| Servicio | Imagen | Para qué |
| --- | --- | --- |
| `db` | `mysql:8.4` | La base de datos. Los datos viven en el volumen `dbdata` y sobreviven a `docker compose down`. |
| `app` | `Dockerfile`, etapa `app` (PHP 8.4 FPM) | Corre Laravel. Al arrancar crea las cachés, migra y, si se pide, siembra datos (`docker/entrypoint.sh`). |
| `web` | `Dockerfile`, etapa `web` (Nginx 1.27) | Sirve lo estático (CSS, JS compilado, fotos) y manda lo demás a `app`. Escucha en el puerto 8080 (`WEB_PORT`). |
| `scheduler` | la misma imagen que `app` | Corre `php artisan schedule:work`: cada madrugada ejecuta `reservas:cerrar-dias-pasados`. |

El `Dockerfile` tiene cuatro etapas: compila el front-end con Node (`npm ci` y `npm run build`), instala las dependencias de PHP **sin las de desarrollo** (`composer install --no-dev`), arma la imagen de PHP-FPM y arma la de Nginx copiándole `public/`. El código final no lleva pruebas ni documentos (`.dockerignore`).

Las fotos del menú están en un volumen compartido (`menu_images`) entre `app` y `web`: así las que suba el administrador también las sirve Nginx. Las 30 fotos de la demostración vienen dentro de la imagen y llenan el volumen la primera vez.

## Pasos

```bash
copy docker\env.example docker\.env           # en Linux o macOS: cp docker/env.example docker/.env
php artisan key:generate --show --no-ansi      # copia el resultado en APP_KEY de docker/.env
# en docker/.env: pon DB_PASSWORD y DB_ROOT_PASSWORD (valores propios) y elige SEED_DATA

docker compose --env-file docker/.env up -d --build
```

Abre http://localhost:8080 (o el `APP_URL` y `WEB_PORT` que hayas puesto; si el 8080 ya lo usa otro programa, pon otro puerto en `WEB_PORT`, por ejemplo 8088, y el mismo en `APP_URL`).

`docker/.env` **no se sube a GitHub** (el `.gitignore` ignora cualquier archivo `.env`) y no hay claves por defecto: si falta `APP_KEY`, `DB_PASSWORD` o `DB_ROOT_PASSWORD`, `docker compose` se niega a arrancar y lo dice.

### Qué datos cargar (`SEED_DATA`)

| Valor | Carga | Cuándo |
| --- | --- | --- |
| `none` | Nada | Para volver a levantar un servidor que ya tiene datos. |
| `base` | Roles, estados, turnos, días, la carta de 30 platos y las 19 mesas | **Un local real.** No crea cuentas: la primera persona se registra como cliente y se promueve a administrador desde la base (ver abajo). |
| `demo` | Lo anterior más las 6 cuentas de demostración | Para mostrar el sistema. Las cuentas tienen una clave conocida, así que **se niegan a crearse con `APP_ENV=production`**: para una demostración pon `APP_ENV=staging`. |

Se puede cambiar y reiniciar (`docker compose --env-file docker/.env up -d`) sin perder datos: todos los seeders se pueden repetir.

**Correo.** `docker-compose.yml` pasa las variables `MAIL_*` de `docker/.env` a la app; por defecto `MAIL_MAILER=log` (no se envía nada y «olvidé mi contraseña» lo avisa en pantalla). Para enviar de verdad con Gmail, ver «Correo: olvidé mi contraseña con SMTP» en `06-herramientas-y-flujo.md`.

Para crear el primer administrador en un servidor sin cuentas de demostración:

```bash
docker compose exec app php artisan tinker
>>> $u = App\Models\User::where('email', 'tu@correo')->firstOrFail(); $u->rol()->associate(App\Models\Rol::where('codigo', 'administrador')->first()); $u->save();
```

## Probarlo (la lista que se siguió; repetirla en cada servidor nuevo)

1. `docker compose --env-file docker/.env up -d --build` termina sin errores y `docker compose ps` muestra los cuatro servicios en marcha (`db` como `healthy`).
2. http://localhost:8080 muestra el inicio **con estilos y con las fotos** (si se ve sin estilo, falló la etapa `assets`).
3. `docker compose logs app` muestra que migró y sembró.
4. Con `SEED_DATA=demo` y `APP_ENV=staging`, entrar como `personal@mesaviva.test` y abrir «Mesas de hoy».
5. `docker compose exec app php artisan reservas:cerrar-dias-pasados` responde con el conteo.
6. `docker compose down` y de nuevo `up -d`: los datos siguen ahí (volumen `dbdata`).
7. Esta es también la **prueba de las migraciones en MySQL 8.4**: el desarrollo usa 8.0.46.

## Lo que no incluye

- **HTTPS.** Nginx escucha en el puerto 80. En un servidor público hay que poner delante un proxy con certificado (por ejemplo Caddy o Cloudflare Tunnel) y `SESSION_SECURE_COOKIE=true`. Si el proxy cambia el esquema, puede hacer falta configurar los *trusted proxies* de Laravel.
- **Copias de seguridad** de la base de datos (el volumen `dbdata` no se respalda solo).
- **Cola de trabajos:** la aplicación no encola nada (`QUEUE_CONNECTION=sync`), así que no hay un `queue:work`.
- Una actualización con cero interrupciones: `docker compose up -d --build` reemplaza los contenedores en unos segundos.
