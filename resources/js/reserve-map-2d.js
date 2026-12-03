/*
 * Plano 2D de la página de reservar (T14).
 *
 * Dibuja un SVG por piso con las mesas del salón y les pone el color de su estado. Pide el
 * estado a GET /reservas/disponibilidad (y lo repite cada 10 s) y reserva con POST /reservas.
 *
 * El tamaño del salón, la escalera y el tamaño de las mesas llegan en `data-config` desde
 * config/salon.php. Las unidades del SVG son metros (el `viewBox` es del tamaño del salón),
 * así que el navegador lo escala solo a cualquier pantalla.
 */

const SVG = 'http://www.w3.org/2000/svg';
const CADA_CUANTO = 10000; // milisegundos entre consultas

// El estado no depende solo del color (no todos distinguen verde, ámbar y rojo): cada uno también
// tiene su propio borde. Libre: fino. Reservada: punteado. Ocupada: grueso. No cabe: fino y apagado.
// Los colores no están aquí: cada estado lleva una clase (mesa-libre, mesa-apartada...) que se define en
// resources/css/app.css con la paleta, así el plano cambia solo entre tema claro y oscuro.
const ESTADOS = {
    libre: { clase: 'mesa-libre', chip: 'etiqueta-libre', punto: '', etiqueta: 'Libre', grosor: 0.1, trazo: null, opacidad: 1 },
    apartada: { clase: 'mesa-apartada', chip: 'etiqueta-apartada', punto: 'punto-apartada', etiqueta: 'Reservada', grosor: 0.14, trazo: '0.28 0.16', opacidad: 1 },
    ocupada: { clase: 'mesa-ocupada', chip: 'etiqueta-ocupada', punto: 'punto-ocupada', etiqueta: 'Ocupada', grosor: 0.26, trazo: null, opacidad: 1 },
    no_cabe: { clase: 'mesa-nocabe', chip: 'etiqueta-nocabe', punto: '', etiqueta: 'No cabe tu grupo', grosor: 0.08, trazo: null, opacidad: 0.7 },
};
const SELECCIONADA = { clase: 'mesa-elegida', chip: 'etiqueta-elegida', punto: '', grosor: 0.2, trazo: null, opacidad: 1 };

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
    const plano = $('[data-plano]');
    const panel = $('[data-panel]');
    const botonReservar = $('[data-reservar]');

    let sondeo = null; // el temporizador de las consultas cada 10 s

    function detenerSondeo() {
        clearInterval(sondeo);
    }

    const estado = {
        piso: 1,
        mesas: [],
        seleccionada: null, // id de la mesa elegida
        enviando: false,
        consulta: 0, // número de la última consulta: las respuestas viejas se descartan
        controlador: null,
    };

    // ---------- Ayudas ----------

    /** Crea un elemento SVG con sus atributos. */
    function svg(nombre, atributos = {}, texto = null) {
        const elemento = document.createElementNS(SVG, nombre);
        for (const [clave, valor] of Object.entries(atributos)) {
            elemento.setAttribute(clave, valor);
        }
        if (texto !== null) {
            elemento.textContent = texto;
        }
        return elemento;
    }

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
                // Se conserva el último plano bueno y se vuelve a intentar en el próximo ciclo.
                aviso('plano', 'No pudimos actualizar el plano. Lo intentaremos de nuevo en unos segundos.', 'error');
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

    function tamanoDe(mesa) {
        return cfg.salon.tamano_mesa[mesa.capacidad] ?? 1.2;
    }

    function dibujarMesa(mesa) {
        const elegida = mesa.id === estado.seleccionada;
        const colores = elegida ? SELECCIONADA : ESTADOS[mesa.estado] ?? ESTADOS.no_cabe;
        const libre = mesa.estado === 'libre';
        const lado = tamanoDe(mesa);
        const nombreEstado = ESTADOS[mesa.estado]?.etiqueta ?? mesa.estado;

        const grupo = svg('g', {
            'data-mesa': mesa.id,
            role: 'button',
            'aria-label': `Mesa ${mesa.numero}, ${nombreEstado}, ${rango(mesa)}, ${mesa.zona}`,
            'aria-disabled': libre ? 'false' : 'true',
            'aria-pressed': elegida ? 'true' : 'false',
            tabindex: libre ? '0' : '-1',
            // Sin contorno del navegador: el SVG está en metros y el contorno se escalaría ~28 veces. El foco se ve con CSS (create.blade.php).
            style: (libre ? 'cursor: pointer' : 'cursor: not-allowed') + '; outline: none',
        });

        const atributos = { class: colores.clase, 'stroke-width': colores.grosor, opacity: colores.opacidad };
        if (colores.trazo) {
            atributos['stroke-dasharray'] = colores.trazo;
        }
        const x = Number(mesa.pos_x);
        const z = Number(mesa.pos_z);
        const forma = mesa.forma ?? 'redonda';

        if (forma === 'rectangular') {
            const largo = lado * cfg.salon.proporcion_rectangular.largo;
            const ancho = lado * cfg.salon.proporcion_rectangular.ancho;
            grupo.append(svg('rect', { ...atributos, x: x - largo / 2, y: z - ancho / 2, width: largo, height: ancho, rx: 0.15 }));
        } else if (forma === 'cuadrada') {
            grupo.append(svg('rect', { ...atributos, x: x - lado / 2, y: z - lado / 2, width: lado, height: lado, rx: 0.1 }));
        } else {
            grupo.append(svg('circle', { ...atributos, cx: x, cy: z, r: lado / 2 }));
        }

        grupo.append(svg('text', {
            x, y: z, 'text-anchor': 'middle', 'dominant-baseline': 'central',
            'font-size': 0.7, class: 'mesa-numero', 'pointer-events': 'none',
        }, String(mesa.numero)));

        grupo.append(svg('title', {}, `Mesa ${mesa.numero} · ${nombreEstado} · ${rango(mesa)} · ${mesa.zona}`));

        return grupo;
    }

    function dibujar() {
        const enfocada = document.activeElement?.closest?.('[data-mesa]')?.dataset.mesa;
        const { ancho, fondo, pisos } = cfg.salon;
        const piso = pisos[estado.piso];

        const dibujo = svg('svg', {
            viewBox: `0 0 ${ancho} ${fondo}`,
            class: 'w-full h-auto rounded-md',
            role: 'group',
            'aria-label': `Plano del piso ${estado.piso}`,
        });

        // Paredes.
        dibujo.append(svg('rect', { x: 0.1, y: 0.1, width: ancho - 0.2, height: fondo - 0.2, class: 'plano-pared', 'stroke-width': 0.2 }));

        // Escalera: un rectángulo con peldaños y su cartel.
        const e = piso.escalera;
        dibujo.append(svg('rect', { x: e.x, y: e.z, width: e.ancho, height: e.largo, class: 'plano-escalera', 'stroke-width': 0.08 }));
        for (let peldano = e.z + 0.5; peldano < e.z + e.largo; peldano += 0.5) {
            dibujo.append(svg('line', { x1: e.x, y1: peldano, x2: e.x + e.ancho, y2: peldano, class: 'plano-peldano', 'stroke-width': 0.05 }));
        }
        dibujo.append(svg('text', { x: e.x + e.ancho, y: e.z - 0.3, 'text-anchor': 'end', 'font-size': 0.5, class: 'plano-rotulo' }, e.etiqueta));

        // La entrada del restaurante está en el piso 1.
        if (estado.piso === 1) {
            dibujo.append(svg('text', { x: ancho / 2, y: fondo - 0.4, 'text-anchor': 'middle', 'font-size': 0.55, class: 'plano-rotulo' }, '▼ Entrada'));
        }

        for (const mesa of estado.mesas.filter((m) => m.piso === estado.piso)) {
            dibujo.append(dibujarMesa(mesa));
        }

        plano.replaceChildren(dibujo);

        // Recuperar el foco del teclado, que se pierde al redibujar.
        if (enfocada) {
            plano.querySelector(`[data-mesa="${enfocada}"][tabindex="0"]`)?.focus();
        }

        actualizarPisos();
        actualizarPanel();
    }

    function actualizarPisos() {
        for (const boton of raiz.querySelectorAll('[data-piso]')) {
            const numero = Number(boton.dataset.piso);
            const activo = numero === estado.piso;

            boton.setAttribute('aria-pressed', activo ? 'true' : 'false');
            boton.className = 'btn ' + (activo ? 'btn-primary' : 'btn-secondary');

            const libres = estado.mesas.filter((mesa) => mesa.piso === numero && mesa.estado === 'libre').length;
            $(`[data-libres="${numero}"]`).textContent = estado.mesas.length ? `· ${libres} ${libres === 1 ? 'libre' : 'libres'}` : '';
        }

        $('[data-nombre-piso]').textContent = cfg.salon.pisos[estado.piso].nombre;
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
        // Una consulta del plano todavía en vuelo traería un estado anterior a esta reserva: se descarta.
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
            cargar(); // el plano muestra enseguida el resultado
        }
    }

    // ---------- Eventos ----------

    plano.addEventListener('click', (evento) => elegir(evento.target.closest('[data-mesa]')));
    plano.addEventListener('keydown', (evento) => {
        if (evento.key === 'Enter' || evento.key === ' ') {
            evento.preventDefault();
            elegir(evento.target.closest('[data-mesa]'));
        }
    });

    function elegir(grupo) {
        if (!grupo) {
            return;
        }

        const mesa = estado.mesas.find((m) => m.id === Number(grupo.dataset.mesa));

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
            estado.piso = Number(boton.dataset.piso);
            dibujar();
        });
    }

    for (const campo of Object.values(campos)) {
        campo.addEventListener('change', () => {
            estado.seleccionada = null; // otra fecha, turno o grupo: la mesa elegida ya no vale
            aviso('reserva', null);
            cargar();
        });
    }

    botonReservar.addEventListener('click', reservar);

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

    dibujarLeyenda();
    cargar();
}
