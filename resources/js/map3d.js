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
import { ladoDe, medidasTablero, sillasDe } from './geometria-mesa.js';

const ALTURA_PARED_BAJA = 1.1; // paredes recortadas («casa de muñecas»): se ve el salón por encima
const ALTURA_ANTEPECHO = 0.45; // muro bajo debajo de cada ventana
const GROSOR_PARED = 0.2;
const GROSOR_LOSA = 0.25;
const ALTURA_MESA = 0.75;
const ALTURA_SILLA = 0.45;
const MOVIMIENTO_MAXIMO_CLIC = 6; // píxeles: si el dedo se movió más, fue un giro y no un toque

// Cómo se ve cada estado. Además del color del tablero, el número que flota sobre la mesa lleva el mismo
// distintivo que el plano 2D (anillo, punteado o relleno), para quien no distingue bien los colores.
const ESTILOS = {
    libre: { color: 'libre', fondo: 'surface', texto: 'libre', borde: 'solido' },
    apartada: { color: 'apartada', fondo: 'apartada-bg', texto: 'apartada', borde: 'punteado' },
    ocupada: { color: 'ocupada', fondo: 'ocupada', texto: 'on-ocupada', borde: 'solido' },
    no_cabe: { color: 'nocabe', fondo: 'nocabe-bg', texto: 'nocabe', borde: 'ninguno' },
    // La mesa elegida sigue siendo una mesa libre (verde, como en el plano 2D) con un doble anillo; el halo del suelo es
    // el color de la marca. Antes era del color de la marca y se confundía con una ocupada (claro) o apartada (oscuro).
    elegida: { color: 'libre', fondo: 'libre-bg', texto: 'libre', borde: 'doble' },
};

/**
 * Crea el mapa 3D dentro de `container`.
 *
 * @param {HTMLElement} container
 * @param {{ salon: object, onSelect: (id: number) => void, onError?: () => void }} opciones
 * @returns {{ update(datos: { mesas: object[], piso: number, seleccionada: number|null }): void, centrar(): void, destroy(): void }}
 */
export function createMap3D(container, opciones) {
    const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
    renderer.outputColorSpace = THREE.SRGBColorSpace;
    renderer.domElement.className = 'block h-full w-full touch-none rounded-md outline-none';
    renderer.domElement.setAttribute('role', 'img');
    container.append(renderer.domElement);

    // Si algo falla a medias (WebGL a medio camino, un dato raro), se libera lo creado: si no, el lienzo se quedaría en
    // la página y el siguiente intento pondría un segundo encima.
    try {
        return construirMapa(container, renderer, opciones);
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

function construirMapa(container, renderer, { salon, onSelect, onError = () => {} }) {
    const ancho = Number(salon.ancho);
    const fondo = Number(salon.fondo);
    const entrepiso = Number(salon.altura_entrepiso ?? 3.2);
    const alturaDe = (piso) => (piso === 2 ? entrepiso : 0);
    const enX = (x) => Number(x) - ancho / 2;
    const enZ = (z) => Number(z) - fondo / 2;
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

    escena.add(new THREE.HemisphereLight(0xffffff, 0x8a7a6a, 2.2));
    const sol = new THREE.DirectionalLight(0xffffff, 1.6);
    sol.position.set(-8, 20, 12);
    escena.add(sol);

    // ---------- Colores del tema ----------

    // Las variables del tema usan light-dark(), que solo el navegador sabe resolver: se le pide el color ya
    // calculado a un elemento de muestra.
    const muestra = document.createElement('span');
    muestra.hidden = true;
    container.append(muestra);

    function colorDe(nombre) {
        muestra.style.color = `var(--c-${nombre})`;
        return getComputedStyle(muestra).color;
    }

    // Un material por nombre de color; al cambiar el tema se les cambia el color y listo.
    const materiales = new Map();
    function material(nombre, extra = {}) {
        const clave = nombre + JSON.stringify(extra);
        if (!materiales.has(clave)) {
            const nuevo = new THREE.MeshStandardMaterial({ roughness: 0.85, metalness: 0, ...extra });
            nuevo.userData.nombreColor = nombre;
            nuevo.color.set(colorDe(nombre));
            materiales.set(clave, nuevo);
        }
        return materiales.get(clave);
    }

    // ---------- Geometrías y ayudas ----------

    const geometrias = new Map();
    function geometria(clave, crear) {
        if (!geometrias.has(clave)) {
            geometrias.set(clave, crear());
        }
        return geometrias.get(clave);
    }

    /** Una caja con su esquina superior izquierda en (x, z) en metros del plano y su base a la altura `y`. */
    function caja(x, z, anchoCaja, largoCaja, alto, y, mat) {
        const malla = new THREE.Mesh(geometria(`caja:${anchoCaja}:${alto}:${largoCaja}`, () => new THREE.BoxGeometry(anchoCaja, alto, largoCaja)), mat);
        malla.position.set(enX(x + anchoCaja / 2), y + alto / 2, enZ(z + largoCaja / 2));
        return malla;
    }

    // Letreros que siempre miran a la cámara: los números de las mesas y los rótulos del salón.
    const texturas = new Map();
    function letrero(clave, dibujar, anchoPx, altoPx) {
        if (!texturas.has(clave)) {
            const lienzo = document.createElement('canvas');
            lienzo.width = anchoPx;
            lienzo.height = altoPx;
            dibujar(lienzo.getContext('2d'));
            const textura = new THREE.CanvasTexture(lienzo);
            textura.colorSpace = THREE.SRGBColorSpace;
            textura.anisotropy = 4;
            texturas.set(clave, textura);
        }
        return texturas.get(clave);
    }

    const rotulos = []; // los letreros del edificio: al cambiar el tema se repintan

    /** Pinta (o repinta) un letrero de texto con los colores del tema actual. */
    function pintarRotulo(sprite) {
        const { texto, alturaMetros } = sprite.userData;
        const tamano = 64;
        const fuente = `500 ${tamano}px Jost Variable, Jost, sans-serif`;
        const medidor = document.createElement('canvas').getContext('2d');
        medidor.font = fuente;
        const anchoPx = Math.ceil(medidor.measureText(texto).width) + 24;
        const altoPx = Math.ceil(tamano * 1.2);
        const [tinta, contorno] = [colorDe('fg'), colorDe('surface')];

        sprite.material.map = letrero(`texto:${texto}:${tinta}:${contorno}`, (c) => {
            c.font = fuente;
            c.textAlign = 'center';
            c.textBaseline = 'middle';
            c.lineWidth = 10;
            c.strokeStyle = contorno;
            c.strokeText(texto, anchoPx / 2, altoPx / 2);
            c.fillStyle = tinta;
            c.fillText(texto, anchoPx / 2, altoPx / 2);
        }, anchoPx, altoPx);
        sprite.material.needsUpdate = true;
        sprite.scale.set((alturaMetros * anchoPx) / altoPx, alturaMetros, 1);
    }

    function letreroDeTexto(texto, alturaMetros = 0.7) {
        const sprite = new THREE.Sprite(new THREE.SpriteMaterial({ depthWrite: false }));
        sprite.userData = { texto, alturaMetros };
        pintarRotulo(sprite);
        rotulos.push(sprite);
        return sprite;
    }

    /** El número de una mesa en un círculo con el distintivo de su estado. */
    function insigniaDe(numero, nombreEstilo) {
        const estilo = ESTILOS[nombreEstilo];
        const colores = [colorDe(estilo.color), colorDe(estilo.fondo), colorDe(estilo.texto), colorDe('primary')];
        const textura = letrero(`insignia:${numero}:${nombreEstilo}:${colores.join()}`, (c) => {
            const centro = 64;
            c.beginPath();
            c.arc(centro, centro, 52, 0, Math.PI * 2);
            c.fillStyle = colores[1];
            c.globalAlpha = nombreEstilo === 'no_cabe' ? 0.85 : 1;
            c.fill();
            c.globalAlpha = 1;
            if (estilo.borde !== 'ninguno') {
                c.lineWidth = 10;
                c.strokeStyle = colores[0];
                c.setLineDash(estilo.borde === 'punteado' ? [14, 10] : []);
                c.stroke();
            }
            if (estilo.borde === 'doble') {
                c.beginPath();
                c.arc(centro, centro, 61, 0, Math.PI * 2);
                c.lineWidth = 5;
                c.strokeStyle = colores[3];
                c.stroke();
            }
            c.fillStyle = colores[2];
            c.font = '600 60px Jost Variable, Jost, sans-serif';
            c.textAlign = 'center';
            c.textBaseline = 'middle';
            c.fillText(String(numero), centro, centro + 3);
        }, 128, 128);
        return textura;
    }

    // ---------- El edificio ----------

    /** Los tramos de una pared que quedan entre ventanas y puertas: [{ desde, hasta, tipo: 'muro'|'ventana' }]. */
    function tramosDePared(largo, ventanas, puerta) {
        const huecos = [
            ...ventanas.map((v) => ({ ...v, tipo: 'ventana' })),
            ...(puerta ? [{ ...puerta, tipo: 'puerta' }] : []),
        ].sort((a, b) => a.desde - b.desde);

        const tramos = [];
        let cursor = 0;
        for (const hueco of huecos) {
            if (hueco.desde > cursor) {
                tramos.push({ desde: cursor, hasta: hueco.desde, tipo: 'muro' });
            }
            if (hueco.tipo === 'ventana') {
                tramos.push({ desde: hueco.desde, hasta: hueco.hasta, tipo: 'ventana' });
            }
            cursor = Math.max(cursor, hueco.hasta);
        }
        if (cursor < largo) {
            tramos.push({ desde: cursor, hasta: largo, tipo: 'muro' });
        }
        return tramos;
    }

    /** Las cuatro paredes de un piso, con una altura dada. */
    function paredes(numeroPiso, alto) {
        const grupo = new THREE.Group();
        const deco = salon.pisos[numeroPiso].decoracion;
        const y = alturaDe(numeroPiso);
        const muro = material('plano-pared');
        const vidrio = material('plano-vidrio', { transparent: true, opacity: 0.45, roughness: 0.1 });

        const lados = {
            arriba: { largo: ancho, caja: (d, h) => [d, -GROSOR_PARED, h - d, GROSOR_PARED] },
            abajo: { largo: ancho, caja: (d, h) => [d, fondo, h - d, GROSOR_PARED] },
            izquierda: { largo: fondo, caja: (d, h) => [-GROSOR_PARED, d, GROSOR_PARED, h - d] },
            derecha: { largo: fondo, caja: (d, h) => [ancho, d, GROSOR_PARED, h - d] },
        };

        for (const [lado, { largo, caja: medidas }] of Object.entries(lados)) {
            const ventanas = (deco.ventanas ?? []).filter((v) => v.pared === lado);
            const puerta = deco.puerta?.pared === lado ? deco.puerta : null;

            for (const tramo of tramosDePared(largo, ventanas, puerta)) {
                const [x, z, anchoTramo, largoTramo] = medidas(tramo.desde, tramo.hasta);
                if (tramo.tipo === 'muro') {
                    grupo.add(caja(x, z, anchoTramo, largoTramo, alto, y, muro));
                } else {
                    grupo.add(caja(x, z, anchoTramo, largoTramo, ALTURA_ANTEPECHO, y, muro));
                    grupo.add(caja(x, z, anchoTramo, largoTramo, alto - ALTURA_ANTEPECHO, y + ALTURA_ANTEPECHO, vidrio));
                }
            }
        }

        // Las cuatro esquinas, para que las paredes no queden con un hueco.
        for (const [x, z] of [[-GROSOR_PARED, -GROSOR_PARED], [ancho, -GROSOR_PARED], [-GROSOR_PARED, fondo], [ancho, fondo]]) {
            grupo.add(caja(x, z, GROSOR_PARED, GROSOR_PARED, alto, y, muro));
        }

        return grupo;
    }

    /** El suelo de un piso. El piso 2 es una losa con la forma de config/salon.php y un hueco para la escalera. */
    function suelo(numeroPiso) {
        const datos = salon.pisos[numeroPiso];
        const contorno = datos.losa ?? [[0, 0], [ancho, 0], [ancho, fondo], [0, fondo]];

        // La forma se dibuja en el plano x-y y después se acuesta: el eje y de la forma pasa a ser -z... por
        // eso se usa -z al construirla, y al girarla -90° en x vuelve a quedar en +z.
        const forma = new THREE.Shape(contorno.map(([x, z]) => new THREE.Vector2(enX(x), -enZ(z))));

        if (numeroPiso === 2) {
            const e = datos.escalera;
            forma.holes.push(new THREE.Path([
                new THREE.Vector2(enX(e.x), -enZ(e.z)),
                new THREE.Vector2(enX(e.x), -enZ(e.z + e.largo)),
                new THREE.Vector2(enX(e.x + e.ancho), -enZ(e.z + e.largo)),
                new THREE.Vector2(enX(e.x + e.ancho), -enZ(e.z)),
            ]));
        }

        const grosor = numeroPiso === 2 ? GROSOR_LOSA : 0.05;
        const malla = new THREE.Mesh(
            new THREE.ExtrudeGeometry(forma, { depth: grosor, bevelEnabled: false }),
            material('plano-a'),
        );
        malla.rotation.x = -Math.PI / 2;
        malla.position.y = alturaDe(numeroPiso) - grosor;
        return malla;
    }

    function muebles(numeroPiso) {
        const grupo = new THREE.Group();
        const deco = salon.pisos[numeroPiso].decoracion;
        const y = alturaDe(numeroPiso);

        if (deco.alfombra) {
            const a = deco.alfombra;
            grupo.add(caja(a.x, a.z, a.ancho, a.largo, 0.02, y, material('plano-alfombra')));
        }

        if (deco.barra) {
            const b = deco.barra;
            grupo.add(caja(b.x, b.z, b.ancho, b.largo, 1.05, y, material('plano-mueble')));
            const taburete = geometria('taburete', () => new THREE.CylinderGeometry(0.22, 0.22, 0.7, 16));
            for (let i = 0; i < b.taburetes; i++) {
                const malla = new THREE.Mesh(taburete, material('plano-mueble2'));
                malla.position.set(enX(b.x + (b.ancho / b.taburetes) * (i + 0.5)), y + 0.35, enZ(b.z + b.largo + 0.55));
                grupo.add(malla);
            }
            const rotulo = letreroDeTexto(b.etiqueta);
            rotulo.position.set(enX(b.x + b.ancho / 2), y + 1.6, enZ(b.z + b.largo / 2));
            grupo.add(rotulo);
        }

        for (const m of deco.muebles ?? []) {
            grupo.add(caja(m.x, m.z, m.ancho, m.largo, 1.0, y, material('plano-mueble')));
            const rotulo = letreroDeTexto(m.etiqueta, 0.45);
            rotulo.position.set(enX(m.x + m.ancho / 2), y + 1.5, enZ(m.z + m.largo / 2));
            grupo.add(rotulo);
        }

        const maceta = geometria('maceta', () => new THREE.CylinderGeometry(0.3, 0.24, 0.5, 16));
        const follaje = geometria('follaje', () => new THREE.SphereGeometry(0.55, 16, 12));
        for (const [x, z] of deco.plantas ?? []) {
            const base = new THREE.Mesh(maceta, material('plano-mueble'));
            base.position.set(enX(x), y + 0.25, enZ(z));
            const hojas = new THREE.Mesh(follaje, material('plano-verde'));
            hojas.position.set(enX(x), y + 0.95, enZ(z));
            grupo.add(base, hojas);
        }

        // Baranda de vidrio en el borde de la losa (mira al salón principal).
        const puntos = deco.baranda ?? [];
        for (let i = 1; i < puntos.length; i++) {
            const [x1, z1] = puntos[i - 1];
            const [x2, z2] = puntos[i];
            const largo = Math.hypot(x2 - x1, z2 - z1);
            const panel = new THREE.Mesh(
                geometria(`baranda:${largo}`, () => new THREE.BoxGeometry(largo, 1.0, 0.06)),
                material('plano-vidrio', { transparent: true, opacity: 0.45, roughness: 0.1 }),
            );
            panel.position.set(enX((x1 + x2) / 2), y + 0.5, enZ((z1 + z2) / 2));
            panel.rotation.y = -Math.atan2(z2 - z1, x2 - x1);
            const pasamanos = new THREE.Mesh(geometria(`pasamanos:${largo}`, () => new THREE.BoxGeometry(largo, 0.06, 0.1)), material('plano-pared'));
            pasamanos.position.set(panel.position.x, y + 1.02, panel.position.z);
            pasamanos.rotation.y = panel.rotation.y;
            grupo.add(panel, pasamanos);
        }

        if (deco.puerta) {
            const p = deco.puerta;
            const rotulo = letreroDeTexto(p.etiqueta);
            rotulo.position.set(enX((p.desde + p.hasta) / 2), y + 0.4, enZ(fondo + 1.1));
            grupo.add(rotulo);
        }

        for (const r of deco.rotulos ?? []) {
            const rotulo = letreroDeTexto(r.texto, 0.5);
            rotulo.position.set(enX(r.x), y + 0.3, enZ(r.z));
            grupo.add(rotulo);
        }

        return grupo;
    }

    /** La escalera sube desde el extremo cercano a la entrada (z mayor) hasta la losa del piso 2. */
    function escalera() {
        const grupo = new THREE.Group();
        const e = salon.pisos[1].escalera;
        const peldanos = 16;
        const huella = e.largo / peldanos;
        const contrahuella = entrepiso / peldanos;

        for (let i = 0; i < peldanos; i++) {
            grupo.add(caja(e.x, e.z + e.largo - huella * (i + 1), e.ancho, huella, contrahuella * (i + 1), 0, material('plano-mueble2')));
        }

        const rotulo = letreroDeTexto(e.etiqueta, 0.45);
        rotulo.position.set(enX(e.x + e.ancho / 2), 0.4, enZ(e.z + e.largo + 0.8));
        grupo.add(rotulo);
        return grupo;
    }

    const pisos = {};
    for (const numero of [1, 2]) {
        if (!salon.pisos[numero]) {
            continue;
        }
        const grupo = new THREE.Group();
        const paredBaja = paredes(numero, ALTURA_PARED_BAJA);
        grupo.add(suelo(numero), paredBaja, muebles(numero));
        const mesas = new THREE.Group();
        mesas.position.y = alturaDe(numero); // las mesas se dibujan a ras de su propio piso
        grupo.add(mesas);
        escena.add(grupo);
        pisos[numero] = { grupo, paredBaja, mesas };
    }

    // Con el piso 2 a la vista, el piso 1 muestra sus paredes enteras (hasta la losa): el edificio se ve completo
    // y por el hueco de la baranda se sigue viendo el salón principal.
    const paredAlta = paredes(1, entrepiso);
    pisos[1].grupo.add(paredAlta, escalera());

    // ---------- Las mesas ----------

    const tocables = []; // los tableros: lo único que responde al clic
    let datos = { mesas: [], piso: 1, seleccionada: null };
    let halo = null;

    function dibujarMesa(mesa, interactiva) {
        const grupo = new THREE.Group();
        const forma = mesa.forma ?? 'redonda';
        const lado = ladoDe(salon, mesa.capacidad);
        const { largo, fondo: fondoMesa } = medidasTablero(salon, forma, lado);
        const x = Number(mesa.pos_x);
        const z = Number(mesa.pos_z);
        const elegida = mesa.id === datos.seleccionada;
        const nombreEstilo = elegida ? 'elegida' : ESTILOS[mesa.estado] ? mesa.estado : 'no_cabe';

        const tablero = new THREE.Mesh(
            forma === 'redonda'
                ? geometria(`tablero-r:${lado}`, () => new THREE.CylinderGeometry(lado / 2, lado / 2, 0.06, 40))
                : geometria(`tablero-c:${largo}:${fondoMesa}`, () => new THREE.BoxGeometry(largo, 0.06, fondoMesa)),
            material(ESTILOS[nombreEstilo].color, { roughness: 0.6 }),
        );
        tablero.position.set(enX(x), ALTURA_MESA, enZ(z));
        tablero.userData.mesaId = mesa.id;
        grupo.add(tablero);

        const pata = new THREE.Mesh(geometria('pata', () => new THREE.CylinderGeometry(0.08, 0.2, ALTURA_MESA, 12)), material('plano-pared'));
        pata.position.set(enX(x), ALTURA_MESA / 2, enZ(z));
        grupo.add(pata);

        const asiento = geometria('silla', () => new THREE.BoxGeometry(0.46, ALTURA_SILLA, 0.42));
        const respaldo = geometria('respaldo', () => new THREE.BoxGeometry(0.46, 0.45, 0.07));
        for (const silla of sillasDe(salon, forma, x, z, mesa.capacidad, lado)) {
            const giro = (-silla.angulo * Math.PI) / 180;
            const s = new THREE.Mesh(asiento, material('plano-mueble'));
            s.position.set(enX(silla.x), ALTURA_SILLA / 2, enZ(silla.z));
            s.rotation.y = giro;
            // El respaldo va del lado de afuera de la silla (lejos del tablero).
            const r = new THREE.Mesh(respaldo, material('plano-mueble'));
            r.position.set(enX(silla.x) - Math.sin(giro) * 0.2, ALTURA_SILLA + 0.22, enZ(silla.z) - Math.cos(giro) * 0.2);
            r.rotation.y = giro;
            grupo.add(s, r);
        }

        // En el piso que se está mirando, el número se ve siempre (aunque lo tape una silla). En el otro piso no:
        // así los números del piso 1 no atraviesan la losa del piso 2.
        const insignia = new THREE.Sprite(new THREE.SpriteMaterial({ map: insigniaDe(mesa.numero, nombreEstilo), depthTest: !interactiva }));
        insignia.scale.set(0.75, 0.75, 1);
        insignia.position.set(enX(x), ALTURA_MESA + 0.75, enZ(z));
        insignia.renderOrder = 10;
        insignia.userData.mesaId = mesa.id;
        grupo.add(insignia);

        if (interactiva) {
            tocables.push(tablero, insignia);
        }

        return grupo;
    }

    function dibujarMesas() {
        tocables.length = 0;
        if (halo) {
            halo.removeFromParent();
            halo = null;
        }

        for (const [numero, piso] of Object.entries(pisos)) {
            for (const hijo of [...piso.mesas.children]) {
                hijo.traverse((objeto) => objeto.isSprite && objeto.material.dispose());
                piso.mesas.remove(hijo);
            }
            const delPiso = datos.mesas.filter((mesa) => mesa.piso === Number(numero));
            for (const mesa of delPiso) {
                piso.mesas.add(dibujarMesa(mesa, Number(numero) === datos.piso));
            }
        }

        const elegida = datos.mesas.find((mesa) => mesa.id === datos.seleccionada);
        if (elegida && pisos[elegida.piso]) {
            const radio = ladoDe(salon, elegida.capacidad) * (elegida.forma === 'rectangular' ? 0.9 : 0.5) + 0.75;
            halo = new THREE.Mesh(
                geometria(`halo:${radio}`, () => new THREE.RingGeometry(radio, radio + 0.14, 48)),
                material('primary', { side: THREE.DoubleSide }),
            );
            halo.rotation.x = -Math.PI / 2;
            halo.position.set(enX(elegida.pos_x), 0.03, enZ(elegida.pos_z));
            pisos[elegida.piso].mesas.add(halo);
        }
    }

    function mostrarPiso() {
        const arriba = datos.piso === 2;
        if (pisos[2]) {
            pisos[2].grupo.visible = arriba;
        }
        pisos[1].paredBaja.visible = !arriba;
        paredAlta.visible = arriba;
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
        renderer.render(escena, camara);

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

    // ---------- Tema claro u oscuro ----------

    function aplicarTema() {
        for (const mat of materiales.values()) {
            mat.color.set(colorDe(mat.userData.nombreColor));
        }
        // Los letreros llevan los colores pintados en su imagen: se rehacen.
        for (const textura of texturas.values()) {
            textura.dispose();
        }
        texturas.clear();
        rotulos.forEach(pintarRotulo);
        dibujarMesas();
        pedirCuadro();
    }

    const metaTema = document.querySelector('meta[name="color-scheme"]');
    const observadorTema = new MutationObserver(aplicarTema);
    if (metaTema) {
        observadorTema.observe(metaTema, { attributes: true, attributeFilter: ['content'] });
    }
    const consultaOscuro = window.matchMedia('(prefers-color-scheme: dark)');
    consultaOscuro.addEventListener('change', aplicarTema);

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
            dibujarMesas();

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

        destroy() {
            destruido = true;
            if (cuadroPedido !== null) {
                cancelAnimationFrame(cuadroPedido);
                cuadroPedido = null;
            }
            // Primero se quita el aviso de contexto perdido: forceContextLoss() lo dispara, y no debe contar como un fallo.
            renderer.domElement.removeEventListener('webglcontextlost', alPerderContexto);
            observador.disconnect();
            observadorTema.disconnect();
            consultaOscuro.removeEventListener('change', aplicarTema);
            controles.dispose();
            escena.traverse((objeto) => {
                if (objeto.isSprite) {
                    objeto.material.dispose();
                }
            });
            for (const g of geometrias.values()) g.dispose();
            for (const m of materiales.values()) m.dispose();
            for (const t of texturas.values()) t.dispose();
            escena.traverse((objeto) => objeto.geometry?.type === 'ExtrudeGeometry' && objeto.geometry.dispose());
            liberarRenderer(renderer);
            muestra.remove();
        },
    };
}
