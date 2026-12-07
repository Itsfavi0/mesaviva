# 7. Por qué lo hicimos así

Las decisiones del proyecto y sus razones. Para la defensa: «¿por qué esto y no lo otro?». El diseño completo está en `docs/Diseno final - MesaViva.md`.

## Tecnología

| Decisión | Razón |
| --- | --- |
| **Laravel 13 + PHP 8.4** | El framework trae rutas, base de datos, login, validación y pruebas ya resueltos; solo escribimos lo propio de MesaViva. Tiene mucha documentación y una comunidad grande. |
| **MySQL 8** (no SQLite) | Es el que ya tenía instalado Favio, y soporta `CHECK` y los índices únicos que usamos para las reglas. SQLite no admite añadir `CHECK` a tablas existentes y las pruebas fallarían distinto de producción. |
| **Pruebas también en MySQL** (`mesaviva_testing`) | Probar con otra base escondería errores propios de MySQL. |
| **Breeze con Blade** | Login, registro y perfil ya hechos, y Blade es sencillo para aprender: HTML con datos, sin un segundo framework. |
| **Tailwind + Alpine.js** | Es lo que instala Breeze. Alpine da la interactividad justa sin escribir una app JS grande. |
| **Pest 5** (no Pest 4) | Breeze instala Pest 5 con Laravel 13; Favio aprobó el cambio el 2026-12-01. Su sintaxis (`it`, `expect`) se lee casi como una frase. |
| **Three.js** para el mapa 3D, **Chart.js** para el reporte | Librerías estándar de JavaScript, sin servidor extra. |
| **Todo en `routes/web.php`**, sin API ni Sanctum | Una sola aplicación con sesión y CSRF; no hace falta otra capa. |
| **Sin Reverb** (tiempo real): el mapa y la cocina consultan cada 10 segundos | Reverb exige otro servidor. Consultar cada 10 s es simple y suficiente para la demostración. |
| **Docker solo para el despliegue** | Para desarrollar basta PHP, Composer, Node y MySQL instalados; Docker habría sido otra cosa más que aprender y arreglar. |

## Base de datos

| Decisión | Razón |
| --- | --- |
| **Migraciones en vez de un `.sql`** | Cada cambio queda versionado en Git, cualquiera recrea la base con un comando y cada migración sabe deshacerse. |
| **Nombres en español** (tablas, columnas, modelos, códigos) | Decisión de Favio: el equipo piensa y habla en español. Se quedan en inglés lo de Laravel (`users`, `sessions`, `created_at`...), los servicios, las excepciones y los títulos de pruebas. |
| **Tablas de apoyo** (`roles`, `estados_reserva`...) con `codigo` y `etiqueta` | Se pueden listar, ordenar y traducir sin tocar código; las tablas apuntan a ellas con clave foránea. |
| **Índice único `(mesa, fecha, turno, activa)`** | La base garantiza que nunca haya dos reservas vivas en el mismo turno, incluso con dos clientes a la vez. `activa = NULL` al cancelar libera la mesa y conserva el historial. |
| **Las mesas no guardan estado** | El color del mapa (libre, apartada, ocupada) se **deriva** de las reservas. Así no hay un campo que pueda quedar desactualizado. |
| **Turnos fijos de 90 minutos** | Hace simple y verificable la regla de «sin choques». |
| **Todo pedido nace de una reserva** | Así sabemos quién pide, en qué mesa y en qué turno; el ticket es la suma de los pedidos de esa reserva. |
| **Precio copiado a `items_pedido.precio_unitario`** | Si el plato cambia de precio mañana, los tickets viejos no cambian. |
| **Fotos de los platos dentro del repositorio** (`public/images/menu`, disco `menu`) | La demostración no depende de `storage:link`, de un disco que se pueda borrar ni de internet. Funciona igual en el portátil, en Docker y en el hosting. |
| **Fotos convertidas a WebP real de 1200 px** | Las originales pesaban 36 MB y eran JPEG con extensión `.webP`. Convertidas, las 30 fotos pesan 1,3 MB y la carta carga rápido en un celular. |
| **El menú de demostración se carga con un seeder que no pisa lo que cambió el administrador** | `firstOrCreate` en vez de `updateOrCreate`: los seeders son datos iniciales, no una orden de volver al estado original. |
| **`SoftDeletes` en `platos`** | Un plato «borrado» sigue existiendo para los tickets antiguos. |
| **Desactivar en vez de borrar** (categorías, mesas, turnos con datos) | Las claves foráneas impiden borrar lo que está en uso; desactivar conserva el historial. |
| **No se borra una cuenta con reservas** | Las reservas son historial de pagos y reportes. |

## Código

| Decisión | Razón |
| --- | --- |
| **Servicios** (`app/Services/`) para las reglas | Las reglas viven en un solo lugar, los controladores quedan cortos y se prueban sin pantallas. |
| **Excepciones propias** | Cada regla rota tiene nombre y mensaje en español; el controlador muestra el mensaje exacto. |
| **La base decide el choque** (se captura el error 1062) | Un `if` previo no evita que dos personas reserven a la vez. |
| **Solo se traduce el error del índice de choques** | Otros errores de la base no deben disfrazarse de «mesa ocupada». |
| **Un solo `UPDATE` al cambiar de estado** | Evita estados a medias, como «cancelada» pero bloqueando la mesa. |
| **`rol_id` fuera de `Fillable`** | Un cliente no puede asignarse un rol enviando un campo extra en un formulario. |
| **Permisos en el servidor** (middleware `role`) | Ocultar un botón no protege nada. |
| **Tres roles** (`cliente`, `personal`, `administrador`) | Los tres papeles reales de un restaurante con reserva; el administrador accede a todo. |
| **Primero plano 2D (SVG), después 3D** | El 2D garantiza que el producto funcione; el 3D se construye encima sin riesgo. |
| **La cocina muestra solo pedidos abiertos de hoy, sin canceladas** | Un cocinero no debe preparar un pedido de una mesa que ya canceló. Al entregarse, la tarjeta se va: la pantalla es de trabajo, no un historial. |
| **El botón manda `desde` (el estado que la pantalla veía)** | Con dos pantallas, la segunda no empuja el pedido otro paso: el servidor lo rechaza con 422 y la pantalla se refresca. |
| **Cocina en JavaScript simple, igual que el plano 2D** | Un solo patrón de pantallas que consultan cada 10 s; sin librerías nuevas. |
| **Un pedido es una ronda y una reserva tiene varias** | Así se refleja cómo se come en un restaurante fino (entradas, fondos, postre) y cocina recibe tandas pequeñas. |
| **Sin estado «cancelado» en los pedidos** | Menos estados y menos código; un error se resuelve hablando con cocina. El ticket suma todos los pedidos. |
| **`place` en una transacción y bloqueando la reserva** | Un pedido nunca queda a medias ni se crea sobre una reserva que se cancela en ese instante. |
| **Medidas del salón en `config/salon.php`, no en la base** | Paredes y escalera no las cambia el administrador; un archivo lo comparten el plano 2D y el mapa 3D, y se versiona en Git. |
| **Plano SVG sin librerías, con JavaScript propio** | Son unas 400 líneas legibles y no hay que aprender un framework; el SVG se escala solo a cualquier pantalla. |
| **Consultar cada 10 s en vez de tiempo real** | Basta para reservar mesas y evita montar WebSockets (Reverb) en un proyecto de dos semanas. |

## Pantallas y estilo

| Decisión | Razón |
| --- | --- |
| **Front y back en un solo repositorio** | Es una app Laravel clásica: las pantallas son vistas Blade que el servidor arma, con sus permisos y su sesión. Separar el front obligaría a construir una API con tokens y a repetir validaciones, semanas que no hay. La separación existe dentro del repo: `resources/` (lo que se ve) y `app/`, `database/` (reglas y datos). Si hiciera falta una app móvil, las reglas ya están en los servicios y bastaría con exponerlas. |
| **Colores con nombre y dos valores (claro y oscuro)** | Las vistas dicen `text-muted` o `bg-surface`; el tema elige el valor. Cambiar un color es editar un par de líneas en `app.css`, y no hay clases `dark:` repartidas por 40 archivos. |
| **Tema inicial: el del dispositivo, con botón que recuerda la elección** | Quien tiene el celular en oscuro lo ve oscuro sin hacer nada; quien quiera otra cosa la elige y se guarda. |
| **Estados con forma además de color** | No todos distinguen verde, ámbar y rojo; cada estado lleva su propio borde y siempre su texto. |
| **Letras servidas desde el proyecto (`@fontsource`), no desde una CDN** | La demostración funciona sin internet y no se envían datos a un tercero. |
| **`laravel-lang` solo para desarrollo** | Trae los mensajes de Laravel en español ya traducidos (validación, contraseñas); sus archivos quedan en `lang/` y se suben al repo, así producción no necesita el paquete. |
| **El carrito en la carta pública, con Alpine** | Pedir es mirar la carta y tocar «Agregar»: no hace falta otra página. Alpine ya estaba instalado y alcanza para un carrito (unas 200 líneas); un framework más sería exagerado. La carta sigue siendo pública y el carrito solo aparece a quien puede pedir. |
| **El personal elige la mesa a propósito** | El selector arranca en «Elige la mesa» y el botón de enviar queda desactivado hasta elegir: un mozo con varias mesas abiertas no debe mandar un pedido a la equivocada. |
| **Nombre visible «MesaViva»** (decisión de Favio) | Casa Alba queda como base de la paleta y las letras, no como nombre. |

## Forma de trabajar

| Decisión | Razón |
| --- | --- |
| **Una tarea a la vez, prueba primero** | Verla fallar demuestra que la prueba sirve; el commit queda con algo que funciona. |
| **Un commit por tarea con el mensaje de la tarjeta** | El historial de Git se lee igual que el tablero. |
| **Revisión de código al cerrar cada hito** | Detecta problemas baratos de arreglar ahora (en el Hito 1 salieron 5 reales). |
| **Alcance recortado** (sin QR, clima, fidelidad ni recomendador de platos) | Para que el mapa 3D sí entre en 2 semanas. |
| **Asistente de IA (T24) solo si sobra tiempo** | Es un extra; no puede poner en riesgo lo esencial. |
