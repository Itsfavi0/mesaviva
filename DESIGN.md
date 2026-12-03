---
name: MesaViva
description: Restaurante fino con reserva en un plano de mesas; vino, latón, marfil y tinta, en modo claro y oscuro.
colors:
  vino: "#6b1d2e"
  vino-hondo: "#55162a"
  vino-tinte: "#efd9dc"
  marfil: "#f7f2ee"
  marfil-claro: "#fffcfa"
  marfil-sombra: "#efe7e1"
  tinta: "#1c1215"
  tinta-suave: "#66575a"
  trazo: "#d9cbc3"
  trazo-firme: "#8f7f78"
  laton: "#9a7a31"
  sobre-vino: "#fbf4ea"
  libre: "#25724a"
  libre-fondo: "#dff1e6"
  apartada: "#8a5a00"
  apartada-fondo: "#f6e7c6"
  ocupada: "#a3283d"
  ocupada-fondo: "#f6dadd"
  no-cabe: "#5b5b61"
  no-cabe-fondo: "#e6e3e3"
  noche: "#120b0d"
  noche-superficie: "#1c1114"
  noche-superficie-2: "#271820"
  noche-trazo: "#3a2d24"
  noche-trazo-firme: "#8c7650"
  pergamino: "#f2e8d5"
  pergamino-suave: "#b0a18d"
  laton-claro: "#c9a45c"
  laton-claro-hover: "#d6b36a"
  laton-tinte: "#3a2a14"
  noche-libre: "#7fcba0"
  noche-libre-fondo: "#16291f"
  noche-apartada: "#e0b050"
  noche-apartada-fondo: "#2c2210"
  noche-ocupada: "#e07a8d"
  noche-ocupada-fondo: "#351820"
  noche-no-cabe: "#a79f94"
  noche-no-cabe-fondo: "#25201f"
typography:
  display:
    fontFamily: "Cormorant Garamond, Georgia, serif"
    fontSize: "3.75rem"
    fontWeight: 600
    lineHeight: 1.1
    fontFeature: "'lnum' 1, 'tnum' 1"
  headline:
    fontFamily: "Cormorant Garamond, Georgia, serif"
    fontSize: "1.875rem"
    fontWeight: 600
    lineHeight: 1.1
    fontFeature: "'lnum' 1, 'tnum' 1"
  title:
    fontFamily: "Cormorant Garamond, Georgia, serif"
    fontSize: "1.5rem"
    fontWeight: 600
    lineHeight: 1.1
    fontFeature: "'lnum' 1, 'tnum' 1"
  body:
    fontFamily: "Jost Variable, Jost, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.5
  body-lead:
    fontFamily: "Jost Variable, Jost, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.125rem"
    fontWeight: 400
    lineHeight: 1.55
  label:
    fontFamily: "Jost Variable, Jost, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.8125rem"
    fontWeight: 600
    lineHeight: 1.4
  button:
    fontFamily: "Jost Variable, Jost, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.9375rem"
    fontWeight: 600
    lineHeight: 1.2
rounded:
  md: "10px"
  lg: "12px"
  full: "9999px"
spacing:
  xs: "4px"
  sm: "8px"
  md: "16px"
  lg: "24px"
  xl: "40px"
  touch: "44px"
components:
  button-primary:
    backgroundColor: "{colors.vino}"
    textColor: "{colors.sobre-vino}"
    typography: "{typography.button}"
    rounded: "{rounded.md}"
    padding: "0 20px"
    height: "44px"
  button-primary-hover:
    backgroundColor: "{colors.vino-hondo}"
  button-secondary:
    backgroundColor: "transparent"
    textColor: "{colors.tinta}"
    rounded: "{rounded.md}"
    padding: "0 20px"
    height: "44px"
  button-danger:
    backgroundColor: "{colors.ocupada}"
    textColor: "{colors.sobre-vino}"
    rounded: "{rounded.md}"
    padding: "0 20px"
    height: "44px"
  tarjeta:
    backgroundColor: "{colors.marfil-claro}"
    textColor: "{colors.tinta}"
    rounded: "{rounded.lg}"
    padding: "16px"
  etiqueta-libre:
    backgroundColor: "{colors.libre-fondo}"
    textColor: "{colors.libre}"
    typography: "{typography.label}"
    rounded: "{rounded.full}"
    padding: "2px 12px"
  etiqueta-apartada:
    backgroundColor: "{colors.apartada-fondo}"
    textColor: "{colors.apartada}"
    typography: "{typography.label}"
    rounded: "{rounded.full}"
    padding: "2px 12px"
  etiqueta-ocupada:
    backgroundColor: "{colors.ocupada-fondo}"
    textColor: "{colors.ocupada}"
    typography: "{typography.label}"
    rounded: "{rounded.full}"
    padding: "2px 12px"
  etiqueta-no-cabe:
    backgroundColor: "{colors.no-cabe-fondo}"
    textColor: "{colors.no-cabe}"
    typography: "{typography.label}"
    rounded: "{rounded.full}"
    padding: "2px 12px"
  sello-de-mesa:
    textColor: "{colors.tinta}"
    typography: "{typography.title}"
    rounded: "{rounded.full}"
    size: "44px"
  input:
    backgroundColor: "{colors.marfil-claro}"
    textColor: "{colors.tinta}"
    rounded: "{rounded.lg}"
    height: "44px"
  boton-tema:
    textColor: "{colors.tinta}"
    rounded: "{rounded.full}"
    size: "44px"
---

# Design System: MesaViva

Registrado a partir de lo construido (resources/css/app.css, tailwind.config.js, vistas y componentes Blade, kitchen.js y reserve-map-2d.js). Los valores del frontmatter son los del modo claro; los del modo oscuro llevan prefijo `noche-` o sufijo `-claro` (latón). En el código cada rol es una variable `--c-*` que elige entre `--l-*` y `--d-*` con `light-dark()`.

## Overview

**Creative North Star: "La mesa de Casa Alba"**

MesaViva se siente como una sala de restaurante fino con la luz baja: marfil y tinta de día, vino y latón de noche, con títulos en una serif de carta (Cormorant Garamond) y texto en una sans geométrica y limpia (Jost). El adorno es poco y casi todo es funcional: lo que más se parece a un ornamento, el anillo de latón con el número de mesa, es a la vez el dato principal de la pantalla.

El sistema tiene dos densidades. En el inicio, la carta y el flujo de reserva hay más aire (secciones de 40 a 56 px, titulares de 48 a 60 px). En las pantallas de trabajo (cocina, mesas de hoy, administración) se usa el modo «Operate»: tarjetas en rejilla, texto de lista de 18 px en cocina, títulos de 24 a 30 px y todo objetivo táctil de 44 px, para leer rápido y de pie.

El estado nunca se dice solo con color. Cada estado de mesa o reserva lleva texto y una forma de trazo propia, y el contraste se midió AA en ambos temas.

**Key Characteristics:**
- Paleta vino, latón, marfil y tinta con gemela oscura completa; el tema inicial es el del dispositivo y la persona puede fijarlo con un botón redondo.
- Dos familias: Cormorant Garamond solo para títulos, números de mesa y marca; Jost para todo lo demás. Servidas desde el proyecto con @fontsource.
- Plano de tonos: superficies con borde fino, sin sombras.
- Sello de mesa como firma visual.
- Estados por color más texto más forma de trazo.
- Objetivos táctiles de 44 px.

## Colors

Paleta cálida y baja en saturación: un vino profundo como acento único, latón para la firma, neutros teñidos de vino y tinta.

### Primary
- **Vino de Casa Alba** (#6b1d2e): botón principal, enlaces, foco y selección en modo claro. Hover en **Vino hondo** (#55162a). Seleccionado o elegido usa **Tinte de vino** (#efd9dc) como fondo.
- **Latón de noche** (#c9a45c, hover #d6b36a): en modo oscuro hace el papel de primario (botón, enlaces, foco). Texto del botón: tinta de noche (#120b0d). Fondo de elegido: #3a2a14.

### Secondary
- **Latón** (#9a7a31): solo como línea y relleno gráfico: anillo del sello, logo, subrayado del enlace activo. En modo oscuro es #c9a45c.

### Neutral
- **Marfil** (#f7f2ee) fondo de página; **Marfil claro** (#fffcfa) tarjetas y campos; **Marfil sombra** (#efe7e1) hover, paredes del plano y cabeceras.
- **Tinta** (#1c1215) texto; **Tinta suave** (#66575a) texto secundario y marcadores.
- **Trazo** (#d9cbc3) bordes de tarjeta; **Trazo firme** (#8f7f78) bordes de campos, botón secundario y plano.
- Modo oscuro: **Noche** #120b0d (fondo), #1c1114 (superficie), #271820 (superficie 2), **Pergamino** #f2e8d5 (texto), #b0a18d (texto suave), trazos #3a2d24 y #8c7650.

### Estados de mesa y reserva
Cada estado tiene un texto y un fondo propios, en claro y en oscuro:
- **Libre** (#25724a sobre #dff1e6), **Reservada/apartada** (#8a5a00 sobre #f6e7c6), **Ocupada** (#a3283d sobre #f6dadd), **No cabe tu grupo** (#5b5b61 sobre #e6e3e3). Equivalentes oscuros en el frontmatter.
- Una reserva confirmada se muestra como «reservada» y una sentada como «ocupada»; lo terminado se ve apagado (no cabe).
- Peligro (botón de borrar) reutiliza el rojo de ocupada.

### Named Rules
**The Brass Is Not Text Rule.** El latón claro (#9a7a31) no se usa como texto sobre marfil por contraste; en claro el texto de énfasis va en vino o tinta. Solo línea y relleno.
**The Never Color Alone Rule.** Un estado se lee por texto, forma de trazo y color; quitar el color deja el estado legible.
**The Pair Rule.** Cada color existe en claro y oscuro (`--l-*`/`--d-*`) y las vistas usan los nombres semánticos (bg-surface, text-fg, border-line); no se escriben clases `dark:` ni hex en las vistas.

## Typography

**Display Font:** Cormorant Garamond (con Georgia, serif), pesos 500, 600 y 500 cursiva.
**Body Font:** Jost Variable (con Jost y sans del sistema).

**Character:** Una serif de carta de vinos para títulos, y una sans geométrica clara para leer, formularios y botones. La marca escribe «Mesa» en serif y «Viva» en cursiva de color de enlace.

### Hierarchy
- **Display** (600, 3rem a 3.75rem, 1.1): título del inicio.
- **Headline** (600, 1.875rem, 1.1): título de cada página (cabecera).
- **Title** (600, 1.25rem a 1.5rem, 1.1): bloques, «Piso N», «Mesa N» en cocina y mesas.
- **Body** (400, 1rem; lead 1.125rem): párrafos, máximo `max-w-prose`; texto secundario en 0.875rem y tinta suave.
- **Label** (600, 0.8125rem): etiquetas de estado, sin mayúsculas ni espaciado ampliado.
- **Button** (600, 0.9375rem): botones.

### Named Rules
**The Lining Figures Rule.** La Cormorant trae cifras de texto (el 1 parece una I). Todo texto con números en serif lleva `lnum` y `tnum` (clase `.titulo`, sello, número del plano); el cuerpo fuerza `lining-nums`.
**The Serif Is For Names Rule.** Cormorant solo para títulos, marca y números de mesa; nunca para párrafos, formularios o botones.

## Layout

Contenedor `max-w-7xl` centrado con relleno 16/24/32 px según ancho (sm y lg). El inicio es una rejilla de dos columnas (texto y plano de ejemplo) desde `lg` con 40 a 56 px de separación; las pantallas de trabajo usan rejillas de tarjetas de 1, 2 y 3 columnas con separación 16 px y bloques separados por 24 px. Cabecera de página sobre superficie con borde inferior. Enlace «Saltar al contenido» al principio de cada página. El plano de reserva se desliza de lado en celular (ancho mínimo 720 px). Los espacios siguen la escala de Tailwind (4, 8, 12, 16, 24, 40, 56).

## Elevation & Depth

Plano de tonos. No hay sombras decorativas: la profundidad sale de la superficie (marfil claro sobre marfil, superficie 2 en hover) y de un borde de 1 px. La única sombra en el código es la del campo de formulario (`shadow-sm` de Tailwind) y el subrayado interno del enlace activo, hecho con `inset 0 -2px` en latón. El foco es un contorno de 3 px (vino en claro, latón claro en oscuro) con separación de 2 px.

### Named Rules
**The Flat Tonal Rule.** La jerarquía se hace con tono y borde; no se añaden sombras a tarjetas ni botones.

## Shapes

Esquinas suaves y círculos. Botones 10 px; tarjetas y campos 12 px; etiquetas, sello, punto de estado y botón de tema circulares (pill/círculo). Mesas en el plano: círculo, cuadrado (esquina 0.1) o rectángulo (0.15). Las paredes del plano son un rectángulo con trazo firme; la escalera, trazo punteado con peldaños.

## Components

### Buttons
- **Shape:** esquinas de 10 px, alto mínimo 44 px, relleno horizontal 20 px, Jost 600 de 15 px.
- **Primary:** fondo vino (latón en oscuro) con texto marfil; hover vino hondo.
- **Secondary:** transparente, borde trazo firme, texto tinta; hover marfil sombra.
- **Danger:** fondo rojo de ocupada, hover con más brillo.
- **Estados:** deshabilitado al 50 % y cursor no permitido; transición de 150 ms solo si la persona no pidió reducir movimiento.

### Tarjetas / Containers
- Fondo superficie, borde de 1 px (trazo), esquina 12 px, relleno 16 px (20 a 32 px en bloques grandes). Sin sombra.

### Inputs / Fields
- Alto mínimo 44 px, fondo superficie, borde trazo firme, esquina 12 px. Foco: borde y anillo en el color de foco (el contorno general se quita en campos). Deshabilitado al 60 %.

### Navigation
- Enlaces de 44 px de alto, esquina 8 px, Jost 500 de 14 px; inactivo en tinta suave con hover de superficie 2; activo con superficie 2, texto tinta y subrayado interior de latón (más `aria-current`). Marca con logo en latón y wordmark. Botón de tema circular de 44 px (luna en claro, sol en oscuro).

### Etiquetas de estado
- Pastilla con fondo y texto del estado, relleno 2×12 px, 13 px 600, y un punto de 11 px: libre = anillo, reservada = anillo punteado, ocupada = punto lleno, no cabe = anillo gris. Siempre con texto.

### Sello de mesa (signature)
- Número de la mesa en Cormorant 600 de 21,6 px dentro de un anillo de latón de 3 px, 44 px de diámetro, texto en tinta. Identifica la mesa en listas de personal, cocina y plano. En colores forzados el anillo pasa a CanvasText.

### Plano de mesas
- Mesas con relleno y trazo del estado, y borde propio: libre = trazo fino (0,1) , reservada = punteado (0,14, 0,28 0,16), ocupada = grueso (0,26), no cabe = fino y atenuado (opacidad 0,7). Elegida usa tinte de vino con trazo vino. Números con la regla de cifras alineadas.

## Do's and Don'ts

### Do:
- **Do** usar los nombres semánticos (bg-canvas, bg-surface, text-fg, text-muted, border-line, bg-primary) y dejar que el tema cambie solo.
- **Do** dar a cada estado de mesa o reserva color, texto y forma de trazo.
- **Do** mantener objetivos táctiles de 44 px y foco visible de 3 px.
- **Do** usar `.titulo` (o `lnum tnum`) en cualquier número en Cormorant.
- **Do** en pantallas de cocina, sala y administración priorizar lectura rápida (rejilla de tarjetas, texto de 18 px en listas); en inicio, carta y reserva dar más aire.
- **Do** cargar texto escrito por clientes con `textContent` cuando el DOM se arma en JS.

### Don't:
- **Don't** usar latón claro (#9a7a31) como texto sobre marfil.
- **Don't** señalar estados solo por color.
- **Don't** poner sombras decorativas ni clases `dark:` o hex fijos en las vistas.
- **Don't** usar Cormorant en párrafos, formularios o botones.
- **Don't** animar sin respetar `prefers-reduced-motion`.
