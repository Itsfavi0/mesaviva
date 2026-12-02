# MesaViva

Plataforma web para un restaurante fino que solo atiende con reserva. El cliente reserva una mesa en un mapa 3D; hay pedidos por rondas, pantalla de cocina, ticket y reporte de ventas. Proyecto final de Programación Web 1 de Favio y Renzo (equipo de 2). Plazo: 2 semanas desde el 2026-12-01.

## Leer primero

1. `docs/Diseno final - MesaViva.md`: diseño aprobado (alcance, 17 tablas, rutas, stack, calendario, hosting).
2. `docs/Plan de implementacion - MesaViva.md`: 24 tareas (T1 a T24) en 8 hitos, con firmas, pruebas y valores exactos.
3. Tablero de Trello: https://trello.com/b/DmGZBoTR/mesaviva (una tarjeta por tarea; R1 a R4 son de Renzo).
4. `docs/guia/` (empieza por `README.md`): guía para Favio y Renzo con Laravel básico, mapa de carpetas, base de datos, reglas, pruebas, herramientas, decisiones y glosario. **Ampliar el archivo que corresponda al terminar cada tarea** y explicar cada concepto nuevo con ejemplos del propio código.
5. `docs/Plan completo restaurante con reservas 3D e IA.md`: plan original, **reemplazado**; no usarlo para decidir nada.

Si el diseño y el plan se contradicen con algo que Favio pida, preguntar antes de cambiar el diseño.

## Decisiones firmes

- Laravel 13, PHP 8.4, MySQL 8.0.46 (el que ya tiene Favio), Breeze con Blade, Tailwind (el que instale Breeze), Alpine.js, Three.js, Chart.js, Pest 5.
- **Nombres en español** (decisión de Favio, 2026-12-01): tablas, columnas, modelos (`Reserva`, `Mesa`, `Plato`...) y códigos guardados (`confirmada`, `sentada`, `recibido`...). Cada modelo declara su tabla con el atributo `#[Table]`. Se quedan en inglés las tablas de Laravel/Breeze (`users`, `sessions`, `cache`, `jobs`), sus columnas, `created_at`/`updated_at`/`deleted_at`, y servicios, controladores de flujo, excepciones y títulos de pruebas. Detalle en la sección 6 del diseño y en las restricciones globales del plan.
- **Cuántas personas admite cada mesa** (decisión de Favio, 2026-12-02): desde su capacidad menos 1 hasta su capacidad (mesa de 2: 1 a 2; de 4: 3 a 4; de 6: 5 a 6; de 8: 7 a 8). Se calcula, no se guarda: `Mesa::capacidadMinima()` y `Mesa::admite()`, usados por `ReservationService` y `AvailabilityService`. Un grupo que no encaja marca la mesa `no_cabe`.
- Todo en `routes/web.php`, con sesión y CSRF. Sin `api.php`, sin Sanctum, sin Reverb: el mapa y la cocina consultan cada 10 segundos.
- 3 roles: `cliente`, `personal`, `administrador`. Los permisos se verifican en el servidor.
- Turnos fijos de 90 minutos. El choque de reservas lo impide un índice único `(mesa_id, fecha_reserva, turno_id, activa)`, con `activa = 1` o `NULL` al cancelar.
- Las mesas no guardan estado: el color del mapa se deriva de las reservas.
- Todo pedido nace de una reserva. El precio se copia a `items_pedido.precio_unitario`.
- Primero plano 2D en SVG, después mapa 3D (garantizado). Docker solo para el despliegue, no para desarrollar. Hosting gratis es un extra.
- Fuera del alcance: Reverb, QR, clima, fidelidad, recomendador de platos, plato en 3D, varios restaurantes. El asistente de IA (T24) solo si sobra tiempo.
- La raíz del repositorio es `mesaviva\mesaviva-app` (Laravel, este `CLAUDE.md` y `docs/`). Remoto: https://github.com/Itsfavi0/mesaviva (privado, rama `main`).

## Cómo trabajar

- Hablar en español.
- Commits sin `Co-Authored-By` ni ninguna línea de atribución a Claude. El mensaje es solo el de la tarjeta.
- Subagentes: Opus para revisión de código y preguntas; Haiku para lectura rápida o tareas pequeñas.
- Una tarea a la vez, en el orden del plan: escribir la prueba y verla fallar, implementar, verla pasar y hacer un commit con el mensaje de la tarjeta. Las pruebas corren en MySQL (`mesaviva_testing`), no en SQLite.
- Detenerse al final de cada hito y mostrar a Favio qué quedó hecho, cómo probarlo y el resultado de las pruebas.
- Al cerrar cada hito, actualizar la página de resumen del proyecto (Artifact HTML, privado, para Favio y Renzo): https://claude.ai/artifact/XvuaSHgcohWk2HERCpFo9P. Las secciones «Plan» y «Dónde vamos hoy» llevan los números, y el chip «Hito N terminado» y la fecha del encabezado y del pie; no inventar cifras. Se actualiza con `Artifact read` de esa URL y republicando el HTML.
- Mover las tarjetas de Trello (En curso, En revisión) y marcar los pasos al avanzar. Favio pasa a "Hecho".
- Si algo del plan no funciona (por ejemplo Breeze con Laravel 13), parar y proponer una alternativa antes de improvisar.
- No instalar software, crear cuentas ni escribir contraseñas sin avisar a Favio. La contraseña de MySQL la pone él en el `.env`. El `.env` nunca se sube al repositorio.
- No se puede probar en un celular real: eso lo hace Favio.

## Estado (actualizar al avanzar)

- 2026-12-01: diseño y plan aprobados. Bases `mesaviva` y `mesaviva_testing` creadas por Favio. T1 hecha (commit `2d3f264`, Laravel 13.45, Breeze 2.4 con Blade, Pest 5.3 / PHPUnit 13; 25 pruebas pasan en MySQL) y tarjeta en "En revisión". T3 hecha (commit `ac55adf`: 8 tablas de apoyo con sus seeders) y tarjeta en "En revisión". Después Favio pidió nombres en español: commit `5071115` renombró tablas, columnas, seeders, documentos y tarjetas de Trello (36 pruebas pasan). T4 hecha (9 migraciones: mesas, reservas con índice único `reservas_sin_choques_unique`, categorias, platos, plato_alergeno, pedidos, items_pedido, pagos, `users.rol_id` nullable y `telefono`; 50 pruebas pasan) y tarjeta en "En revisión". T5 hecha (16 modelos en español con `#[Table]`, 10 factories, relaciones probadas; 61 pruebas pasan) y tarjeta en "En revisión". T6 hecha (middleware `EnsureRole` con alias `role`, rutas provisionales `/admin/menu` y `/cocina`, el registro asigna `cliente`; 65 pruebas pasan), tarjeta en "En revisión"; cierra el Hito 1. Revisión de código del Hito 1 con Opus hecha: `users.rol_id` ahora es obligatorio (migración 210018, la factory de usuarios crea `cliente` por defecto), `rol_id` ya no está en `#[Fillable]` (el registro lo asigna con `associate`) y se añadieron pruebas de permisos (70 pruebas pasan). Borrar la cuenta con reservas ahora muestra un aviso en vez de error 500 (decisión de Favio) y `.env.example` quedó con MySQL (71 pruebas pasan). Notas para tareas siguientes: T7 debe capturar solo el error 1062 del índice `reservas_sin_choques_unique`, y `cancel`/`markNoShow` cambian `estado_id` y `activa` juntos; T11/T13 desactivan en vez de borrar categorías, mesas y turnos con datos; T13 añade CHECK `hora_fin > hora_inicio`; decidir antes de T19/T20 si existe el estado de pedido «cancelado». T7 hecha (`ReservationService` con `book`/`cancel`/`seat`/`markNoShow` y 5 excepciones en `app/Exceptions/Reservation/`; 85 pruebas pasan), tarjeta en "En revisión". Reglas de T7: el administrador cancela sin margen de 2 horas; `seat` y `markNoShow` solo desde `confirmada` (si no, `DomainException`); un día sin fila en `dias_atencion` cuenta como cerrado; T8/T9 no deben duplicar estas reglas. T8 hecha (`AvailabilityService::forSlot` y `GET /reservas/disponibilidad` con `auth`; `completada` cuenta como `ocupada`; solo mesas activas; 95 pruebas pasan), tarjeta en "En revisión". T9 hecha (`POST /reservas` 201/409/422, `DELETE /reservas/{reserva}`, `GET /mis-reservas`, `ReservaPolicy`, `StoreReservationRequest`, límite `throttle:reservas` de 10 por minuto; la solicitud ya rechaza mesas y turnos inactivos; 113 pruebas pasan), tarjeta en "En revisión". T10 hecha (`GET /mesas` «Mesas de hoy» por piso y turno, `PATCH /reservas/{reserva}/sentar` y `/no-presentado`, `AvailabilityService::forStaff`, vista `staff/mesas`; 148 pruebas pasan), tarjeta en "En revisión"; cierra el Hito 2. Pendiente: revisión de código del Hito 2 con Opus y actualizar la página de resumen. Siguiente: Hito 3 (T11) (T2 es opcional).
- Cambio aprobado por Favio: Pest 5 en vez de Pest 4 (Breeze lo instala así). Reglas de Favio: commits sin `Co-Authored-By` de Claude; Opus para revisión de código y preguntas, Haiku para lectura rápida o tareas pequeñas.
- Pendiente de Favio: invitar a Renzo a Trello, preguntar al profesor por entregables extra, probar Wasmer (T2).
- Pendiente de Renzo: R1 turnos, R2 menú ficticio, R4 plano del local (R3 fotos entregada y en «Hecho» el 2026-12-02; falta convertirlas a WebP real en T11).
- Dos pisos (aplicado el 2026-12-02 a pedido de Favio, antes de T10): el local tiene **2 pisos** y mesas de 2, 4, 6 y 8 como máximo. Migración `2026_12_02_120000` (`mesas.piso` 1 o 2 con CHECK, por defecto 1; forma `rectangular`), zonas nuevas (Salón, Ventanal, Barra, Mezzanine, Salón privado; `ZonaSeeder` retira las viejas sin mesas), `piso` en el JSON de disponibilidad (después de `zona`) y en «Mis reservas»; 118 pruebas pasan. Plan, diseño, guía y tarjetas actualizados. El plano de R4 (19 mesas) es un borrador en `docs/Nota - Dos pisos y plano del local.md`; las mesas reales se cargan en T21. Capacidad mínima por mesa resuelta el mismo día (131 pruebas pasan; ver «Decisiones firmes»). Por decidir: de dónde salen las paredes, la escalera y el tamaño del salón en T14/T18 (propuesta: un archivo de configuración).
