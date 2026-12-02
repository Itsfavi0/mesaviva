# Diseño final: MesaViva (reservas con mapa 3D para un restaurante fino)

Versión 1 · 1 de diciembre de 2026 · Proyecto final de Programación Web 1 · Equipo: Favio y Renzo · **Estado: aprobado por Favio** (turnos y reparto de trabajo pendientes)

> Este documento reemplaza las decisiones de alcance, base de datos, stack y hosting del plan original (`Plan completo restaurante con reservas 3D e IA.md`), que se conserva sin cambios. Las decisiones propuestas por Claude fueron revisadas y aceptadas el 1 de diciembre de 2026, salvo los turnos, que quedan por definir.

## 1. Intención

Una aplicación web para un restaurante fino que trabaja **exclusivamente con reservas**. El cliente reserva una mesa de un **mapa 3D del local**, y el personal gestiona llegadas y pedidos. Se entrega en **2 semanas** como proyecto final del curso.

Por qué importa: el proyecto se evalúa en una defensa, así que tiene que funcionar de forma fiable en la demostración y poder explicarse (MVC, base de datos normalizada, reglas de reserva sin choques).

## 2. Objetivos, no objetivos y antiobjetivos

**Objetivos**

- Reservar una mesa por fecha, turno y número de personas, sin que dos clientes obtengan la misma mesa.
- Mapa 3D clicable con colores por estado de mesa (garantizado).
- Pedidos por rondas, pantalla de cocina, ticket y reporte de ventas.
- Base de datos normalizada de al menos 10 tablas (aquí: 17).

**No objetivos (fuera del alcance)**

Reverb o WebSockets, código QR, clima (Open-Meteo), programa de fidelidad, recomendador de platos, asistente del administrador, plato en 3D, importación CSV, varios restaurantes, grupos de más de 8 personas, pagos reales.

**Antiobjetivos (fallaría aunque «funcione»)**

- Un proyecto que solo se puede demostrar con internet, un hosting o una API externa.
- Un mapa 3D que impida reservar en un celular de gama media.
- Una regla de negocio que dependa de ocultar botones en la pantalla.

**Opcional si sobra tiempo:** asistente de IA para reservar en lenguaje natural. La IA solo interpretaría la frase, y el backend decidiría la disponibilidad.

## 3. Restricciones

- Plazo: 2 semanas. Equipo de 2 personas (Favio y Renzo).
- Laravel está permitido por el profesor y cubre el MVC del curso. Base de datos: MySQL.
- La URL pública no es obligatoria.
- Moneda: soles. Zona horaria: `America/Lima`. Idioma de la interfaz: español.
- Versión de PHP: la que acepte el hosting, con mínimo 8.3 (requisito de Laravel 13 según el plan original, sin verificar aquí).

## 4. Enfoques considerados

| Enfoque | Qué cambia | Resultado |
| --- | --- | --- |
| Plan original completo (4 roles, 3D, IA, Reverb, fidelidad) | Todo a la vez | Descartado: no cabe en 2 semanas |
| **MVP recortado con boceto 2D primero y 3D garantizado** | Menos roles y extras | **Elegido** |
| Solo 2D, sin 3D | El 3D pasa a opcional | Descartado por ti: el 3D tiene que entrar |
| Hora libre para reservar | Comprobar solapamientos de horario | Descartado: MySQL no lo garantiza con una restricción |
| **Turnos fijos de unos 90 minutos** | Índice único mesa-fecha-turno | **Elegido**: la base de datos impide el choque |

## 5. Alcance y roles

**Roles (3):** Cliente, Personal (mesas y cocina en un solo rol) y Administrador. Se controlan con *middleware* y *policies* de Laravel, siempre en el servidor.

| Entra | Detalle |
| --- | --- |
| Registro, login y roles | Paquete de autenticación con Blade |
| CRUD de menú | Categorías, platos, precio, foto, alérgenos |
| CRUD de mesas | Zona, piso (1 o 2), capacidad, forma, posición (x, z) |
| Reservas | Por fecha, turno y personas, con cancelación |
| Pedidos | Por rondas, con 4 estados |
| Vista de cocina | Lista con botón de cambio de estado, se actualiza cada ~10 s |
| Ticket | Vista imprimible calculada con los pedidos |
| Reporte | Ventas por día, platos más pedidos y ocupación (Chart.js) |
| Mapa 3D | Three.js, con boceto 2D en SVG antes |

## 6. Base de datos (MySQL, 17 tablas)

```mermaid
erDiagram
  roles ||--o{ users : "tiene"
  users ||--o{ reservas : "hace"
  zonas ||--o{ mesas : "agrupa"
  mesas ||--o{ reservas : "se asigna"
  turnos ||--o{ reservas : "define"
  estados_reserva ||--o{ reservas : "estado"
  reservas ||--o{ pedidos : "tiene rondas"
  estados_pedido ||--o{ pedidos : "estado"
  pedidos ||--|{ items_pedido : "contiene"
  platos ||--o{ items_pedido : "se pide en"
  categorias ||--o{ platos : "agrupa"
  platos ||--o{ plato_alergeno : "tiene"
  alergenos ||--o{ plato_alergeno : "aplica a"
  reservas ||--o{ pagos : "se paga con"
  metodos_pago ||--o{ pagos : "método"
```

| Grupo | Tabla | Campos principales |
| --- | --- | --- |
| Acceso | `roles` | nombre (cliente, personal, administrador) |
| | `users` | nombre, correo, contraseña con hash, teléfono (opcional), `rol_id` |
| Local | `zonas` | nombre (Salón, Ventanal, Barra, Mezzanine, Salón privado) |
| | `mesas` | `zona_id`, número, `piso` (1 o 2), capacidad (1 a 8), `pos_x`, `pos_z`, forma (redonda, cuadrada o rectangular), activa |
| | `turnos` | nombre, hora de inicio, hora de fin, activo |
| | `dias_atencion` | día de la semana (único), abierto o no |
| Reservas | `estados_reserva` | confirmada, sentada, completada, cancelada, no se presentó |
| | `reservas` | `user_id`, `mesa_id`, `turno_id`, fecha, personas, `estado_id`, notas, hora de llegada, `activa` |
| Menú | `categorias` | nombre, orden |
| | `platos` | `categoria_id`, nombre, descripción, precio (decimal 8,2), `ruta_imagen`, disponible, borrado lógico |
| | `alergenos` | nombre |
| | `plato_alergeno` | `plato_id`, `alergeno_id` (clave compuesta) |
| Pedidos | `estados_pedido` | recibido, en preparación, listo, entregado |
| | `pedidos` | `reserva_id` (obligatorio), `estado_id`, notas |
| | `items_pedido` | `pedido_id`, `plato_id`, cantidad, **precio unitario copiado al pedir**, notas |
| Cobro | `metodos_pago` | efectivo, tarjeta, billetera (simulado) |
| | `pagos` | `reserva_id`, `metodo_pago_id`, monto, fecha de pago |

**Nombres en español (decisión de Favio, 2026-12-01).** Las tablas y las columnas llevan los nombres de esta tabla y los campos en prosa se escriben así: `nombre`, `numero`, `piso`, `capacidad`, `forma`, `orden`, `descripcion`, `precio`, `disponible`, `notas`, `cantidad`, `monto`, `telefono`, `fecha_reserva`, `personas`, `hora_llegada`, `precio_unitario`, `fecha_pago`, `hora_inicio`, `hora_fin`, `activo`, `abierto`, `dia_semana` (0 = domingo ... 6 = sábado), `codigo` y `etiqueta` (en las tablas de estados, roles y métodos de pago). Se quedan en inglés las tablas de Laravel y Breeze (`users`, `sessions`, `cache`, `jobs`, `password_reset_tokens`), sus columnas (`name`, `email`, `password`) y las marcas `created_at`, `updated_at` y `deleted_at`. Los códigos guardados también van en español: `confirmada`, `sentada`, `completada`, `cancelada`, `no_presentado`, `recibido`, `preparando`, `listo`, `entregado`.

**Reglas clave**

- **Sin choques:** índice único sobre (`mesa_id`, `fecha_reserva`, `turno_id`, `activa`). `activa` vale 1 mientras la reserva está viva y pasa a `NULL` al cancelarla o marcarla como no presentada. MySQL permite varios `NULL`, así que la mesa vuelve a estar libre. La segunda inserción simultánea falla y el servicio responde «mesa ya tomada».
- **Estado de mesa derivado:** las mesas no guardan estado. El color del mapa sale de las reservas de la fecha y el turno elegidos: libre, apartada (confirmada), ocupada (sentada), o gris (`no_cabe`) si el grupo no encaja en la mesa (más grande que su capacidad o más chico que su mínimo).
- **Todo pedido nace de una reserva.** Una reserva puede tener varias rondas (`pedidos`).
- **El ticket y el reporte se calculan** sumando `items_pedido` (sin pedidos cancelados). No hay tablas de tickets.
- **Integridad:** claves foráneas con restricciones, migraciones para toda la estructura y *seeders* para turnos, estados, roles, menú de demostración, mesas y usuarios de prueba.
- **Fotos del menú en el repositorio** (carpeta `public`), cargadas por los *seeders*, para no depender de un disco persistente.

**Parámetros por defecto:** los turnos (cantidad y horas) **se definen más adelante**; mientras tanto los *seeders* usan 3 turnos de 90 minutos como valor provisional, editables por el administrador; reservas hasta 30 días hacia adelante; cada mesa admite grupos desde su capacidad menos 1 hasta su capacidad (mesa de 2: 1 a 2; de 4: 3 a 4; de 6: 5 a 6; de 8: 7 a 8; decisión de Favio, 2026-12-02), así una pareja no ocupa una mesa de 8; un cliente solo puede tener una reserva activa por fecha y turno (decisión de Favio, 2026-12-02); «no se presentó» solo se marca el mismo día y cuando el turno ya empezó; el cliente puede cancelar hasta 2 horas antes del turno; el cliente solo puede pedir desde su celular cuando la reserva está en estado «sentada»; el personal puede pedir en cualquier momento.

## 7. Arquitectura (MVC con servicios)

- **Modelos:** un modelo por tabla de negocio con sus relaciones Eloquent, con nombre en español (`Rol`, `Zona`, `Mesa`, `Turno`, `DiaAtencion`, `EstadoReserva`, `Reserva`, `Categoria`, `Plato`, `Alergeno`, `EstadoPedido`, `Pedido`, `ItemPedido`, `MetodoPago`, `Pago`). Cada uno declara su tabla con el atributo `#[Table]` de Laravel 13 (y `timestamps: false` en las tablas de apoyo), porque el plural automático de Laravel solo funciona en inglés. `User` conserva su nombre por Breeze.
- **Controladores:** `ReservationController`, `AvailabilityController` (JSON), `PlatoController`, `OrderController`, `KitchenController`, `TicketController`, `ReportController`.
- **Servicios:** `ReservationService` (crear, cancelar y capturar el error del índice único). `AiAssistantService` solo si el asistente entra.
- **Validación:** `FormRequest` para reservas, pedidos y formularios de administración.
- **Permisos:** *policies* por recurso y *middleware* por rol.

**Rutas (todas en `routes/web.php`, con sesión y CSRF; sin `api.php` ni Sanctum)**

| Rol | Rutas |
| --- | --- |
| Cliente | `GET /reservas/disponibilidad?fecha=&turno=&personas=` (JSON), `POST /reservas`, `DELETE /reservas/{id}`, `GET /menu`, `GET /mis-reservas` |
| Personal | `GET /mesas` (estado del día), `PATCH /reservas/{id}/sentar`, `POST /reservas/{id}/pedidos`, `GET /cocina`, `PATCH /pedidos/{id}/estado` |
| Administrador | CRUD de menú, mesas, turnos y usuarios; `GET /reportes`; `GET /reservas/{id}/ticket` |

## 8. Stack

| Capa | Decisión |
| --- | --- |
| Backend | Laravel 13 y MySQL 8 (versiones exactas se anotan en el README) |
| Acceso | Paquete de autenticación con Blade (Breeze, si sigue disponible) |
| Vistas | Blade, Alpine.js y **Tailwind CSS** |
| 3D | Three.js con npm y Vite, cargado solo en la página de reservar |
| Reporte | Chart.js |
| Pruebas | Pest |
| Actualización en vivo | Consulta cada ~10 s (sin Reverb) |
| Contenedores | Docker 29.9.3 y Compose 5.7.0 (instalados). **Solo para el despliegue y para probar MySQL 8.4; no se desarrolla dentro de Docker** |

**Versiones consultadas el 1 de diciembre de 2026** (npm y documentación oficial; las demás, fuentes secundarias). Al crear el proyecto, `composer.lock` y `package-lock.json` fijan las exactas, y se anotan en el README.

| Pieza | Versión | Nota |
| --- | --- | --- |
| Laravel | 13.x (`^13.0`) | PHP 8.3 a 8.5; correcciones hasta Q3 2027 y seguridad hasta el 17/03/2028 (documentación oficial) |
| PHP | 8.4.28 | Instalado en el equipo |
| Composer | 2.11.3 | Instalado; `composer diagnose` sin problemas (sin `unzip` ni 7-Zip, solo más lento) |
| Node.js y npm | 24.20.0 y 11.19.0 | Instalados; cumplen el requisito de Vite (`^20.19` o `>=22.12`) |
| Vite | 8.4.0 | Última en npm; la versión del proyecto la fija el instalador |
| Tailwind CSS | 4.3.5 | Última en npm; el paquete de acceso instala la suya, no mezclar a mano |
| Alpine.js | 3.17.6 | Última en npm |
| Three.js | 0.187.0 | Última en npm (el plan original decía 0.184.0) |
| Chart.js | 4.6.2 | Última en npm |
| Pest | 5.3.7 (`^5.3`) con PHPUnit 13 | Es lo que instala Breeze con Laravel 13 y PHP 8.4.28. Antes se había previsto Pest 4; Favio aprobó el cambio el 2026-12-01 |
| MySQL | **8.0.46 (decisión: se mantiene para desarrollar)** | 8.0 llegó a fin de vida en abril de 2026 y la LTS vigente es 8.4 (Oracle), pero actualizar el MySQL del equipo exige permisos de administrador y copia de seguridad. Hay que comprobar que las migraciones de Laravel 13 corren sin error (no se verificó la versión mínima de MySQL que exige). Docker permite probar 8.4 sin tocar el MySQL local |

## 9. Mapa de reservas

1. **Boceto 2D (días 7-8):** plano SVG con mesas clicables, alimentado por el mismo endpoint de disponibilidad. El local tiene dos pisos: un plano por piso y un selector de piso.
2. **Mapa 3D (días 11-12):** escena con piso, paredes y cámara en perspectiva; cada mesa es una forma simple (cilindro o caja) colocada con `pos_x` y `pos_z`, y su altura sale del piso (y = 0 en el piso 1 y la altura del entrepiso en el piso 2), con una escalera entre los dos pisos; `raycaster` para detectar el clic; acercamiento animado de la cámara y panel con el botón de reservar; giro táctil y pellizco.
3. **Respaldo:** si el 3D no llega a tiempo, la entrega usa el plano 2D, porque el backend es el mismo.

## 10. Seguridad y pruebas

- Hash de contraseñas por defecto de Laravel, CSRF en formularios, roles verificados en el servidor, Eloquent contra inyección SQL, escape de Blade contra XSS.
- Límite de peticiones en el login y en la creación de reservas.
- Credenciales solo en `.env`, fuera del repositorio. Pagos simulados: no se guardan datos de tarjeta.
- **Prueba de choque:** insertar dos veces la misma reserva (misma mesa, fecha y turno) y comprobar que la segunda falla y el servicio responde con error de conflicto; además, comprobar que cancelar libera la mesa. Se ejecuta en una sola prueba.
- Pruebas de permisos por rol y de cálculo del ticket y del reporte.
- Prueba manual del mapa en un celular antes de la entrega.

## 11. Calendario (14 días)

| Días | Qué se hace |
| --- | --- |
| 1-3 | Base de datos, login y roles (+ prueba de Laravel vacío en Wasmer) |
| 4-6 | Menú, mesas y reservas con choques |
| 7-8 | Plano 2D funcional |
| 9-10 | Pedidos y cocina |
| 11-12 | Mapa 3D |
| 13 | Reporte y ticket |
| 14 | Ensayo de la demostración (y despliegue si se hace) |

El calendario es justo: **no hay margen para el asistente de IA** salvo que se simplifique algo. Si el tiempo se acorta, se recorta primero el reporte (a una sola gráfica) y luego el 3D (se entrega el 2D).

## 12. Despliegue y demostración

- **Demostración principal:** en el portátil, con datos de prueba ya cargados. Si hace falta una URL, un túnel de Cloudflare la da sin gastar dinero (sin garantía de disponibilidad).
- **Hosting en línea (extra, no obligatorio):**
  1. Días 1-3: probar Laravel vacío en Wasmer (plan gratis sin tarjeta). Verificar PHP, MySQL, `artisan` y almacenamiento de fotos.
  2. Si falla: canjear el crédito de DigitalOcean del GitHub Student Developer Pack (verificado y activo hasta el 19 de julio de 2028) y montar un servidor virtual, solo después del día 12.
- **Docker en el despliegue:** un `Dockerfile` (PHP-FPM) y un `docker-compose.yml` (Nginx, PHP-FPM y MySQL) permiten levantar el mismo entorno en el servidor virtual con un solo comando, sin instalar PHP ni Nginx a mano. Se prepara a partir del día 12 (medio día, a cargo de quien lleve el backend) y se prueba primero en local con `docker compose up`. Esa prueba sirve también para comprobar las migraciones con MySQL 8.4. Si Wasmer funciona, Docker no hace falta para el despliegue.
- Los planes gratuitos cambian a menudo: los términos de Wasmer, de DigitalOcean y de los demás servicios **no están confirmados** y deben revisarse el día que se use cada uno.

## 13. Pendiente para quien construya

- Definir los turnos (cantidad y horas) y el reparto de trabajo entre Favio y Renzo.
- MySQL: se sigue con 8.0.46; confirmar que corre las migraciones de Laravel 13 y probarlas también con 8.4 en Docker.
- Comprobar al instalar: que Breeze (Blade) funcione con Laravel 13 (si no, usar el starter kit con Livewire del instalador de Laravel) y que Pest 5 sea la versión que instala el proyecto.
- Nombre del proyecto: MesaViva (aceptado). Faltan los datos del restaurante ficticio y su menú peruano.
- Detalles visuales (colores, tipografía, aspecto del mapa), a definir al construir las pantallas.
- Si el asistente de IA entra: proveedor (Gemini o Groq), esquema del JSON y límites, a confirmar ese día.
- Revisar con el profesor la rúbrica y los entregables de documentación (informe, diagramas, README).
