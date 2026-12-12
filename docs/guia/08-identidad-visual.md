# 8. Identidad visual

Cómo se ve MesaViva y **por qué cambiar un color se hace en un solo lugar**. Se hizo en la tarea T16b (antes de T17), a partir del prototipo «Casa Alba» y con modo claro y oscuro.

El contexto del producto (quién lo usa y qué principios sigue) está en `PRODUCT.md`, en la raíz del proyecto. El sistema visual, en `DESIGN.md`.

## La idea en una frase

Cada color tiene un **nombre con significado** (`fg`, `surface`, `primary`, `libre`...) y **dos valores**, uno para el tema claro y otro para el oscuro. Las vistas solo usan el nombre; el tema decide el valor. Por eso no hay clases `dark:` en las vistas.

## Cómo está armado

| Capa | Dónde | Qué hace |
| --- | --- | --- |
| Valores crudos | `resources/css/app.css` | `--l-fg` (claro) y `--d-fg` (oscuro) |
| Color final | `resources/css/app.css` | `--c-fg: light-dark(var(--l-fg), var(--d-fg))`: el navegador elige según el tema |
| Nombre para Tailwind | `tailwind.config.js` | `fg: 'var(--c-fg)'`, así existen `text-fg`, `bg-fg`, `border-fg`... |
| Uso en las vistas | `resources/views/**` | `<p class="text-muted">`, `<div class="bg-surface">` |

`light-dark()` es nuevo en los navegadores (desde 2024). Para los más viejos, `app.css` define primero los colores claros y los cambia con `@media (prefers-color-scheme: dark)`; en esos navegadores el botón de tema no actúa, pero el sitio sigue el tema del dispositivo.

### Los nombres de color

| Nombre | Para qué |
| --- | --- |
| `canvas`, `surface`, `surface2` | Fondo de la página, de una tarjeta y de un bloque hundido o con hover |
| `line`, `line-strong` | Borde suave de una tarjeta; borde de un campo (se debe ver, mínimo 3:1) |
| `fg`, `muted` | Texto principal; texto secundario |
| `primary`, `on-primary`, `primary-hover` | Botón principal (vino en claro, latón en oscuro) y el texto encima |
| `brass`, `link`, `focus` | El latón del logo y del sello; enlaces; anillo de foco |
| `libre`, `apartada`, `ocupada`, `nocabe` | Los cuatro estados del plano, con su `-bg` para el fondo |
| `scrim` | La cortina oscura detrás de una ventana modal |

## El botón de tema

Sin elección, el sitio sigue el tema del **dispositivo** (`<meta name="color-scheme" content="light dark">`). El botón redondo del menú cambia ese `meta`; `resources/js/theme.js` lo hace y guarda la elección en `localStorage`.

Reglas que importan (y que se defienden fácil):

1. **Dos estados.** El botón pasa a lo contrario de lo que se ve ahora. Si ese contrario coincide con el tema del dispositivo, **borra** lo guardado (deshace el cambio); si no, lo guarda.
2. **Sin parpadeo.** Un script de tres líneas en `resources/views/partials/head.blade.php` aplica lo guardado *antes de pintar*. Si fuera parte del JavaScript normal, la página se vería un instante en el tema equivocado.
3. **Sin JavaScript, nada se rompe.** El CSS lee el `meta` con `:root:has(> head > meta[name='color-scheme'][content='dark'])`; si el script nunca corre, el `meta` queda en `light dark` y manda el dispositivo.
4. Funciona aunque `localStorage` esté bloqueado (`try/catch`): el cambio vale para esa página.

## Las piezas que se repiten

| Pieza | Clase o componente | Dónde se usa |
| --- | --- | --- |
| Botón | `.btn` + `.btn-primary` / `.btn-secondary` / `.btn-danger` (o `<x-primary-button>`...) | Todas las pantallas; 44 px de alto para el dedo |
| Tarjeta | `.tarjeta` | Bloques de todas las pantallas |
| **Sello de mesa** | `.sello` | Número dentro de un anillo latón: cocina, mesas de hoy, mis reservas, inicio |
| Etiqueta de estado | `.etiqueta` + `.etiqueta-libre` / `-apartada` / `-ocupada` / `-nocabe` + `.punto` | Plano, mesas de hoy, cocina |
| Estado de una reserva | `<x-estado-reserva :estado="...">` | Mis reservas, inicio |
| Logo | `<x-wordmark>` y `<x-application-logo>` | Menú, ingreso, registro |
| Título | `.titulo` | Títulos en Cormorant con cifras alineadas |

### Un estado nunca depende solo del color

No todos distinguen verde, ámbar y rojo. Por eso cada estado lleva **también** una forma:

| Estado | Color | Borde en el plano | Punto de la etiqueta |
| --- | --- | --- | --- |
| Libre | verde | fino | anillo |
| Reservada | ámbar | **punteado** | anillo punteado |
| Ocupada | rojo | **grueso** | punto lleno |
| No cabe tu grupo | gris | fino y apagado | anillo |

Y siempre está escrito el nombre del estado.

## Letras

Cormorant Garamond para títulos y Jost para todo lo demás, **servidas desde el propio proyecto** con `@fontsource` (se importan en `app.css`; Vite las copia a `public/build`). Así la demostración funciona aunque el aula no tenga internet.

Detalle de la Cormorant: sus cifras por defecto son «de texto» (el 1 parece una I, el 10 parece «IO», el 9 baja de la línea). En un plano o en la cocina eso confunde, así que `.titulo`, `.sello` y `.mesa-numero` fuerzan cifras alineadas con `font-variant-numeric: lining-nums`.

## Lo que hay que saber al tocar algo

- **Cambiar un color:** se edita `--l-...` y `--d-...` en `resources/css/app.css`. Después se corre `npm run build`. Nada más.
- **Un color nuevo:** se agrega el par `--l-`/`--d-`, su `--c-` en los tres bloques de `app.css` y su nombre en `tailwind.config.js`.
- **JavaScript que dibuja:** `kitchen.js` y `reserve-map-2d.js` no escriben colores: escriben **clases** (`etiqueta-libre`, `mesa-libre`...). Las clases del plano SVG están en `app.css` (`.mesa-*`, `.plano-*`).
- **Contraste:** los pares usados se midieron con la fórmula WCAG. Texto normal, mínimo 4,5:1; bordes de campos, 3:1. El latón claro no se usa como texto sobre marfil porque no llega.
- **Los campos de formulario** los pinta `@tailwindcss/forms` de blanco; `app.css` los re-pinta con la paleta (si no, en oscuro serían blancos).

## Idioma

Todo el sitio está en español. Los mensajes de Laravel (validación, contraseñas, sesión) vienen del paquete `laravel-lang/common`, que se instaló **solo para desarrollo** (`composer require --dev`): copia los archivos a `lang/es.json` y `lang/es/*.php` y esos archivos se suben al repositorio. Los textos de ingreso y perfil se pasaron de «usted» a «tú» para que suenen igual que el resto.

> Ojo: si algún día se corre `php artisan lang:update`, el paquete puede volver a pisar esos textos en «tú». Si pasa, se vuelven a editar a mano en `lang/es.json` y `lang/es/passwords.php`.

## Inicio, panel del cliente y plano de arquitecto (T16c)

Después de ver T16b, Favio dijo que el inicio y el plano se sentían «genéricos». T16c los rehízo a partir de una maqueta aprobada antes de tocar el código.

### El inicio ya no es texto fijo: usa datos reales

`HomeController` junta lo que la vista muestra:

| Parte | De dónde sale |
| --- | --- |
| «Esta noche» con las mesas libres, reservadas y ocupadas de cada turno | `AvailabilityService::proximoServicio()` y `resumen()` |
| El plano de cada piso con el estado actual de las mesas | `AvailabilityService::forSlot($fecha, $turno, null)` |
| La carta con foto, categoría y precio, y las fotos de la portada | `Categoria` con sus `platos` disponibles |

Cómo decide qué noche mostrar: **hoy**, si el local abre y todavía queda algún turno por terminar (a las 21:00 ya no aparece el primer turno); si no, **el próximo día abierto**. Por eso el título cambia entre «Esta noche», «Mañana» y «El sábado 9 de enero».

Cada botón «Elegir mesa» lleva a `/reservar?fecha=2026-12-07&turno=2`. `reserve-map-2d.js` lee esos dos datos y los usa **solo si son válidos** (fecha dentro de la ventana y en un día abierto, turno que existe); cualquier otra cosa se ignora.

> `forSlot(..., null)` significa «sin tamaño de grupo». En el inicio nadie ha dicho para cuántos viene, así que el plano muestra lo que hay reservado y no pinta «no cabe tu grupo».

### El plano: el edificio está en `config/salon.php`

Las paredes, ventanas, puerta, barra con taburetes, recepción, plantas, alfombra, baranda y rótulos de cada piso están en `config/salon.php` (`pisos.N.decoracion`), junto a la escalera. Son del edificio, no de la base de datos: el administrador mueve mesas, no ventanas. El futuro mapa 3D (T18) leerá el mismo archivo. `tests/Unit/SalonConfigTest.php` comprueba que nada quede fuera del salón.

Se dibuja con tres componentes de Blade:

| Componente | Qué dibuja |
| --- | --- |
| `<x-plano-salon :piso="1">` | El salón sin mesas: piso de madera (un patrón de tablones), paredes con doble trazo, ventanas, puerta con su arco de giro, barra, escalera con flecha |
| `<x-plano-mesa :mesa="..." estado="libre">` | Una mesa con sus sillas, su mantel y su número |
| `<x-plano-mini>` | El plano pequeño del panel del cliente, con una sola mesa resaltada |

En **reservar**, el servidor dibuja el salón de cada piso dentro de una `<template>` y el JavaScript la copia y le agrega las mesas (que cambian cada 10 segundos). Así la decoración no se repite en JavaScript.

Las **sillas** sí se calculan dos veces: en PHP (`App\Support\GeometriaMesa`, para el inicio) y en JavaScript (`sillasDe()` en `geometria-mesa.js`, para el plano 2D y el mapa 3D de reservar). Una por persona que admite la mesa; las rectangulares de 8 llevan 3 + 3 + 1 + 1. Si cambia una cuenta hay que cambiar la otra (los dos archivos lo avisan en un comentario).

Los estados siguen sin depender solo del color: libre = trazo fino, reservada = **punteado** (y sillas punteadas), ocupada = **relleno**, no cabe = apagada. La mesa elegida lleva un halo de color vino.

En la página de **reservar**, en el computador el plano va a la **izquierda** y a la **derecha** los campos de fecha, turno y personas, con la tarjeta de la mesa elegida justo debajo (una rejilla de dos columnas con `lg:col-start-*`). En el celular se apilan en el orden en que se usan: primero el día, luego el plano y al final la mesa.

### El panel del cliente es un boleto

`/dashboard` muestra la próxima reserva como un boleto: el sello grande con el número, «Hoy, primer turno», la cuenta atrás («en 6 h 17 min», «en 3 días»), «Puedes cancelar hasta las 17:00» y el plano pequeño con la mesa marcada. Cuando el personal sienta al cliente, el boleto se reemplaza por «Estás en la mesa 7» (con el enlace a la carta; el botón de pedir llega con T17). Los textos los prepara `DashboardController::boleto()`.

Debajo del boleto, el inicio del cliente cuenta más cosas (todas salen de datos reales):

| Bloque | Qué muestra |
| --- | --- |
| Tus próximas reservas | Las reservas vivas que vienen después de la del boleto (hasta 5), con «Hoy», «Mañana» o el día |
| De la carta | 4 platos con foto. Se toma una ventana de la carta que se corre un lugar por día (`dayOfYear`), así cambian solos |
| Reserva tu próxima visita | Los próximos 5 días abiertos (pestañas Hoy, Mañana, Mié. 9...), cada uno con sus turnos y las mesas libres; cada turno enlaza a `/reservar?fecha=…&turno=…` y uno sin mesas dice «Completo». Sale de `AvailabilityService::proximosServicios()` |
| Tus visitas | Cuántas reservas suyas están `completada` |
| Horarios y reglas | Los turnos, los días que abre el local y las reglas de reservar y cancelar (salen de `ReservationService`) |

### Un detalle de Tailwind que dio un error

Un botón con `class="bg-surface"` y `:class="activo ? 'bg-primary' : ''"` (Alpine) lleva **las dos clases a la vez**, y gana la que esté después en el CSS compilado: el botón activo casi no se veía. Se resolvió con el estado ARIA: el botón tiene `aria-pressed` (Alpine lo cambia) y el CSS usa la variante `aria-pressed:bg-primary`. Así el estilo sale de un solo lugar, y además se lee bien con lectores de pantalla.

## Páginas de error con la marca (2026-12-12)

Laravel busca `resources/views/errors/{código}.blade.php` cuando una petición termina en error. Hay una para cada caso que un usuario puede ver: **404** (no existe), **403** (sin permiso), **419** (sesión vencida), **429** (demasiados intentos), **500** (error del servidor) y **503** (mantenimiento). Todas son una línea que llama al componente `resources/views/components/error-page.blade.php`, que pone el código grande, el título, un mensaje y los botones «Ir al inicio» y «Volver atrás» (el 503 no lleva «Volver atrás»).

- **Usan la plantilla de invitados (`x-guest-layout`) a propósito:** no consulta la sesión ni el usuario, así que una página 500 se sigue viendo aunque el error venga de la base de datos o de la sesión.
- **No muestran el mensaje técnico** de la excepción (ni «This action is unauthorized» ni la traza). Con `APP_DEBUG=false` Laravel tampoco la enseña; la prueba lo comprueba con un error de texto «secreto».
- **Claro y oscuro** como el resto del sitio. Las respuestas JSON (el mapa, la lista de espera) no cambian: siguen devolviendo JSON con su código.
- **Para añadir otro código:** crea `errors/NNN.blade.php` con `<x-error-page codigo="NNN" titulo="…" mensaje="…" />` y añádelo a `tests/Feature/ErrorPagesTest.php`. Tras cambiar vistas hay que correr `npm run build` (Tailwind solo genera las clases que ve usadas).
