/*
 * Mapa 3D de la página de reservar (T18).
 *
 * Dibuja el salón de dos pisos con Three.js: piso, paredes con ventanas, puerta, barra, recepción, plantas,
 * escalera, la losa del piso 2 con su baranda, y las mesas con sus sillas. Todo sale de config/salon.php
 * (el mismo archivo del plano 2D) y de las mesas que devuelve GET /reservas/disponibilidad.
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
import { crearContexto } from './map3d/contexto.js';
import { ALTURA_MESA, PALETA } from './map3d/paleta.js';
import { construirEdificio, ocultarParedes } from './map3d/edificio.js';
import { aplicarEstados, construirMesas, construirMobiliarioFijo, crearPoolDeEstados, huellaDeMesas, zonasDeToque } from './map3d/mobiliario.js';

const MOVIMIENTO_MAXIMO_CLIC = 6; // píxeles: si el dedo se movió más, fue un giro y no un toque

/**
 * Crea el mapa 3D dentro de `container`.
 *
 * @param {HTMLElement} container
 * @param {{ salon: object, onSelect: (id: number) => void, onError?: () => void }} opciones
 * @returns {{ update(datos: { mesas: object[], piso: number, seleccionada: number|null }): void, centrar(): void, estadisticas(): object, destroy(): void }}
 */
export function createMap3D(container, opciones) {
    const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
    // La escena usa la misma tubería de color que el prototipo «Casa Alba» (sin gestión de color, salida lineal): así los colores,
    // la madera y las luces se ven igual que allí sin afinarlos de nuevo. Es una opción global de este módulo de Three.js.
    THREE.ColorManagement.enabled = false;
    renderer.outputColorSpace = THREE.LinearSRGBColorSpace;
    renderer.domElement.className = 'block h-full w-full touch-none rounded-md outline-none';
    renderer.domElement.setAttribute('role', 'img');
    container.append(renderer.domElement);

    // Si algo falla a medias (WebGL a medio camino, un dato raro), se libera lo creado: si no, el lienzo se quedaría en
    // la página y el siguiente intento pondría un segundo encima.
    try {
        const mapa = construirMapa(container, renderer, opciones);

        // Con `?diagnostico=1` en la dirección, la consola puede leer `window.__mapa3d.estadisticas()`.
        if (new URLSearchParams(window.location.search).get('diagnostico') === '1') {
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
    } catch (error) {
        liberarRenderer(renderer);
        throw error;
    }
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

function construirMapa(container, renderer, { salon, onSelect, onError = () => {}, calidad: opcionesDeCalidad = 'alta' }) {
    const ctx = crearContexto({ salon, calidad: opcionesDeCalidad });
    const { ancho, fondo, alturaDe, enX, enZ } = ctx;
    const reducirMovimiento = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // ---------- Escena, cámara y controles ----------

    const escena = new THREE.Scene();
    const camara = new THREE.PerspectiveCamera(40, 1, 0.1, 200);
    const controles = new OrbitControls(camara, renderer.domElement);
    controles.enableDamping = true;
    controles.dampingFactor = 0.12;
    controles.minDistance = 5;
    controles.maxDistance = 42;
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
    let datos = { mesas: [], piso: 1, seleccionada: null };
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

        aplicarEstados(mesasConstruidas.vistas, datos.mesas, { seleccionada: datos.seleccionada, hover, pisoInteractivo: datos.piso, texturas: ctx.texturas, pool });
        tocables = zonasDeToque(mesasConstruidas.vistas, datos.piso);
    }

    sincronizarMesas();

    function mostrarPiso() {
        const arriba = datos.piso === 2;
        if (pisos[2]) {
            pisos[2].grupo.visible = arriba;
        }
        columnas.visible = arriba; // sin el mezzanine, las columnas no sostienen nada
        renderer.domElement.setAttribute('aria-label', `Mapa 3D del piso ${datos.piso}: ${salon.pisos[datos.piso]?.nombre ?? ''}. Para elegir una mesa con el teclado o un lector de pantalla, usa el botón «Plano 2D».`);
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

    function vistaGeneral(piso) {
        const y = alturaDe(piso);
        const vertical = camara.aspect < 1; // en el celular, de pie: la cámara se aleja para que entre todo el salón
        const distancia = vertical ? 30 : 24;
        return {
            destino: new THREE.Vector3(0, y, 0.5),
            posicion: new THREE.Vector3(0, y + distancia * 0.8, distancia * 0.75),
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
    // curso seguían dibujando (y volvían a subir a la GPU lo recién liberado) después de pasar al plano 2D.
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
        const golpe = rayo.intersectObjects(tocables, false)[0];
        return golpe ? datos.mesas.find((mesa) => mesa.id === golpe.object.userData.mesaId) ?? null : null;
    }

    function alPresionar(evento) {
        presion = evento.isPrimary ? { x: evento.clientX, y: evento.clientY } : null;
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
        const { destino, posicion } = vistaGeneral(1);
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

            return { calidad: 'alta', objetos, reconstrucciones, geometrias: memory.geometries, texturas: memory.textures, programas: programs?.length ?? 0, llamadas: render.calls, cuadro_ms: Number(promedio.toFixed(2)) };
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
            mesasConstruidas?.liberar();
            pool.liberar();
            ctx.liberar();
            liberarRenderer(renderer);
        },
    };
}
