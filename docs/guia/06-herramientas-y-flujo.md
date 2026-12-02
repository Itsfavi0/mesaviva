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

## Variables del `.env` que importan

| Variable | Qué hace |
| --- | --- |
| `APP_KEY` | Clave de cifrado; la crea `key:generate`. |
| `APP_DEBUG` | `true` muestra errores detallados (solo en desarrollo). |
| `APP_TIMEZONE`, `APP_LOCALE` | Zona horaria (Lima) e idioma (español). |
| `DB_*` | Conexión a MySQL. |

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
