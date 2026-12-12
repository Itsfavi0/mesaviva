# 11 · Despliegue gratis en Wasmer Edge

> **Estado: probado el 2026-12-12.** La app corre en https://mesaviva.wasmer.app (cuenta `itsfavi0`, plan Hobby, gratis) con el MySQL de Wasmer y los datos de demostración. Se comprobó en línea: inicio de sesión, sesión entre páginas, estilos, fotos del menú, una reserva completa y su cancelación, la lista de espera (anotarse y el aviso al liberarse una mesa, este último a nivel de servicio, sin verlo en pantalla) y el **correo de «olvidé mi contraseña» con Gmail** (llegó). **No se probó** la subida de fotos ni el cierre diario de reservas (ver «Lo que no funciona»).

Es la alternativa gratuita al servidor propio con Docker ([09](09-despliegue-con-docker.md)). Wasmer corre PHP como WebAssembly y no es un servidor Linux normal: de ahí salen las diferencias de abajo.

## Qué hay que saber antes

| Tema | Cómo es en Wasmer (Hobby) |
| --- | --- |
| Costo y uso | Gratis para proyectos personales y **no comerciales** (un trabajo de curso lo es). |
| PHP | **Solo 8.3** (`php/php` 8.3.4). Las dependencias de `composer.lock` piden PHP 8.4.1 o superior y dan error 500 («Composer detected issues in your platform»). Por eso el script regenera `vendor` para 8.3 **solo en la carpeta que se sube**; el proyecto en sí sigue en 8.4 y los tests se corren normalmente en 8.4 (también se probaron en 8.3: ver «Probar las pruebas en PHP 8.3»). |
| Base de datos | MySQL administrado, una por app, 100 MB, región `fr-roub1`. Inyecta `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USERNAME` y `DB_PASSWORD` (el puerto no es 3306) y usa TLS con una CA privada. Laravel espera `DB_DATABASE`, y por eso `config/database.php` acepta `DB_NAME` y la variable `DB_SSL_NO_VERIFY=1`. |
| Disco | El código es de **solo lectura**. Las vistas compiladas van a `/tmp` (`VIEW_COMPILED_PATH`), los registros a `stderr` (`wasmer app logs`) y la sesión y la caché a la base de datos. |
| Terminal | Hobby no tiene SSH, así que las migraciones se corren **desde esta computadora** contra la base de Wasmer (`cargar-datos.ps1`). |

## Los archivos (carpeta `deploy/wasmer/`)

| Archivo | Para qué |
| --- | --- |
| `wasmer.toml` | El paquete: PHP 8.3.4 y el servidor integrado de PHP apuntando a `public/`. |
| `app.yaml` | La app: nombre, base MySQL y variables de entorno. **Sin secretos.** |
| `preparar.ps1` | Arma la carpeta limpia que se sube (sin `.env`, sin dependencias de desarrollo, con `vendor` para PHP 8.3). |
| `cargar-datos.ps1` | Migra y siembra la base de Wasmer desde esta computadora, sin imprimir la contraseña. |
| `probar-en-php83.ps1` | Corre las pruebas en PHP 8.3 (la versión de Wasmer) dentro de Docker; ver «Probar las pruebas en PHP 8.3». |

## Pasos

Hacen falta Git, PHP, Node, Docker Desktop encendido y la herramienta de Wasmer (`winget install Wasmer.Wasmer`). La cuenta la crea cada persona con `wasmer login`.

```powershell
wasmer login                                   # abre el navegador; cuenta gratis
npm run build                                  # el front-end compilado (public/build)
powershell -File deploy\wasmer\preparar.ps1    # arma la carpeta limpia (unos minutos)
```

El script dice dónde quedó la carpeta (por defecto `%TEMP%\mesaviva-wasmer`). Desde **esa carpeta**:

```powershell
wasmer deploy --owner TU_USUARIO --app-name mesaviva --publish-package --bump --non-interactive
```

El primer despliegue crea la app y la base de datos, pero todavía da error: falta la clave. Se crea como secreto (sin mostrarla) y se vuelve a desplegar:

```powershell
$k = (php artisan key:generate --show --no-ansi | Select-Object -Last 1).Trim()
wasmer app secret create --app TU_USUARIO/mesaviva APP_KEY $k
```

Después, **desde la carpeta del proyecto**, se crean las tablas y los datos:

```powershell
powershell -File deploy\wasmer\cargar-datos.ps1 -App TU_USUARIO/mesaviva -Datos demo
```

Y se despliega otra vez (desde la carpeta limpia) para que la app lea el secreto:

```powershell
wasmer deploy --owner TU_USUARIO --app-name mesaviva --publish-package --bump --non-interactive
```

Si cambias el nombre de la app o de la cuenta, cambia también `APP_URL` en `deploy/wasmer/app.yaml`: la dirección es `https://NOMBRE.wasmer.app`.

Para redesplegar después de cambiar código: `npm run build`, `preparar.ps1` y `wasmer deploy` (no hay que repetir el secreto ni los datos; si hay migraciones nuevas, vuelve a correr `cargar-datos.ps1 -Datos ninguno`).

## Correo con Gmail (probado el 2026-12-12)

El correo de «olvidé mi contraseña» **funciona** desde Wasmer: se pidió desde la página en línea y el correo llegó a la bandeja. Hace falta crear tres secretos (los valores salen de la cuenta de Gmail con verificación en dos pasos y contraseña de aplicación, como en [06](06-herramientas-y-flujo.md); nunca van en Git ni en `app.yaml`):

```powershell
wasmer app secret create --app TU_USUARIO/mesaviva MAIL_USERNAME "tu-correo@gmail.com"
wasmer app secret create --app TU_USUARIO/mesaviva MAIL_PASSWORD "la contraseña de aplicación"
wasmer app secret create --app TU_USUARIO/mesaviva MAIL_FROM_ADDRESS "tu-correo@gmail.com"
```

`app.yaml` ya trae `MAIL_MAILER: smtp`, `MAIL_HOST: smtp.gmail.com`, `MAIL_PORT: "587"` y `MAIL_FROM_NAME`; después de crear los secretos hay que **redesplegar**. Sin los secretos, el envío falla; para volver al modo sin correo pon `MAIL_MAILER: log` (la página de recuperar contraseña vuelve a mostrar el aviso de la demostración). Para probarlo hace falta una cuenta cuyo correo exista de verdad: las de la demostración (`@mesaviva.test`) no reciben nada.

## Lo que no funciona o no está probado

- **El cierre diario de reservas** (`reservas:cerrar-dias-pasados`). La tabla de precios de Wasmer pone «Cron jobs» como no incluido en Hobby y no se probó. Las reservas de días pasados se quedan como están hasta que alguien corra el comando (por ejemplo `cargar-datos.ps1` no lo hace; habría que correr `php artisan reservas:cerrar-dias-pasados` con las mismas variables).
- **Fotos subidas por el administrador.** Se guardan en `public/images/menu`, que es de solo lectura en Wasmer: no se guardarían. Las 30 fotos de la demostración sí se ven porque van dentro del paquete. Haría falta un volumen de Wasmer, sin probar.
- **Copias de seguridad.** Hobby no las incluye según la tabla de precios (otra página dice 14 días; no se pudo aclarar).
- **Límites del plan:** 100 MB de base de datos, 150 GB de tráfico y 1 millón de peticiones al mes, 6 horas de CPU al mes, prioridad baja. Si se pasa de lo permitido el comportamiento no está confirmado.
- **Tarjeta de crédito:** quien creó la cuenta puede confirmar si la pidieron.

## Probar las pruebas en PHP 8.3

El proyecto se prueba en PHP 8.4, pero Wasmer corre PHP 8.3 con otras versiones de las dependencias. `deploy/wasmer/probar-en-php83.ps1` corre la suite en esa combinación, dentro de Docker y con un MySQL 8.4 desechable (no toca tu base local ni tu `.env`):

```powershell
powershell -File deploy\wasmer\probar-en-php83.ps1                                      # toda la suite (unos 10 minutos)
powershell -File deploy\wasmer\probar-en-php83.ps1 -Filtro tests/Feature/ErrorPagesTest.php
```

- **Resultado del 2026-12-12:** las 636 pruebas pasan en PHP 8.3.37 con Laravel 13.46 y Symfony 7.4.26 (4 fallaron en la primera corrida por el arranque de MySQL, ver abajo, y pasaron al repetirlas). No hizo falta cambiar ninguna prueba.
- **Pest 4 en vez de Pest 5:** Pest 5 exige PHP 8.4, así que la imagen instala Pest 4 solo para esta corrida. El `composer.json` del proyecto no cambia.
- **El truco de la espera:** MySQL, al arrancar por primera vez, levanta un servidor temporal que solo escucha por socket y luego se reinicia. Si se espera con un `ping` por socket, las primeras pruebas fallan con «Connection refused» (le pasó a las 4 de `LocalSetupTest`). El script espera con `mysqladmin ping -h 127.0.0.1`, que solo responde cuando el servidor definitivo acepta conexiones por red.
- **Costo:** la imagen pesa 1,1 GB y se queda para repetir la corrida rápido; `-BorrarImagen` la borra al terminar. Hace falta Docker Desktop encendido.

## Privacidad y seguridad

- `preparar.ps1` parte de los archivos de Git: el `.env` nunca entra, y el script se detiene si lo encuentra. La contraseña de la base de datos solo está en Wasmer y `cargar-datos.ps1` no la imprime.
- `--publish-package` publica el paquete `TU_USUARIO/mesaviva` en el registro de Wasmer: el código es visible, **sin claves**, pero con la clave de las cuentas de prueba (`mesaviva-demo`), que ya está en el código.
- La app corre con `APP_ENV=staging` a propósito: con `production` el panel de cuentas de prueba del inicio de sesión se oculta. Para una web pública de verdad, hay que cambiarlo.
- La base de datos usa TLS pero **sin verificar la cadena de certificados** (es una CA privada de Wasmer): cifra el tráfico, no autentica al servidor.

## Cómo se llegó aquí (para no repetir los errores)

1. **Error 500 en todo y «Composer detected issues in your platform»:** las dependencias pedían PHP 8.4.1 y Wasmer ofrece 8.3. Solución: regenerar `vendor` con `platform.php = 8.3.4`, quitar `require-dev` (Pest 5 pide PHP 8.4) y revisar que el código y las rutas cargan en PHP 8.3.
2. **`composer update` en una carpeta compartida de Docker se queda colgado** al descomprimir (disco de Windows lento): se instala dentro del contenedor y se copia `vendor` afuera.
3. **`package: itsfavi0/mesaviva` en `app.yaml` es un comportamiento obsoleto**: se escribe `package: .`.
4. **`wasmer app secret list` falla** con un error interno de la herramienta (7.5.0), pero `secret create` funciona.
