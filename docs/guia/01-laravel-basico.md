# 1. Laravel básico

## ¿Qué es Laravel?

Un **framework** de PHP: un conjunto de piezas ya hechas (rutas, base de datos, login, validación, pruebas) con una forma ordenada de usarlas. Sin framework, cada pantalla repetiría el mismo código para conectar a MySQL, proteger formularios, etc. Con Laravel escribimos solo lo propio de MesaViva.

Versiones de este proyecto: Laravel 13, PHP 8.4, MySQL 8.

## La idea central: MVC

Laravel separa el código en tres papeles:

| Papel | Qué es | Dónde está | Ejemplo en MesaViva |
| --- | --- | --- | --- |
| **M**odelo | Una tabla de la base como clase PHP | `app/Models/` | `Reserva`, `Mesa`, `Plato` |
| **V**ista | La pantalla (HTML con huecos para datos) | `resources/views/` | `dashboard.blade.php` |
| **C**ontrolador | Recibe la petición y decide qué hacer | `app/Http/Controllers/` | `ProfileController` |

A esto le sumamos una cuarta pieza propia: los **servicios** (`app/Services/`), donde viven las reglas del negocio (ver `04-reglas-del-negocio.md`).

## El camino de una petición

Cuando alguien abre `/cocina` en el navegador:

```
Navegador  →  public/index.php  →  routes/web.php  →  middleware  →  controlador  →  modelo/servicio  →  vista  →  navegador
              (entrada única)      (¿qué ruta es?)    (¿puede pasar?) (¿qué hago?)    (datos y reglas)    (HTML)
```

Paso a paso, con un ejemplo real del proyecto:

1. **`public/index.php`** recibe *todas* las peticiones y arranca Laravel. Es lo único público del servidor.
2. **`routes/web.php`** busca la ruta. Por ejemplo:
   ```php
   Route::middleware(['auth', 'role:personal'])->group(function () {
       Route::get('/cocina', fn () => 'Pantalla de cocina')->name('cocina');
   });
   ```
3. **Middleware** (`auth`, `role:personal`): filtros que corren antes. `auth` pregunta «¿inició sesión?»; `role:personal` pregunta «¿tiene el rol correcto?». Si no pasa, responde 302 (al login) o **403** (prohibido) y ahí termina.
4. **Controlador**: recibe la petición, valida datos, llama a modelos o servicios.
5. **Modelo / servicio**: leen o escriben la base y aplican las reglas.
6. **Vista**: una plantilla **Blade** (`.blade.php`) que mezcla HTML con datos. Se devuelve como respuesta.

Un código de respuesta que conviene reconocer: **200** todo bien, **302** redirección, **403** no tienes permiso, **404** no existe, **419** formulario sin token CSRF, **422** datos inválidos, **500** error nuestro.

## Las herramientas de la línea de comandos

- **`php artisan ...`**: la navaja suiza de Laravel. Ejemplos: `artisan migrate`, `artisan test`, `artisan route:list`, `artisan model:show Reserva`, `artisan serve`.
- **Composer** (`composer install`): instala las librerías de **PHP** que lista `composer.json` en `vendor/`.
- **npm** (`npm install`): instala las librerías de **JavaScript** que lista `package.json` en `node_modules/`.
- **Vite** (`npm run dev`): compila el CSS (Tailwind) y el JS (Alpine, luego Three.js) y recarga el navegador al guardar. Por eso se corren **dos** terminales al desarrollar: `php artisan serve` y `npm run dev`.

## El front-end que trae el proyecto

- **Blade**: plantillas del servidor. `{{ $nombre }}` imprime un dato (y lo escapa, para evitar ataques XSS).
- **Tailwind CSS**: estilos con clases pequeñas en el propio HTML (`class="text-center p-4"`).
- **Alpine.js**: un poco de interactividad (abrir un menú, mostrar un modal) sin escribir un programa JS grande.
- **Componentes de Blade**: un archivo en `resources/views/components/` se usa como etiqueta (`<x-danger-button>`, `<x-public-layout>`) y lo que va dentro llega como `{{ $slot }}`. Así no se repite el mismo HTML en cada pantalla.
- **Breeze**: paquete que instaló las pantallas de registro, login, recuperar contraseña y perfil, ya hechas.
- Más adelante: **Three.js** (mapa 3D) y **Chart.js** (reporte de ventas).

## Las piezas de seguridad que Laravel da gratis

- **CSRF**: cada formulario lleva un token oculto; así otra web no puede enviar formularios en nombre del usuario.
- **Contraseñas con hash**: nunca se guardan en texto; el modelo `User` las convierte con el cast `'password' => 'hashed'`.
- **Consultas preparadas**: Eloquent no concatena texto en el SQL, así que evita la inyección SQL.
- **Autorización en el servidor**: ocultar un botón no protege nada; el permiso se verifica siempre en el servidor (middleware `role`).
