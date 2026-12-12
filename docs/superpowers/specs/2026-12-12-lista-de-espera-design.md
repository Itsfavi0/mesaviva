# Lista de espera para turnos llenos: diseño

Estado: **aprobado por Favio** (2026-12-12). Diseño corto: es una función mediana que se apoya en lo que ya existe.

## Intención y por qué

Favio quiere **una función más** para MesaViva y no quiere seguir con los pedidos (siguen apagados con `PEDIDOS_ACTIVOS=false`; no se borra su código sin que él lo confirme). Pidió que se la propusiera directamente.

MesaViva solo atiende con reserva. Un turno lleno es una venta perdida, y las cancelaciones dejan mesas libres que nadie sabe que existen. La **lista de espera** convierte ese hueco en una reserva: el cliente se anota cuando no hay mesa y el sistema le avisa cuando alguien cancela.

## Metas

1. Un cliente sin mesa disponible para su grupo en una fecha y turno puede anotarse en la lista de espera de ese turno.
2. Cuando se cancela una reserva de ese turno y la mesa liberada le sirve, el primero de la fila al que le quepa recibe un aviso dentro del sitio, con un enlace a `/reservar` con la fecha y el turno ya elegidos.
3. El cliente ve sus esperas, puede salir de ellas y deja de esperar solo cuando reserva ese turno.
4. Es demostrable en 2 minutos: Luis se anota en un turno lleno, se cancela la reserva de Ana y a Luis le aparece el aviso.

## No metas

- Correo, SMS o notificaciones del navegador (hoy `MAIL_MAILER=log`: no se podría ver ni demostrar).
- Reservar la mesa automáticamente por el cliente, o guardársela un rato con un temporizador.
- Pantalla de administración de la lista, ni reportes de «demanda no atendida».
- Tocar el mapa 3D, los pedidos o las reglas de capacidad.

## Anti-metas (sería un fracaso aunque «funcione»)

- Avisar de una mesa a la que el grupo **no cabe** (mesa de 8 para 2 personas).
- Que alguien se salte la fila: el aviso va al que se anotó primero entre los que caben.
- Que un fallo al avisar **deshaga o bloquee la cancelación** de quien canceló.
- Que se pueda anotar quien **todavía tiene mesa libre** (debe reservar) o quien **ya tiene una reserva activa** en ese turno.

## Restricciones

- Todo en español y en `routes/web.php`, con sesión y CSRF; sin `api.php`. Servicios y excepciones en inglés, como el resto.
- Reutilizar `AvailabilityService`, `Mesa::admite()` y las reglas de `ReservationService`; **no duplicar** reglas (T8/T9 ya lo exigen). El JSON de `GET /reservas/disponibilidad` conviene dejarlo como está (lo usan el 3D, la lista y las pruebas).
- Un cliente por fecha y turno: se sigue la convención del proyecto (`activa` vale `1` o `NULL` y entra en un índice único).
- Pruebas en Pest sobre MySQL (`mesaviva_testing`), con prueba primero. Quedan pocos días de plazo (~15 de diciembre): nada de esto debe quitar tiempo al ensayo de la demostración y a la prueba en el celular.

## Enfoques considerados

| | Qué es | Veredicto |
|---|---|---|
| **A. Aviso dentro del sitio al primero que cabe** | Al cancelar, se busca al primero de la fila al que le sirve la mesa liberada y se le marca el aviso; lo ve en su panel | **Elegido.** Simple, demostrable sin correo, sin temporizadores |
| B. Aviso por correo | Igual, pero con un `Mail` | Descartado: el correo solo escribe al log y pide credenciales; no se vería en la demostración |
| C. Reservar sola la mesa del que espera | La mesa se asigna al instante | Descartado: sorprende al cliente, choca con el tope de 2 reservas pendientes y deja reservas que nadie confirmó |
| D. Guardar la mesa N minutos | Aviso con reloj; si no responde, pasa al siguiente | Descartado: pide un proceso programado y estados extra; demasiado para el plazo |

Variante dentro de A, que también se decidió: avisar **solo al primero** que cabe (y no a todos los de la fila), porque avisar a cinco personas de una sola mesa genera cuatro decepciones.

## Diseño

**Datos.** Tabla nueva `lista_espera`: `id`, `user_id`, `turno_id`, `fecha_reserva`, `personas`, `estado`, `avisada_en` (nullable), `activa` (`1` o `NULL`), `created_at`, `updated_at`. Estados guardados en español: `esperando`, `avisada`, `atendida`, `cancelada`. Índice único `(user_id, fecha_reserva, turno_id, activa)` (una espera viva por cliente, fecha y turno) y CHECK sobre `estado` y `personas` (1 a 8). Modelo `ListaEspera` con `#[Table]` y factory.

**Servicio `WaitlistService`** (`app/Services/WaitlistService.php`) con excepciones en `app/Exceptions/Waitlist/`:
- `join(User, Turno, CarbonImmutable $fecha, int $personas)`: exige día abierto y dentro de la ventana de reservas (las mismas comprobaciones de `ReservationService`), exige que **no haya ninguna mesa `libre`** para ese grupo (`AvailabilityService::forSlot`), y que el cliente no tenga reserva activa en ese turno. Si no se cumple, excepción (422 en HTTP).
- `leave(ListaEspera, User)`: solo su dueño; pasa a `cancelada` y `activa = NULL`.
- `notifyOnCancellation(Reserva $cancelada)`: busca las esperas `esperando` de la misma fecha y turno por orden de llegada y elige la primera cuyo `personas` cabe en la mesa de la reserva cancelada (`Mesa::admite`) y cuyo cliente no tiene ya reserva activa en ese turno; la pasa a `avisada` con `avisada_en = now()`. Una cancelación avisa a **una** persona.
- `resolveOnBooking(User, Turno, fecha)`: al reservar ese turno, sus esperas de esa fecha y turno pasan a `atendida`.

**Ganchos.** `ReservationService::cancel` llama a `notifyOnCancellation` **después** de que la cancelación ya se guardó; si avisar falla, se registra el error y la cancelación queda (no se deshace). `ReservationService::book` llama a `resolveOnBooking` dentro de su transacción.

**Rutas** (con `auth`, dentro de `routes/web.php`): `POST /lista-espera` (limitador propio, como `reservas`) y `DELETE /lista-espera/{espera}` con una policy: solo su dueño.

**Pantallas.**
- `/reservar`: si, con el grupo elegido, ninguna mesa está libre, se muestra «No quedan mesas para N en este turno» con el botón «Avisarme si se libera»; si ya está en la lista, «Estás en la lista de espera» con «Salir». El servidor decide; el JS solo muestra. La página recibe las esperas del cliente al cargarse (no cambia el JSON de disponibilidad).
- Panel del cliente (`/dashboard`): arriba, el aviso «Se liberó una mesa · Sáb 13, 20:30 · 4 personas» con «Reservar ahora» (lleva a `/reservar?fecha=…&turno=…`); y una lista «Tus esperas» con «Salir de la lista». Una espera deja de mostrarse cuando pasa la fecha o cuando el turno ya no se puede reservar.

**Pruebas (Pest).** Anotarse bien; rechazo con mesa libre; rechazo duplicado; rechazo si ya tiene reserva en ese turno; fuera de ventana y día cerrado; cancelar avisa al primero que cabe y a nadie más; salta a quien no le cabe la mesa liberada y a quien ya reservó ese turno; no avisa en otra fecha u otro turno; cancelar por el administrador también avisa; reservar cierra la espera; salir de la lista solo para el dueño (403 para otro); la cancelación sigue funcionando si avisar falla; el panel muestra el aviso y las esperas; `/reservar` muestra el botón o el estado.

## Mis decisiones (Favio las puede corregir)

1. **Solo se avisa al primero que cabe**, no a toda la fila. Si ese cliente no reacciona, la mesa sigue libre para cualquiera que la vea en el mapa; los demás de la fila esperan la próxima cancelación.
2. **El aviso se usa una vez.** Una espera `avisada` ya no vuelve a avisar; si el cliente no alcanza la mesa, se anota de nuevo.
3. **Estados como texto con CHECK**, no una tabla de estados como `estados_reserva`: son 4 valores internos y una tabla más sería ruido para esta función.
4. **Sin tope de esperas por cliente** (la restricción por fecha y turno ya limita el abuso).
5. **El cliente que canceló no entra solo a la lista**; si quiere esperar el mismo turno tiene que anotarse él.

## Lo que queda a quien construya

Nombres exactos de rutas y vistas, el texto de los avisos, cómo se pasan las esperas a `/reservar`, la regla exacta de «el turno ya no se puede reservar» (usar la misma de `ReservationService`), el guion de demostración en `docs/guia/06`, y actualizar `docs/guia/04`, el `README.md`, el estado de `CLAUDE.md` y la página de resumen.

## Límites conocidos

- Dos cancelaciones casi a la vez no deben avisar a la misma espera dos veces: el cambio `esperando → avisada` es un `UPDATE` condicionado (`WHERE estado = 'esperando'`), como los de `ReservationService`; si la fila ya cambió, se pasa a la siguiente de la fila.
- La carrera entre el aviso y otra persona que reserva primero es parte del diseño («gana quien reserve primero»).
