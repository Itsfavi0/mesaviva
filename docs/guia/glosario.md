# Glosario

Orden alfabético. Entre paréntesis, dónde se explica.

| Término | Significado |
| --- | --- |
| **Alpine.js** | Librería de JavaScript para interactividad pequeña dentro del HTML (01). |
| **artisan** | Programa de comandos de Laravel: `php artisan ...` (01). |
| **Blade** | Sistema de plantillas de Laravel: HTML con datos (01). |
| **Breeze** | Paquete que trae login, registro y perfil ya hechos (01). |
| **Cast** | Conversión de tipo al leer una columna (texto → fecha) (03). |
| **`CHECK`** | Regla de la base sobre los valores permitidos de una columna (03). |
| **Clave foránea (FK)** | Columna que apunta al `id` de otra tabla y solo acepta ids que existan (03). |
| **Commit** | Una «foto» de los cambios en Git, con un mensaje (06). |
| **Composer** | Instalador de librerías de PHP (`vendor/`) (01). |
| **Controlador** | Clase que recibe una petición y decide qué hacer (01). |
| **CSRF** | Ataque donde otra web envía formularios en nombre del usuario; Laravel lo evita con un token oculto (01). |
| **Eloquent** | El ORM de Laravel: modelos que representan tablas (03). |
| **Excepción** | Error con nombre que se «lanza» (`throw`) y se atrapa (`catch`) (04). |
| **Factory** | Fábrica de datos falsos para pruebas (03). |
| **Feature (prueba)** | Prueba que usa la base de datos y las rutas (05). |
| **Fillable** | Lista de columnas que se pueden llenar en bloque desde un formulario (03). |
| **Framework** | Conjunto de piezas ya hechas con una forma ordenada de usarlas (01). |
| **Idempotente** | Se puede ejecutar varias veces con el mismo resultado (03). |
| **Índice único** | Regla de la base: ese valor o combinación de valores no se repite (03). |
| **Middleware** | Filtro que corre antes de una ruta, por ejemplo `auth` o `role` (01, 04). |
| **Migración** | Archivo que crea o cambia tablas de forma versionada (03). |
| **Modelo** | Clase PHP que representa una tabla (03). |
| **MVC** | Modelo-Vista-Controlador: forma de separar datos, pantallas y lógica (01). |
| **`NULL`** | «Sin valor» en la base (03). |
| **ORM** | Traductor entre tablas y objetos (Eloquent) (03). |
| **Pest** | Herramienta para escribir pruebas legibles (05). |
| **Polling (consulta periódica)** | La página pregunta al servidor cada cierto tiempo (aquí, cada 10 s) en vez de recibir avisos en vivo (04). |
| **Relación** | Enlace entre modelos: `belongsTo`, `hasMany`, `belongsToMany` (03). |
| **`RefreshDatabase`** | Deja la base de pruebas limpia entre pruebas (05). |
| **Ruta** | Asociación entre una dirección (`/cocina`) y lo que se ejecuta (01). |
| **Bloqueo de fila (`lockForUpdate`)** | Hace que la base reserve una fila hasta terminar la transacción; los demás esperan su turno (04). |
| **Estado esperado (`desde`)** | El estado que la pantalla veía al pulsar el botón; el servidor lo compara con el real para no saltarse un paso (04). |
| **Token de diseño** | Un color (o medida) con nombre, como `--c-fg`; las vistas usan el nombre y el tema decide el valor (08). |
| **`light-dark()`** | Función de CSS que elige entre dos colores según el tema claro u oscuro de la página (08). |
| **Plano de arquitecto** | El plano 2D de reservar con piso de madera, paredes, ventanas, puerta, barra y sillas por mesa; el edificio sale de `config/salon.php` (08). |
| **Sello de mesa** | El número de la mesa dentro de un anillo latón; es la firma visual de MesaViva (08). |
| **Seeder** | Archivo que carga datos iniciales (03). |
| **Ronda** | Un pedido: una tanda de platos que la mesa pide a la vez (04). |
| **Servicio** | Clase con reglas de negocio, usada por los controladores (04). |
| **Soft delete** | Borrado lógico: se marca `deleted_at`, no se elimina la fila (03). |
| **SVG y `viewBox`** | Dibujo vectorial hecho con etiquetas. El `viewBox` fija sus unidades (aquí, metros) y el navegador lo escala a cualquier pantalla (04). |
| **XSS** | Una página que ejecuta código escrito por otra persona (por ejemplo, en una nota de pedido). Se evita escribiendo los textos con `textContent`, no como HTML (04). |
| **Tailwind** | Estilos con clases pequeñas en el HTML (01). |
| **Vite** | Compilador del CSS y JS que recarga el navegador al guardar (01). |
| **Transacción** | Un grupo de cambios en la base que se guardan todos o ninguno (`DB::transaction`) (04). |
| **Vista** | La pantalla: una plantilla Blade (01). |
| **WebGL** | La parte del navegador que dibuja en 3D con la tarjeta de video. Sin WebGL, la página de reservar muestra el plano 2D (04). |
| **Three.js** | Biblioteca de JavaScript para armar escenas 3D (cámara, luces, mallas) sobre WebGL. La usa `map3d.js` (04). |
| **Raycaster** | En Three.js, un rayo que sale de la cámara por el punto tocado: el primer objeto que cruza es el que se tocó. Así se sabe qué mesa eligieron en el mapa 3D (04). |
| **OrbitControls** | Pieza de Three.js que gira la cámara alrededor de un punto con el ratón o el dedo, y acerca con la rueda o el pellizco (04). |
| **Importación dinámica** | `import('./map3d.js')` dentro del código: el archivo se descarga solo cuando se llega a esa línea, no al abrir la página (04). |
| **`lockForUpdate()`** | Bloquea una fila dentro de una transacción: otra transacción que quiera la misma fila espera a que la primera termine. `TicketService::pay` y `OrderService::place` lo usan sobre la reserva, así cobrar y pedir no se cruzan (04). |
| **`@media print` y `print:`** | Estilos que solo se aplican al imprimir. En Tailwind, `print:hidden` esconde algo en el papel; así el ticket sale sin menú ni botones (04). |
