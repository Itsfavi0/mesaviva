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
    recibido: 'bg-gray-100 text-gray-800',
    preparando: 'bg-amber-100 text-amber-800',
    listo: 'bg-green-100 text-green-800',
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

        zonaAviso.classList.add(tipo === 'error' ? 'text-red-600' : 'text-gray-700');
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
            'p-4 bg-white shadow sm:rounded-lg border-2 space-y-3 '
                + (pedido.espera_larga ? 'border-red-500' : 'border-transparent'),
        );

        const cabecera = el('div', 'flex items-start justify-between gap-2');
        const titulo = el('div', '');
        titulo.append(
            el('p', 'text-lg font-semibold text-gray-900', `Mesa ${pedido.mesa.numero}`),
            el('p', 'text-sm text-gray-500', `Piso ${pedido.mesa.piso} · ${pedido.mesa.zona}`),
        );
        cabecera.append(
            titulo,
            el('span', `inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold ${ESTILOS[pedido.estado.codigo] ?? ESTILOS.recibido}`, pedido.estado.etiqueta),
        );
        articulo.append(cabecera);

        const tiempo = el('p', 'text-sm text-gray-700', `Llegó a las ${pedido.hora} · ${minutosTexto(pedido.minutos)}`);
        if (pedido.espera_larga) {
            tiempo.append(el('span', 'ml-1 font-semibold text-red-700', `· lleva ${pedido.minutos} min esperando`));
        }
        articulo.append(tiempo);

        const platos = el('ul', 'space-y-1');
        for (const item of pedido.items) {
            const linea = el('li', 'text-gray-900');
            linea.append(el('span', 'font-semibold', `${item.cantidad} × `), document.createTextNode(item.nombre));
            if (item.notas) {
                linea.append(el('p', 'text-sm font-bold text-gray-700', item.notas));
            }
            platos.append(linea);
        }
        articulo.append(platos);

        if (pedido.notas) {
            articulo.append(el('p', 'text-sm font-bold text-gray-700', `Nota del pedido: ${pedido.notas}`));
        }

        const boton = el(
            'button',
            'inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 disabled:opacity-50',
            `Pasar a: ${pedido.siguiente.etiqueta}`,
        );
        boton.type = 'button';
        boton.disabled = estado.enviando.has(pedido.id);
        boton.addEventListener('click', () => avanzar(pedido));
        articulo.append(boton);

        return articulo;
    }

    function dibujar() {
        lista.replaceChildren(...estado.pedidos.map(tarjeta));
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
