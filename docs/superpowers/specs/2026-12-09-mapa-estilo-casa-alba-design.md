# Mapa 3D y plano 2D con el estilo de Casa Alba: diseño

Estado: **aprobado por Favio** (2026-12-09).

## Intención y por qué

El mapa 3D y el plano 2D de `/reservar` funcionan, pero se ven **genéricos**: piso oscuro liso, sillas de cajas, mesas grises. Favio tiene un prototipo, «Casa Alba Plano 3D con escalera» (https://claude.ai/artifact/T8dLwS7ZcYuMB1cZ38SzJx), con el carácter que quiere para MesaViva: madera con veta, paredes verdes con molduras doradas, ventanales con ciudad de noche, lámparas con brillo, manteles, velas, platos, sillas de terciopelo, columnas de mármol, barra con botellas, escalera con barandas, salón privado de cristal y los dos pisos a la vez.

> «Siento que le falta el mismo estilo, el que tenemos es demasiado genérico, el de Casa Alba está mejor.» (Favio)

Es un problema de **identidad visual**, no de funciones. El mapa es lo primero que ve quien evalúa el proyecto y lo que lo hace especial.

## Metas

1. **3D con la escena de Casa Alba** (enfoque A, elegido por Favio): mismo estilo y mismos elementos, conectada a nuestros datos reales.
2. **Los dos pisos a la vez** en el 3D, con selector «Ambos pisos / Piso 1 / Piso 2», rótulos de piso y aviso al pasar el mouse por una mesa.
3. **Plano 2D con el mismo lenguaje visual** (madera, molduras de latón, mesas con mantel y vela, sillas de terciopelo, mismos números en círculo) y, en pantallas anchas, los dos pisos lado a lado.
4. Que corra bien en un **celular de gama media**: una versión «ligera» que se activa sola si el equipo va lento.
5. El edificio sigue saliendo de **`config/salon.php`** para el 2D y el 3D.

## No metas

- Modelo de Blender o archivos `.glb`; sombras en tiempo real; ciclo de día y noche; sonido.
- Cambiar reglas de reserva, el backend, el formulario de fecha, turno y personas, ni el panel de la derecha.
- Copiar la lógica de demostración del prototipo (reservas falsas, horarios cada 30 min, disponibilidad aleatoria).

## Anti-metas (lo que sería un fracaso aunque «funcione»)

- Una escena preciosa que **no corre en el celular**.
- Que las mesas dejen de leerse con claridad: libre, apartada, ocupada, no cabe y elegida deben seguir distinguiéndose **por forma** (anillo sólido, punteado, relleno, número), no solo por color.
- Perder el plano 2D como respaldo (sin WebGL, con teclado o lector de pantalla).
- Dejar el edificio escrito a mano dentro del JavaScript: debe seguir en `config/salon.php`.

## Restricciones

- **Three.js 0.187** como módulo (el prototipo usa r128 global). Al portar cambian la **gestión de color** (las texturas de canvas necesitan `colorSpace = SRGBColorSpace`) y las **unidades de luz** (desde r155 ya no existen las luces «legacy»): hay que **re-afinar intensidades** de luces y colores a ojo hasta que se vea como el prototipo.
- Las pruebas de JavaScript no existen en el proyecto: la verificación es en el navegador (capturas) y en el celular de Favio.
- El 3D se carga con `import()` solo al abrirlo; el archivo hoy pesa ~600 kB (150 kB comprimido). Las texturas son **procedurales** (se dibujan en un canvas), sin imágenes nuevas.
- El 2D es SVG dibujado por Blade (`x-plano-salon`, `x-plano-mesa`, `x-plano-mini`) y se usa también en el **inicio**, el **panel del cliente** y «Mesas de hoy»: el cambio llega a todos y hay que revisarlos.
- Quedan 5 días de plazo (alrededor del 15 de diciembre).

## Enfoques considerados

| | Qué es | Cuesta | Resultado |
|---|---|---|---|
| **A. Escena completa de Casa Alba** | Traer todos los elementos del prototipo, conectados a nuestros datos | Más trabajo y más riesgo en el celular (se mitiga con calidad «ligera») | **El mayor parecido. Elegido por Favio.** |
| B. «Inspirado en» más liviano | Mismo estilo con menos detalle | Menos riesgo | Se nota la diferencia |
| C. Solo materiales | Colores y texturas sin geometría nueva | Lo más rápido | Casi no transforma |

El prototipo ya está pensado para ser razonable: muebles instanciados (sillas, platos, copas, botellas), geometrías fusionadas, densidad de píxeles limitada, texturas procedurales y sin sombras en tiempo real. Eso hace viable la A.

## Decisiones de Favio

- Enfoque **A**.
- El motivo es el estilo, no una función que falte.

## Mis decisiones (Favio las puede corregir)

1. **La arquitectura sigue en `config/salon.php`.** Lo que el prototipo escribe a mano en JS (columnas, arañas, cuadros, apliques, estantería de botellas, salón privado de cristal, ventanales del piso 2) pasa a la configuración, con la convención de coordenadas del proyecto (el prototipo tiene el origen en el centro del salón: se suma 13 en x y 9 en z, y por eso las 19 mesas coinciden con las de R4). El 2D y el 3D leen lo mismo. Pruebas de PHP comprueban que todo cae dentro del salón.
2. **Doble altura:** `altura_entrepiso` pasa de 3,2 a **5,4 m** (la del prototipo). Sin eso las arañas, los ventanales y las columnas pierden su efecto. La prueba existente de la altura sigue valiendo (entre 2,5 y 6).
3. **La losa del mezzanine se queda como la tiene nuestra configuración** (`pisos.2.losa`, ya validada por `MesaRequest` y `Losa`); el prototipo la corta en otro punto (z = 9,6 frente a nuestro 12,4). Si queda raro a la vista se ajusta la losa **y** se revisan las mesas.
4. **Escena nocturna siempre**, en tema claro y oscuro (el prototipo es una sola escena de noche). La página alrededor sigue el tema del usuario. Lo mismo para el 2D: es una ilustración del local, no un fondo de pantalla.
5. **Los estados siguen siendo los nuestros:** libre, apartada, ocupada, no cabe y elegida, con su anillo (sólido, punteado, relleno o ninguno) y su número. El prototipo solo tiene libre, ocupada y mía.
6. **Calidad automática:** arranca «alta» en computadora y «ligera» en pantallas táctiles chicas, y baja sola a «ligera» si el promedio de cuadros es lento durante los primeros segundos (una sola vez, sin parpadeos). «Ligera» = sin brillos (sprites) ni luces puntuales, texturas más chicas, menos detalle de botellas y copas. `?calidad=ligera` o `?calidad=alta` en la dirección fuerza una, para probar.
7. **Página:** se mantienen el formulario real y el panel de reservar; el mapa gana tamaño (más alto y ancho), el selector «Ambos pisos / Piso 1 / Piso 2» sirve a las dos vistas, rótulos flotantes de piso y aviso al pasar el mouse (solo con mouse; en el celular se toca). En el 2D, «Ambos pisos» muestra los dos planos lado a lado en pantallas anchas y uno encima de otro en las angostas.
8. **Pantalla completa opcional** del mapa (botón), pensando en el celular y en la demostración. Es opcional: si complica, se deja fuera.
9. **Luces:** una luz de ambiente, una direccional y como máximo dos puntuales en calidad alta; los brillos de las lámparas son sprites.

## Etapas (con punto de revisión de Favio)

1. **Escena base del 3D:** suelo de madera, paredes verdes con molduras, ventanales con ciudad de noche, apliques, luces. *Revisión con captura.*
2. **Mobiliario y mesas:** mesas con mantel, vela, florero, platos y copas, sillas de terciopelo, columnas, barra con botellas, escalera con barandas, baranda de cristal, salón privado, plantas, arañas con brillo. Mesas conectadas a los datos reales y a los estados. *Revisión con captura.*
3. **Dos pisos a la vez e interfaz:** selector, rótulos, aviso al pasar el mouse, cámara (reutiliza la nuestra), mapa más grande. *Revisión.*
4. **Plano 2D con el mismo estilo** y los dos pisos lado a lado; revisión del inicio, el panel del cliente y «Mesas de hoy». *Revisión con captura.*
5. **Calidad ligera, rendimiento y celular:** medición de cuadros, prueba en el Android de Favio.
6. **Cierre:** revisión de código con Opus, pruebas de PHP de la configuración, guía y `CLAUDE.md`, página de resumen, README.

Cada etapa termina con las pruebas en verde, el commit y una captura o una prueba en el navegador. Si el plazo aprieta, **las etapas 1 a 3 ya dan un 3D muy distinto**, y el 2D (etapa 4) y el cierre se pueden recortar.

## Qué se deja al que construye

- Los valores exactos de luces, colores y materiales (se afinan mirando).
- Cómo partir `map3d.js` (hoy 815 líneas) en módulos: sugerencia `escena.js` (materiales, texturas), `edificio.js`, `mobiliario.js`, `mesas.js` y el resto en `map3d.js`.
- La forma exacta de las nuevas claves de `config/salon.php`.
- La escalera: el prototipo la dibuja con 30 peldaños en el costado derecho; la nuestra ya está en la configuración (`escalera`) y se adapta a la nueva altura.

## Riesgos

- **Rendimiento en el celular** (sin probar nunca en uno real): mitigado con la calidad ligera y con probar en la etapa 5, pero si aun así va lento hay que recortar detalles.
- **Afinar luces y color** al portar de r128 a r187 puede llevar más iteraciones de las que parece.
- **El tamaño de `map3d.js` crece** (se esperan +40 a 60 kB sin comprimir).
- Cambiar la altura del entrepiso afecta solo al 3D: el plano 2D no la usa.
