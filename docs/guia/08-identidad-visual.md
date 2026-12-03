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
