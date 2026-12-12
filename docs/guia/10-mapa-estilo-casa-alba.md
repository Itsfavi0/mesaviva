# 10 · El mapa con el estilo de Casa Alba (3D y 2D)

Esta guía explica cómo está armado el mapa de `/reservar` desde que lo rehicimos con el estilo del prototipo «Casa Alba» (2026-12-09): **un local nocturno** de madera oscura, paredes verdes con molduras de latón, mantel marfil, sillas de terciopelo, arañas y ventanales con la ciudad de noche. El diseño aprobado está en `docs/superpowers/specs/2026-12-09-mapa-estilo-casa-alba-design.md` y el plan en `docs/superpowers/plans/2026-12-09-mapa-estilo-casa-alba.md`.

## Qué cambió para la persona que reserva

- La página **arranca en «Ambos pisos»** (decisión de Favio). El 3D dibuja los **dos pisos a la vez** o uno solo («Piso 1», «Piso 2»), con rótulos que flotan junto a cada piso. Con el mouse, al pasar sobre una mesa sale un aviso («Mesa 9 · 2 personas / Libre»); en pantallas táctiles se toca.
- El 2D usa el **mismo lenguaje** (madera oscura, paredes verdes con filo de latón, columnas, arañas, cuadros, apliques, jardineras y el cristal del salón privado). «Ambos pisos» dibuja los dos planos, apilados, uno debajo del otro (lado a lado, con el tope de 1280 px de ancho de la página, cada plano quedaba de ~380 px y las mesas de unos 12 px). El inicio y el panel del cliente usan el mismo plano.
- La escena es **siempre nocturna**, con tema claro u oscuro de la página: así los números y los estados se leen igual.
- Los estados no dependen solo del color: libre = anillo fino, reservada = anillo punteado, ocupada = relleno, «no cabe» = apagada, elegida = doble anillo.

## De dónde salen los datos

Del mismo archivo de siempre, `config/salon.php`. No hay otra copia del edificio:

| Clave | Qué es |
|---|---|
| `ancho`, `fondo`, `altura_entrepiso` (5,4 m) | tamaño del salón y altura a la que va el piso 2 |
| `pisos.N.escalera`, `pisos.2.losa` | la escalera y el contorno del mezzanine |
| `pisos.N.decoracion.ventanas / puerta / barra / muebles / plantas / alfombra / baranda / rotulos` | lo de siempre |
| `pisos.N.decoracion.columnas` | `[x, z]` de las columnas de mármol (piso 1) |
| `pisos.N.decoracion.lamparas` | `x, z, alto, varilla` de cada araña |
| `pisos.N.decoracion.cuadros` | `pared, pos, ancho, alto, altura` (`pos` es el centro a lo largo de la pared) |
| `pisos.N.decoracion.apliques` | `pared, pos, altura` |
| `pisos.N.decoracion.jardineras` | `[x, z]` de las macetas bajo la baranda (piso 2) |
| `pisos.N.decoracion.salon_privado` | `x, z, ancho, largo, alto` del cristal, o `null` |

`SalonConfigTest` comprueba que cada piso defina **todas** las claves (vacías o `null` si no aplican). Las mesas siguen viniendo de la base de datos y de `GET /reservas/disponibilidad`.

## Cómo está armado el 3D

`resources/js/map3d.js` es el **orquestador** (renderizador, cámara, controles, clics, rótulos, bucle de dibujo). El dibujo de la escena vive en módulos pequeños de `resources/js/map3d/`:

| Módulo | Responsabilidad |
|---|---|
| `paleta.js` | colores fijos de la escena y los estilos de cada estado de mesa |
| `texturas.js` | texturas dibujadas con canvas (madera, pared, ciudad, cuadro, brillo, insignias con el número) |
| `materiales.js` | los materiales (mantel, latón, terciopelo, cristal...) |
| `contexto.js` | medidas del salón en metros de la escena y todo lo compartido |
| `geometrias.js` | ayudas para cajas, cilindros, piezas torneadas y para fusionar geometrías |
| `edificio.js` | suelos, paredes con ventanas y molduras, cuadros, apliques, columnas, losa, baranda, escalera, salón privado |
| `mobiliario.js` | barra y botellas, recepción, arañas y las mesas (sillas, platos, copas, anillos y números) |
| `calidad.js` | elegir la calidad y vigilar los cuadros |

Ideas que conviene tener claras:

- **Lo estático se dibuja una vez.** Las mesas se construyen solo cuando cambia su posición o forma (`huellaDeMesas`). Lo que cambia con cada consulta de 10 s (anillos, rellenos, números) se actualiza con `aplicarEstados`, sin reconstruir: por eso alternar entre pisos o recibir datos nuevos no gasta memoria.
- **Muchas piezas iguales = una geometría con instancias** (`InstancedMesh`: sillas, platos, copas, botellas) y lo fijo se fusiona por piso (`mergeGeometries`).
- **Tubería de color del prototipo:** `THREE.ColorManagement.enabled = false` y salida lineal; así los colores y las luces se ven como en «Casa Alba» sin afinarlos otra vez. Las luces están en unidades físicas (la hemisférica y la direccional se multiplican por π; la `PointLight` por piso se ajustó a ojo).
- **Paredes que se ocultan:** son de altura completa, pero `ocultarParedes` oculta las que quedan entre la cámara y el salón (se ven solo las del fondo).
- **Dos pisos:** `update({ mesas, piso: 1 | 2 | 'ambos', seleccionada })`. Con `'ambos'` se muestran los dos grupos y las columnas; los clics valen en todos los pisos visibles (`pisosInteractivos`).
- **Liberar bien:** `destroy()` suelta geometrías, materiales, texturas, el renderizador y el contexto WebGL (`forceContextLoss`). Comprobado con 25 a 30 vueltas 3D/2D sin acumular lienzos ni objetos.

## Calidad: alta y ligera

- **Alta** (computadoras): luces puntuales (una por piso), brillos (sprites) y texturas completas.
- **Ligera:** sin `PointLight`, sin sprites de brillo, texturas a la mitad, botellas y copas con menos detalle y resolución de pantalla limitada a 1,5.
- Arranca en ligera si el aparato es táctil (`pointer: coarse`) y el lado menor de la ventana es de 820 px o menos. Si no, en alta.
- **Baja sola:** durante los primeros 4 segundos el mapa dibuja sin parar y `vigilarCuadros` mide el tiempo **entre** cuadros (descarta 5 de calentamiento y pausas de más de 250 ms). Si el promedio pasa de 40 ms (un aparato que limita los cuadros a 30 Hz da ~33 ms y no cuenta como lento), el mapa se reconstruye **una sola vez** en ligera (con los mismos datos) y no vuelve a subir; los mapas que se abran después en esa página (al volver del 2D) ya arrancan en ligera.
- `?calidad=alta` o `?calidad=ligera` en la dirección **fuerza** una: con `alta` nunca cambia sola.
- **Diagnóstico:** con `?diagnostico=1`, `window.__mapa3d.estadisticas()` devuelve `{ calidad, objetos, reconstrucciones, geometrias, texturas, programas, llamadas, cuadro_ms }`, y `window.__mapa3d.bajarALigera()` fuerza la bajada para probarla. Para buscar fugas: alterna 3D/2D 20 veces **en el mismo estado de vista** y compara `objetos`, `geometrias` y `texturas`.

## Cómo añadir un elemento de decoración

Ejemplo: una columna más en el piso 1.

1. **Configuración:** añade `[x, z]` a `pisos.1.decoracion.columnas` en `config/salon.php`. Si es una clave nueva, defínela en **los dos pisos** (vacía en el que no aplique) y documéntala en el comentario del archivo.
2. **Plano 2D:** dibújala en `resources/views/components/plano-salon.blade.php` (con una clase `plano-*` que defines en `resources/css/app.css`, con colores de `.plano-noche`).
3. **Mapa 3D:** dibújala en `resources/js/map3d/edificio.js` (o `mobiliario.js` si es un mueble) leyendo `salon.pisos[piso].decoracion`. Si repites la pieza muchas veces, usa instancias o fusiona la geometría.
4. **Pruebas:** `SalonConfigTest` (la clave existe en los dos pisos) y una comprobación en `ReservePageTest` de que el 2D la dibuja. Después alterna 3D/2D unas veces con `?diagnostico=1` y mira que `estadisticas()` no crezca.

## Límites conocidos

- No se probó en un celular real todavía (el 3D se verificó con la ventana del navegador, en escritorio y con tema claro y oscuro); la calidad ligera y su umbral de 40 ms se ajustarán con esa prueba.
- No hay pantalla completa ni manejo del 3D con teclado (para eso está el botón «Lista»).
- El primer cuadro tarda (compilar programas de la GPU); después queda fluido en computadora.

## Cambio del 2026-12-11: el plano 2D de `/reservar` se reemplazó por una lista de mesas

Favio probó la página en su celular y el plano 2D no funcionaba: medía 720 px (`min-w-[720px]`) y ensanchaba toda la página (el contenedor era un grid de una columna `auto`; la causa y el arreglo, `grid-cols-1`, quedaron comprobados a 389 px). Además se veía genérico al lado del 3D, así que se quitó y se dejó una **lista de mesas**.

- **Qué es:** una sección por piso («Ambos pisos» muestra las dos) con una tarjeta por mesa: número, cuántas personas admite, zona y estado. Las libres van primero y luego por número. Cada tarjeta es un `<button>` (se elige con teclado y lector de pantalla sin trabajo extra); las que no se pueden elegir llevan `aria-disabled` y al tocarlas explican por qué. El estado se distingue además del color por el estilo del borde (fino, punteado, relleno, de puntos) y por la forma del punto de la etiqueta.
- **Cuándo se ve:** al pulsar «Lista», cuando el navegador no tiene WebGL y si el 3D falla. La página arranca en 3D y en «Ambos pisos»; quien había guardado «2d» con la versión anterior cae en la lista.
- **Dónde está:** `resources/js/reserve-map-2d.js` (se conserva el nombre del archivo; ahora consulta, dibuja la lista y reserva) y `reservas/create.blade.php` (`[data-lista]`). La vista guarda `mesaviva.vista` = `3d` o `lista`.
- **Qué se conserva:** `x-plano-salon`, `x-plano-mesa` y `x-plano-mini` siguen dibujando los planos pequeños del inicio y del panel del cliente, con su CSS (`plano-*`, `.silla`, `.mesa-*`).
- **Qué se quitó:** el SVG grande de `/reservar`, su `<template>` por piso y `.plano-doble`. Ya no aplica el límite de la mesa `cuadrada` redonda en el 2D (la lista no dibuja formas).

### La foto de cada zona (2026-12-11)

Cada tarjeta de la lista lleva arriba la foto de **su zona**: Salón, Ventanal, Barra, Mezzanine y Salón privado (5 imágenes para las 19 mesas). Las mesas que no se pueden elegir salen en blanco y negro; la elegida y las libres, a color. La imagen es decorativa (`alt=""`): la zona ya está escrita en la tarjeta.

- **Dónde están:** `public/images/zonas/{nombre-de-la-zona}.webp`, de 960 × 600 px y entre 19 y 49 KB cada una (el nombre es `Str::slug` del de la zona: `salon-privado.webp`). Se cargan con `loading="lazy"`, así que el celular solo baja las de lo que se ve.
- **Cómo llegan a la página:** `ReservationController::fotosDeZonas()` revisa qué zonas de la base tienen archivo y las manda en `data-config.fotos_zonas` (`nombre => ruta relativa`). Una zona nueva sin foto se muestra sin imagen, sin error. Para añadirle una, basta copiar `{slug}.webp` a esa carpeta.
- **De dónde salieron:** son capturas del propio mapa 3D, tomadas con la cámara puesta a mano. Para repetirlas (si cambia el edificio): abre `/reservar?diagnostico=1` en 3D y, desde la consola, usa `window.__mapa3d.fotografia(true)` (oculta los anillos y los números de las mesas), `window.__mapa3d.vista({ posicion: {x, y, z}, destino: {x, y, z} })` (las coordenadas son las del salón menos 13 en x y menos 9 en z; el piso 2 está 5,4 m más arriba) y copia el lienzo con `canvas.toDataURL('image/webp', 0.8)`. La próxima consulta de 10 s vuelve a dibujar las marcas.
- **Pruebas:** `ReservePageTest` comprueba que llega la foto de una zona que la tiene, que una zona sin foto no manda nada y que las 5 fotos existen.
- **Idea para más adelante:** una foto propia por mesa, que el administrador suba desde «Mesas» (columna `foto` en `mesas`, con la de la zona como respaldo).
