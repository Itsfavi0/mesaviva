/*
 * Plano 2D de la página de reservar (T14).
 *
 * Dibuja un SVG por piso con las mesas del salón y les pone el color de su estado. Pide el
 * estado a GET /reservas/disponibilidad (y lo repite cada 10 s) y reserva con POST /reservas.
 *
 * El tamaño del salón, la escalera y el tamaño de las mesas llegan en `data-config` desde
 * config/salon.php. Las unidades del SVG son metros (el `viewBox` es del tamaño del salón),
 * así que el navegador lo escala solo a cualquier pantalla.
 *
 * Mapa 3D (T18): si el navegador tiene WebGL, la página arranca en 3D (map3d.js, que se descarga aparte solo
 * cuando hace falta) y deja cambiar al plano 2D con un botón. Este archivo sigue siendo el que consulta,
 * decide qué mesa se puede elegir y reserva: el 3D solo dibuja y avisa del toque en una mesa.
 */

import { ladoDe, sillasDe } from './geometria-mesa.js';

const SVG = 'http://www.w3.org/2000/svg';
const CADA_CUANTO = 10000; // milisegundos entre consultas
const CLAVE_VISTA = 'mesaviva.vista'; // la vista elegida (3d o 2d) se recuerda en este navegador

// El estado no depende solo del color (no todos distinguen verde, ámbar y rojo): cada uno también
// tiene su propio borde. Libre: fino. Reservada: punteado. Ocupada: relleno. No cabe: apagado.
// Ni los colores ni los bordes están aquí: cada estado lleva una clase (mesa-libre, mesa-apartada...) que se
// define en resources/css/app.css con la paleta, así el plano cambia solo entre tema claro y oscuro.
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
    const plano = $('[data-plano]');
    const panel = $('[data-panel]');
    const botonReservar = $('[data-reservar]');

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
        return ladoDe(cfg.salon, mesa.capacidad);
    }

    function dibujarMesa(mesa) {
        const elegida = mesa.id === estado.seleccionada;
        const colores = elegida ? SELECCIONADA : ESTADOS[mesa.estado] ?? ESTADOS.no_cabe;
        const libre = mesa.estado === 'libre';
        const lado = tamanoDe(mesa);
        const nombreEstado = ESTADOS[mesa.estado]?.etiqueta ?? mesa.estado;
        const x = Number(mesa.pos_x);
        const z = Number(mesa.pos_z);
        const forma = mesa.forma ?? 'redonda';

        const grupo = svg('g', {
            'data-mesa': mesa.id,
            class: `mesa ${colores.clase}`,
            role: 'button',
            'aria-label': `Mesa ${mesa.numero}, ${nombreEstado}, ${rango(mesa)}, ${mesa.zona}`,
            'aria-disabled': libre ? 'false' : 'true',
            'aria-pressed': elegida ? 'true' : 'false',
            tabindex: libre ? '0' : '-1',
            // Sin contorno del navegador: el SVG está en metros y el contorno se escalaría ~28 veces. El foco se ve con CSS (create.blade.php).
            style: (libre ? 'cursor: pointer' : 'cursor: not-allowed') + '; outline: none',
        });

        // La mesa elegida lleva un halo detrás de las sillas.
        if (elegida) {
            grupo.append(svg('circle', { cx: x, cy: z, r: Math.max(lado, 1.4) / 2 + 1, class: 'plano-halo' }));
        }

        for (const silla of sillasDe(cfg.salon, forma, x, z, mesa.capacidad, lado)) {
            grupo.append(svg('rect', {
                x: silla.x - 0.3, y: silla.z - 0.22, width: 0.6, height: 0.44, rx: 0.14, class: 'silla',
                transform: `rotate(${silla.angulo.toFixed(2)} ${silla.x.toFixed(3)} ${silla.z.toFixed(3)})`,
            }));
        }

        if (forma === 'rectangular') {
            const largo = lado * cfg.salon.proporcion_rectangular.largo;
            const alto = lado * cfg.salon.proporcion_rectangular.ancho;
            grupo.append(svg('rect', { class: 'tablero', x: x - largo / 2, y: z - alto / 2, width: largo, height: alto, rx: 0.18 }));
            grupo.append(svg('rect', { class: 'mantel', x: x - largo / 2 + 0.16, y: z - alto / 2 + 0.16, width: largo - 0.32, height: alto - 0.32, rx: 0.1 }));
        } else {
            grupo.append(svg('circle', { class: 'tablero', cx: x, cy: z, r: lado / 2 }));
            grupo.append(svg('circle', { class: 'mantel', cx: x, cy: z, r: (lado / 2) * 0.78 }));
        }

        grupo.append(svg('text', {
            x, y: z + 0.02, 'text-anchor': 'middle', 'dominant-baseline': 'central',
            'font-size': Math.max(0.62, forma === 'rectangular' ? 0.5 : (lado / 2) * 0.62), class: 'mesa-numero', 'pointer-events': 'none',
        }, String(mesa.numero)));

        grupo.append(svg('title', {}, `Mesa ${mesa.numero} · ${nombreEstado} · ${rango(mesa)} · ${mesa.zona}`));

        return grupo;
    }

    function dibujar() {
        const enfocada = document.activeElement?.closest?.('[data-mesa]')?.dataset.mesa;

        // El salón (piso de madera, paredes, ventanas, puerta, barra, escalera...) lo dibuja el servidor con
        // components/plano-salon y llega en una <template> por piso; aquí solo se copia y se le agregan las mesas.
        // Con «Ambos pisos» se dibujan los dos planos (uno al lado del otro en pantallas anchas, uno debajo del otro si no).
        const pisos = estado.piso === 'ambos' ? [1, 2] : [estado.piso];
        const dibujos = pisos.map((numero) => {
            const plantilla = raiz.querySelector(`template[data-decoracion="${numero}"]`);
            const dibujo = plantilla.content.firstElementChild.cloneNode(true);
            dibujo.setAttribute('role', 'group');
            dibujo.setAttribute('aria-label', `Plano del piso ${numero}`);

            for (const mesa of estado.mesas.filter((m) => m.piso === numero)) {
                dibujo.append(dibujarMesa(mesa));
            }

            if (pisos.length === 1) {
                return dibujo;
            }

            const rotulo = document.createElement('p');
            rotulo.className = 'mb-2 text-sm font-medium text-fg';
            rotulo.textContent = `Piso ${numero} · ${cfg.salon.pisos[numero].nombre}`;
            const bloque = document.createElement('div');
            bloque.append(rotulo, dibujo);

            return bloque;
        });

        plano.classList.toggle('plano-doble', pisos.length > 1);
        plano.replaceChildren(...dibujos);

        mapa3d?.update({ mesas: estado.mesas, piso: estado.piso, seleccionada: estado.seleccionada });

        // Recuperar el foco del teclado, que se pierde al redibujar.
        if (enfocada) {
            plano.querySelector(`[data-mesa="${enfocada}"][tabindex="0"]`)?.focus();
        }

        actualizarPisos();
        actualizarPanel();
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
        if (grupo) {
            elegirPorId(Number(grupo.dataset.mesa));
        }
    }

    /** Elegir una mesa por su id: lo usan el plano 2D (clic o teclado) y el mapa 3D (toque). */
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

    // ---------- Vista 3D o plano 2D ----------

    let mapa3d = null; // { update, centrar, destroy } de map3d.js, mientras la vista 3D está abierta
    let vista = '2d';

    function guardarVista(valor) {
        try {
            localStorage.setItem(CLAVE_VISTA, valor);
        } catch {
            // Navegación privada sin almacenamiento: no pasa nada, solo no se recuerda.
        }
    }

    function marcarVista() {
        $('[data-vista-2d]').classList.toggle('hidden', vista !== '2d');
        $('[data-vista-3d]').classList.toggle('hidden', vista !== '3d');
        for (const boton of raiz.querySelectorAll('[data-vista]')) {
            const activo = boton.dataset.vista === vista;
            boton.setAttribute('aria-pressed', activo ? 'true' : 'false');
            boton.className = 'btn ' + (activo ? 'btn-primary' : 'btn-secondary');
        }
    }

    function ponerVista2D() {
        mapa3d?.destroy();
        mapa3d = null;
        vista = '2d';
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
                return; // mientras se descargaba, la persona volvió al 2D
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
                    ponerVista2D();
                    $('[data-vistas]').classList.add('hidden');
                    // Zona propia (`vista`): la de `plano` se borra con cada consulta de 10 s y el aviso desaparecería solo.
                    aviso('vista', 'El mapa 3D dejó de funcionar en este navegador. Te mostramos el plano 2D.', 'info');
                },
            });
            mapa3d = instancia;
            mapa3d.update({ mesas: estado.mesas, piso: estado.piso, seleccionada: estado.seleccionada });
        } catch {
            // No se pudo descargar o crear el mapa 3D (sin conexión, WebGL bloqueado...): queda el plano 2D. Si la persona ya
            // volvió al 2D mientras tanto, no hace falta avisarle de nada.
            const eraVista3D = vista === '3d';
            ponerVista2D();
            if (eraVista3D) {
                aviso('vista', 'No se pudo abrir el mapa 3D. Te mostramos el plano 2D.', 'info');
            }
        }
    }

    for (const boton of raiz.querySelectorAll('[data-vista]')) {
        boton.addEventListener('click', () => {
            guardarVista(boton.dataset.vista);
            if (boton.dataset.vista === '3d') {
                ponerVista3D();
            } else {
                ponerVista2D();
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

    dibujarLeyenda();

    // El 3D solo se ofrece si el navegador lo puede dibujar; se abre de entrada salvo que la persona haya elegido el 2D.
    if (soportaWebGL()) {
        const elegida = (() => {
            try {
                return localStorage.getItem(CLAVE_VISTA);
            } catch {
                return null;
            }
        })();
        $('[data-vistas]').classList.replace('hidden', 'flex');
        if (elegida === '2d') {
            ponerVista2D();
        } else {
            ponerVista3D();
        }
    } else {
        ponerVista2D();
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
