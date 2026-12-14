# 12. Presentación y entrega (video, .zip y script de la base)

Pedido del profesor (diciembre de 2026): un **video de 10 a 20 minutos, con cámara y todo el equipo**, que tenga (1) la **documentación** del proyecto (el profesor enviará un ejemplo) y (2) la **presentación**, demostrando que **todo lo que dice la documentación está en el proyecto**. Además, **cada integrante** sube a **su** carpeta del Drive: el video, el proyecto en `.zip` o `.rar` y el script de la base de datos con sus inserts.

## 1. Qué hay que entregar y en qué estado está

| Entregable | Estado | Dónde |
| --- | --- | --- |
| Video (10 a 20 min, todo el equipo con cámara) | **Falta grabarlo** (lo graban Favio y Renzo) | Guion en la sección 4 |
| Proyecto en `.zip` | Rehecho el 2026-12-13 (29 MB; el anterior estaba dañado) | `entrega/MesaViva-proyecto.zip` (carpeta ignorada por Git) |
| Script de la base con inserts | Rehecho el 2026-12-13 (74 KB, 370 `INSERT`) | `entrega/mesaviva.sql` (también dentro del `.zip`, en `base-de-datos/`) |
| Documentación en el formato del profesor | Hecha el 2026-12-12 (Word, 17 secciones y 3 anexos, con la estructura del ejemplo del profesor: objetivo, alcance, RF y RC, metodología, cronograma, conclusión) | `docs/MesaViva - Documentacion del proyecto.docx` (copia en `entrega/`) |
| Subir los tres archivos al Drive de cada uno | **Lo hace cada integrante** | Sección 6 |

**El `.zip`** trae el código, las dependencias (`vendor`), el front-end compilado (`public/build`), un `.env` de demostración con clave nueva y **sin** claves de correo, el script SQL y un `LEEME.txt` con los pasos. No trae `node_modules` ni `.git`. Se probó extrayéndolo en otra carpeta y corriendo `php artisan serve` contra la base importada: `/login`, `/menu` y `/` responden 200, el panel «Pasos a seguir» y la carta con datos aparecen. **Necesita PHP 8.4.1 o más** (si el profesor tiene un XAMPP con PHP 8.2, que use la web en línea, `https://mesaviva.wasmer.app`).

**El script SQL** crea la base `mesaviva` (`CREATE DATABASE` + `USE`), las 26 tablas y los datos de demostración (55 usuarios, 154 reservas, 30 platos, 19 mesas, 3 turnos, 5 zonas). Se probó dos veces seguidas en MySQL 8.4 (se puede repetir) y en MariaDB 10.4 (la de XAMPP), con las mismas cifras. No contiene sesiones, claves reales ni correos que no sean `@mesaviva.test`. Las fechas de las reservas de demostración son relativas al **2026-12-13**; para grabar otro día hay que volver a generarlo (sección 5).

## 2. De dónde sale la documentación

| Lo que pide un informe | Ya existe en |
| --- | --- |
| Intención, objetivos, alcance, roles | `docs/Diseno final - MesaViva.md`, secciones 1, 2 y 5 |
| Modelo de datos (diagrama) | `docs/Diseno final - MesaViva.md`, sección 6 (diagrama Mermaid) y `docs/guia/03-base-de-datos.md` |
| Arquitectura (MVC con servicios), rutas, stack | Diseño final, secciones 7 y 8; `docs/guia/01` y `02` |
| Reglas del negocio | `docs/guia/04-reglas-del-negocio.md` |
| Seguridad y pruebas | Diseño final, sección 10; `docs/guia/05-pruebas.md` |
| Decisiones y por qué | `docs/guia/07-por-que-lo-hicimos-asi.md` |
| Identidad visual, mapa 2D/3D | `docs/guia/08` y `10` |
| Despliegue | `docs/guia/09` (Docker) y `11` (Wasmer) |
| Plan de trabajo y reparto | `docs/Plan de implementacion - MesaViva.md` |

El ejemplo del profesor ("Sistema de Gestión de Productos y Clientes") es un documento corto con objetivo, alcance, requerimientos funcionales numerados (RF para el administrador, RC para el cliente), metodología, cronograma y conclusión. **MesaViva ya lo tiene en ese formato y más completo:** `docs/MesaViva - Documentacion del proyecto.docx`. Agrega roles, requerimientos del personal (RP), no funcionales, reglas del negocio, diseño, base de datos, pruebas, despliegue, resultado frente a lo previsto y anexos. Cada requerimiento dice en qué pantalla se comprueba, así que sirve de guion para el video.

## 3. Lo que prometemos y dónde se ve en la demostración

Regla del profesor: lo que diga la documentación tiene que verse funcionando. Esta tabla une cada promesa con su pantalla.

| Promesa (documentación) | Dónde se ve | Cuenta |
| --- | --- | --- |
| Reservar por fecha, turno y personas, sin choques | `/reservar`: elegir fecha, turno y personas; la mesa tomada ya no se puede elegir | `luis@` |
| Mapa clicable con colores por estado (libre, apartada, ocupada, no cabe) | `/reservar`: mapa 3D y lista de mesas por piso | `luis@` |
| Dos pisos, un plano por piso | `/reservar`: selector de piso | `luis@` |
| Máximo 2 reservas activas; una por fecha y turno | Intentar una tercera con `ana@` | `ana@` |
| Cancelar hasta 2 horas antes | «Mis reservas» | `ana@` |
| Lista de espera cuando el turno está lleno | Turno lleno del domingo 13 (el login lo señala) → «Avisarme si se libera» → cancela `lleno01@` → «Se liberó una mesa» | `luis@`, `lleno01@` |
| Carta con foto, categoría y alérgenos | `/menu` | visitante |
| Personal: sentar, «no se presentó», «terminó» | «Mesas de hoy» | `personal@` |
| El cliente ve su mesa al sentarse | Inicio: «Estás en la mesa N» | `carla@` |
| Administrador: menú, mesas, turnos, días de atención | Menú «Administrar» | `admin@` |
| Reporte (asistencia y ocupación) | `/reportes` | `admin@` |
| Permisos verificados en el servidor | Con `luis@`, abrir `/reportes`: página 403 con la marca | `luis@` |
| Recuperar contraseña por correo | «¿Olvidaste tu contraseña?» (en línea llega un correo real) | cualquiera |
| Pruebas automáticas y choque imposible | Terminal: `php artisan test` (636) | — |

### Dos cosas de la documentación que hay que decidir antes de grabar

1. **Pedidos, cocina, ticket y pago simulado.** El diseño original los promete, pero el 9 de diciembre se apagaron (`PEDIDOS_ACTIVOS=false`) y el README lo explica. Si en el video se dice «todo está hecho», alguien puede preguntar por ellos. Dos formas honestas: (a) la documentación entregada refleja el alcance final y dice «pedidos: hechos y apagados por decisión del 9/12», o (b) mostrar un minuto en tu computadora con `PEDIDOS_ACTIVOS=true` (cocina, ticket). Lo más sencillo es (a) más una mención en el video; (b) si se quiere lucir el trabajo.
2. **Número de tablas.** El diseño dice 17; hoy la base tiene **18 de negocio** (con `lista_espera`) y 8 de Laravel (`cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `sessions`, `password_reset_tokens`, `migrations`): **26** en total. Decirlo así evita contradicciones con el script.

## 4. Guion del video (unos 16 minutos)

Propuesta de reparto: alternan cada bloque para que **los dos hablen y salgan en cámara** (el profesor lo exige). Ajústenlo entre ustedes.

| Minuto | Bloque | Qué se dice y se muestra |
| --- | --- | --- |
| 0:00 a 1:00 | Presentación | Los dos en cámara: nombres, curso, qué es MesaViva (restaurante fino de dos pisos que solo atiende con reserva). |
| 1:00 a 4:00 | **Documentación** | Pantalla compartida con el documento: intención y objetivos, roles, diagrama de la base (18 tablas de negocio), MVC con servicios, stack, seguridad y pruebas. |
| 4:00 a 5:00 | Visitante | Inicio con datos reales y la carta con filtro por categoría y alérgenos. |
| 5:00 a 8:00 | Cliente: reservar | `luis@`: `/reservar`, plano 2D y mapa 3D, colores, cambio de piso, reservar. `ana@`: ya tiene 2, el sistema se lo dice, cancela una. |
| 8:00 a 10:00 | Lista de espera | `luis@` en el turno lleno → «Avisarme si se libera»; `lleno01@` cancela; `luis@` ve «Se liberó una mesa» y reserva. |
| 10:00 a 12:00 | Personal | `personal@`: «Mesas de hoy»: sentar a Bruno, «no se presentó», «Terminó» en la mesa de Carla; `carla@` ve «Estás en la mesa N». |
| 12:00 a 14:00 | Administrador | `admin@`: menú (platos, alérgenos, fotos), local (mesas, turnos), `/reportes`. |
| 14:00 a 15:30 | Seguridad y pruebas | `luis@` abre `/reportes` y recibe 403; terminal con `php artisan test` y su resultado (636); en el diseño, la prueba del choque. Recuperar contraseña (llega el correo). |
| 15:30 a 16:30 | Cierre | Dónde está en línea (`https://mesaviva.wasmer.app`), Docker, y qué haríamos después. Los dos se despiden. |

Consejos: cada cuenta se rellena con un clic en el panel «Cuentas de prueba» del login; el panel «Pasos a seguir» del mismo login sirve de chuleta para la secuencia. Usen una sesión privada por rol o cierren sesión entre cuentas.

## 5. Antes de grabar (lista)

- [ ] Recargar los datos de demostración el mismo día: `powershell -File deploy\wasmer\cargar-datos.ps1 -App itsfavi0/mesaviva -Datos demo` (en línea) o `php artisan migrate:fresh --seeder=DemoSeeder` (local). El turno lleno de la lista de espera es el **domingo 13 de diciembre**: si grabas después, el seeder elige otro día y el login lo señala.
- [ ] Si grabas otro día, volver a generar `entrega/mesaviva.sql` con los datos nuevos (los comandos están en la conversación del 2026-12-12; se puede dejar como script si lo piden).
- [ ] Probar en el celular Android real el mapa 3D y la lista de espera (pendiente de Favio).
- [ ] Decidir lo de los pedidos (sección 3) y que la documentación diga lo mismo que el video.
- [x] Cifras del README corregidas el 2026-12-12 (636 pruebas, Laravel 13.46).
- [ ] Ensayo completo con cronómetro: entre 10 y 20 minutos, sin pasarse.
- [ ] Cámara encendida los dos durante todo el video; audio y pantalla legibles (zoom del navegador al 125 %).
- [ ] Plan B por si falla internet: correr local con `php artisan serve` (o `docker compose up`).

## 6. Subida al Drive (cada integrante, a su propia carpeta)

1. El **video** terminado.
2. `MesaViva-proyecto.zip`.
3. `mesaviva.sql`.
4. Comprobar que el enlace abre y que los permisos permiten ver al profesor.

Los `.zip` y `.sql` salen de la carpeta `entrega/` y **no se suben a GitHub** (están en `.gitignore`).
