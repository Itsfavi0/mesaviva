# Plan completo: plataforma de restaurante con reservas en mapa 3D e IA

Nov 30, 2026 · @Favio

## Resumen

Es una aplicación web para restaurantes, hecha con PHP y Laravel (MVC), donde el cliente **reserva su mesa en un mapa 3D del local**, pide desde el celular y acumula bonos por visitas. Una IA interpreta pedidos en lenguaje natural, por ejemplo "mesa para 5 mañana a las 8, uno es vegetariano", y el sistema resalta las mesas disponibles en el mapa.

**Qué lo hace diferente de un sistema de reservas típico**

- Se elige la mesa visualmente en un local en 3D, con zoom animado y colores por estado.
- La IA es una interfaz de lenguaje natural: solo interpreta, y las reglas de disponibilidad las decide el backend.
- Tiene una base de datos con transacciones y bloqueos que evitan que dos clientes reserven la misma mesa.
- Incluye pedidos con pantalla de cocina y un programa de fidelidad.

**Usuarios potenciales:** restaurantes pequeños y medianos, cafeterías, y clientes que quieren reservar sin llamar por teléfono.

**Alcance:** el plan separa lo **imprescindible** (para entregar un proyecto completo) de los **extras** (para sorprender), de modo que siempre haya algo funcionando en la demostración.

## Roles y funcionalidades

Hay cuatro roles, y la autenticación y los permisos se controlan con *middleware* y políticas de Laravel.

| Rol | Qué puede hacer | Prioridad |
| --- | --- | --- |
| Cliente | Registrarse, ver el mapa 3D, reservar, cancelar, pedir, ver historial y bonos | Imprescindible |
| Mozo o recepción | Confirmar llegadas, cambiar estado de mesas, tomar pedidos en mesa | Imprescindible |
| Cocina | Ver pedidos en una pantalla y marcarlos como listos | Imprescindible |
| Administrador | Gestionar menú, mesas, usuarios y horarios; ver reportes de ventas | Imprescindible |

**Funcionalidades imprescindibles (MVP)**

1. Registro, inicio de sesión y roles.
2. CRUD del menú (categorías, platos, precios y fotos).
3. CRUD de mesas (capacidad, posición y estado).
4. Reserva por fecha, hora y cantidad de personas, con control de choques y cancelación.
5. Pedidos asociados a una reserva o mesa, con estados: recibido, en preparación, listo, entregado.
6. Pantalla de cocina.
7. Ticket final con detalle del consumo.

**Extras para destacar**

- Mapa 3D clicable con zoom animado y colores por estado.
- Asistente de IA para reservas y recomendaciones de menú.
- Programa de fidelidad: bonos por visitas en la semana o el mes.
- Código QR en el ticket y en la reserva.
- Tiempo real: estados de mesas y pedidos que se actualizan sin recargar (Laravel Reverb).
- Reportes con gráficas: ventas por día, platos más pedidos y ocupación.
- Sugerencia de terraza o interior según el clima (Open-Meteo).

## Arquitectura

&#91;embedded content: arquitectura del sistema · navegador, Laravel, MySQL, IA y APIs externas\]

El navegador solo habla con Laravel. Los servicios aplican las reglas y guardan en MySQL; la API de IA y las APIs externas se llaman únicamente desde el backend, y Reverb empuja los cambios de estado de vuelta al navegador.

## Stack tecnológico y versiones

La recomendación es **Laravel 13 con PHP 8.4**, que es la versión mayor vigente y cumple el requisito de MVC del curso. Laravel 13 salió el 17 de marzo de 2026, requiere PHP 8.3 como mínimo, y recibe correcciones hasta el tercer trimestre de 2027 ([Laravel News](https://laravel-news.com/laravel-releases), [documentación de Laravel](https://laravel.com/docs/13.x/releases)).

| Capa | Tecnología | Versión recomendada | Para qué se usa |
| --- | --- | --- | --- |
| Lenguaje | PHP | 8.4 (Laravel 13 admite 8.3 a 8.5) | Backend |
| Framework | Laravel | 13.x | MVC, rutas, Eloquent, colas, validación |
| Base de datos | MySQL | 8.x vigente (verificar la del hosting) | Datos relacionales y transacciones |
| Plantillas | Blade + Alpine.js | Las que traiga el proyecto | Vistas con poco JavaScript |
| Estilos | Tailwind CSS o Bootstrap | Versión estable actual | Diseño adaptable a celular |
| 3D | Three.js | 0.184.x según npm (fijar en `package-lock.json`) | Mapa 3D del local |
| Gráficas | Chart.js | Versión estable actual | Reportes del administrador |
| Empaquetado | Vite + Node.js | Node LTS | Compilar JavaScript y CSS |
| Tiempo real | Laravel Reverb | Compatible con Laravel 13 | Estados de mesas y pedidos en vivo |
| QR | Paquete PHP de códigos QR | Estable actual | Ticket y reserva |
| Pruebas | Pest o PHPUnit | Los que traiga el proyecto | Pruebas automáticas |

**Nota sobre versiones:** PHP, Laravel y Three.js se confirmaron en las fuentes del final del documento. Las demás filas están marcadas como "vigente" a propósito: al crear el proyecto, el instalador de Laravel y `npm` fijan la versión exacta, y conviene anotarla en el README.

**Alternativa más liviana:** si el hosting no soporta bien Laravel, se puede usar CodeIgniter 4 o PHP puro con una estructura MVC propia, pero se pierde Eloquent, colas, autenticación y Reverb.

**Opción nueva de Laravel 13:** incluye un SDK de IA propio (Laravel AI SDK). Puede simplificar las llamadas a la API de IA, pero hay que comprobar qué proveedores admite antes de depender de él ([documentación](https://laravel.com/docs/13.x/releases)).

## Base de datos

&#91;embedded content: modelo de datos · 10 tablas y sus relaciones\]

Son 10 tablas relacionales en MySQL. La reserva es el centro del modelo: une a un cliente con una mesa, y de ella cuelgan los pedidos, sus ítems y los pagos.

**Reglas clave**

- Las claves foráneas tienen restricciones de integridad, y los estados (`status`) se guardan como valores acotados: pendiente, confirmada, cancelada, completada y vencida.
- `reservations` lleva un índice sobre `table_id`, `starts_at` y `ends_at`, para que la búsqueda de disponibilidad sea rápida.
- `menu_items` usa borrado lógico (*soft delete*), de modo que un plato retirado del menú no rompa los pedidos antiguos.
- Los alérgenos de cada plato permiten filtrar y excluir platos en las recomendaciones de la IA; pueden guardarse como lista en la propia tabla o como tabla aparte.
- Los bonos de fidelidad se calculan en `loyalty_points` a partir de las reservas completadas.
- Todo cambio de estructura se hace con migraciones, y los datos de demostración con *seeders*.

## Estructura MVC en Laravel

El proyecto sigue MVC con una capa extra de **servicios** para que los controladores queden cortos y la lógica de negocio se pueda probar y explicar.

| Parte | Carpeta | Qué contiene |
| --- | --- | --- |
| Modelos | `app/Models` | `User`, `Table`, `Reservation`, `MenuItem`, `Order`, `OrderItem`, `LoyaltyPoint` y sus relaciones Eloquent |
| Vistas | `resources/views` | Plantillas Blade por módulo: cliente, mozo, cocina y administrador |
| Controladores | `app/Http/Controllers` | `ReservationController`, `OrderController`, `MenuController`, `AdminController`, `AssistantController` |
| Servicios | `app/Services` | `ReservationService` (disponibilidad y bloqueo), `LoyaltyService`, `AiAssistantService` |
| Validación | `app/Http/Requests` | Reglas de formularios (fechas, cantidades, permisos) |
| Permisos | `app/Policies` y *middleware* | Qué rol puede ver o modificar cada recurso |
| Rutas | `routes/web.php`, `routes/api.php` | Páginas web y endpoints JSON que consume el mapa 3D |
| Tareas | `app/Jobs`, `app/Console` | Liberar reservas vencidas, enviar recordatorios |
| Datos de prueba | `database/seeders` | Local de ejemplo, mesas, menú y usuarios de demostración |

**Flujo de una reserva**

1. El cliente toca una mesa en el mapa 3D.
2. El navegador llama a un endpoint JSON de reservas.
3. El controlador valida la solicitud y delega en `ReservationService`.
4. El servicio abre una transacción, bloquea la fila de la mesa, verifica que no haya choques y crea la reserva.
5. La respuesta actualiza el color de la mesa en el mapa y, si hay Reverb, también en las pantallas de los demás usuarios.

**Rutas clave (ejemplo)**

- `GET /api/tables?date=&time=&people=` devuelve mesas con su estado.
- `POST /api/reservations` crea una reserva.
- `DELETE /api/reservations/{id}` cancela una reserva.
- `POST /api/assistant` envía un mensaje al asistente de IA.
- `GET /kitchen` es la pantalla de cocina, y `PATCH /orders/{id}/status` cambia el estado de un pedido.

## Frontend y mapa 3D de mesas

El frontend es **web adaptable (responsive)**: la misma aplicación se usa en computadora y en celular, sin app nativa. El 3D va en una sola página y el resto son vistas Blade normales.

**Pantallas principales**

- **Inicio y registro:** presentación del local y acceso.
- **Reservar:** selector de fecha, hora y personas, más el mapa 3D del local.
- **Menú y pedido:** platos con foto, filtros (vegetariano, sin gluten) y carrito.
- **Mis reservas y bonos:** historial, cancelación y progreso del programa de fidelidad.
- **Mozo:** lista de mesas con estado y pedidos activos.
- **Cocina:** tarjetas de pedidos que cambian de estado con un toque.
- **Administrador:** menú, mesas, usuarios y gráficas de ventas y ocupación.

**Cómo funciona el mapa 3D (Three.js)**

1. Se arma una escena con piso, paredes y una cámara en perspectiva.
2. Cada mesa es un objeto 3D (cilindro o caja) con una etiqueta de capacidad: 1, 2, 4, 6 u 8 puestos.
3. Las posiciones de las mesas se guardan en la base de datos, así que el administrador puede acomodarlas sin tocar el código.
4. Un *raycaster* detecta en qué mesa hace clic o toca el usuario.
5. Al seleccionar una mesa, la cámara se acerca con una animación suave y aparece un panel con sus datos y el botón de reservar.
6. Los colores indican el estado: verde libre, amarillo apartada, rojo ocupada, gris si no cabe el grupo.
7. Controles táctiles: arrastrar para girar y pellizcar para acercar.

**Recomendaciones de rendimiento**

- Usar geometrías simples y pocas luces, para que funcione fluido en celulares de gama media.
- Cargar modelos (si se usan) en formato glTF comprimido y de licencia libre.
- Mostrar una vista 2D en SVG como alternativa si el dispositivo no soporta WebGL.

**Plan B del 3D:** si el tiempo se acorta, la misma lógica de reservas funciona con un plano 2D en SVG de mesas clicables, y el 3D se agrega después sin cambiar el backend.

## Menú e imágenes

El menú lo define cada restaurante: el administrador lo carga desde su panel, y el sistema solo le da las herramientas para hacerlo. Para la demostración se usa un restaurante ficticio con menú peruano, cargado con *seeders*.

**Carga del menú**

- Formulario de categorías y platos: nombre, descripción, precio, alérgenos y foto (Laravel guarda el archivo en su almacenamiento).
- Opcional: importar el menú desde un archivo CSV.
- Opcional: la IA redacta una descripción a partir del nombre y los ingredientes, y el administrador la revisa antes de publicar.

**Fotos**

- Se usan **fotos propias** de 8 a 12 platos (pollo a la brasa, ceviche, lomo saltado, ají de gallina, causa, anticuchos), con luz de ventana y fondo limpio.
- Antes de subirlas se reducen a unos 1200 px de ancho y se convierten a WebP, para que la página cargue rápido en celular.
- Plan B: bancos gratuitos como Unsplash o Pexels, revisando la licencia de cada foto y anotando al autor. No se usan imágenes sacadas de buscadores.

**Un plato en 3D (extra)**

- Solo **un plato** tendrá modelo 3D, y únicamente si sobra tiempo después del hito 1.
- Se descarga un modelo en formato glTF o GLB con licencia Creative Commons (por ejemplo desde Sketchfab), respetando la atribución que pida su autor. Alternativa: modelarlo en Blender.
- Se agrega un campo opcional `model_3d` a `menu_items` y, si existe, la vista del plato muestra un botón "Ver en 3D".
- Se muestra con el componente web `<model-viewer>`, que permite girar el plato con el dedo sin programar Three.js. El modelo debería pesar menos de unos 5 MB.
- El mapa 3D del local es otra cosa: se arma con formas simples en Three.js y no se descarga.

## Inteligencia artificial

La IA se usa como **interfaz de lenguaje natural**: interpreta lo que escribe el cliente y lo convierte en datos estructurados. Las reglas (disponibilidad, precios, horarios) las decide siempre el backend, así que la IA no puede inventar una reserva.

**Tres usos, de menor a mayor esfuerzo**

1. **Reserva en lenguaje natural (principal):** el cliente escribe una frase y el sistema propone mesas.
2. **Recomendador de platos:** sugiere platos del menú real según gustos y restricciones (vegetariano, sin gluten, alergias).
3. **Asistente del administrador (opcional):** resume las ventas de la semana o los platos más pedidos a partir de consultas ya calculadas por el sistema.

**Ejemplo 1: reserva en lenguaje natural**

Entrada del cliente: *"Mesa para 5 mañana a las 8 de la noche, uno es vegetariano y preferimos cerca de la ventana".*

Salida que se le pide a la IA (solo JSON):

```json
{
  "intent": "reserve",
  "people": 5,
  "date": "2026-12-01",
  "time": "20:00",
  "preferences": ["vegetarian_option", "window"],
  "confidence": 0.93
}
```

Qué hace el backend con eso: valida el JSON, consulta las mesas libres con capacidad suficiente a esa hora, y devuelve la lista. El mapa 3D resalta esas mesas y el cliente elige y confirma con un clic. Si `confidence` es baja o faltan datos, el sistema pregunta ("¿para qué día?") en lugar de adivinar.

**Ejemplo 2: recomendación de platos**

Entrada: *"Somos tres, a uno no le gusta el picante y otro es alérgico al maní".*

Salida esperada: una lista de identificadores de platos del menú de la base de datos con una frase de motivo. El backend **verifica que cada identificador exista** y excluye cualquier plato marcado con ese alérgeno, aunque la IA lo haya sugerido.

**Diseño del servicio en Laravel**

- Una interfaz `AiProvider` con un método `complete(prompt, schema)` y una clase por proveedor (Gemini, Groq u otro). Cambiar de proveedor solo requiere cambiar una variable de entorno.
- Un `AiAssistantService` que arma el *prompt* con fecha actual, zona horaria y reglas del local, llama al proveedor y valida la respuesta.
- Un endpoint `POST /api/assistant` protegido con autenticación y límite de peticiones por usuario.

```php
// Esquema del servicio (resumen)
$response = Http::withToken(config('services.ai.key'))
    ->timeout(15)
    ->post(config('services.ai.url'), [
        'model' => config('services.ai.model'),
        'messages' => [
            ['role' => 'system', 'content' => $systemPrompt], // reglas + fecha de hoy + "responde solo JSON"
            ['role' => 'user', 'content' => $userText],
        ],
    ]);

$data = json_decode($response->json('choices.0.message.content'), true);
// Validar: people es entero entre 1 y 8, date es futura, time cae en el horario del local
```

La URL y el formato exactos dependen del proveedor elegido: se leen de su documentación al implementar.

**Qué API recomiendo**

| Opción | Ventaja | Cuidado |
| --- | --- | --- |
| Gemini (Google AI Studio) | Nivel gratuito, buen manejo de JSON y de español | Límites y disponibilidad por modelo y proyecto: revisarlos en la propia cuenta; el nivel gratuito puede usar los datos para mejorar productos |
| Groq | Nivel gratuito sin tarjeta y respuestas muy rápidas; sus límites se ven en la consola de la cuenta ([Groq](https://community.groq.com/t/is-there-a-free-tier-and-what-are-its-limits/790)) | Límites por minuto y por día; la lista de modelos cambia |
| OpenRouter | Varios modelos gratuitos con una sola clave | Los modelos gratuitos cambian y pueden saturarse |
| DeepSeek | Muy económico | Se paga por uso, no es gratuito |

**Recomendación:** empezar con **Gemini o Groq como proveedor principal** y tener el otro como respaldo, ambos detrás de la misma interfaz. Los niveles gratuitos cambian sin aviso, por lo que conviene confirmar límites y condiciones el día que se implemente, y no depender de un solo proveedor en la demostración.

**Buenas prácticas obligatorias**

- La clave de la API vive en `.env` y se usa **solo desde el backend**, nunca en el navegador.
- Pedir JSON y **validarlo** siempre; si falla, reintentar una vez y luego mostrar el formulario normal.
- Guardar en caché respuestas repetidas y limitar el número de mensajes por usuario y por minuto.
- No enviar datos personales (correo, teléfono, tarjeta) a la IA: solo el texto necesario.
- Plan B de la demostración: si la API no responde, el formulario clásico de reserva sigue funcionando.

## Reservas sin choques, seguridad y pruebas

La parte más sólida para explicar en la defensa es cómo se evita que dos clientes reserven la misma mesa a la vez.

**Reservas sin choques**

- Cada reserva ocupa una mesa durante un **bloque de tiempo** (por ejemplo, 90 minutos). Dos reservas chocan si sus bloques se solapan en la misma mesa.
- Se crea dentro de una **transacción** de base de datos con bloqueo de la fila de la mesa (`lockForUpdate` en Eloquent), de modo que una segunda solicitud simultánea espera y luego ve la mesa ocupada.
- Estados de la reserva: pendiente, confirmada, cancelada, completada y vencida.
- Una reserva pendiente que no se confirma en unos minutos se libera sola con una tarea programada.
- Una restricción en la base de datos y una prueba automática que lanza dos solicitudes simultáneas demuestran que el choque no ocurre.

**Seguridad**

- Contraseñas con *hash* (el predeterminado de Laravel) y protección CSRF en todos los formularios.
- Roles verificados en servidor con políticas y *middleware*, nunca solo ocultando botones en la interfaz.
- Consultas con Eloquent o parámetros enlazados contra inyección SQL, y escape de salida en Blade contra XSS.
- Límite de peticiones en inicio de sesión y en el endpoint de IA.
- Claves y credenciales solo en `.env`, fuera del repositorio.
- Pagos simulados: no se guardan datos de tarjetas.

**Pruebas**

- Pruebas de funcionalidad con Pest o PHPUnit para reservas, permisos por rol y cálculo de bonos.
- Una prueba específica de concurrencia para la reserva.
- Prueba manual en celular (Android e iOS) del mapa 3D antes de la entrega.
- Una lista corta de casos para la demostración: reservar, cancelar, pedir, ver la cocina y usar el asistente.

## Cronograma por etapas

&#91;embedded content: cronograma · 8 etapas y 2 hitos\]

Cada etapa deja algo que se puede demostrar. Si el tiempo se acorta, se recortan las etapas 5 a 7 y nunca las anteriores, porque el hito 1 ya es un proyecto entregable.

La duración de cada etapa depende de la fecha de entrega y del tamaño del equipo, así que se fija en la reunión con el compañero.

## Despliegue gratuito y riesgos

**Despliegue.** Laravel necesita un hosting con PHP moderno y una base de datos, y en este plan **no se verificaron** los planes gratuitos actuales de cada plataforma, porque cambian con frecuencia. Opciones a evaluar: Render, Railway o Fly.io (con Docker), o un hosting PHP compartido gratuito si cumple los requisitos de la versión de PHP.

- Confirmar que el hosting ofrezca PHP 8.3 o superior (requisito de Laravel 13), Composer y una base de datos.
- Si no ofrece MySQL, Laravel también funciona con PostgreSQL con cambios mínimos, o se puede usar un MySQL gratuito externo.
- Guardar las claves (base de datos y API de IA) como variables de entorno del servicio, no en el repositorio.
- Plan de emergencia para la demostración: ejecutar el proyecto en un portátil con datos de prueba ya cargados.

**Riesgos y plan B**

| Riesgo | Probabilidad | Plan B |
| --- | --- | --- |
| El mapa 3D se complica o va lento en celular | Media | Plano 2D en SVG con la misma lógica de reservas |
| La API de IA se agota o falla en la demostración | Media | Proveedor de respaldo y formulario clásico de reserva |
| El hosting gratuito cambia sus límites | Media | Despliegue en otro servicio o demostración local |
| Dos personas reservan la misma mesa | Baja si se implementa el bloqueo | Prueba automática de concurrencia desde la etapa 3 |
| Falta de tiempo | Media | Entregar hasta el hito 1 y recortar las etapas 5 a 7 |
| Las versiones de librerías cambian durante el proyecto | Baja | Fijar versiones en `composer.lock` y `package-lock.json` |

## Fuentes y preguntas abiertas

**Fuentes consultadas** (revisadas el 30 de noviembre de 2026)

- [Laravel News: ciclo de versiones de Laravel](https://laravel-news.com/laravel-releases): Laravel 13 es la versión mayor vigente, lanzada el 17 de marzo de 2026.
- [Documentación de Laravel 13](https://laravel.com/docs/13.x/releases): requiere PHP 8.3 o superior e incluye un SDK de IA propio.
- [Registro de npm de Three.js](https://registry.npmjs.com/three): la etiqueta *latest* marcaba la versión 0.184.0 al consultarlo.
- [Groq: nivel gratuito](https://community.groq.com/t/is-there-a-free-tier-and-what-are-its-limits/790): existe un nivel gratuito sin tarjeta, con límites que se ven en la consola de cada cuenta.

Las versiones de MySQL, Tailwind, Chart.js, Pest y los planes gratuitos de hosting y de Gemini **no se verificaron** aquí y deben confirmarse al empezar.

**Preguntas abiertas para el equipo**

- [ ] ¿Cuál es la fecha de entrega y cuántas personas trabajan en el proyecto?
- [ ] ¿El curso exige Laravel, o también se permite otro framework o PHP con MVC propio?
- [ ] ¿La demostración será en línea (despliegue gratuito) o local?
- [ ] ¿Quién se encarga del 3D, del backend y de la base de datos?
- [ ] ¿Se usa Gemini, Groq u otro proveedor de IA, según los límites que muestre cada cuenta?
- [ ] ¿El local de ejemplo será ficticio o se simula un restaurante real de la zona?

* [ ] ¿Se trabaja con un solo restaurante (más simple) o con varios en la misma plataforma (suma una tabla `restaurants` y es un extra posterior al hito 1)?
* [ ] ¿Qué plato será el único con modelo 3D, y de dónde se obtiene?
