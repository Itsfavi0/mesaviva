/*
 * Pantalla de cocina (T16).
 *
 * Dibuja una tarjeta por pedido abierto, por orden de llegada. Pide la lista a GET /cocina/pedidos
 * cada 10 s y avanza el estado con PATCH /pedidos/{id}/estado.
 *
 * Los pedidos de la primera carga y las rutas llegan en `data-config` (la página no arranca vacía).
 * Todo texto viene del servidor (nombres de platos, notas de clientes) y se escribe con textContent,
 * nunca como HTML: una nota con «<script>» se ve como texto y no se ejecuta.
 */

const CADA_CUANTO = 10000; // milisegundos entre consultas

// Cada estado tiene su color y también su texto (la etiqueta siempre se escribe en la tarjeta).
const ESTILOS = {
    recibido: 'etiqueta etiqueta-nocabe',
    preparando: 'etiqueta etiqueta-apartada',
    listo: 'etiqueta etiqueta-libre',
};

const raiz = document.getElementById('kitchen');

if (raiz) {
    iniciar(raiz);
}

function iniciar(raiz) {
    const cfg = JSON.parse(raiz.dataset.config);
    const lista = raiz.querySelector('[data-lista]');
    const vacio = raiz.querySelector('[data-vacio]');
    const contador = raiz.querySelector('[data-contador]');
    const zonaAviso = raiz.querySelector('[data-aviso]');

    const estado = {
        pedidos: cfg.pedidos,
        consulta: 0, // número de la última consulta: las respuestas viejas se descartan
        controlador: null,
        enviando: new Set(), // ids de pedidos con un PATCH en camino
    };

    let sondeo = null;

    // ---------- Ayudas ----------

    function el(etiqueta, clases, texto = null) {
        const elemento = document.createElement(etiqueta);
        elemento.className = clases;
        if (texto !== null) {
            elemento.textContent = texto;
        }
        return elemento;
    }

    /** Escribe un aviso arriba de la lista. `tipo`: error | info. Sin texto, lo oculta. */
    function aviso(texto, tipo = 'error') {
        zonaAviso.replaceChildren();
        zonaAviso.className = 'text-sm font-medium';

        if (!texto) {
            zonaAviso.classList.add('hidden');
            return;
        }

        zonaAviso.classList.add(tipo === 'error' ? 'text-ocupada' : 'text-fg');
        zonaAviso.textContent = texto;
    }

    function detenerSondeo() {
        clearInterval(sondeo);
    }

    function minutosTexto(minutos) {
        return minutos === 0 ? 'recién llegó' : `hace ${minutos} min`;
    }

    // ---------- Dibujo ----------

    function tarjeta(pedido) {
        const articulo = el(
            'article',
            'tarjeta flex flex-col items-start gap-3 border-2 p-4 '
                + (pedido.espera_larga ? 'border-ocupada' : ''),
        );

        // Sello con el número de mesa (se lee de lejos), nombre del sitio y estado con texto.
        const cabecera = el('div', 'flex w-full items-center gap-3');
        const titulo = el('div', 'min-w-0 flex-1');
        titulo.append(
            el('p', 'titulo text-2xl text-fg', `Mesa ${pedido.mesa.numero}`),
            el('p', 'text-sm text-muted', `Piso ${pedido.mesa.piso} · ${pedido.mesa.zona}`),
        );
        cabecera.append(
            el('span', 'sello', String(pedido.mesa.numero)),
            titulo,
            el('span', ESTILOS[pedido.estado.codigo] ?? ESTILOS.recibido, pedido.estado.etiqueta),
        );
        articulo.append(cabecera);

        const tiempo = el('p', 'text-sm text-fg', `Llegó a las ${pedido.hora} · ${minutosTexto(pedido.minutos)}`);
        articulo.append(tiempo);
        if (pedido.espera_larga) {
            // Además del borde rojo, la espera larga se dice con texto (el color solo no basta).
            articulo.append(el('p', 'text-sm font-semibold text-ocupada', `Lleva ${pedido.minutos} min esperando`));
        }

        const platos = el('ul', 'grid gap-2 text-lg');
        for (const item of pedido.items) {
            const linea = el('li', 'text-fg');
            linea.append(el('span', 'font-semibold', `${item.cantidad} × `), document.createTextNode(item.nombre));
            if (item.notas) {
                linea.append(el('p', 'text-base font-bold text-muted', item.notas));
            }
            platos.append(linea);
        }
        articulo.append(platos);

        if (pedido.notas) {
            articulo.append(el('p', 'text-base font-bold text-fg', `Nota del pedido: ${pedido.notas}`));
        }

        const boton = el(
            'button',
            'btn btn-primary',
            `Pasar a: ${pedido.siguiente.etiqueta}`,
        );
        boton.type = 'button';
        boton.dataset.pedido = String(pedido.id); // para devolverle el foco si la pantalla se redibuja
        boton.disabled = estado.enviando.has(pedido.id);
        boton.addEventListener('click', () => avanzar(pedido));
        articulo.append(boton);

        return articulo;
    }

    function dibujar() {
        // Al redibujar (cada 10 s y tras cada clic) se reemplazan todas las tarjetas: quien navega con teclado
        // perdería el foco. Se recuerda qué botón lo tenía y se le devuelve.
        const enfocado = document.activeElement?.dataset?.pedido;

        lista.replaceChildren(...estado.pedidos.map(tarjeta));

        if (enfocado) {
            lista.querySelector(`button[data-pedido="${CSS.escape(enfocado)}"]:not(:disabled)`)?.focus();
        }
        vacio.classList.toggle('hidden', estado.pedidos.length > 0);

        const n = estado.pedidos.length;
        contador.textContent = n === 1 ? '1 pedido abierto' : `${n} pedidos abiertos`;
    }

    // ---------- Servidor ----------

    async function consultar() {
        const numero = ++estado.consulta;
        estado.controlador?.abort();
        estado.controlador = new AbortController();

        try {
            const respuesta = await fetch(cfg.urls.pedidos, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: estado.controlador.signal,
            });

            if (numero !== estado.consulta) {
                return; // llegó otra consulta más nueva
            }

            if (respuesta.status === 401 || respuesta.status === 419) {
                detenerSondeo(); // sin sesión, preguntar cada 10 s no sirve de nada
                return aviso('Tu sesión venció. Recarga la página para volver a entrar.');
            }
            if (!respuesta.ok) {
                // Se conserva la última lista buena y se vuelve a intentar en el próximo ciclo.
                return aviso('No pudimos actualizar los pedidos. Lo intentaremos de nuevo en unos segundos.');
            }

            const pedidos = await respuesta.json().catch(() => null);

            if (numero !== estado.consulta) {
                return;
            }
            if (!Array.isArray(pedidos)) {
                return aviso('El servidor respondió algo inesperado. Lo intentaremos de nuevo en unos segundos.');
            }

            estado.pedidos = pedidos;
            aviso(null);
            dibujar();
        } catch (error) {
            if (error.name === 'AbortError') {
                return; // la cortó otra consulta más nueva
            }
            aviso('No hay conexión con el servidor. Lo intentaremos de nuevo en unos segundos.');
        }
    }

    async function avanzar(pedido) {
        if (estado.enviando.has(pedido.id)) {
            return;
        }

        estado.enviando.add(pedido.id);
        dibujar(); // el botón se desactiva mientras viaja la petición

        // El mensaje se guarda y se muestra DESPUÉS de refrescar: consultar() limpia los avisos al tener éxito.
        let mensaje = null;

        try {
            const respuesta = await fetch(cfg.urls.estado.replace('__ID__', pedido.id), {
                method: 'PATCH',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
                credentials: 'same-origin',
                // La pantalla dice qué estado veía: si otro ya lo movió, el servidor no se salta un paso.
                body: JSON.stringify({ desde: pedido.estado.codigo }),
            });

            if (respuesta.status === 401 || respuesta.status === 419) {
                detenerSondeo();
                mensaje = 'Tu sesión venció. Recarga la página para volver a entrar.';
            } else if (respuesta.status === 403) {
                mensaje = 'Ya no tienes permiso para esto. Recarga la página.';
            } else if (respuesta.status === 422) {
                const datos = await respuesta.json().catch(() => null);
                mensaje = datos?.errors ? Object.values(datos.errors)[0][0] : datos?.message ?? 'Este pedido no puede avanzar.';
            } else if (!respuesta.ok) {
                mensaje = 'No se pudo cambiar el estado. Inténtalo de nuevo.';
            }
        } catch (error) {
            mensaje = 'No hay conexión con el servidor. Inténtalo de nuevo.';
        } finally {
            estado.enviando.delete(pedido.id);
            await consultar(); // se muestra el estado real, haya salido bien o no
            if (mensaje) {
                aviso(mensaje);
            }
        }
    }

    // ---------- Arranque ----------

    dibujar();
    sondeo = setInterval(consultar, CADA_CUANTO);
}
