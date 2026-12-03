# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Cliente.** Persona que reserva una mesa en un restaurante fino, normalmente desde el celular y con anticipación (hasta 30 días). Ya sentada en el local, pide por rondas desde el mismo celular. Quiere elegir bien la mesa, entender qué está libre y no equivocarse de fecha o turno.
- **Personal de sala.** Trabaja de pie, con tablet o portátil, durante el servicio: ve las mesas de hoy, sienta a quien llega, marca «no se presentó» y toma pedidos por el cliente.
- **Cocina.** Una pantalla compartida con luz fuerte y las manos ocupadas: ve los pedidos abiertos por orden de llegada y los avanza (recibido, preparando, listo, entregado). Debe poder leerse de lejos y de un vistazo.
- **Administrador.** Configura el menú (platos, categorías, alérgenos, fotos), el local (mesas, turnos, días de atención) y revisa ticket y reporte de ventas.

El equipo que construye y defiende el proyecto son dos estudiantes (Favio y Renzo) de Programación Web 1; la demostración principal se hace en un portátil.

## Product Purpose

MesaViva es la web de un restaurante fino que **solo atiende con reserva**. El cliente elige fecha, turno y número de personas, escoge su mesa en un mapa (plano 2D por piso y mapa 3D) cuyo color sale de las reservas reales, y ya sentado pide por rondas. La cocina ve cada pedido, y al final hay un ticket con todas las rondas y un reporte de ventas.

Éxito: ninguna mesa se reserva dos veces, el cliente sabe en todo momento qué puede hacer, y el personal y la cocina trabajan sin leer manuales.

## Positioning

Todo nace de la reserva: de ella salen los pedidos, el ticket y el reporte. El color de cada mesa no se guarda, **se calcula** de las reservas de ese día y turno (libre, apartada, ocupada, «no cabe tu grupo»), así que el mapa nunca muestra un estado desactualizado. Un restaurante que atiende sin reserva, o una web de delivery, no podría copiar esta relación entre mapa, reserva y pedido.

## Operating Context

- Local de **2 pisos**, mesas de 2, 4, 6 y 8 personas; cada mesa admite de su capacidad menos 1 a su capacidad; máximo 8 personas por reserva.
- Turnos fijos de 90 minutos (provisionales: 19:00, 20:30, 22:00). Se reserva hasta 30 días antes y se cancela hasta 2 horas antes del turno.
- El cliente solo pide desde su celular cuando su reserva está «sentada»; el personal puede pedir con la reserva confirmada o sentada. Cada ronda es un pedido nuevo.
- Interfaz en español, precios en soles, hora de Lima.
- Tres roles con permisos verificados en el servidor: `cliente`, `personal` (mesas y cocina) y `administrador`.
- El mapa y la cocina se actualizan solos cada 10 segundos (sin tiempo real).

## Capabilities and Constraints

- Laravel 13, PHP 8.4, MySQL 8, Breeze (Blade), Tailwind 3, Alpine.js, Vite; Three.js para el mapa 3D y Chart.js para el reporte (pendientes).
- Todo se sirve desde `routes/web.php`, con sesión y CSRF; sin API separada.
- Pagos simulados (efectivo, tarjeta, billetera); sin pagos reales.
- Fuera del alcance: tiempo real (Reverb), códigos QR, clima, programa de fidelidad, recomendador de platos, varios restaurantes.
- Decididos y todavía abiertos: turnos definitivos (R1), precios y alérgenos reales (R2) y el plano real de 19 mesas (R4) los confirma el restaurante de la demostración.

## Brand Commitments

- **Nombre visible: MesaViva** (decisión de Favio). Todo lo que ve el cliente, incluida la pestaña del navegador, dice MesaViva.
- **Base visual indicada por Favio:** el prototipo «Casa Alba» (artifact «Casa Alba Plano 3D con escalera»), con sus colores (vino, latón, marfil, tinta) y sus tipografías (Cormorant Garamond y Jost), **en modo claro y oscuro**. Sin logo definitivo ni otra marca previa.
- Tema inicial: el del dispositivo, con un interruptor que recuerda la elección de la persona.

## Evidence on Hand

- 10 platos de demostración con fotos de Renzo en `public/images/menu` (precios y alérgenos **provisionales**; falta confirmar que se pueden usar las fotos).
- 19 mesas de demostración en 2 pisos, solo en la base local de Favio.
- Prototipo 3D de Casa Alba con escalera como referencia para el mapa 3D (T18).
- No hay testimonios, clientes, cifras de reservas ni fotos reales del local: no se inventan.

## Product Principles

1. **La reserva es el centro.** Pedidos, ticket y reporte cuelgan de ella; la interfaz siempre deja claro de qué reserva y de qué mesa se habla.
2. **El estado se muestra tal cual es.** Lo que se ve (color de mesa, estado del pedido) se deriva de datos reales y nunca depende solo del color: lleva también texto, borde o forma.
3. **Cada pantalla sirve a su momento.** El cliente reserva con calma; la cocina y la sala operan con prisa: lo que ve el personal prioriza lectura rápida sobre adorno.
4. **Los permisos viven en el servidor.** Ocultar un botón nunca es la protección.
5. **Todo en español y para cualquiera.** Mensajes claros y que expliquen qué hacer, sin términos técnicos.

## Accessibility & Inclusion

- No hay un estándar exigido por el curso; el proyecto se compromete a contraste AA, foco visible, uso con teclado, respeto de «reducir movimiento» y a no distinguir estados solo por color.
- Se usa en celular: objetivos táctiles cómodos y pantallas que funcionan en ancho de teléfono.
