# Mapa 3D y plano 2D con el estilo de Casa Alba: plan de implementación

> **Para quien lo ejecute:** usar `superpowers:subagent-driven-development` (recomendado) o `superpowers:executing-plans`. Los pasos llevan casillas (`- [ ]`).

**Meta:** que el mapa 3D y el plano 2D de `/reservar` (y el 2D del inicio, el panel del cliente y «Mesas de hoy») tengan el estilo del prototipo «Casa Alba», sin tocar las reglas de reserva.

**Arquitectura:** el edificio sigue saliendo de `config/salon.php` (que lee el 2D en Blade y el 3D en JavaScript). El 3D se parte en módulos dentro de `resources/js/map3d/` (paleta, texturas, materiales, edificio, mobiliario, calidad) y `map3d.js` queda como el orquestador con la misma API pública de hoy (`createMap3D`). La escena es **nocturna con colores propios**, sin variables del tema.

**Tecnología:** Three.js 0.187 (módulos), Vite 7, Blade + SVG para el 2D, Tailwind 3, Pest 5 para la configuración y las vistas.

**Diseño:** `docs/superpowers/specs/2026-12-09-mapa-estilo-casa-alba-design.md` (aprobado). **Prototipo a portar:** https://claude.ai/artifact/T8dLwS7ZcYuMB1cZ38SzJx (leerlo con `read_artifact`; las funciones se citan por nombre: `woodDraw`, `wallDraw`, `nightTex`, `artTex`, `badgeTex`, `buildTable`, `seatsFor`, `chandelier`, `addWall`, `addWindow`, `addFrame`, `addSconce`, `potted`, `buildStairPart`, los bloques «PISO 1» y «PISO 2», `cullWalls`, `overviewPose`, `tablePose`).

## Restricciones globales

- **Idioma:** textos, comentarios y nombres de la interfaz en español (como el resto del proyecto); nombres de módulos JS en español salvo `createMap3D` (ya existe).
- **Coordenadas del proyecto:** metros desde la esquina superior izquierda, x a la derecha, z hacia la entrada. El prototipo tiene el origen en el centro del salón: **x_proyecto = x_prototipo + 13** y **z_proyecto = z_prototipo + 9**. La escena 3D usa el centro como origen (`enX`, `enZ` de hoy).
- **`altura_entrepiso` = 5.4** (el prototipo la llama `FLOOR_H`); la prueba existente exige un valor entre 2.5 y 6.
- **Estados** (anillo y número, siempre distintos por forma): `libre` sólido, `apartada` punteado, `ocupada` relleno, `no_cabe` sin borde, `elegida` doble anillo. Los **colores de la escena** salen de `map3d/paleta.js`, no de las variables CSS del tema.
- **El 3D se carga con `import()`** solo al abrirlo (ya es así); no se añaden imágenes: texturas **procedurales** (canvas).
- **Sin sombras en tiempo real.** Como máximo **2 luces puntuales** y solo en calidad `alta`; los brillos son `Sprite`.
- **Calidad:** `'alta'` | `'ligera'`; `?calidad=ligera|alta` en la dirección la fuerza.
- **Pruebas:** las de PHP (`php artisan test`) deben seguir en verde en cada commit; tras cambiar JavaScript, `npm run build` y revisar la consola del navegador sin errores. No existen pruebas de JS: se verifica en el navegador con `estadisticas()` (tarea 2).
- **Commits** en español, sin atribución a Claude; mensaje corto tipo `feat: ...`. Detenerse y mostrar a Favio una captura al terminar las tareas 4, 5, 6 y 7.
- **No tocar** reglas de reserva, el panel de la derecha ni el formulario.

## Revisión de riesgos (lo que más puede fallar y las pruebas que lo cubren)

1. **Fugas al alternar 3D/2D o cambiar de piso:** la escena nueva crea muchas más texturas y materiales. Esperado: tras 30 alternancias, `estadisticas().texturas` y `.geometrias` vuelven al valor inicial y no hay más de un lienzo. *(Tarea 2 y tarea 6.)*
2. **Cada consulta de 10 s (`update`) no debe reconstruir el edificio ni los muebles**, solo anillos, números y estados. Esperado: sin parpadeo y el conteo de objetos de la escena no cambia entre dos `update` iguales. *(Tarea 5.)*
3. **Calidad adaptativa:** baja una sola vez y no vuelve a subir. Esperado: con `?calidad=alta` forzada no cambia nunca. *(Tarea 8.)*
4. **Mesa elegida que cambia de estado por el sondeo** mientras está elegida o con el mouse encima: el anillo debe ser coherente con el plano 2D. *(Tarea 5.)*
5. **Contraste del número y el anillo en tema claro:** la escena es oscura aunque la página sea clara. Esperado: números legibles y la leyenda de la página coincide con los anillos. *(Tarea 6.)*

---

## Mapa de archivos

| Archivo | Qué hace |
| --- | --- |
| `config/salon.php` (modificar) | Altura del entrepiso y las claves nuevas de decoración de cada piso |
| `tests/Feature/SalonConfigTest.php` (crear) | Contrato de la configuración del salón |
| `resources/js/map3d.js` (modificar) | Orquestador: renderer, cámara, controles, datos, clics, ciclo de vida |
| `resources/js/map3d/paleta.js` (crear) | Colores de la escena nocturna y de los estados |
| `resources/js/map3d/texturas.js` (crear) | Texturas procedurales (madera, pared, ciudad de noche, cuadros, brillo, sombra, insignias) |
| `resources/js/map3d/materiales.js` (crear) | Materiales compartidos y su liberación |
| `resources/js/map3d/edificio.js` (crear) | Suelos, paredes con ventanas, columnas, escalera, baranda, salón privado, plantas |
| `resources/js/map3d/mobiliario.js` (crear) | Mesas con mantel, sillas, vajilla, barra, arañas, luces |
| `resources/js/map3d/calidad.js` (crear) | Elegir y vigilar la calidad |
| `resources/js/reserve-map-2d.js` (modificar) | Selector «Ambos pisos», opciones nuevas del 3D, 2D de dos pisos |
| `resources/views/reservas/create.blade.php` (modificar) | Botón «Ambos pisos», mapa más grande, contenedor del aviso |
| `resources/views/components/plano-salon.blade.php`, `plano-mesa.blade.php`, `plano-mini.blade.php`, `resources/css/app.css` (modificar) | Plano 2D con el estilo nuevo |
| `docs/guia/10-mapa-estilo-casa-alba.md` (crear) | Guía del mapa nuevo |

---

### Tarea 1: Configuración del salón con la decoración nueva

**Archivos:** modificar `config/salon.php`; crear `tests/Feature/SalonConfigTest.php`; ajustar `tests/Feature/ReservePageTest.php` si algún valor cambia.

**Interfaces:**
- Produce (todas bajo `pisos.{1|2}.decoracion`, **presentes en los dos pisos**, vacías `[]` o `null` si no aplican):
  - `columnas`: lista de `[x, z]` (solo piso 1; sostienen el borde del mezzanine).
  - `lamparas`: lista de `['x' => float, 'z' => float, 'alto' => float, 'varilla' => float]` (arañas; `alto` = altura de la araña sobre su piso, `varilla` = largo de la varilla).
  - `cuadros`: lista de `['pared' => 'arriba|abajo|izquierda|derecha', 'pos' => float, 'ancho' => float, 'alto' => float, 'altura' => float]` (`pos` medido a lo largo de la pared, `altura` del centro sobre el piso).
  - `apliques`: lista de `['pared' => ..., 'pos' => float, 'altura' => float]`.
  - `jardineras`: lista de `[x, z]` (solo piso 2, bajo la baranda).
  - `salon_privado`: `null` o `['x', 'z', 'ancho', 'largo', 'alto' => 2.6]` (solo piso 2: el cristal del salón privado).
- Cambia: `altura_entrepiso` pasa a `5.4`.
- Los **valores** salen del prototipo (bloques «PISO 1» y «PISO 2» y `buildTable`), convertidos con la regla de coordenadas de arriba; las columnas y las jardineras se ajustan al borde real de **nuestra** losa (`z = 12.4`), no al del prototipo.

- [ ] **Paso 1: escribir la prueba que falla.** `SalonConfigTest` con estas pruebas (nombres en inglés como el resto): `it('gives each floor every decoration key')` (las seis claves existen en los dos pisos), `it('keeps every decoration inside the hall')` (todo punto con `0 <= x <= ancho` y `0 <= z <= fondo`), `it('hangs the chandeliers above the floor they belong to')` (`0 < alto < altura_entrepiso` y `varilla >= 0`), `it('puts the private room on the slab and away from the stairs')` (las cuatro esquinas pasan `App\Support\Losa::dentroDelContorno` y el rectángulo no cruza la escalera), `it('places the columns under the edge of the mezzanine')` (cada columna a menos de 1 m del borde `z = 12.4` de la losa) y `it('has the double height of the prototype')` (`altura_entrepiso === 5.4`).
- [ ] **Paso 2: ver que falla** con `php artisan test tests/Feature/SalonConfigTest.php` (faltan claves).
- [ ] **Paso 3: completar `config/salon.php`** con la altura y las claves nuevas; actualizar el comentario de cabecera que dice qué lee cada archivo.
- [ ] **Paso 4: ver que pasa** con `php artisan test tests/Feature/SalonConfigTest.php tests/Feature/ReservePageTest.php tests/Feature/Admin/LocalSetupTest.php` y después la suite completa.
- [ ] **Paso 5: commit** `feat: decoración del salón con el estilo de Casa Alba`.

---

### Tarea 2: Partir `map3d.js` en módulos (sin cambiar lo que se ve) y añadir `estadisticas()`

**Archivos:** crear `resources/js/map3d/paleta.js`, `texturas.js`, `materiales.js`, `edificio.js`, `mobiliario.js`; modificar `resources/js/map3d.js`.

**Interfaces:**
- `paleta.js` exporta `PALETA` (objeto de colores hexadecimales con nombre: suelo, pared, latón, terciopelo, mantel, vela, etc., más `ESTADOS`: `{ libre, apartada, ocupada, no_cabe, elegida }` cada uno `{ anillo, relleno, texto, borde: 'solido'|'punteado'|'ninguno'|'doble' }`) y `ESTILOS_DE_MESA` con la misma forma que hoy (`ESTILOS` de `map3d.js`).
- `createMap3D(container, opciones)` conserva su firma y añade al objeto que devuelve: `estadisticas(): { calidad: 'alta'|'ligera', geometrias: number, texturas: number, programas: number, llamadas: number, cuadro_ms: number }` (de `renderer.info` y del promedio de los últimos 60 cuadros).
- Cada módulo exporta funciones que reciben un contexto y devuelven `THREE.Group`; **ninguno** guarda estado fuera de lo que devuelve, para poder liberar todo en `destroy()`.

- [ ] **Paso 1:** extraer sin cambiar el comportamiento: lo de «El edificio» a `edificio.js` (`construirEdificio(ctx): { piso1: Group, piso2: Group }`), lo de «Las mesas» a `mobiliario.js` y los colores a `paleta.js`. El tema claro/oscuro sigue funcionando como hoy en esta tarea.
- [ ] **Paso 2:** añadir `estadisticas()` y `window.__mapa3d = instancia` **solo si la dirección trae `?diagnostico=1`** (para medir desde el navegador).
- [ ] **Paso 3: verificar.** `npm run build` sin errores; abrir `/reservar` en el navegador, correr 30 alternancias 3D/2D (el guion de la revisión anterior: un solo lienzo, sin errores de consola) y comprobar con `?diagnostico=1` que `__mapa3d.estadisticas().texturas` y `.geometrias` son iguales antes y después. La captura debe verse **igual que hoy**.
- [ ] **Paso 4:** `php artisan test` en verde. **Commit** `refactor: mapa 3D en módulos y diagnóstico`.

---

### Tarea 3: Paleta nocturna, texturas, materiales y luces

**Archivos:** `resources/js/map3d/paleta.js`, `texturas.js`, `materiales.js`; `resources/js/map3d.js`.

**Interfaces:**
- `crearTexturas(calidad: 'alta'|'ligera'): Texturas` con: `madera`, `pared`, `brillo`, `sombra` (círculo difuso), `ciudad(semilla: number)`, `cuadro(semilla: number)`, `insignia(numero: number, estilo: string): THREE.Texture`, y `liberar(): void`. **Todas** las texturas de color llevan `colorSpace = THREE.SRGBColorSpace`. En `'ligera'` el tamaño de madera y pared baja a la mitad.
- `crearMateriales(texturas, calidad): Materiales` con los de `M` del prototipo (`mantel`, `latón`, `terciopelo`, `madera oscura`, `mármol`, `vidrio`, `cristal de panel`, `plato`, `vela`, `llama`, `flor`, `hoja`, …) y `liberar(): void`.
- Portar `woodDraw`, `wallDraw`, `nightTex`, `artTex`, `badgeTex` del prototipo al módulo, parametrizando el tamaño por calidad.

- [ ] **Paso 1:** reemplazar `colorDe` y el observador del tema en `map3d.js` por `PALETA`; **quitar** el `MutationObserver` de `meta[name=color-scheme]` y el `matchMedia('(prefers-color-scheme: dark)')` del 3D (la escena ya no depende del tema) y su limpieza en `destroy()`.
- [ ] **Paso 2:** luces para r187: `HemisphereLight`, una `DirectionalLight` y, en calidad `alta`, dos `PointLight`. Re-afinar intensidades **a ojo** hasta que la madera y las paredes se parezcan a la captura del prototipo (en r155+ las intensidades no son las de r128).
- [ ] **Paso 3: verificar.** Captura del piso 1 vacío con suelo de madera, paredes verdes y luz cálida comparada con la captura del prototipo; consola sin errores; `estadisticas().texturas` estable tras 30 alternancias.
- [ ] **Paso 4: commit** `feat: paleta, texturas y materiales de Casa Alba en el 3D`.

---

### Tarea 4: El edificio de Casa Alba *(revisión de Favio con captura)*

**Archivos:** `resources/js/map3d/edificio.js`, `resources/js/map3d.js`.

**Interfaces:**
- `construirEdificio({ salon, paleta, materiales, texturas, calidad }): { piso1: Group, piso2: Group, paredes: ParedOculta[] }` donde `ParedOculta = { grupo: Group, px: number, pz: number, ox: number, oz: number }` (posición y normal hacia afuera, como en `cullWalls` del prototipo).
- `ocultarParedes(paredes: ParedOculta[], camara: THREE.Camera): void`: oculta la pared cuya cara exterior mira a la cámara.

- [ ] **Paso 1:** reemplazar las paredes bajas («casa de muñecas») por **paredes de altura completa** con textura de pared, molduras de latón, ventanales con la ciudad de noche (`ventanas` del config), cuadros (`cuadros`), apliques (`apliques`) y la puerta de terciopelo (`puerta`); `ocultarParedes` se llama cada cuadro.
- [ ] **Paso 2:** suelo de madera (piso 1 con borde de latón; piso 2 como **losa** con la forma de `losa` y el hueco de la escalera, como hoy), columnas de mármol bajo el borde del mezzanine (`columnas`), baranda de cristal con pasamanos de latón (`baranda`) y jardineras (`jardineras`), salón privado de cristal (`salon_privado`), plantas (`plantas`).
- [ ] **Paso 3:** escalera de la configuración (`escalera`) con peldaños de madera, contrahuellas, zancas y barandas con balaustres (portar `buildStairPart`), adaptada a `altura_entrepiso = 5.4`.
- [ ] **Paso 4: verificar.** `npm run build`; captura del 3D con los dos pisos (por ahora la vista de piso 1 y la de piso 2 por separado) y mostrar a Favio. Consola sin errores.
- [ ] **Paso 5: commit** `feat: edificio de Casa Alba en el 3D`.

---

### Tarea 5: Mobiliario, mesas y luces conectadas a los datos *(revisión de Favio con captura)*

**Archivos:** `resources/js/map3d/mobiliario.js`, `resources/js/map3d.js`.

**Interfaces:**
- `construirMobiliario({ salon, mesas, paleta, materiales, texturas, calidad }): { piso1: Group, piso2: Group, mesas: Map<number, VistaDeMesa> }` con `VistaDeMesa = { anillo: Mesh, relleno: Mesh, insignia: Sprite, zonaDeToque: Mesh }`.
- `aplicarEstados(vistas: Map<number, VistaDeMesa>, mesas: object[], seleccionada: number|null, hover: number|null, texturas: Texturas): void`: **solo** cambia colores, opacidad, textura de la insignia y escala; **no** crea ni destruye objetos.
- La escena de mesas **se construye una vez por conjunto de mesas** (las mesas del servidor no cambian entre sondeos); `update()` llama a `aplicarEstados`, no a una reconstrucción.

- [ ] **Paso 1:** mesas con mantel (redonda y rectangular, esta última con camino de mesa), vela con llama y brillo, florero, y por silla: silla de terciopelo con patas de latón, plato y copa **instanciados** (`InstancedMesh`); las sillas siguen las de `resources/js/geometria-mesa.js` (`sillasDe`) para que el 2D y el 3D coincidan.
- [ ] **Paso 2:** barra de mármol con estantería de botellas detrás (derivada de `barra`, instanciada, 3 repisas) y taburetes (`taburetes`), mueble de recepción (`muebles`), arañas (`lamparas`) con aros de latón, esferas cálidas y brillo; en calidad `alta`, hasta dos `PointLight` junto a las arañas del piso 1.
- [ ] **Paso 3:** anillo y relleno bajo cada mesa con los estilos de `ESTADOS` (anillo sólido, punteado, relleno, ninguno, doble) y la insignia con el número; `aplicarEstados` según la prueba del párrafo anterior.
- [ ] **Paso 4: verificar** (riesgos 2 y 4). En el navegador, con `?diagnostico=1`: (a) dos `update` seguidos con los mismos datos no cambian `escena.children`/`estadisticas().llamadas`; (b) cambiar una mesa de `libre` a `ocupada` (editar `estado` en los datos del sondeo) cambia su anillo e insignia sin reconstruir; (c) una mesa elegida que pasa a `ocupada` mantiene la selección coherente con el 2D. Captura con las 19 mesas y mostrar a Favio.
- [ ] **Paso 5: commit** `feat: mesas y mobiliario de Casa Alba en el 3D`.

---

### Tarea 6: Los dos pisos a la vez e interfaz *(revisión de Favio)*

**Archivos:** `resources/js/map3d.js`, `resources/js/reserve-map-2d.js`, `resources/views/reservas/create.blade.php`.

**Interfaces:**
- `createMap3D(container, { salon, onSelect, onError, describirMesa, calidad })`, con `describirMesa(mesa): { titulo: string, detalle: string }` (lo da `reserve-map-2d.js`: «Mesa 7 · 4 personas» y «Libre» / «Ocupada en este turno» / «No cabe tu grupo»).
- `update({ mesas, piso: 1 | 2 | 'ambos', seleccionada })`: con `'ambos'` se muestran los dos pisos y `ocultarParedes`; con `1` o `2`, uno solo.
- `estado.piso` en `reserve-map-2d.js` admite `'ambos'`; en la página hay tres botones: **Ambos pisos**, **Piso 1**, **Piso 2** (`data-piso="ambos|1|2"`), con «n libres» en los de piso.

- [ ] **Paso 1:** poses de cámara para `'ambos'` (portar `overviewPose` y `tablePose`, adaptados a nuestro `vistaGeneral`/`acercar`), rótulos flotantes de piso (DOM dentro del contenedor, posicionados con `project`) y aviso al pasar el mouse (`pointermove` con `pointerType === 'mouse'`, texto de `describirMesa`, `role="tooltip"`); en pantalla táctil el aviso no aparece.
- [ ] **Paso 2:** botón «Ambos pisos» en `create.blade.php`; el contenedor del 3D más grande (`h-[30rem] sm:h-[38rem] lg:h-[44rem]`) sin atrapar el desplazamiento de la página en el celular (dejar un margen para deslizar); el 2D con `'ambos'` de momento muestra el piso 1 (la tarea 7 lo completa).
- [ ] **Paso 3: verificar** (riesgos 1 y 5). 30 alternancias 3D/2D y cambios entre «Ambos / Piso 1 / Piso 2»: un solo lienzo, `estadisticas().texturas` y `.geometrias` estables; en **tema claro** y **tema oscuro** los números y anillos se leen y la leyenda de la página coincide con los anillos. Mostrar captura.
- [ ] **Paso 4:** `php artisan test` (las pruebas de `ReservePageTest` que miran botones de piso se ajustan) en verde. **Commit** `feat: dos pisos a la vez, rótulos y aviso en el 3D`.

---

### Tarea 7: Plano 2D con el mismo estilo *(revisión de Favio con captura)*

**Archivos:** `resources/views/components/plano-salon.blade.php`, `plano-mesa.blade.php`, `plano-mini.blade.php`, `resources/css/app.css`, `resources/js/reserve-map-2d.js`, `tests/Feature/ReservePageTest.php`.

**Interfaces:**
- `<x-plano-salon :piso="1|2" :uid :simple />` conserva sus propiedades. Nuevas clases CSS con prefijo `plano-` (suelo de madera con tablones, paredes verdes con trazo de latón, ventanales azul noche, mesas con mantel y vela, sillas de terciopelo, columnas, lámparas, cuadros) **fijas a la paleta nocturna** (no a las variables del tema).
- En `reserve-map-2d.js`, con `estado.piso === 'ambos'` se dibujan los dos SVG: lado a lado desde `lg` y apilados en pantallas angostas; las mesas de cada piso son las de ese piso.

- [ ] **Paso 1: prueba que falla.** En `ReservePageTest`: `it('draws the new decoration of the hall in the 2D plan')` (la plantilla de cada piso contiene columnas, lámparas y, en el piso 2, el salón privado) y `it('offers the three floor buttons')` (`data-piso="ambos"`, `"1"` y `"2"`).
- [ ] **Paso 2:** implementar el estilo en `plano-salon` (usar la decoración nueva de la tarea 1), `plano-mesa` (mantel, vela, sillas de terciopelo) y las clases de `app.css`; `plano-mini` (panel del cliente) con una versión **simple** (sin tablones ni vela).
- [ ] **Paso 3:** dibujar los dos pisos con `'ambos'` en `reserve-map-2d.js`.
- [ ] **Paso 4: verificar.** `php artisan test`; en el navegador revisar `/reservar` (2D, un piso y ambos pisos), el **inicio** (`/`), el **panel del cliente** (`/dashboard`) y **«Mesas de hoy»**: sin textos cortados ni solapamientos, en tema claro y oscuro; los estados se distinguen por forma. Captura para Favio.
- [ ] **Paso 5: commit** `feat: plano 2D con el estilo de Casa Alba`.

---

### Tarea 8: Calidad ligera, rendimiento y celular

**Archivos:** `resources/js/map3d/calidad.js`, `resources/js/map3d.js`, `resources/js/map3d/{texturas,materiales,edificio,mobiliario}.js`.

**Interfaces:**
- `elegirCalidad({ ancho: number, alto: number, tactil: boolean, forzada: 'alta'|'ligera'|null }): 'alta'|'ligera'`: forzada manda; si no, `'ligera'` cuando `tactil` y el lado menor es `<= 820`.
- `vigilarCuadros({ ventanaMs: 4000, umbralMs: 33, alLento: () => void }): { cuadro(ahoraMs: number): void, detener(): void }`: si el promedio de duración de los cuadros de los **primeros 4 segundos** supera `umbralMs`, llama a `alLento` **una sola vez**.
- Calidad `'ligera'`: sin `PointLight`, sin sprites de brillo, texturas a la mitad, botellas y copas reducidas; `alLento` reconstruye la escena una vez en ligera (no vuelve a subir).

- [ ] **Paso 1:** implementar `calidad.js` y conectarlo (`?calidad=` forzada y automática).
- [ ] **Paso 2: verificar.** Con el navegador en modo celular emulado y con `?calidad=ligera`, `estadisticas().llamadas` baja respecto de `alta`; con `?calidad=alta` forzada no cambia nunca de calidad (riesgo 3).
- [ ] **Paso 3: prueba en el celular de Favio** (necesita abrir el servidor a la red local con permiso de Favio): abrir `/reservar`, 3D, girar, pellizcar, tocar una mesa, cambiar entre «Ambos / Piso 1 / Piso 2», reservar; anotar los cuadros por segundo (`?diagnostico=1` muestra `cuadro_ms`). Si es lento, recortar detalle de la calidad ligera hasta que baje de 33 ms.
- [ ] **Paso 4:** `php artisan test` y `npm run build` en verde. **Commit** `feat: calidad ligera automática para el mapa 3D`.

---

### Tarea 9: Cierre

**Archivos:** `docs/guia/10-mapa-estilo-casa-alba.md` (crear), `docs/guia/04-reglas-del-negocio.md` (solo la sección del 3D), `CLAUDE.md`, `README.md`, página de resumen (artifact), Trello y el vault.

- [ ] **Paso 1:** guía 10: cómo está armada la escena (módulos), de dónde salen los datos (`config/salon.php`), calidad y diagnóstico, y cómo añadir un elemento de decoración (config + 2D + 3D).
- [ ] **Paso 2:** revisión de código con Opus del cambio completo (lo pide Favio al llegar aquí); aplicar lo que salga con pruebas primero.
- [ ] **Paso 3:** `php artisan test` completo en verde; actualizar `CLAUDE.md` (estado), el README (capturas descritas, `?calidad=`), Trello (tarjeta nueva en «En revisión») y la página de resumen; subir con `git push`.
- [ ] **Paso 4: commit** `docs: guía del mapa con el estilo de Casa Alba`.

---

## Autorrevisión

- **Cobertura del diseño:** meta 1 (3D completo) → tareas 3, 4 y 5; meta 2 (dos pisos, selector, rótulos, aviso) → tarea 6; meta 3 (2D con el mismo estilo y dos pisos) → tarea 7; meta 4 (calidad ligera y celular) → tarea 8; meta 5 (la configuración sigue siendo la fuente) → tarea 1. Decisiones 1 a 9 del diseño: 1 y 2 → tarea 1; 3 (losa) → tarea 4 («la forma de `losa`»); 4 (escena nocturna) → tarea 3; 5 (estados) → tareas 2 y 5; 6 (calidad) → tarea 8; 7 (página) → tarea 6; 8 (pantalla completa opcional) → **no incluida**: el diseño la marca opcional y se deja fuera para cuidar el plazo; si sobra tiempo es una tarea nueva; 9 (luces) → tareas 3 y 5.
- **Consistencia de nombres:** `estadisticas()`, `describirMesa`, `aplicarEstados`, `construirEdificio`, `construirMobiliario`, `ocultarParedes`, `elegirCalidad` y `vigilarCuadros` se usan con la misma firma en todas las tareas.
- **Proporción:** el plan fija nombres, firmas, valores y comprobaciones; la geometría y los números exactos de luces y colores quedan a quien construye, mirando el prototipo.
