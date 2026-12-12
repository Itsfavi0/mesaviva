/*
 * Mapa 3D de la página de reservar (T18).
 *
 * Dibuja el salón de dos pisos con Three.js: piso, paredes con ventanas, puerta, barra, recepción, plantas,
 * escalera, la losa del piso 2 con su baranda, y las mesas con sus sillas. Todo sale de config/salon.php
 * (el mismo archivo de la lista de mesas) y de las mesas que devuelve GET /reservas/disponibilidad.
 *
 * No consulta nada ni reserva: eso lo sigue haciendo reserve-map-2d.js, que llama a `update()` cada vez que
 * cambia algo y recibe el clic en una mesa con `onSelect(id)`. Así las reglas (qué mesa se puede elegir,
 * los avisos, el POST) viven en un solo lugar para las dos vistas.
 *
 * Coordenadas: config/salon.php mide en metros desde la esquina superior izquierda (x a la derecha, z hacia
 * la entrada). Aquí el centro del salón queda en el origen y el eje y apunta hacia arriba.
 *
 * Los colores no están aquí: se leen de las variables del tema (--c-libre, --c-plano-pared...) con un
 * elemento de muestra, así el 3D cambia junto con el tema claro u oscuro.
 */

import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { elegirCalidad, vigilarCuadros } from './map3d/calidad.js';
import { crearContexto } from './map3d/contexto.js';
import { ALTURA_MESA, PALETA } from './map3d/paleta.js';
import { construirEdificio, ocultarParedes } from './map3d/edificio.js';
import { aplicarEstados, construirMesas, construirMobiliarioFijo, crearPoolDeEstados, huellaDeMesas, zonasDeToque } from './map3d/mobiliario.js';

// Si en esta página el aparato ya demostró ser lento, los siguientes mapas (al volver de la lista, por ejemplo) arrancan en «ligera».
let aparatoLento = false;

const MOVIMIENTO_MAXIMO_CLIC = 6; // píxeles: si el dedo se movió más, fue un giro y no un toque

/**
 * Crea el mapa 3D dentro de `container`.
 *
 * @param {HTMLElement} container
 * @param {{ salon: object, onSelect: (id: number) => void, onError?: () => void }} opciones
 * @returns {{ update(datos: { mesas: object[], piso: number, seleccionada: number|null }): void, centrar(): void, estadisticas(): object, destroy(): void }}
 */
export function createMap3D(container, opciones) {
    // Los rótulos de piso y el aviso de mesa se colocan sobre el mapa: el contenedor debe ser su referencia.
    if (getComputedStyle(container).position === 'static') {
        container.style.position = 'relative';
    }

    // La calidad: la que fije `?calidad=alta|ligera` (o la opción `calidad`) y, si no, la que convenga al aparato.
    const parametros = new URLSearchParams(window.location.search);
    const forzada = [parametros.get('calidad'), opciones.calidad].find((valor) => valor === 'alta' || valor === 'ligera') ?? null;
    const calidadInicial = elegirCalidad({
        ancho: window.innerWidth,
        alto: window.innerHeight,
        tactil: window.matchMedia?.('(pointer: coarse)').matches ?? false,
        forzada: forzada ?? (aparatoLento ? 'ligera' : null),
    });

    let actual = null;
    let ultimosDatos = { mesas: [], piso: opciones.pisoInicial ?? 1, seleccionada: null };
    let reconstruyendo = false;
    let destruido = false;

    function crear(calidad) {
        // Con la calidad forzada no se vigila nada: si pidieron «alta», se queda en alta. Tampoco hay a dónde bajar desde «ligera».
        const vigilante = forzada === null && calidad === 'alta'
            ? vigilarCuadros({ alLento: () => setTimeout(bajarALigera, 0) })
            : null;
        const renderer = crearRenderer();

        // Si algo falla a medias (WebGL a medio camino, un dato raro), se libera lo creado: si no, el lienzo se quedaría en
        // la página y el siguiente intento pondría un segundo encima.
        try {
            return construirMapa(container, renderer, { ...opciones, calidad, pisoInicial: ultimosDatos.piso }, vigilante);
        } catch (error) {
            vigilante?.detener();
            liberarRenderer(renderer);
            throw error;
        }
    }

    /** El mapa en alta calidad va lento: se vuelve a construir una sola vez en ligera, con los mismos datos. */
    function bajarALigera() {
        if (destruido || reconstruyendo || actual.estadisticas().calidad === 'ligera') {
            return;
        }
        reconstruyendo = true;
        aparatoLento = true;
        try {
            const vista = actual.vista(); // la cámara donde la dejó la persona: el mapa nuevo no vuelve a la vista de conjunto
            actual.destroy();
            actual = crear('ligera');
            actual.vista(vista);
            actual.update(ultimosDatos);
        } catch (error) {
            // El mapa viejo ya se destruyó y el nuevo no se pudo crear: queda un mapa vacío que no hace nada (así `update` o un
            // segundo `destroy` no tocan nada liberado) y se avisa para que la página vuelva a la lista.
            actual = { update() {}, centrar() {}, vista() {}, estadisticas: () => ({ calidad: 'ligera' }), destroy() {} };
            opciones.onError?.(error);
        } finally {
            reconstruyendo = false;
        }
    }

    actual = crear(calidadInicial);

    // El que se devuelve no cambia aunque el mapa de adentro se reconstruya en ligera.
    const mapa = {
        update(datos) {
            ultimosDatos = datos;
            actual.update(datos);
        },
        centrar: () => actual.centrar(),
        estadisticas: () => actual.estadisticas(),
        destroy() {
            destruido = true;
            actual.destroy();
        },
    };

    // Con `?diagnostico=1` en la dirección, la consola puede leer `window.__mapa3d.estadisticas()`.
    if (parametros.get('diagnostico') === '1') {
        mapa.bajarALigera = bajarALigera; // para probar a mano la bajada de calidad sin tener un aparato lento
        mapa.vista = (guardada) => actual.vista(guardada);
        mapa.fotografia = (oculto) => actual.fotografia(oculto); // para colocar la cámara a mano (las fotos de las zonas salen de aquí)
        window.__mapa3d = mapa;
        const destruir = mapa.destroy;
        mapa.destroy = () => {
            if (window.__mapa3d === mapa) {
                delete window.__mapa3d;
            }
            destruir();
        };
    }

    return mapa;
}

/** El renderizador de Three.js ya puesto en la página, con la tubería de color de «Casa Alba». */
function crearRenderer() {
    const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
    // La escena usa la misma tubería de color que el prototipo «Casa Alba» (sin gestión de color, salida lineal): así los colores,
    // la madera y las luces se ven igual que allí sin afinarlos de nuevo. Es una opción global de este módulo de Three.js.
    THREE.ColorManagement.enabled = false;
    renderer.outputColorSpace = THREE.LinearSRGBColorSpace;
    renderer.domElement.className = 'block h-full w-full touch-none rounded-md outline-none';
    renderer.domElement.setAttribute('role', 'img');
    return renderer;
}

/**
 * Libera el renderizador y su contexto WebGL. `dispose()` solo suelta la memoria de Three.js: el navegador deja
 * hasta ~16 contextos vivos a la vez, y si cada paso por el 3D dejara uno, el más viejo se perdería y apagaría el mapa.
 */
function liberarRenderer(renderer) {
    renderer.dispose();
    renderer.forceContextLoss();
    renderer.domElement.remove();
}

function construirMapa(container, renderer, { salon, onSelect, onError = () => {}, describirMesa = (mesa) => ({ titulo: `Mesa ${mesa.numero}`, detalle: '' }), calidad = 'alta', pisoInicial = 1 }, vigilante = null) {
    // En calidad ligera la pantalla se dibuja con menos píxeles: es lo que más alivia a una tarjeta gráfica de celular.
    if (calidad === 'ligera') {
        renderer.setPixelRatio(Math.min(window.devicePixelRatio, 1.5));
    }
    container.append(renderer.domElement);

    const ctx = crearContexto({ salon, calidad });
    const { ancho, fondo, entrepiso, alturaDe, enX, enZ } = ctx;
    const reducirMovimiento = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // ---------- Escena, cámara y controles ----------

    const escena = new THREE.Scene();
    const camara = new THREE.PerspectiveCamera(40, 1, 0.1, 200);
    const controles = new OrbitControls(camara, renderer.domElement);
    controles.enableDamping = true;
    controles.dampingFactor = 0.12;
    controles.minDistance = 5;
    controles.maxDistance = 64; // con los dos pisos a la vez la cámara se aleja más
    controles.minPolarAngle = 0.12;
    controles.maxPolarAngle = 1.3; // nunca por debajo del piso
    controles.screenSpacePanning = false; // arrastrar con dos dedos desliza sobre el piso, no hacia el cielo

    // Luces de la escena nocturna. Desde Three.js r155 las intensidades son físicas: las del prototipo (r128) se multiplican por π.
    escena.add(new THREE.HemisphereLight(PALETA.luzAmbiente, PALETA.suelo, 0.62 * Math.PI));
    const sol = new THREE.DirectionalLight(PALETA.sol, 0.55 * Math.PI);
    sol.position.set(-12, 26, 18);
    escena.add(sol);

    // ---------- El edificio ----------

    const { pisos, paredes, columnas } = construirEdificio(ctx);
    const bloqueadoresDeToque = []; // lo que tapa a las mesas de abajo: la losa del mezzanine
    pisos[2]?.grupo.traverse((objeto) => {
        if (objeto.userData.bloqueaToque) {
            bloqueadoresDeToque.push(objeto);
        }
    });
    for (const piso of Object.values(pisos)) {
        escena.add(piso.grupo);
    }

    // ---------- Mobiliario fijo y mesas ----------

    // La barra, las arañas y la recepción no dependen de las mesas: se construyen una vez.
    const fijo = construirMobiliarioFijo(ctx);
    for (const [numero, grupo] of Object.entries(fijo)) {
        pisos[numero].grupo.add(grupo);
    }

    const pool = crearPoolDeEstados();
    let datos = { mesas: [], piso: pisoInicial, seleccionada: null }; // `piso`: 1, 2 o 'ambos' (los dos a la vez)
    const pisosAVer = () => (datos.piso === 'ambos' ? [1, 2] : [datos.piso]);
    let hover = null; // la mesa bajo el mouse
    let mesasConstruidas = null; // { grupos, vistas, liberar }
    let huella = null; // identifica el conjunto de mesas: si no cambia entre dos consultas, no se reconstruyen
    let reconstrucciones = 0; // cuántas veces se construyeron las mesas (para el diagnóstico)
    let tocables = []; // las zonas de toque del piso que se está mirando: lo único que responde al clic

    /**
     * Pone al día las mesas con los datos nuevos. Las mesas (mantel, sillas, vela...) se construyen una vez y solo se rehacen si
     * cambia el conjunto de mesas del local; con cada consulta de 10 s solo cambian los anillos, rellenos y números.
     */
    function sincronizarMesas() {
        const nueva = huellaDeMesas(datos.mesas);
        if (nueva !== huella) {
            mesasConstruidas?.liberar();
            mesasConstruidas = construirMesas(ctx, datos.mesas, pool);
            for (const [numero, grupo] of Object.entries(mesasConstruidas.grupos)) {
                pisos[numero].mesas.add(grupo);
            }
            huella = nueva;
            reconstrucciones++;
        }

        aplicarEstados(mesasConstruidas.vistas, datos.mesas, { seleccionada: datos.seleccionada, hover, pisosInteractivos: pisosAVer(), texturas: ctx.texturas, pool });
        tocables = zonasDeToque(mesasConstruidas.vistas, pisosAVer());
    }

    sincronizarMesas();

    function mostrarPiso() {
        const ambos = datos.piso === 'ambos';
        pisos[1].grupo.visible = ambos || datos.piso === 1;
        if (pisos[2]) {
            pisos[2].grupo.visible = ambos || datos.piso === 2;
        }
        columnas.visible = ambos; // las columnas sostienen el mezzanine: solo se ven con los dos pisos
        const donde = ambos ? 'los dos pisos' : `el piso ${datos.piso}: ${salon.pisos[datos.piso]?.nombre ?? ''}`;
        renderer.domElement.setAttribute('aria-label', `Mapa 3D de ${donde}. Para elegir una mesa con el teclado o un lector de pantalla, usa el botón «Lista».`);
    }

    // ---------- Movimientos de cámara ----------

    let animacion = null;

    /** Lleva la cámara a mirar `destino` desde `posicion` en unos 700 ms (o de golpe si se pidió menos movimiento). */
    function moverCamara(destino, posicion) {
        if (reducirMovimiento) {
            controles.target.copy(destino);
            camara.position.copy(posicion);
            animacion = null;
            pedirCuadro();
            return;
        }
        animacion = {
            inicio: performance.now(),
            duracion: 700,
            desdeObjetivo: controles.target.clone(),
            desdePosicion: camara.position.clone(),
            destino,
            posicion,
        };
        pedirCuadro();
    }

    /** La vista de conjunto: de un piso (1 o 2) o de los dos a la vez ('ambos'), más lejos en el celular de pie. */
    function vistaGeneral(modo) {
        const vertical = camara.aspect < 1; // en el celular, de pie: la cámara se aleja para que entre todo el salón

        // Qué tan lejos debe estar la cámara para que entre `mitadAncho` metros a cada lado (más un margen), según la forma del mapa.
        // `factor` es lo que mide la cámara, en el sentido de la mirada, por cada unidad de `distancia`.
        const paraElAncho = (mitadAncho, factor) => (mitadAncho + 1.5) / (Math.tan(THREE.MathUtils.degToRad(camara.fov / 2)) * camara.aspect) / factor;

        if (modo === 'ambos') {
            const distancia = Math.max(vertical ? 54 : 40, paraElAncho(ancho / 2 + 1, 1.04));
            const destino = new THREE.Vector3(0, entrepiso * 0.5, 0.5);
            return { destino, posicion: new THREE.Vector3(-distancia * 0.25, destino.y + distancia * 0.62, distancia * 0.8) };
        }

        const y = alturaDe(modo);
        const distancia = Math.max(vertical ? 30 : 24, paraElAncho(ancho / 2, 1.1));
        // El mezzanine ocupa solo la parte de atrás del edificio (hasta el borde de su baranda): se mira su centro, no el del salón.
        const centroZ = modo === 2 ? enZ((salon.pisos[2]?.decoracion?.baranda?.[0]?.[1] ?? fondo) / 2) : 0.5;
        return {
            destino: new THREE.Vector3(0, y, centroZ),
            posicion: new THREE.Vector3(0, y + distancia * 0.8, centroZ + distancia * 0.75),
        };
    }

    function centrar() {
        const { destino, posicion } = vistaGeneral(datos.piso);
        moverCamara(destino, posicion);
    }

    /** Acerca la cámara a una mesa sin cambiar el ángulo desde el que se mira. */
    function acercar(mesa) {
        const y = alturaDe(mesa.piso) + ALTURA_MESA;
        const destino = new THREE.Vector3(enX(mesa.pos_x), y, enZ(mesa.pos_z));
        const direccion = camara.position.clone().sub(controles.target).normalize();
        const distancia = Math.min(camara.position.distanceTo(controles.target), 11);
        moverCamara(destino, destino.clone().add(direccion.multiplyScalar(distancia)));
    }

    // ---------- Dibujo bajo pedido ----------

    // Solo se dibuja cuando algo cambia (un giro, una animación, datos nuevos): así el celular no gasta batería.
    // Se guarda el id del cuadro pedido para poder cancelarlo en destroy(): sin eso, un giro con inercia o una animación en
    // curso seguían dibujando (y volvían a subir a la GPU lo recién liberado) después de pasar a la lista.
    let cuadroPedido = null;
    let destruido = false;
    const tiemposDeCuadro = []; // lo que tardó en prepararse cada uno de los últimos 60 cuadros (ms de CPU)
    function pedirCuadro() {
        if (!destruido && cuadroPedido === null) {
            cuadroPedido = requestAnimationFrame(cuadro);
        }
    }

    function cuadro(ahora) {
        cuadroPedido = null;
        if (destruido) {
            return;
        }
        let seguir = false;

        // Durante los primeros segundos se dibuja sin parar para medir cuánto tarda cada cuadro (ver calidad.js).
        if (vigilante?.activo()) {
            vigilante.cuadro(ahora);
            seguir = true;
        }

        if (animacion) {
            const t = Math.min(1, (ahora - animacion.inicio) / animacion.duracion);
            const suave = t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
            controles.target.lerpVectors(animacion.desdeObjetivo, animacion.destino, suave);
            camara.position.lerpVectors(animacion.desdePosicion, animacion.posicion, suave);
            if (t >= 1) {
                animacion = null;
            } else {
                seguir = true;
            }
        }

        if (controles.update()) {
            seguir = true;
        }
        limitarObjetivo();
        ocultarParedes(paredes, camara);
        const inicioDelCuadro = performance.now();
        renderer.render(escena, camara);
        tiemposDeCuadro.push(performance.now() - inicioDelCuadro);
        colocarRotulos();
        if (tiemposDeCuadro.length > 60) {
            tiemposDeCuadro.shift();
        }

        if (seguir) {
            pedirCuadro();
        }
    }

    /** Al deslizar con dos dedos, el punto que se mira no puede salirse del salón. */
    function limitarObjetivo() {
        const t = controles.target;
        const x = THREE.MathUtils.clamp(t.x, -ancho / 2, ancho / 2);
        const z = THREE.MathUtils.clamp(t.z, -fondo / 2, fondo / 2 + 1);
        if (x !== t.x || z !== t.z) {
            camara.position.x += x - t.x;
            camara.position.z += z - t.z;
            t.x = x;
            t.z = z;
        }
    }

    controles.addEventListener('change', pedirCuadro);
    // Si la persona toca o arrastra mientras la cámara viaja a una mesa, manda ella.
    controles.addEventListener('start', () => {
        animacion = null;
    });

    function ajustarTamano() {
        const { clientWidth: w, clientHeight: h } = container;
        if (!w || !h) {
            return;
        }
        renderer.setSize(w, h, false);
        camara.aspect = w / h;
        camara.updateProjectionMatrix();
        pedirCuadro();
    }
    const observador = new ResizeObserver(ajustarTamano);
    observador.observe(container);

    // ---------- Rótulos de piso y aviso de mesa ----------

    // Los rótulos «Piso 1 · Salón principal» flotan junto a cada piso cuando se ven los dos a la vez. Son elementos de la página
    // (no de la escena): se colocan proyectando un punto del edificio a la pantalla.
    const rotulosDePiso = [1, 2].filter((n) => salon.pisos[n]).map((numero) => {
        const el = document.createElement('div');
        el.className = 'rotulo-piso';
        el.hidden = true;
        const piso = document.createElement('b');
        piso.textContent = `Piso ${numero}`;
        el.append(piso, salon.pisos[numero].nombre);
        container.append(el);

        // El rótulo del piso 2 va delante del borde de su baranda; el del piso 1, delante del salón.
        const borde = numero === 2 ? salon.pisos[2].decoracion?.baranda?.[0]?.[1] : null;
        return { el, x: -ancho / 2 + 3, y: alturaDe(numero) + 0.3, z: (borde ? enZ(borde) : fondo / 2) + 1.4 };
    });

    const puntoProyectado = new THREE.Vector3();
    function colocarRotulos() {
        const visibles = datos.piso === 'ambos' && datos.seleccionada === null;
        for (const rotulo of rotulosDePiso) {
            puntoProyectado.set(rotulo.x, rotulo.y, rotulo.z).project(camara);
            rotulo.el.hidden = !visibles || puntoProyectado.z > 1;
            if (!rotulo.el.hidden) {
                rotulo.el.style.transform = `translate(${(puntoProyectado.x * 0.5 + 0.5) * container.clientWidth}px, ${(-puntoProyectado.y * 0.5 + 0.5) * container.clientHeight}px) translate(-50%, -50%)`;
            }
        }
    }

    // El aviso con el nombre y el estado de la mesa, al pasar el mouse (no en pantallas táctiles: ahí se toca).
    const aviso = document.createElement('div');
    aviso.className = 'aviso-mesa';
    aviso.setAttribute('role', 'tooltip');
    aviso.hidden = true;
    container.append(aviso);

    function mostrarAviso(mesa, evento) {
        const { titulo, detalle } = describirMesa(mesa);
        const negrita = document.createElement('b');
        negrita.textContent = titulo; // siempre como texto, nunca como HTML
        aviso.replaceChildren(negrita);
        if (detalle) {
            const linea = document.createElement('span');
            linea.textContent = detalle;
            aviso.append(linea);
        }
        aviso.hidden = false;
        const caja = container.getBoundingClientRect();
        const x = Math.min(evento.clientX - caja.left + 16, caja.width - aviso.offsetWidth - 8);
        const y = Math.min(evento.clientY - caja.top + 16, caja.height - aviso.offsetHeight - 8);
        aviso.style.transform = `translate(${Math.max(8, x)}px, ${Math.max(8, y)}px)`;
    }

    function ocultarAviso() {
        aviso.hidden = true;
    }

    // ---------- Toques y clics ----------

    const rayo = new THREE.Raycaster();
    const puntero = new THREE.Vector2();
    let presion = null;

    function mesaBajo(evento) {
        const caja = renderer.domElement.getBoundingClientRect();
        puntero.set(((evento.clientX - caja.left) / caja.width) * 2 - 1, -((evento.clientY - caja.top) / caja.height) * 2 + 1);
        rayo.setFromCamera(puntero, camara);
        // Las mallas nuevas (cada consulta de 10 s) calculan su matriz al dibujarse: se actualizan aquí por si el toque
        // llega en el mismo cuadro, antes del dibujo.
        escena.updateMatrixWorld();
        // El rayo también prueba la losa del mezzanine (si se ve): una mesa del piso 1 tapada por ella no se toca ni da aviso.
        const bloqueadores = pisos[2]?.grupo.visible ? bloqueadoresDeToque : [];
        const primero = rayo.intersectObjects([...tocables, ...bloqueadores], false)[0];
        return primero?.object.userData.mesaId === undefined ? null : datos.mesas.find((mesa) => mesa.id === primero.object.userData.mesaId) ?? null;
    }

    function alPresionar(evento) {
        presion = evento.isPrimary ? { x: evento.clientX, y: evento.clientY } : null;
        ocultarAviso();
    }

    function alSalir(evento) {
        if (evento.pointerType === 'mouse') {
            ocultarAviso();
            if (hover !== null) {
                hover = null;
                sincronizarMesas();
                pedirCuadro();
            }
        }
    }

    function alSoltar(evento) {
        if (!presion || !evento.isPrimary) {
            return;
        }
        const movido = Math.hypot(evento.clientX - presion.x, evento.clientY - presion.y);
        presion = null;
        if (movido > MOVIMIENTO_MAXIMO_CLIC) {
            return; // fue un giro de la cámara, no un toque
        }
        const mesa = mesaBajo(evento);
        if (mesa) {
            onSelect(mesa.id);
        }
    }

    // Con el ratón, la mano aparece sobre las mesas libres.
    let pendienteSobre = false;
    function alMover(evento) {
        if (evento.pointerType !== 'mouse' || pendienteSobre) {
            return;
        }
        pendienteSobre = true;
        requestAnimationFrame(() => {
            pendienteSobre = false;
            if (destruido) {
                return;
            }
            const mesa = mesaBajo(evento);
            renderer.domElement.style.cursor = mesa ? (mesa.estado === 'libre' ? 'pointer' : 'not-allowed') : 'grab';

            if (mesa && !presion) {
                mostrarAviso(mesa, evento);
            } else {
                ocultarAviso();
            }

            if ((mesa?.id ?? null) !== hover) {
                hover = mesa?.id ?? null;
                sincronizarMesas();
                pedirCuadro();
            }
        });
    }

    function alPerderContexto(evento) {
        evento.preventDefault();
        onError();
    }

    renderer.domElement.addEventListener('pointerdown', alPresionar);
    renderer.domElement.addEventListener('pointerup', alSoltar);
    renderer.domElement.addEventListener('pointermove', alMover);
    renderer.domElement.addEventListener('pointerleave', alSalir);
    renderer.domElement.addEventListener('webglcontextlost', alPerderContexto);

    // ---------- Letras ----------

    // La escena es nocturna con colores propios: ya no depende del tema claro u oscuro de la página. Solo se rehacen los
    // letreros y los números cuando termina de cargar la letra del sitio.
    function aplicarTema() {
        ctx.repintar();
        mesasConstruidas.reiniciarInsignias();
        sincronizarMesas();
        pedirCuadro();
    }

    // ---------- Arranque ----------

    // Los letreros se pintan con la letra del sitio; si todavía no había cargado, se repintan cuando cargue.
    document.fonts?.ready.then(() => {
        if (renderer.domElement.isConnected) {
            aplicarTema();
        }
    });

    ajustarTamano();
    mostrarPiso();
    {
        const { destino, posicion } = vistaGeneral(pisoInicial);
        controles.target.copy(destino);
        camara.position.copy(posicion);
    }
    pedirCuadro();

    return {
        /** Datos nuevos (cada consulta de 10 s, un cambio de piso o una mesa elegida). */
        update(nuevos) {
            const anterior = datos;
            datos = { mesas: nuevos.mesas ?? [], piso: nuevos.piso ?? 1, seleccionada: nuevos.seleccionada ?? null };

            mostrarPiso();
            sincronizarMesas();

            if (datos.piso !== anterior.piso) {
                centrar();
            } else if (datos.seleccionada !== null && datos.seleccionada !== anterior.seleccionada) {
                const mesa = datos.mesas.find((m) => m.id === datos.seleccionada);
                if (mesa) {
                    acercar(mesa);
                }
            }
            pedirCuadro();
        },

        centrar,

        /** Solo para sacar las fotos de las zonas (diagnóstico): oculta o muestra los anillos, rellenos y números de las mesas hasta la próxima consulta. */
        fotografia(oculto) {
            for (const vista of mesasConstruidas?.vistas.values() ?? []) {
                for (const pieza of [vista.anillo, vista.anilloPunteado, vista.anilloExterior, vista.relleno, vista.insignia]) {
                    pieza.visible = !oculto;
                }
            }
            pedirCuadro();
        },

        /** Sin argumentos, la posición de la cámara; con una posición guardada, la restaura (al reconstruir el mapa en calidad ligera). */
        vista(guardada) {
            if (guardada) {
                controles.target.copy(guardada.destino);
                camara.position.copy(guardada.posicion);
                animacion = null;
                pedirCuadro();
                return undefined;
            }

            return { destino: controles.target.clone(), posicion: camara.position.clone() };
        },

        /**
         * Cifras para diagnosticar (se leen desde la consola con `?diagnostico=1`): cuánta memoria de GPU usa la escena y
         * cuánto tarda en prepararse un cuadro. Si después de alternar 3D y 2D muchas veces `geometrias` y `texturas` no
         * vuelven al valor de antes, algo no se está liberando.
         */
        estadisticas() {
            const { memory, render, programs } = renderer.info;
            const promedio = tiemposDeCuadro.length ? tiemposDeCuadro.reduce((a, b) => a + b, 0) / tiemposDeCuadro.length : 0;

            let objetos = 0;
            escena.traverse(() => objetos++);

            return { calidad, objetos, reconstrucciones, geometrias: memory.geometries, texturas: memory.textures, programas: programs?.length ?? 0, llamadas: render.calls, cuadro_ms: Number(promedio.toFixed(2)) };
        },

        destroy() {
            destruido = true;
            if (cuadroPedido !== null) {
                cancelAnimationFrame(cuadroPedido);
                cuadroPedido = null;
            }
            // Primero se quita el aviso de contexto perdido: forceContextLoss() lo dispara, y no debe contar como un fallo.
            renderer.domElement.removeEventListener('webglcontextlost', alPerderContexto);
            observador.disconnect();
            controles.dispose();
            escena.traverse((objeto) => {
                if (objeto.isSprite) {
                    objeto.material.dispose();
                }
            });
            // Todo lo que cuelga de la escena (geometrías y materiales sueltos, instancias, líneas): soltarlo de la GPU.
            escena.traverse((objeto) => {
                objeto.geometry?.dispose();
                objeto.dispose?.();
                for (const material of [objeto.material].flat()) {
                    material?.dispose();
                }
            });
            vigilante?.detener();
            rotulosDePiso.forEach((rotulo) => rotulo.el.remove());
            aviso.remove();
            mesasConstruidas?.liberar();
            pool.liberar();
            ctx.liberar();
            liberarRenderer(renderer);
        },
    };
}
