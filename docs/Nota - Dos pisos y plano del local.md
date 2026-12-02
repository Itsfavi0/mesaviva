# Nota: restaurante de dos pisos y plano del local (R4)

Estado: **aplicada el 2026-12-02** (después de T9 y antes de T10). Anotada ese mismo día a pedido de Favio. Lo que quedó hecho: migración `2026_12_02_120000_add_piso_y_forma_rectangular_to_mesas_table`, zonas nuevas en `ZonaSeeder`, `piso` en `Mesa`, `MesaFactory`, el JSON de disponibilidad (T8) y la pantalla «Mis reservas» (T9), y las pruebas; el diseño, el plan, la guía (`docs/guia/03-base-de-datos.md`) y las tarjetas de Trello están actualizados. Lo que **no** se hizo aquí: cargar las 19 mesas (son datos de T21) y las dos decisiones abiertas al final de esta nota.

**Decisiones de Favio (2026-12-02):** el piso va como columna `mesas.piso` (no dentro del nombre de la zona); las zonas nuevas son Salón, Ventanal, Barra, Mezzanine y Salón privado; la forma `rectangular` se añade; se aplica antes de T10.

**Ajustes que salieron de la revisión de esta nota (ya aplicados):** `piso` va después de `zona` en el JSON; las zonas del diseño anterior que ninguna mesa use se retiran con la migración `remove_old_zonas` (con `insertOrIgnore` solas no se borraban; en el seeder habrían borrado zonas creadas después, así que va en una migración que corre una sola vez); las anotaciones «(mesa del chef)» y «(entrada)» de la columna Zona de la tabla de abajo no son zonas.

**Resuelta (2026-12-02):** la **capacidad mínima por mesa** que faltaba. Favio decidió: mesa de 2 admite desde 1; de 4, desde 3; de 6, desde 5; de 8, desde 7 (capacidad menos 1 hasta la capacidad). Así una pareja no reserva la mesa de 8 (la del chef o el salón privado). Está en `Mesa::admite()`; ver `docs/guia/04-reglas-del-negocio.md`.

**Decisión abierta:** de dónde salen las **paredes, la escalera y el tamaño del salón** en T14 y T18 (propuesta: un archivo de configuración compartido por el plano 2D y el mapa 3D).

## De dónde sale

Favio hizo un prototipo del mapa 3D en un Artifact: «Casa Alba Plano 3D con escalera» (https://claude.ai/artifact/T8dLwS7ZcYuMB1cZ38SzJx). **Es solo un prototipo, no el final**: sirve de guía para el plano de R4 y para el mapa de T14 y T18, no hay que copiarlo tal cual.

Renzo entregó además `MesaViva/blender/` y `MesaViva/assets/models/mesaviva-master.glb` (20 mesas redondas de 2 y 4 personas, un solo piso). No encaja con lo que se quiere (dos pisos, mesas de 2 a 8), así que sirve de referencia visual, no de datos.

## Lo que pidió Favio

- Local de **2 pisos**, adecuado para un restaurante fino (la cantidad exacta de mesas no importa tanto).
- Mesas para **2, 4, 6 y 8 personas como máximo** (la mesa de 10 del prototipo baja a 8).
- Lo necesario para un restaurante fino: barra de vinos, mesa del chef, salón privado, ventanales.

## Qué trae el prototipo

- Salón de 26 × 18 m. Piso 1 «Salón principal» (11 mesas) y piso 2 «Mezzanine y salón privado» (8 mesas), unidos por una escalera.
- 19 mesas: 18 redondas y 1 rectangular. Con la mesa 15 en 8 personas: 5 mesas de 2, 10 de 4, 2 de 6 y 2 de 8 (78 comensales).

## Plano propuesto para R4 (borrador)

Coordenadas en la convención de la tarjeta R4: origen en la esquina superior izquierda, x hacia la derecha, z hacia abajo, en metros. El fondo del salón queda arriba y la entrada abajo. Se obtuvieron sumando 13 a x y 9 a z del prototipo.

| Mesa | Piso | Zona | Capacidad | Forma | x | z |
|---|---|---|---|---|---|---|
| 1 | 1 | Barra | 4 | redonda | 10,5 | 4,5 |
| 2 | 1 | Salón | 4 | redonda | 16,5 | 4,5 |
| 3 | 1 | Ventanal | 6 | redonda | 22,5 | 4,5 |
| 4 | 1 | Ventanal | 2 | redonda | 4,0 | 9,0 |
| 5 | 1 | Salón | 4 | redonda | 10,0 | 9,0 |
| 6 | 1 | Salón (mesa del chef) | 8 | rectangular | 16,5 | 9,0 |
| 7 | 1 | Ventanal | 4 | redonda | 22,0 | 9,0 |
| 8 | 1 | Salón (entrada) | 4 | redonda | 4,0 | 14,0 |
| 9 | 1 | Salón | 2 | redonda | 10,0 | 14,2 |
| 10 | 1 | Salón | 4 | redonda | 16,0 | 14,0 |
| 11 | 1 | Ventanal | 2 | redonda | 21,0 | 14,4 |
| 12 | 2 | Ventanal | 4 | redonda | 3,0 | 2,5 |
| 13 | 2 | Mezzanine | 2 | redonda | 7,5 | 2,5 |
| 14 | 2 | Mezzanine | 4 | redonda | 12,0 | 2,5 |
| 15 | 2 | Salón privado | 8 | rectangular | 22,0 | 4,6 |
| 16 | 2 | Ventanal | 2 | redonda | 3,0 | 6,6 |
| 17 | 2 | Mezzanine | 6 | redonda | 7,5 | 6,6 |
| 18 | 2 | Mezzanine | 4 | redonda | 12,0 | 6,6 |
| 19 | 2 | Mezzanine | 4 | redonda | 15,8 | 4,6 |

Las coordenadas son aproximadas (de un prototipo) y se pueden mover luego desde el panel del administrador (T13). Renzo debe confirmar la lista.

## ¿Hay que cambiar la base de datos? Sí, poco

El piso es el cambio de fondo. Hoy `mesas` no sabe en qué piso está cada mesa. Lo que **no** cambia: las reservas, el índice único `reservas_sin_choques_unique`, los turnos, `ReservationService` y la regla de disponibilidad (una mesa se reserva igual esté en el piso que esté).

### Cambios en la base

1. **Columna `mesas.piso`**: `unsignedTinyInteger`, valores 1 o 2 (restricción CHECK `piso IN (1, 2)`), por defecto 1 para no romper las fábricas de pruebas.
2. **`forma` acepta `rectangular`**: reemplazar la restricción `mesas_forma_valida` (hoy solo `redonda` y `cuadrada`) por `redonda`, `cuadrada` y `rectangular`. Las mesas de 8 lo necesitan.
3. **Zonas nuevas** en `ZonaSeeder` en lugar de interior, terraza y ventana: Salón, Ventanal, Barra, Mezzanine, Salón privado (a confirmar con Renzo).
4. **Cómo aplicarlo**: una migración nueva (por ejemplo `add_piso_y_forma_rectangular_to_mesas_table`) que agregue la columna y cambie la restricción, en vez de editar `create_mesas_table`, para no obligar a nadie a rehacer su base. El proyecto está en desarrollo, así que la alternativa válida es editar la migración original y correr `migrate:fresh`.

### Código y pruebas que se tocan

- `Mesa` (modelo, atributos asignables) y `MesaFactory` (campo `piso` y forma `rectangular`).
- `ZonaSeeder` y `SeedersTest` (las zonas cambian).
- `AvailabilityService::forSlot` y `GET /reservas/disponibilidad` (T8): el JSON de cada mesa suma `piso`, y `AvailabilityTest` deja de esperar solo las claves `id, numero, zona, capacidad, pos_x, pos_z, estado`.
- `resources/views/reservas/index.blade.php` (usa zonas).
- Pruebas que usan zonas: `ReservationUniquenessTest`, `RelationshipsTest`.

### Tareas y tarjetas que cambian

| Tarea | Cambio |
|---|---|
| T3 | zonas nuevas |
| T4 | columna `piso` y forma `rectangular` en `mesas` |
| T8 | `piso` en el JSON |
| T13 | CRUD de mesas con campo piso y forma rectangular |
| T14 | selector de piso en el plano 2D (un plano por piso) |
| T18 | mapa 3D con dos pisos y escalera; la altura sale del piso (y = 0 en el piso 1, y = altura de entrepiso en el piso 2) |
| T21 | seeders con estas 19 mesas |
| R4 | tabla de mesas de este documento |

También hay que actualizar: `docs/Diseno final - MesaViva.md` (esquema de tablas y diagrama), `docs/Plan de implementacion - MesaViva.md`, `docs/guia/03-base-de-datos.md` y las descripciones de las tarjetas de Trello afectadas.

## Decisiones

1. **Aprobada: columna `piso`** (permite filtrar y dibujar cada piso).
2. **Por confirmar con Favio:** las zonas nuevas y la forma `rectangular`.
3. **Por confirmar con Favio:** aplicarlo antes de T9 (recomendado: hoy solo hay una migración de mesas y ninguna pantalla que dependa de ella).
4. **Para más adelante (T18):** si el mapa 3D muestra los dos pisos con escalera como el prototipo. Ojo con el rendimiento en celulares de gama media: el prototipo es más pesado de lo que pedía T18 (geometrías simples).

## Instrucciones para el agente que lo implemente

Seguir `CLAUDE.md` (español, sin `Co-Authored-By` ni atribución a Claude en los commits, una cosa a la vez, pruebas en MySQL `mesaviva_testing`). Orden sugerido:

1. Preguntar a Favio las decisiones 2 y 3 de arriba.
2. **Pruebas primero**, verlas fallar:
   - `mesas.piso` existe, vale 1 o 2 y rechaza 0 y 3 (restricción CHECK).
   - `forma` acepta `rectangular` y sigue rechazando otros valores.
   - `forma` y `piso` por defecto de la fábrica de `Mesa` no rompen las pruebas existentes.
   - `AvailabilityService::forSlot` y `GET /reservas/disponibilidad` devuelven `piso` (actualizar la prueba que hoy exige exactamente `id, numero, zona, capacidad, pos_x, pos_z, estado`, que pasa a incluir `piso`).
3. **Migración nueva** `add_piso_y_forma_rectangular_to_mesas_table` (no editar `create_mesas_table`): agrega `piso` (`unsignedTinyInteger`, por defecto 1, CHECK `piso IN (1, 2)`) y reemplaza `mesas_forma_valida` por `redonda`, `cuadrada`, `rectangular`. `down()` debe revertir ambas cosas.
4. **Código**: `Mesa` (atributos asignables y relaciones si aplica), `MesaFactory` (`piso`, forma `rectangular`), `AvailabilityService` (agregar `piso` al arreglo de cada mesa y al `@return`), `ZonaSeeder` y `SeedersTest` (zonas nuevas, si Favio las confirma), y revisar `resources/views/reservas/index.blade.php`, `ReservationUniquenessTest` y `RelationshipsTest` por si dependían de las zonas viejas.
5. **Documentación** (explicar cada concepto nuevo con ejemplos del propio código, como pide `CLAUDE.md`): `docs/Diseno final - MesaViva.md` (esquema de tablas y diagrama), `docs/Plan de implementacion - MesaViva.md` (T3, T4, T8, T13, T14, T18, T21), `docs/guia/03-base-de-datos.md` y la sección «Estado» de `CLAUDE.md`.
6. **Trello**: actualizar las descripciones de T3, T4, T8, T13, T14, T18, T21 y R4 para que coincidan con el plan (regla de Favio: las descripciones siempre iguales al plan), y marcar los pasos de la lista «Pasos» de lo que se avance. No mover tarjetas a «Hecho»; eso lo hace Favio.
7. Correr toda la suite de pruebas, hacer un commit (mensaje en español, solo el asunto del cambio) y **detenerse**: mostrar a Favio qué quedó hecho, cómo probarlo y el resultado de las pruebas. No empezar T9 en el mismo paso.
8. El plano de R4 (tabla de arriba) no se carga en esta tarea: son datos de T21 (seeders). Aquí solo cambia la estructura.

Después, el agente revisor (Opus) revisa el cambio antes de seguir con T9.

## Otras notas sueltas de la revisión de Renzo (2026-12-02)

- **R3 fotos**: movida a Hecho. Pendiente al hacer T11: de las 30 fotos, 28 son JPEG con extensión `.webP` de 1408 px (37 MB en total); convertirlas a WebP real de 1200 px, extensión `.webp` en minúsculas, y quedarse con 8 a 12 en `public/images/menu/`. Las imágenes parecen generadas con IA; confirmar que está permitido.
- **R2 menú**: `MesaViva/carta.js` trae 30 platos con categoría y descripción, pero faltan precio, alérgenos, disponibilidad y el nombre del restaurante.
- **R1 turnos**: no hay nada entregado. Valores provisionales: 19:00, 20:30 y 22:00. El prototipo reserva cada 30 minutos, pero el diseño usa turnos fijos de 90 minutos (así se evitan los choques).
