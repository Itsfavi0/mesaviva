# 13. Guion del video (cada uno graba su parte completa)

Cada integrante graba **una sola parte, de principio a fin y sin cortes de turno**, con su cámara visible. Las dos partes se ponen una detrás de otra: **Parte 1 (Favio) → Parte 2 (Renzo)**. Duración total ≈ **19 minutos** (el profesor pide de 10 a 20); cada parte dura **≈ 9:30**.

| Parte | Quién | Min. en el video | Dura | Contenido |
| --- | --- | --- | --- | --- |
| 1 | **Favio** | 0:00 a 9:30 | 9:30 | Presenta el proyecto, la documentación técnica, el cliente que reserva, la lista de espera, seguridad y pruebas, y el despliegue |
| 2 | **Renzo** | 9:30 a 19:00 | 9:30 | Documentación de alcance y requerimientos, el visitante y la carta, el personal, el administrador y el reporte, y el cierre del equipo |

> **Cada parte se entiende sola.** Si el profesor pide un video completo por persona, no hay que regrabar: cada uno cambia solo dos frases (el saludo y la despedida marcados como **«versión independiente»**). Aun así cada parte dura 9:30, así que si exige **mínimo 10 min por video**, agreguen 1 min en la misma parte (ver la sección 5).

**Reparto:** Favio muestra lo técnico (base de datos, arquitectura, reservas con el mapa 3D, lista de espera, seguridad, pruebas, despliegue). Renzo muestra lo del negocio (alcance, carta, personal, administrador, reporte), que es lo que armó con los datos, las fotos, los turnos y el plano.

---

## 1. Preparación común (antes de que cualquiera grabe)

1. **Recarguen los datos de demostración el mismo día** y **después de cada toma**, porque las acciones cambian los datos (Favio cancela y reserva, Renzo sienta y termina):
   - En línea: `powershell -File deploy\wasmer\cargar-datos.ps1 -App itsfavi0/mesaviva -Datos demo`
   - Local: `php artisan migrate:fresh --seeder=DemoSeeder`
2. **No graben a la vez sobre la misma base en línea**: lo que hace uno altera lo que ve el otro. Graben uno después del otro y recarguen los datos entre medias; o cada uno graba en su computadora con su base local.
3. **El turno lleno de la lista de espera** depende del día en que se cargaron los datos (el seeder llena el primer turno del primer día abierto desde mañana). El panel **«Pasos a seguir»** del login dice qué día y turno es. **No digan una fecha fija en voz alta**: digan «el turno que está lleno».
4. **Dónde grabar:** `https://mesaviva.wasmer.app`. Plan B sin internet: `php artisan serve` o `docker compose up` (http://localhost:8088).
5. **Cuentas** (clave de todas: `mesaviva-demo`; se rellenan con un clic en el panel «Cuentas de prueba» del login):

   | Cuenta | La usa | Para qué |
   | --- | --- | --- |
   | `luis@mesaviva.test` (cliente sin reservas) | Favio | Reservar y anotarse en la lista de espera |
   | `ana@mesaviva.test` (cliente con 2 reservas) | Favio | Mostrar el límite de 2 y cancelar |
   | `lleno01@mesaviva.test` (cliente del turno lleno) | Favio | Cancelar para liberar la mesa |
   | `personal@mesaviva.test` | Renzo | «Mesas de hoy» |
   | `bruno@mesaviva.test` (reserva de hoy sin sentar) | Renzo | Que lo sienten |
   | `carla@mesaviva.test` (sentada) | Renzo | «Estás en la mesa N» |
   | `admin@mesaviva.test` | Renzo | Administrar y reporte |

6. **Pantalla:** navegador a **125 %**, ventana maximizada, sin marcadores ni pestañas personales, notificaciones apagadas. **Una ventana privada por cuenta** que vayan a usar (déjenlas abiertas y ordenadas antes de grabar, así no pierden tiempo iniciando sesión en cámara).
7. **Cámara visible durante toda su parte** (en una esquina mientras comparten pantalla). OBS, Zoom, Meet o la grabadora de Windows con cámara superpuesta.
8. **Audio:** habitación silenciosa, micrófono a 15–20 cm, prueba de 10 s. Hablen un poco más lento de lo normal.
9. **Cada uno ensaya su parte con cronómetro** al menos una vez.

Leyenda de las partes: 🎥 lo que se ve · 🖱️ lo que se hace · 🗣️ lo que se dice (con naturalidad, no al pie de la letra: lo importante son las ideas en negrita).

---

# PARTE 1: FAVIO (≈ 9:30, minutos 0:00 a 9:30 del video)

## F1. Saludo y qué es MesaViva (0:00 a 1:00)
🎥 Cámara a pantalla completa, buena luz, fondo limpio.
🗣️ «Hola, profesor. Soy **Favio [apellido]** y junto con mi compañero **Renzo [apellido]** les presentamos **MesaViva**, nuestro proyecto final de **Programación Web 1**.»
«MesaViva es una plataforma web para un **restaurante fino de dos pisos que solo atiende con reserva**. El cliente **elige su mesa en un mapa 3D**; el personal controla el salón del día; y el administrador gestiona el menú, las mesas y los turnos. Hay **tres roles**: cliente, personal y administrador.»
«El video tiene dos partes. En **mi parte** les muestro cómo está construido por dentro y la experiencia del cliente: reservar, la lista de espera, la seguridad y las pruebas. **Renzo** les mostrará después la documentación de alcance, la carta, y el trabajo del personal y del administrador.»

*(Versión independiente: cambiar la última frase por «Yo me encargué del código, la base de datos y las pruebas, y les muestro el sistema desde el lado del cliente».)*

## F2. Documentación técnica: cómo está hecho (1:00 a 3:15)
🎥 Pantalla compartida con el **.docx** en la sección de **base de datos** (o el diagrama de `docs/Diseno final - MesaViva.md`, sección 6, en la vista previa de VS Code). Después VS Code con el árbol del proyecto.
🖱️ (1) Diagrama de la base y señalar `users`, `reservas`, `mesas`, `turnos`, `lista_espera`, `platos`. (2) Abrir `routes/web.php` y mostrar los grupos de rutas por rol. (3) Abrir la carpeta `app/Services` y señalar `ReservationService` y `WaitlistService`. (4) Abrir `database/migrations` y `tests`.
🗣️:
- «**Tecnologías:** **Laravel 13** con **PHP 8.4**, base de datos **MySQL 8**, interfaz con **Blade, Tailwind y Alpine**, el mapa 3D con **Three.js** y las pruebas con **Pest**.»
- «La **base de datos** tiene **26 tablas**: **18 del negocio** y 8 internas de Laravel, como sesiones y caché. Aquí se ve el diagrama: un **usuario** tiene **reservas**; cada reserva une una **mesa**, un **turno** y una fecha; hay tablas de **platos, categorías y alérgenos**, y la **lista de espera**.»
- «**La regla más importante** está protegida por la propia base de datos: un **índice único** impide que dos reservas activas tengan la misma mesa, el mismo turno y la misma fecha. Aunque dos personas pulsen «Reservar» al mismo tiempo, **la base rechaza la segunda**: el choque es imposible.»
- «**Arquitectura:** **MVC con servicios**. Las rutas llaman a controladores delgados, y las reglas del negocio viven en **servicios**, como el de reservas y el de lista de espera. Así cada regla está en un solo lugar y se puede probar.»
- «**Reglas:** máximo **2 reservas activas** por cliente, una por fecha y turno, turnos de **90 minutos**, y se puede **cancelar hasta 2 horas antes**. Ahora las vemos funcionando.»

## F3. El cliente reserva con el mapa (3:15 a 6:00)
🎥 **Ventana privada 1:** `luis@`. **Ventana privada 2:** `ana@`. Zoom 125 %.
🖱️ Con `luis@` (la página arranca en **3D y «Ambos pisos»**): (1) menú **«Reservar»** (`/reservar`). (2) Elegir **fecha, turno y número de personas**. (3) En el mapa 3D: girar, acercar, pasar el mouse por una mesa (aparece su aviso). (4) Alternar **«Piso 1» / «Piso 2» / «Ambos pisos»**. (5) Pulsar **«Lista»**: tarjetas de mesas por piso con la foto de cada zona; volver a **«3D»**. (6) Señalar los estados: libre, apartada, ocupada y «no cabe»; se distinguen también por forma. (7) Clic en una mesa libre → **Reservar** → confirmación → **«Mis reservas»**. (8) Intentar elegir una mesa ocupada: no se puede.
Con `ana@`: (9) intentar una **tercera reserva** → el sistema dice que ya tiene el máximo. (10) En **«Mis reservas»**, **cancelar** una. (11) Reservar de nuevo: ahora sí.
🗣️:
- «Entro como **cliente**, Luis. Elijo **fecha, turno y cuántas personas** somos, y el sistema calcula qué mesas están disponibles **solo para ese momento**.»
- «El **mapa es en 3D**: puedo girarlo y acercarme. Hay **dos pisos**: veo uno, el otro o los dos a la vez. Si el celular no soporta 3D, o si prefiero el teclado, hay una **lista de mesas** por piso con la foto de cada zona.»
- «Cada mesa muestra su estado: **libre**, **apartada** por otro cliente, **ocupada**, o **«no cabe»** si es pequeña para nuestro grupo. Si intento elegir una mesa tomada, **no me deja**.»
- «Elijo una mesa libre, confirmo… y aparece en **«Mis reservas»**.»
- «Ahora **Ana**, que ya tiene **dos reservas activas**: si intenta una tercera, el sistema le explica que **el máximo es dos**. **Cancela** una —se puede hasta **2 horas antes**— y ahora sí puede reservar otra. Estas reglas se verifican **en el servidor**, no solo en la pantalla.»

## F4. Lista de espera (6:00 a 7:30)
🎥 **Ventana 1:** `luis@`. **Ventana 3:** `lleno01@`. Tener a mano el panel «Pasos a seguir» del login.
🖱️ (1) Con `luis@`: abrir el enlace del **paso 2** del login (lleva a `/reservar` con el día, el turno lleno y **4 personas**) → ver que **no queda ninguna mesa libre** → **«Avisarme si se libera»** (pasa a «Salir de la lista»). (2) Con `lleno01@` (tiene la mesa de 4): **«Mis reservas»** → **cancelar**. (3) Volver a `luis@` → **inicio** → aparece **«Se liberó una mesa»**. (4) **«Reservar ahora»** (abre `/reservar` con fecha, turno y personas ya puestos) → reservar esa mesa.
🗣️:
- «Este turno está **completo**: con cuatro personas no queda ninguna mesa libre. En vez de decirle «no» al cliente, ofrecemos **«Avisarme si se libera»**: quedo **anotado en la lista de espera**.»
- «Ahora otro cliente, **lleno01**, cancela su reserva…»
- «…y Luis recibe en su inicio el aviso **«Se liberó una mesa»**. Pulsa **«Reservar ahora»** y la reserva. El aviso le llega **a una sola persona**: la primera de la fila a la que le **cabe** esa mesa. Y se respetan los límites: no puedes anotarte si ya tienes **2 reservas**.»
- «Esta fue la **función extra** del proyecto y también está cubierta con pruebas automáticas.»

## F5. Seguridad, correo y pruebas (7:30 a 9:00)
🎥 **Ventana 1:** `luis@`. Luego **terminal** en la carpeta del proyecto, con letra grande (Ctrl + «+»).
🖱️ (1) Con `luis@` (cliente), escribir a mano **`/reportes`** en la barra → página **403** con la marca. (2) Cerrar sesión → login → **«¿Olvidaste tu contraseña?»** → escribir un correo → si graban en línea, **mostrar el correo recibido** en Gmail. (3) Terminal: mostrar el resultado **ya ejecutado** de `php artisan test` (últimas líneas: `Tests: 636 passed`). (4) Ejecutar en vivo **solo** la prueba del choque de reservas: `php artisan test --filter="<nombre>"` (buscar el nombre en `tests/`, carpeta de reservas).
🗣️:
- «**Seguridad:** el menú no muestra el reporte a un cliente, pero eso no basta. Si Luis escribe la dirección **a mano**, el servidor lo **bloquea con un 403**. Los permisos se verifican **en el servidor**.»
- «**Recuperar contraseña:** el usuario pide el enlace y le llega un **correo real** por SMTP.»
- «**Pruebas:** **636 pruebas automáticas** verifican las reglas: máximo 2 reservas, cancelación 2 horas antes, permisos por rol, lista de espera y que **dos reservas no puedan chocar**. La suite completa tarda unos cinco minutos, así que esta es la ejecución que dejé corriendo: **todas pasan**. Y aquí corro en vivo la del choque…»

## F6. Despliegue y pase a Renzo (9:00 a 9:30)
🎥 Pantalla compartida con `https://mesaviva.wasmer.app` en el navegador (se ve la barra de direcciones), cámara visible.
🗣️ «**MesaViva está en línea** en **mesaviva.wasmer.app** y también corre con **Docker**. El `.zip` que entregamos incluye el código, la base de datos con sus inserts y un LEEME con los pasos.»
«Una cosa sincera sobre el alcance: el diseño original incluía **pedidos desde la mesa, cocina y pago simulado**. Los programamos, pero el **9 de diciembre decidimos apagarlos** y dejar el sistema **solo para reservas**, para entregar menos cosas pero bien probadas. Quedan desactivados con una opción de configuración.»
«Hasta aquí mi parte. **Renzo les muestra ahora la documentación de alcance y cómo trabajan el personal y el administrador.**»

*(Versión independiente: cambiar la última frase por «Muchas gracias por su atención, profesor».)*

---

# PARTE 2: RENZO (≈ 9:30, minutos 9:30 a 19:00 del video)

## R1. Saludo (0:00 a 0:30)
🎥 Cámara a pantalla completa, **mismo encuadre y luz** que Favio.
🗣️ «Gracias, Favio. Soy **Renzo [apellido]**. Yo me encargué de los **datos y el diseño** de MesaViva: la carta, las fotos, los turnos y el plano de los dos pisos. En mi parte les muestro la **documentación de alcance** y recorro el sistema como **visitante, personal y administrador**.»

*(Versión independiente: «Hola, profesor. Soy **Renzo [apellido]** y, junto con **Favio [apellido]**, presentamos **MesaViva**, una plataforma web para un restaurante fino de dos pisos que solo atiende con reserva, proyecto final de **Programación Web 1**. Yo me encargué de los datos y el diseño…»)*

## R2. Documentación de alcance y requerimientos (0:30 a 2:30)
🎥 Pantalla compartida con **«MesaViva - Documentacion del proyecto.docx»** abierto en Word (zoom 120 %), cámara en una esquina.
🖱️ Bajar por el documento al ritmo de lo que dices y señalar con el cursor el título de cada sección: Intención y objetivos → Alcance → Roles → Requerimientos (RF, RC, RP) → Metodología → Cronograma. No leer.
🗣️:
- «Esta es nuestra **documentación**. Sigue la estructura del ejemplo del profesor —objetivo, alcance, requerimientos, metodología, cronograma y conclusión— y la ampliamos con roles, reglas del negocio, diseño, pruebas y despliegue.»
- «**El problema:** en un restaurante fino la mesa no se improvisa. Si dos clientes reservan la misma mesa a la misma hora, el servicio se arruina. **El objetivo** es reservar una mesa concreta, por fecha y turno, sin choques, y que el personal vea el salón del día.»
- «**El alcance:** reservas, mapa 3D de **dos pisos**, carta con alérgenos, lista de espera, panel del personal, administración y un reporte de asistencia. Tres roles: **cliente**, **personal** y **administrador**.»
- «Los **requerimientos** están numerados: **RC** del cliente, **RP** del personal y **RF** del administrador. Cada uno dice en qué pantalla se comprueba, y eso es justo lo que voy a recorrer.»
- «**Metodología:** dividimos el trabajo en tareas e hitos que llevamos en **Trello**. El **cronograma** va del 1 al 15 de diciembre.»

⚠️ **Antes de grabar, abre el .docx y comprueba** que cada dato que digas (secciones, fechas del cronograma, nombres de roles) coincide con lo que aparece ahí. Si no, ajusta la frase, no el documento.

## R3. El visitante: inicio y carta (2:30 a 4:00)
🎥 Navegador en `https://mesaviva.wasmer.app`, **sin sesión** (ventana privada).
🖱️ (1) Inicio: bajar despacio mostrando las secciones y **«Esta noche»**. (2) **Menú** (`/menu`). (3) Filtrar por una **categoría** (p. ej. «Fondos»). (4) Filtrar por **alérgenos** (p. ej. sin gluten) y mostrar que desaparecen platos. (5) Abrir un plato: foto, precio, alérgenos.
🗣️:
- «Empiezo como **visitante**, sin cuenta. En el **inicio** veo el restaurante y la sección **«Esta noche»**: para cada turno, cuántas mesas hay **libres, reservadas y ocupadas**. Todo viene de la base de datos, no está escrito a mano.»
- «Esta es **la carta**: **30 platos** con foto, precio y categoría. Puedo **filtrar por categoría**… y por **alérgenos**: si marco sin gluten, desaparecen los platos que lo contienen. Así el cliente consulta la carta **antes** de reservar.»
- «La carta la preparé yo, con sus fotos, y se administra desde el panel del administrador, que enseño más adelante. Los precios y turnos son valores de ejemplo: el restaurante real los puede cambiar sin tocar código.»
- «Para reservar hace falta una cuenta. Eso lo mostró Favio; ahora paso al lado del restaurante: el **personal**.»

## R4. Personal: «Mesas de hoy» (4:00 a 6:00)
🎥 **Ventana privada 1:** `personal@`. **Ventana privada 2:** `carla@` (lista pero oculta).
🖱️ Con `personal@`, en este orden: (1) abrir **«Mesas de hoy»** y mostrar las reservas del día por piso y turno (también se puede **buscar por nombre** del cliente). (2) Pulsar **«Sentar»** en la reserva de **Bruno**. (3) Cambiar a la ventana de `carla@` y mostrar en su inicio **«Estás en la mesa N»** (ella ya está sentada en el demo). (4) Volver a `personal@` y marcar **«No se presentó»** en una reserva: solo se puede en una reserva **de hoy cuyo turno ya empezó**; si ninguna cumple a la hora de grabar, **omite este paso** y menciónalo de palabra. (5) Pulsar **«Terminó»** en la mesa de **Carla** (el sitio pide confirmación: aceptar).
🗣️:
- «Ahora entro como **personal**. Esta pantalla, **«Mesas de hoy»**, es la que usa un anfitrión en el salón: ve **quién reservó, para qué turno y en qué mesa**.»
- «Cuando llega un cliente pulso **«Sentar»** y la mesa pasa a **ocupada**. Solo se puede sentar una reserva **de hoy**.»
- «Y aquí se ve el efecto del lado del cliente: **Carla**, que ya está sentada, ve en su inicio **«Estás en la mesa N»**. Personal y cliente están conectados por los mismos datos.»
- «Si el cliente no llega, **«No se presentó»** libera la mesa y alimenta el reporte de asistencia. Cuando termina la visita, **«Terminó»** la deja libre.»

## R5. Administrador y reporte (6:00 a 8:30)
🎥 **Ventana privada 3:** `admin@`.
🖱️ Menú **«Administrar»**: (1) **Menú**: abrir un plato (nombre, categoría, precio, alérgenos, foto); cambiar el precio y guardar; verlo en `/menu`; **volver a dejar el precio original** al terminar. **No subir una foto nueva en la versión en línea** (en Wasmer el disco es de solo lectura). (2) **Local**: las **19 mesas** de los dos pisos con su capacidad; abrir una y mostrar sus datos. (3) **Turnos** (3) y **días de atención** (activar o desactivar un día). (4) **`/reportes`**: reservas, llegaron, no se presentaron, canceladas, asistencia y ocupación.
🗣️:
- «Entro como **administrador**. En **«Administrar»** controlo lo que vimos. Primero **la carta**: creo, edito o desactivo platos, con foto, categoría y alérgenos. Si cambio este precio y guardo… [mostrar `/menu`] ya está actualizado para los clientes.»
- «**El local:** **19 mesas en dos pisos**, cada una con su capacidad, y puedo editarlas. También administro los **turnos**, de **90 minutos**, y los **días de atención**: si el restaurante cierra un día, lo desactivo y ese día no se puede reservar.»
- «Por último, el **reporte de reservas**: cuántas hubo, cuántos **llegaron**, cuántos **no se presentaron**, cuántas se cancelaron, el **porcentaje de asistencia** y la **ocupación**, para que el dueño decida con datos.»

## R6. Cierre del equipo (8:30 a 9:30)
🎥 Cámara a pantalla completa (como en R1).
🗣️ «**Lo que haríamos después:** acordar con un restaurante real sus **turnos y precios definitivos**, avisar a los clientes de la lista de espera **también por correo**, y dar al administrador una **pantalla para ver la lista de espera**.»
«Trabajamos como equipo de dos: **Favio con el código y las pruebas, yo con los datos, el diseño y la carta**. En conjunto, todo lo que dice la documentación lo acabamos de ver funcionando. **Muchas gracias por su tiempo, profesor.**»

---

## 4. Lista de comprobación antes de unir los videos

- [ ] Cada uno grabó su parte **de corrido**, con **2 s de silencio** al inicio y al final para poder cortar.
- [ ] Las dos partes se grabaron con **los mismos datos** (recarga del demo entre una y otra).
- [ ] **Cámara visible** en toda la parte de cada uno (también mientras comparten pantalla).
- [ ] En ningún clip se ven contraseñas reales, tokens ni el `.env` (la clave `mesaviva-demo` sí puede verse).
- [ ] Cifras iguales a las de la documentación: **636 pruebas**, **26 tablas** (18 de negocio + 8 de Laravel), **19 mesas**, **3 turnos de 90 minutos**, **30 platos**, **2 pisos**, **3 roles**.
- [ ] Lo que dice Favio de los **pedidos apagados** aparece igual en el **.docx** (si dice «pedidos: hechos», corregirlo; ver sección 3 de la guía 12). Si antes de grabar se decide **borrar** ese código, cambiar la frase a «los quitamos».
- [ ] Las **etiquetas de botones** que dicen coinciden con la pantalla real (el guion usa las de la guía; si alguna cambió, digan la que ven).
- [ ] Duración total entre **10 y 20 min** (objetivo 18 a 19). Exportar a **MP4** y probar el enlace del Drive desde una ventana privada.

## 5. Si el profesor exige 10 minutos por video

Cada parte ya dura ≈ 9:30; para pasar de 10 min sin relleno, añadan **un minuto de contenido real** en la misma parte:
- **Favio:** mostrar la **página de error con la marca** (una dirección inexistente → 404) y el **panel «Pasos a seguir»** del login, y explicar cómo lo usaría el profesor.
- **Renzo:** abrir en la carta la **ficha de dos o tres platos** más y explicar cómo se eligieron las zonas (Salón, Ventanal, Barra, Mezzanine, Salón privado) y el plano de los dos pisos.
