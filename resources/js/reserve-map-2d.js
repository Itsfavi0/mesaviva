/*
 * Página de reservar: la consulta de mesas, la lista y la reserva (T14, rehecha el 2026-12-11).
 *
 * Pide el estado de las mesas a GET /reservas/disponibilidad (y lo repite cada 10 s) y reserva con POST /reservas.
 * Las muestra de dos maneras: el mapa 3D (map3d.js, que se descarga aparte solo cuando hace falta) y una lista de
 * tarjetas por piso. La lista es la vista de reserva cuando el navegador no tiene WebGL y la que se usa con teclado
 * o lector de pantalla; en el celular se toca con más facilidad que un plano.
 *
 * Este archivo es el que consulta, decide qué mesa se puede elegir y reserva: el 3D solo dibuja y avisa del toque
 * en una mesa. El tamaño del salón llega en `data-config` desde config/salon.php.
 */

const CADA_CUANTO = 10000; // milisegundos entre consultas
const CLAVE_VISTA = 'mesaviva.vista'; // la vista elegida (3d o lista) se recuerda en este navegador

// El estado no depende solo del color (no todos distinguen verde, ámbar y rojo): cada uno también
// tiene su propio borde. Libre: fino. Reservada: punteado. Ocupada: relleno. No cabe: apagado.
// Ni los colores ni los bordes están aquí: cada estado lleva una clase (mesa-libre, mesa-apartada...) que se
// define en resources/css/app.css con la paleta, así los colores cambian solos entre tema claro y oscuro.
const ESTADOS = {
    libre: { clase: 'mesa-libre', chip: 'etiqueta-libre', punto: '', etiqueta: 'Libre' },
    apartada: { clase: 'mesa-apartada', chip: 'etiqueta-apartada', punto: 'punto-apartada', etiqueta: 'Reservada' },
    ocupada: { clase: 'mesa-ocupada', chip: 'etiqueta-ocupada', punto: 'punto-ocupada', etiqueta: 'Ocupada' },
    no_cabe: { clase: 'mesa-nocabe', chip: 'etiqueta-nocabe', punto: '', etiqueta: 'No cabe tu grupo' },
};
const SELECCIONADA = { clase: 'mesa-elegida', chip: 'etiqueta-elegida', punto: '', etiqueta: 'Tu elección' };

const raiz = document.getElementById('reserve-map');

if (raiz) {
    iniciar(raiz);
}

function iniciar(raiz) {
    const cfg = JSON.parse(raiz.dataset.config);
    const $ = (selector) => raiz.querySelector(selector);

    const campos = {
        fecha: $('[data-campo="fecha"]'),
        turno: $('[data-campo="turno"]'),
        personas: $('[data-campo="personas"]'),
    };
    const lista = $('[data-lista]');
    const panel = $('[data-panel]');
    const botonReservar = $('[data-reservar]');

    // La lista de espera (turno lleno para el grupo elegido).
    const zonaEspera = $('[data-espera]');
    const textoEspera = $('[data-espera-texto]');
    const botonUnir = $('[data-espera-unir]');
    const botonSalir = $('[data-espera-salir]');
    cfg.esperas = cfg.esperas ?? [];

    let sondeo = null; // el temporizador de las consultas cada 10 s

    function detenerSondeo() {
        clearInterval(sondeo);
    }

    const estado = {
        piso: 'ambos', // 1, 2 o 'ambos' (los dos pisos a la vez)
        mesas: [],
        seleccionada: null, // id de la mesa elegida
        enviando: false,
        consulta: 0, // número de la última consulta: las respuestas viejas se descartan
        controlador: null,
    };

    // ---------- Ayudas ----------

    /** Escribe un aviso (siempre con textContent, nunca como HTML). `tipo`: ok | error | info | null. */
    function aviso(zona, texto, tipo = 'info') {
        const elemento = $(`[data-aviso="${zona}"]`);
        elemento.replaceChildren();
        elemento.className = 'text-sm font-medium';

        if (!texto) {
            elemento.classList.add('hidden');
            return elemento;
        }

        elemento.classList.add({ ok: 'text-libre', error: 'text-ocupada', info: 'text-fg' }[tipo]);
        elemento.textContent = texto;
        return elemento;
    }

    /** `2027-01-11` como «lunes 11 de enero». Se arma a mano con la hora local para evitar el desfase de zona horaria. */
    function fechaLarga(fecha) {
        return new Date(`${fecha}T00:00:00`).toLocaleDateString('es-PE', { weekday: 'long', day: 'numeric', month: 'long' });
    }

    function diaAbierto(fecha) {
        return cfg.dias_abiertos.includes(new Date(`${fecha}T00:00:00`).getDay());
    }

    function turnoActual() {
        return cfg.turnos.find((turno) => String(turno.id) === campos.turno.value);
    }

    function mesaElegida() {
        return estado.mesas.find((mesa) => mesa.id === estado.seleccionada) ?? null;
    }

    /** Rango de personas que admite una mesa: de (capacidad - 1) a capacidad, como Mesa::rangoDePersonas(). */
    function rango(mesa) {
        const minimo = Math.max(1, mesa.capacidad - 1);
        return minimo === mesa.capacidad ? `${mesa.capacidad} persona` : `de ${minimo} a ${mesa.capacidad} personas`;
    }

    function primerError(datos) {
        if (datos?.errors) {
            return Object.values(datos.errors)[0][0];
        }
        return datos?.message ?? 'No se pudo completar la operación.';
    }

    // ---------- Formulario ----------

    /** Los turnos de hoy que ya empezaron no se pueden reservar: se desactivan (el servidor lo vuelve a comprobar). */
    function ajustarTurnos() {
        const hoy = campos.fecha.value === cfg.fecha_minima;

        for (const opcion of campos.turno.options) {
            const turno = cfg.turnos.find((t) => String(t.id) === opcion.value);
            opcion.disabled = hoy && turno.inicio <= cfg.hora_actual;
        }

        if (campos.turno.selectedOptions[0]?.disabled) {
            const libre = [...campos.turno.options].find((opcion) => !opcion.disabled);
            if (libre) {
                campos.turno.value = libre.value;
            }
        }
    }

    function fechaValida() {
        const fecha = campos.fecha.value;
        return fecha !== '' && fecha >= cfg.fecha_minima && fecha <= cfg.fecha_maxima;
    }

    // ---------- Consulta del estado de las mesas ----------

    async function cargar() {
        ajustarTurnos();

        const turno = turnoActual();

        if (cfg.turnos.length === 0) {
            return sinPlano('Por ahora no hay turnos para reservar. Vuelve más tarde.');
        }
        if (!fechaValida()) {
            return sinPlano(`Elige una fecha entre el ${fechaLarga(cfg.fecha_minima)} y el ${fechaLarga(cfg.fecha_maxima)}.`);
        }
        if (!diaAbierto(campos.fecha.value)) {
            return sinPlano('El restaurante no atiende ese día. Elige otra fecha.');
        }
        if (!turno || campos.turno.selectedOptions[0].disabled) {
            return sinPlano('Ya no quedan turnos para reservar hoy. Elige otra fecha.');
        }

        const numero = ++estado.consulta;
        estado.controlador?.abort();
        estado.controlador = new AbortController();

        const parametros = new URLSearchParams({
            fecha: campos.fecha.value,
            turno_id: campos.turno.value,
            personas: campos.personas.value,
        });

        try {
            const respuesta = await fetch(`${cfg.urls.disponibilidad}?${parametros}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: estado.controlador.signal,
            });

            if (numero !== estado.consulta) {
                return; // llegó otra consulta más nueva
            }

            if (respuesta.status === 401 || respuesta.status === 419) {
                detenerSondeo(); // sin sesión, preguntar cada 10 s no sirve de nada
                return sinPlano('Tu sesión venció. Recarga la página para volver a entrar.');
            }
            if (respuesta.status === 422) {
                const datos = await respuesta.json().catch(() => null);
                if (numero !== estado.consulta) {
                    return; // mientras se leía el cuerpo, el cliente cambió algo
                }
                return sinPlano(primerError(datos));
            }
            if (!respuesta.ok) {
                // Se conserva la última lista buena y se vuelve a intentar en el próximo ciclo.
                aviso('plano', 'No pudimos actualizar las mesas. Lo intentaremos de nuevo en unos segundos.', 'error');
                return;
            }

            const mesas = await respuesta.json().catch(() => null);

            if (numero !== estado.consulta) {
                return;
            }
            if (!Array.isArray(mesas)) {
                aviso('plano', 'El servidor respondió algo inesperado. Lo intentaremos de nuevo en unos segundos.', 'error');
                return;
            }

            estado.mesas = mesas;
            aviso('plano', null);
            soltarSiYaNoEstaLibre();
            dibujar();
        } catch (error) {
            if (error.name !== 'AbortError') {
                aviso('plano', 'Sin conexión con el servidor. Lo intentaremos de nuevo en unos segundos.', 'error');
            }
        }
    }

    function sinPlano(mensaje) {
        estado.consulta++;
        estado.controlador?.abort(); // una consulta anterior todavía en vuelo ya no debe pintar nada
        estado.mesas = [];
        estado.seleccionada = null;
        aviso('plano', mensaje, 'error');
        dibujar();
    }

    /** Si otra persona se llevó la mesa que estaba elegida (o el grupo ya no cabe), se suelta y se avisa. */
    function soltarSiYaNoEstaLibre() {
        if (estado.seleccionada === null) {
            return;
        }

        const mesa = mesaElegida();

        if (!mesa || mesa.estado !== 'libre') {
            aviso('reserva', `La mesa ${mesa?.numero ?? ''} ya no está libre para esta selección. Elige otra.`.replace('  ', ' '), 'error');
            estado.seleccionada = null;
        }
    }

    // ---------- Dibujo ----------

    /** Clases de cada tarjeta de mesa. Además del color, cada estado cambia el estilo del borde (fino, punteado, relleno...). */
    const TARJETA = {
        libre: 'border-libre bg-surface cursor-pointer hover:bg-libre-bg',
        apartada: 'border-dashed border-apartada bg-surface2 cursor-not-allowed opacity-80',
        ocupada: 'border-ocupada bg-ocupada-bg cursor-not-allowed',
        no_cabe: 'border-dotted border-nocabe bg-surface cursor-not-allowed opacity-60',
        elegida: 'border-primary bg-primary-tint ring-2 ring-primary cursor-pointer',
    };

    /** Una mesa de la lista: un botón con su número, cuántas personas admite, su zona y su estado. */
    function crearTarjeta(mesa) {
        const elegida = mesa.id === estado.seleccionada;
        const libre = mesa.estado === 'libre';
        const marca = elegida ? SELECCIONADA : ESTADOS[mesa.estado] ?? ESTADOS.no_cabe;
        const nombreEstado = ESTADOS[mesa.estado]?.etiqueta ?? mesa.estado;

        const boton = document.createElement('button');
        boton.type = 'button';
        boton.dataset.mesa = mesa.id;
        boton.className = `flex h-full w-full flex-col items-stretch overflow-hidden rounded-lg border-2 text-start focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-focus ${TARJETA[elegida ? 'elegida' : mesa.estado] ?? TARJETA.no_cabe}`;
        boton.setAttribute('aria-label', `Mesa ${mesa.numero}, ${nombreEstado}, ${rango(mesa)}, ${mesa.zona}`);
        boton.setAttribute('aria-pressed', elegida ? 'true' : 'false');
        if (!libre) {
            boton.setAttribute('aria-disabled', 'true'); // sigue recibiendo el toque: explica por qué no se puede elegir
        }

        // La foto de su zona (un recuerdo de cómo es ese rincón). Decorativa: la zona ya se dice con texto, así que no lleva descripción.
        const foto = cfg.fotos_zonas?.[mesa.zona];
        let imagen = null;
        if (foto) {
            imagen = document.createElement('img');
            imagen.src = foto;
            imagen.alt = '';
            imagen.width = 960;
            imagen.height = 600;
            imagen.loading = 'lazy';
            imagen.decoding = 'async';
            imagen.className = `block aspect-[8/5] w-full object-cover ${libre || elegida ? '' : 'grayscale'}`;
        }

        const cuerpo = document.createElement('span');
        cuerpo.className = 'flex flex-col items-start gap-0.5 p-3';

        const numero = document.createElement('span');
        numero.className = 'titulo text-2xl text-fg';
        numero.textContent = `Mesa ${mesa.numero}`;

        const detalle = document.createElement('span');
        detalle.className = 'text-sm leading-snug text-muted';
        detalle.textContent = `${rango(mesa)}`;

        const zona = document.createElement('span');
        zona.className = 'text-sm leading-snug text-muted';
        zona.textContent = mesa.zona;

        const etiqueta = document.createElement('span');
        const punto = document.createElement('i');
        etiqueta.className = `etiqueta mt-1 ${marca.chip}`;
        punto.className = `punto ${marca.punto}`;
        punto.setAttribute('aria-hidden', 'true');
        etiqueta.append(punto, !elegida && mesa.estado === 'no_cabe' ? 'No cabe' : marca.etiqueta); // en la tarjeta cabe la versión corta

        cuerpo.append(numero, detalle, zona, etiqueta);
        boton.append(...(imagen ? [imagen, cuerpo] : [cuerpo]));
        return boton;
    }

    function dibujar() {
        const enfocada = document.activeElement?.closest?.('[data-mesa]')?.dataset.mesa;

        // Una sección por piso (las dos con «Ambos pisos»), con sus mesas en una cuadrícula que se ajusta al ancho de la pantalla.
        const pisos = estado.piso === 'ambos' ? [1, 2] : [estado.piso];
        const secciones = pisos.map((numero) => {
            // Las libres primero (son las que se pueden elegir); dentro de cada grupo, por número de mesa.
            const mesas = estado.mesas
                .filter((m) => m.piso === numero)
                .sort((a, b) => (b.estado === 'libre') - (a.estado === 'libre') || a.numero - b.numero);
            const libres = mesas.filter((m) => m.estado === 'libre').length;

            const titulo = document.createElement('h3');
            titulo.className = 'titulo text-xl text-fg';
            titulo.textContent = `Piso ${numero} · ${cfg.salon.pisos[numero].nombre}`;

            const cuantas = document.createElement('p');
            cuantas.className = 'text-sm text-muted';
            cuantas.textContent = estado.mesas.length ? `${libres} ${libres === 1 ? 'mesa libre' : 'mesas libres'} de ${mesas.length}` : '';

            const ul = document.createElement('ul');
            ul.className = 'grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4';
            for (const mesa of mesas) {
                const item = document.createElement('li');
                item.append(crearTarjeta(mesa));
                ul.append(item);
            }

            const seccion = document.createElement('section');
            seccion.className = 'space-y-2';
            seccion.setAttribute('aria-label', `Mesas del piso ${numero}`);
            seccion.append(titulo, cuantas, ul);

            return seccion;
        });

        lista.replaceChildren(...(estado.mesas.length ? secciones : []));

        mapa3d?.update({ mesas: estado.mesas, piso: estado.piso, seleccionada: estado.seleccionada });

        // Recuperar el foco del teclado, que se pierde al redibujar.
        if (enfocada) {
            lista.querySelector(`[data-mesa="${enfocada}"]`)?.focus();
        }

        actualizarPisos();
        actualizarPanel();
        actualizarEspera();
    }

    function actualizarPisos() {
        for (const boton of raiz.querySelectorAll('[data-piso]')) {
            const numero = boton.dataset.piso === 'ambos' ? 'ambos' : Number(boton.dataset.piso);
            const activo = numero === estado.piso;

            boton.setAttribute('aria-pressed', activo ? 'true' : 'false');
            boton.className = 'btn ' + (activo ? 'btn-primary' : 'btn-secondary');

            const libres = estado.mesas.filter((mesa) => (numero === 'ambos' || mesa.piso === numero) && mesa.estado === 'libre').length;
            $(`[data-libres="${numero}"]`).textContent = estado.mesas.length ? `· ${libres} ${libres === 1 ? 'libre' : 'libres'}` : '';
        }

        $('[data-nombre-piso]').textContent = estado.piso === 'ambos' ? 'Los dos pisos' : cfg.salon.pisos[estado.piso].nombre;
    }

    function actualizarPanel() {
        const mesa = mesaElegida();

        panel.classList.toggle('hidden', mesa === null);
        panel.classList.toggle('flex', mesa !== null);
        $('[data-panel-ayuda]').classList.toggle('hidden', mesa !== null);

        if (!mesa) {
            return;
        }

        const turno = turnoActual();

        $('[data-panel-titulo]').textContent = `Mesa ${mesa.numero} · Piso ${mesa.piso} · ${mesa.zona}`;
        $('[data-panel-detalle]').textContent =
            `${fechaLarga(campos.fecha.value)} · ${turno.nombre} (${turno.inicio} a ${turno.fin}) · ${campos.personas.value} ${Number(campos.personas.value) === 1 ? 'persona' : 'personas'} · mesa ${rango(mesa)}`;
    }

    // ---------- Lista de espera ----------

    let enviandoEspera = false;

    /** La espera viva del cliente para la fecha y el turno elegidos, si la tiene. */
    function esperaActual() {
        const turno = turnoActual();

        return turno ? (cfg.esperas.find((e) => e.fecha === campos.fecha.value && e.turno_id === turno.id) ?? null) : null;
    }

    /**
     * Muestra u oculta la zona de la lista de espera. Solo decide qué mostrar: el servidor vuelve a comprobar todo al anotarse.
     * Sin mesas cargadas (día cerrado, sin turnos...) no se muestra nada.
     */
    function actualizarEspera() {
        const espera = esperaActual();
        const hayLibre = estado.mesas.some((m) => m.estado === 'libre');
        const algunaCabe = estado.mesas.some((m) => m.estado !== 'no_cabe'); // sin ninguna que lo admita, esperar no serviría
        const personas = Number(campos.personas.value);
        let texto = null;
        let puedeAnotarse = false;

        if (estado.mesas.length > 0) {
            if (espera && hayLibre) {
                texto = 'Hay una mesa libre: elígela y reserva.';
            } else if (espera?.estado === 'avisada' && algunaCabe) {
                // El aviso se usa una sola vez: si la mesa liberada se la llevó otra persona, hay que volver a anotarse (queda al final).
                texto = 'La mesa que se liberó ya la reservó otra persona. Puedes volver a anotarte en la lista de espera.';
                puedeAnotarse = true;
            } else if (espera) {
                texto = `Estás en la lista de espera de este turno (${espera.personas} ${espera.personas === 1 ? 'persona' : 'personas'}). Te avisaremos en tu inicio si se libera una mesa.`;
            } else if (!hayLibre && algunaCabe) {
                texto = `No quedan mesas libres para ${personas} ${personas === 1 ? 'persona' : 'personas'} en este turno.`;
                puedeAnotarse = true;
            }
        }

        zonaEspera.classList.toggle('hidden', texto === null);
        zonaEspera.classList.toggle('flex', texto !== null);
        textoEspera.textContent = texto ?? '';
        botonUnir.classList.toggle('hidden', !puedeAnotarse);
        botonSalir.classList.toggle('hidden', espera === null);
    }

    /**
     * Pide al servidor anotarse (POST) o salir (DELETE). Devuelve lo que respondió (objeto) si salió bien y `null` si no;
     * los errores se escriben en el aviso de la zona. Mientras espera, los dos botones quedan bloqueados (sin doble clic).
     */
    async function pedirEspera(metodo, url, cuerpo) {
        if (enviandoEspera) {
            return null;
        }

        enviandoEspera = true;
        botonUnir.disabled = true;
        botonSalir.disabled = true;
        aviso('espera', null);

        try {
            const respuesta = await fetch(url, {
                method: metodo,
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: cuerpo ? JSON.stringify(cuerpo) : undefined,
            });

            if (respuesta.ok) {
                return (await respuesta.json().catch(() => null)) ?? {};
            }
            if (respuesta.status === 429) {
                aviso('espera', 'Hiciste muchos intentos seguidos. Espera un minuto e inténtalo otra vez.', 'error');
            } else if (respuesta.status === 401 || respuesta.status === 419) {
                detenerSondeo();
                aviso('espera', 'Tu sesión venció. Recarga la página para volver a entrar.', 'error');
            } else if (respuesta.status >= 500) {
                aviso('espera', 'El servidor tuvo un problema. Inténtalo de nuevo en un momento.', 'error');
            } else {
                // 409 y 422: el servidor explica el motivo.
                aviso('espera', primerError(await respuesta.json().catch(() => null)), 'error');
            }
        } catch {
            aviso('espera', 'Sin conexión con el servidor. Inténtalo de nuevo.', 'error');
        } finally {
            enviandoEspera = false;
            botonUnir.disabled = false;
            botonSalir.disabled = false;
        }

        return null;
    }

    async function anotarse() {
        const turno = turnoActual();

        if (!turno) {
            return;
        }

        // Lo que se envía queda guardado: la espera es de ESTO, aunque el cliente toque otro campo mientras espera.
        const pedido = { fecha: campos.fecha.value, turno_id: turno.id, personas: Number(campos.personas.value) };
        const datos = await pedirEspera('POST', cfg.urls.lista_espera, pedido);

        if (datos?.id) {
            // Una espera `avisada` de este mismo turno la cerró el servidor al anotarse de nuevo: se reemplaza.
            cfg.esperas = cfg.esperas.filter((e) => !(e.fecha === pedido.fecha && e.turno_id === pedido.turno_id));
            cfg.esperas.push({ id: datos.id, ...pedido, estado: 'esperando' });
        }

        actualizarEspera();

        // El botón «Avisarme» se acaba de ocultar con el foco puesto: el foco pasa al que ahora corresponde («Salir de la lista»),
        // para que quien navega con teclado o lector de pantalla no se quede sin lugar.
        if (datos?.id) {
            botonSalir.focus();
        }

        cargar(); // por si, mientras tanto, el turno dejó de estar lleno
    }

    async function salirDeLaLista() {
        const espera = esperaActual();

        if (!espera) {
            return;
        }

        const datos = await pedirEspera('DELETE', `${cfg.urls.lista_espera}/${espera.id}`);

        if (datos) {
            cfg.esperas = cfg.esperas.filter((e) => e.id !== espera.id);
        }

        actualizarEspera();

        // Igual que al anotarse: «Salir de la lista» se oculta; el foco pasa a «Avisarme» si sigue disponible.
        if (datos && !botonUnir.classList.contains('hidden')) {
            botonUnir.focus();
        }
    }

    function dibujarLeyenda() {
        const lista = $('[data-leyenda]');

        // Cada estado se explica con su color, su texto y la forma de su punto (anillo, punteado o lleno).
        for (const { chip, punto, etiqueta } of [...Object.values(ESTADOS), { ...SELECCIONADA, etiqueta: 'Tu elección' }]) {
            const item = document.createElement('li');
            const muestra = document.createElement('i');

            item.className = `etiqueta ${chip}`;
            muestra.className = `punto ${punto}`;
            muestra.setAttribute('aria-hidden', 'true');
            item.append(muestra, etiqueta);
            lista.append(item);
        }
    }

    // ---------- Reservar ----------

    async function reservar() {
        const mesa = mesaElegida();

        if (!mesa || estado.enviando) {
            return;
        }

        // Lo que se envía queda guardado: el aviso de éxito habla de ESTO, aunque el cliente toque otro campo mientras espera.
        const pedido = { fecha: campos.fecha.value, turno: turnoActual(), personas: Number(campos.personas.value) };

        estado.enviando = true;
        botonReservar.disabled = true; // el doble clic no repite la reserva
        for (const campo of Object.values(campos)) {
            campo.disabled = true; // y la fecha, el turno y el grupo no cambian a mitad del envío
        }
        // Una consulta de las mesas todavía en vuelo traería un estado anterior a esta reserva: se descarta.
        estado.consulta++;
        estado.controlador?.abort();
        aviso('reserva', null);

        try {
            const respuesta = await fetch(cfg.urls.reservar, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({
                    mesa_id: mesa.id,
                    turno_id: pedido.turno.id,
                    fecha: pedido.fecha,
                    personas: pedido.personas,
                }),
            });

            if (respuesta.status === 201) {
                const texto = `¡Listo! Reservaste la mesa ${mesa.numero} (piso ${mesa.piso}) para el ${fechaLarga(pedido.fecha)}, turno de las ${pedido.turno.inicio}. `;
                const mensaje = aviso('reserva', texto, 'ok');
                const enlace = document.createElement('a');

                enlace.href = cfg.urls.mis_reservas;
                enlace.className = 'underline';
                enlace.textContent = 'Ver mis reservas';
                mensaje.append(enlace);
                estado.seleccionada = null;
                // Ya reservó ese turno: el servidor cerró su espera (si la tenía); la página también la olvida.
                cfg.esperas = cfg.esperas.filter((e) => !(e.fecha === pedido.fecha && e.turno_id === pedido.turno.id));
            } else if (respuesta.status === 429) {
                aviso('reserva', 'Hiciste muchos intentos seguidos. Espera un minuto e inténtalo otra vez.', 'error');
            } else if (respuesta.status === 401 || respuesta.status === 419) {
                detenerSondeo();
                aviso('reserva', 'Tu sesión venció. Recarga la página para volver a entrar.', 'error');
            } else if (respuesta.status >= 500) {
                aviso('reserva', 'El servidor tuvo un problema. Tu reserva no se hizo; inténtalo de nuevo en un momento.', 'error');
            } else {
                // 409 (mesa tomada o ya tienes reserva en ese turno) y 422 (reglas): el servidor explica el motivo.
                aviso('reserva', primerError(await respuesta.json().catch(() => null)), 'error');
                estado.seleccionada = respuesta.status === 409 ? null : estado.seleccionada;
            }
        } catch {
            aviso('reserva', 'Sin conexión con el servidor. Tu reserva no se hizo; inténtalo de nuevo.', 'error');
        } finally {
            estado.enviando = false;
            botonReservar.disabled = false;
            for (const campo of Object.values(campos)) {
                campo.disabled = false;
            }
            cargar(); // las mesas muestran enseguida el resultado
        }
    }

    // ---------- Eventos ----------

    lista.addEventListener('click', (evento) => elegir(evento.target.closest('[data-mesa]')));

    function elegir(grupo) {
        if (grupo) {
            elegirPorId(Number(grupo.dataset.mesa));
        }
    }

    /** Elegir una mesa por su id: lo usan la lista de mesas (clic o teclado) y el mapa 3D (toque). */
    function elegirPorId(id) {
        const mesa = estado.mesas.find((m) => m.id === id);

        if (!mesa || mesa.estado !== 'libre') {
            aviso('reserva', mesa?.estado === 'no_cabe'
                ? `La mesa ${mesa.numero} es ${rango(mesa)}; tu grupo no cabe. Cambia el número de personas o elige otra.`
                : 'Esa mesa no está libre. Elige una verde.', 'info');
            return;
        }

        aviso('reserva', null);
        estado.seleccionada = mesa.id;
        dibujar();
    }

    for (const boton of raiz.querySelectorAll('[data-piso]')) {
        boton.addEventListener('click', () => {
            estado.piso = boton.dataset.piso === 'ambos' ? 'ambos' : Number(boton.dataset.piso);
            dibujar();
        });
    }

    for (const campo of Object.values(campos)) {
        campo.addEventListener('change', () => {
            estado.seleccionada = null; // otra fecha, turno o grupo: la mesa elegida ya no vale
            aviso('reserva', null);
            aviso('espera', null);
            cargar();
        });
    }

    botonReservar.addEventListener('click', reservar);
    botonUnir.addEventListener('click', anotarse);
    botonSalir.addEventListener('click', salirDeLaLista);

    // Sin consultar mientras la pestaña está oculta; al volver, se actualiza de inmediato.
    sondeo = setInterval(() => {
        if (!document.hidden && !estado.enviando) {
            cargar();
        }
    }, CADA_CUANTO);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            cargar();
        }
    });

    // ---------- Vista 3D o lista ----------

    let mapa3d = null; // { update, centrar, destroy } de map3d.js, mientras la vista 3D está abierta
    let vista = 'lista';

    function guardarVista(valor) {
        try {
            localStorage.setItem(CLAVE_VISTA, valor);
        } catch {
            // Navegación privada sin almacenamiento: no pasa nada, solo no se recuerda.
        }
    }

    function marcarVista() {
        $('[data-vista-lista]').classList.toggle('hidden', vista !== 'lista');
        $('[data-vista-3d]').classList.toggle('hidden', vista !== '3d');
        for (const boton of raiz.querySelectorAll('[data-vista]')) {
            const activo = boton.dataset.vista === vista;
            boton.setAttribute('aria-pressed', activo ? 'true' : 'false');
            boton.className = 'btn ' + (activo ? 'btn-primary' : 'btn-secondary');
        }
    }

    function ponerVistaLista() {
        mapa3d?.destroy();
        mapa3d = null;
        vista = 'lista';
        marcarVista();
    }

    async function ponerVista3D() {
        if (mapa3d) {
            return;
        }
        vista = '3d';
        aviso('vista', null);
        marcarVista(); // el contenedor debe verse antes de crear el mapa, para que tenga tamaño

        try {
            const { createMap3D } = await import('./map3d.js');
            if (vista !== '3d' || mapa3d) {
                return; // mientras se descargaba, la persona volvió a la lista
            }
            const instancia = createMap3D($('[data-mapa3d]'), {
                salon: cfg.salon,
                onSelect: elegirPorId,
                pisoInicial: estado.piso,
                describirMesa: (mesa) => ({
                    titulo: `Mesa ${mesa.numero} · ${mesa.capacidad} personas`,
                    detalle: mesa.id === estado.seleccionada ? SELECCIONADA.etiqueta : (ESTADOS[mesa.estado] ?? ESTADOS.no_cabe).etiqueta,
                }),
                onError: () => {
                    // Un mapa que ya se cerró (el navegador recoge sus contextos viejos) no debe apagar el que está abierto.
                    if (mapa3d !== instancia) {
                        return;
                    }
                    ponerVistaLista();
                    $('[data-vistas]').classList.add('hidden');
                    // Zona propia (`vista`): la de `plano` se borra con cada consulta de 10 s y el aviso desaparecería solo.
                    aviso('vista', 'El mapa 3D dejó de funcionar en este navegador. Te mostramos la lista de mesas.', 'info');
                },
            });
            mapa3d = instancia;
            mapa3d.update({ mesas: estado.mesas, piso: estado.piso, seleccionada: estado.seleccionada });
        } catch {
            // No se pudo descargar o crear el mapa 3D (sin conexión, WebGL bloqueado...): queda la lista. Si la persona ya
            // volvió a la lista mientras tanto, no hace falta avisarle de nada.
            const eraVista3D = vista === '3d';
            ponerVistaLista();
            if (eraVista3D) {
                aviso('vista', 'No se pudo abrir el mapa 3D. Te mostramos la lista de mesas.', 'info');
            }
        }
    }

    for (const boton of raiz.querySelectorAll('[data-vista]')) {
        boton.addEventListener('click', () => {
            guardarVista(boton.dataset.vista);
            if (boton.dataset.vista === '3d') {
                ponerVista3D();
            } else {
                ponerVistaLista();
            }
        });
    }
    $('[data-centrar]').addEventListener('click', () => mapa3d?.centrar());

    // ---------- Arranque ----------

    // Primer día abierto dentro de la ventana, para no arrancar en un día cerrado.
    for (let dia = new Date(`${cfg.fecha_minima}T00:00:00`); ; dia.setDate(dia.getDate() + 1)) {
        const texto = `${dia.getFullYear()}-${String(dia.getMonth() + 1).padStart(2, '0')}-${String(dia.getDate()).padStart(2, '0')}`;

        if (texto > cfg.fecha_maxima) {
            break;
        }
        // Hoy solo sirve si todavía queda algún turno por empezar.
        const quedanTurnos = cfg.turnos.some((turno) => texto !== cfg.fecha_minima || turno.inicio > cfg.hora_actual);

        if (diaAbierto(texto) && quedanTurnos) {
            campos.fecha.value = texto;
            break;
        }
    }

    // Desde el inicio llega `?fecha=2026-12-07&turno=2`: se usan solo si son válidos (la fecha dentro de la ventana y en un
    // día abierto, y un turno que exista). Cualquier otra cosa se ignora y queda el arranque de arriba.
    const parametros = new URLSearchParams(window.location.search);
    const fechaPedida = parametros.get('fecha') ?? '';
    const turnoPedido = parametros.get('turno') ?? '';

    if (/^\d{4}-\d{2}-\d{2}$/.test(fechaPedida) && fechaPedida >= cfg.fecha_minima && fechaPedida <= cfg.fecha_maxima && diaAbierto(fechaPedida)) {
        campos.fecha.value = fechaPedida;
    }
    if (cfg.turnos.some((turno) => String(turno.id) === turnoPedido)) {
        campos.turno.value = turnoPedido;
    }

    // `&personas=4` llega desde el aviso de la lista de espera: la mesa que se liberó es para ese grupo.
    const personasPedidas = parametros.get('personas') ?? '';
    if ([...campos.personas.options].some((opcion) => opcion.value === personasPedidas)) {
        campos.personas.value = personasPedidas;
    }

    dibujarLeyenda();

    // El 3D solo se ofrece si el navegador lo puede dibujar; se abre de entrada salvo que la persona haya elegido la lista
    // (quien guardó «2d» con la versión anterior también cae en la lista).
    if (soportaWebGL()) {
        const elegida = (() => {
            try {
                return localStorage.getItem(CLAVE_VISTA);
            } catch {
                return null;
            }
        })();
        $('[data-vistas]').classList.replace('hidden', 'flex');
        if (elegida === 'lista' || elegida === '2d') {
            ponerVistaLista();
        } else {
            ponerVista3D();
        }
    } else {
        ponerVistaLista();
    }

    cargar();
}

/**
 * ¿Puede este navegador dibujar en 3D? Va aquí (y no en map3d.js) para no descargar Three.js si no hace falta.
 * Three.js 0.187 exige WebGL 2: un navegador que solo tiene WebGL 1 descargaría el 3D para nada. La sonda cierra su
 * contexto al terminar, para no gastar uno de los pocos que admite el navegador.
 */
function soportaWebGL() {
    try {
        const contexto = document.createElement('canvas').getContext('webgl2');
        contexto?.getExtension('WEBGL_lose_context')?.loseContext();
        return Boolean(contexto);
    } catch {
        return false;
    }
}
