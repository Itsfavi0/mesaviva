# Guía de MesaViva

Para **Favio y Renzo**: qué es cada cosa del proyecto, por qué está así y cómo se usa. Sirve para ponerse al día y para la defensa.

**Se amplía al terminar cada tarea** (ver la regla en `CLAUDE.md`). Si algo no se entiende, se anota y se explica aquí.

## Orden de lectura

| # | Archivo | Para qué |
| --- | --- | --- |
| 1 | [01-laravel-basico.md](01-laravel-basico.md) | Qué es Laravel y el camino que sigue una petición |
| 2 | [02-mapa-de-carpetas.md](02-mapa-de-carpetas.md) | Qué hace cada carpeta y archivo importante |
| 3 | [03-base-de-datos.md](03-base-de-datos.md) | Migraciones, seeders, modelos, factories y la regla de «sin choques» |
| 4 | [04-reglas-del-negocio.md](04-reglas-del-negocio.md) | Roles, middleware, servicios y excepciones |
| 5 | [05-pruebas.md](05-pruebas.md) | Pest y el ciclo rojo → verde |
| 6 | [06-herramientas-y-flujo.md](06-herramientas-y-flujo.md) | Arrancar el proyecto, Git, Trello y comandos útiles |
| 7 | [07-por-que-lo-hicimos-asi.md](07-por-que-lo-hicimos-asi.md) | Las decisiones y sus razones |
| 8 | [08-identidad-visual.md](08-identidad-visual.md) | Colores, tema claro/oscuro, letras, el inicio con datos reales, el panel del cliente y el plano de arquitecto |
| 10 | [10-mapa-estilo-casa-alba.md](10-mapa-estilo-casa-alba.md) | El mapa 3D y el plano 2D con el estilo de «Casa Alba»: módulos, `config/salon.php`, calidad ligera y cómo añadir decoración |
| - | [glosario.md](glosario.md) | Términos, una línea cada uno |

## Si solo tienes 10 minutos

1. Lee el camino de una petición en `01-laravel-basico.md`.
2. Mira el árbol de `02-mapa-de-carpetas.md`.
3. Corre `php artisan model:show Reserva` y compara con `03-base-de-datos.md`.

## Qué cubre hoy

Tareas T1 a T16, la identidad visual (T16b) y el inicio, el panel y el plano (T16c): proyecto base, base de datos, modelos, roles, reservas, plano, menú, local, pedidos y cocina. Lo que viene (disponibilidad, vistas, pedidos, cocina, ticket, mapa 3D) se añade al terminar cada tarea.
