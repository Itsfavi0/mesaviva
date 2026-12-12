/*
 * El mobiliario de «Casa Alba»: la barra con su estantería de botellas, los taburetes, la recepción, las arañas con su brillo, y las
 * mesas (mantel, vela, florero, sillas de terciopelo, platos y copas) con el anillo y el número que dicen su estado.
 *
 * Todo lo que se repite va junto para que el celular dibuje pocas cosas: las piezas de las mesas se fusionan por material y por piso, y
 * las sillas, platos, copas y botellas son `InstancedMesh`. Lo único que cambia con cada consulta de 10 s son los anillos, los rellenos
 * y los números (`aplicarEstados`): las mesas no se reconstruyen salvo que cambie el conjunto de mesas del local.
 *
 * Las medidas de mesas y sillas salen de geometria-mesa.js (las mismas que usan los planos pequeños del inicio, vía GeometriaMesa.php).
 */

import * as THREE from 'three';
import { ladoDe, medidasTablero, sillasDe } from '../geometria-mesa.js';
import { cajaEn, cilindroEn, fusionar, instanciar, malla, matriz, torno } from './geometrias.js';
import { ESTADOS, PALETA } from './paleta.js';

const GROSOR_PARED = 0.3;

/** Cuánto se ve cada relleno de estado (el fondo de color bajo la mesa). */
const OPACIDAD_RELLENO = { libre: 0.1, apartada: 0.12, ocupada: 0.16, no_cabe: 0.06, elegida: 0.18 };

/** El estilo con el que se dibuja una mesa: el de su estado, o `elegida` si es la que escogió la persona. */
export function estiloDeMesa(mesa, seleccionada) {
    if (mesa.id === seleccionada) {
        return 'elegida';
    }
    return ESTADOS[mesa.estado] ? mesa.estado : 'no_cabe';
}

// ---------------------------------------------------------------------------------------------------------------------
// Lo fijo: barra, estantería, taburetes, recepción y arañas
// ---------------------------------------------------------------------------------------------------------------------

/**
 * Lo que no depende de las mesas: la barra de mármol con su estantería de botellas y taburetes (piso 1), los muebles de la
 * configuración (la recepción) y las arañas con su brillo y, en calidad alta, una luz cálida por piso.
 *
 * @returns {Record<number, THREE.Group>} un grupo por piso, en coordenadas locales del piso (se agregan al grupo del piso)
 */
export function construirMobiliarioFijo(ctx) {
    const { salon, calidad, enX, enZ, materiales, texturas } = ctx;
    const ligera = calidad === 'ligera';
    const resultado = {};

    for (const numero of [1, 2]) {
        if (!salon.pisos[numero]) {
            continue;
        }
        const deco = salon.pisos[numero].decoracion;
        const grupo = new THREE.Group();

        if (deco.barra) {
            barra(grupo, deco.barra);
        }
        for (const m of deco.muebles ?? []) {
            grupo.add(malla(new THREE.BoxGeometry(m.ancho, 1.0, m.largo), materiales.maderaOscura, enX(m.x + m.ancho / 2), 0.5, enZ(m.z + m.largo / 2)));
            grupo.add(malla(new THREE.BoxGeometry(m.ancho + 0.1, 0.05, m.largo + 0.1), materiales.laton, enX(m.x + m.ancho / 2), 1.02, enZ(m.z + m.largo / 2)));
        }

        (deco.lamparas ?? []).forEach((lampara, i) => {
            grupo.add(arana(lampara));
            if (!ligera && i === 0) {
                // Una sola luz puntual por piso: las demás lámparas solo brillan (sprite). Más luces gastarían mucho en el celular.
                const luz = new THREE.PointLight(PALETA.arana, 6, 22, 1.3);
                luz.position.set(enX(lampara.x), lampara.alto - 0.5, enZ(lampara.z));
                grupo.add(luz);
            }
        });

        resultado[numero] = grupo;
    }

    /** La barra de mármol con su tapa de laton, taburetes de terciopelo y, pegada a la pared de atrás, la estantería de botellas. */
    function barra(grupo, b) {
        const cx = enX(b.x + b.ancho / 2);
        const cz = enZ(b.z + b.largo / 2);
        grupo.add(malla(new THREE.BoxGeometry(b.ancho, 1.1, b.largo), materiales.marmol, cx, 0.55, cz));
        grupo.add(malla(new THREE.BoxGeometry(b.ancho + 0.2, 0.05, b.largo + 0.15), materiales.laton, cx, 1.12, cz));
        grupo.add(malla(new THREE.BoxGeometry(b.ancho, 0.12, 0.06), materiales.laton, cx, 0.1, enZ(b.z + b.largo) + 0.02));

        const asientos = [];
        const bases = [];
        for (let i = 0; i < b.taburetes; i++) {
            const sx = enX(b.x + (b.ancho / b.taburetes) * (i + 0.5));
            const sz = enZ(b.z + b.largo) + 0.55;
            asientos.push(torno([[0, 0], [0.19, 0], [0.2, 0.03], [0.2, 0.07], [0.17, 0.09], [0, 0.09]], 18, sx, 0.72, sz));
            bases.push(cilindroEn(0.025, 0.025, 0.72, sx, 0.36, sz, 8), cilindroEn(0.16, 0.16, 0.03, sx, 0.02, sz, 18));
        }
        grupo.add(malla(fusionar(asientos), materiales.terciopelo));
        grupo.add(malla(fusionar(bases), materiales.laton));

        // La estantería: tres repisas de madera con botellas de colores, y una luz cálida detrás.
        const zPared = enZ(0) + GROSOR_PARED / 2;
        const repisas = ligera ? 2 : 3;
        const botellasPorRepisa = Math.max(6, Math.min(26, Math.floor(b.ancho / 0.32)));
        const colores = [0x1f3b2a, 0x6a3b12, 0xcfd8d4, 0x3a1520];
        const perfil = [[0, 0], [0.05, 0], [0.055, 0.01], [0.055, 0.2], [0.03, 0.25], [0.022, 0.3], [0.022, 0.34], [0, 0.34]];
        const botellas = new THREE.InstancedMesh(torno(perfil, ligera ? 6 : 10), materiales.estandar(0xffffff, { roughness: 0.2, metalness: 0.1 }), repisas * botellasPorRepisa);
        botellas.frustumCulled = false;

        grupo.add(malla(new THREE.PlaneGeometry(b.ancho, 2.6), materiales.basico(0xffb36b, { transparent: true, opacity: 0.5 }), cx, 2.55, zPared + 0.02));

        let azar = 5;
        const al = () => ((azar = (azar * 1664525 + 1013904223) >>> 0) / 4294967296);
        const color = new THREE.Color();
        let indice = 0;
        for (let r = 0; r < repisas; r++) {
            const altura = 1.6 + r * 0.8;
            grupo.add(malla(new THREE.BoxGeometry(b.ancho, 0.05, 0.32), materiales.maderaOscura, cx, altura, zPared + 0.16));
            for (let k = 0; k < botellasPorRepisa; k++) {
                botellas.setMatrixAt(indice, matriz(enX(b.x) + 0.3 + k * ((b.ancho - 0.6) / (botellasPorRepisa - 1)) + al() * 0.04, altura + 0.025, zPared + 0.15, 0));
                botellas.setColorAt(indice, color.setHex(colores[Math.floor(al() * colores.length)]));
                indice++;
            }
        }
        botellas.instanceMatrix.needsUpdate = true;
        botellas.instanceColor.needsUpdate = true;
        grupo.add(botellas);
    }

    /** Una araña: varilla de laton, dos aros con bombillas cálidas y un brillo. Su luz puntual la pone quien la necesite. */
    function arana(lampara) {
        const grupo = new THREE.Group();
        grupo.position.set(enX(lampara.x), lampara.alto, enZ(lampara.z));

        const laton = [cilindroEn(0.012, 0.012, lampara.varilla, 0, lampara.varilla / 2, 0, 6)];
        const bombillas = [];
        [[0.85, 9], [0.5, 6]].forEach(([radio, cantidad], i) => {
            const aro = new THREE.TorusGeometry(radio, 0.028, 8, 40);
            aro.rotateX(Math.PI / 2);
            aro.translate(0, i * 0.22, 0);
            laton.push(aro);
            for (let k = 0; k < cantidad; k++) {
                const a = (k * Math.PI * 2) / cantidad;
                const bombilla = new THREE.SphereGeometry(0.065, 8, 6);
                bombilla.translate(Math.cos(a) * radio, i * 0.22 + 0.07, Math.sin(a) * radio);
                bombillas.push(bombilla);
            }
        });
        grupo.add(malla(fusionar(laton), materiales.laton), malla(fusionar(bombillas), materiales.luz));

        if (!ligera) {
            const brillo = new THREE.Sprite(new THREE.SpriteMaterial({ map: texturas.brillo, color: PALETA.brillo, blending: THREE.AdditiveBlending, transparent: true, depthWrite: false, opacity: 0.5 }));
            brillo.position.y = 0.1;
            brillo.scale.set(3, 3, 1);
            brillo.renderOrder = 3;
            grupo.add(brillo);
        }
        return grupo;
    }

    return resultado;
}

// ---------------------------------------------------------------------------------------------------------------------
// Las mesas
// ---------------------------------------------------------------------------------------------------------------------

/**
 * Los materiales de los anillos y rellenos, uno por estilo (y por «con el mouse encima»): se comparten entre todas las mesas, así
 * cambiar el estado de una mesa es cambiar el material que usa, sin crear nada.
 */
export function crearPoolDeEstados() {
    const pool = new Map();
    const propios = [];
    const nuevo = (color, opacidad) => {
        const material = new THREE.MeshBasicMaterial({ color, transparent: true, opacity: opacidad, depthWrite: false });
        propios.push(material);
        return material;
    };

    for (const [estilo, estado] of Object.entries(ESTADOS)) {
        pool.set(`anillo:${estilo}:0`, nuevo(estado.anillo, 0.7));
        pool.set(`anillo:${estilo}:1`, nuevo(estado.anillo, 0.95));
        pool.set(`relleno:${estilo}:0`, nuevo(estado.anillo, OPACIDAD_RELLENO[estilo]));
        pool.set(`relleno:${estilo}:1`, nuevo(estado.anillo, Math.min(1, OPACIDAD_RELLENO[estilo] + 0.12)));
    }
    pool.set('anillo-exterior', nuevo(ESTADOS.elegida.anillo2, 0.9));

    return {
        material: (clave) => pool.get(clave),
        liberar() {
            propios.forEach((m) => m.dispose());
            propios.length = 0;
            pool.clear();
        },
    };
}

/** Un identificador del conjunto de mesas: si no cambia entre dos consultas, las mesas no se reconstruyen. */
export function huellaDeMesas(mesas) {
    return JSON.stringify(mesas.map((m) => [m.id, m.numero, m.piso, m.forma, m.capacidad, Number(m.pos_x), Number(m.pos_z)]));
}

/**
 * Construye las mesas de todos los pisos: lo estático (mantel, vela, florero, sillas, platos, copas) fusionado por piso, y por cada
 * mesa un anillo, un relleno, un número y una zona de toque invisible.
 *
 * @returns {{ grupos: Record<number, THREE.Group>, vistas: Map<number, object>, liberar(): void }}
 *   `vistas` guarda por mesa: `{ id, piso, anillo, anilloPunteado, anilloExterior, relleno, insignia, zonaDeToque, materialesDeInsignia }`
 */
export function construirMesas(ctx, mesas, pool) {
    const { salon, calidad, enX, enZ, materiales, texturas } = ctx;
    const ligera = calidad === 'ligera';
    const grupos = {};
    const vistas = new Map();
    const propios = []; // lo que se crea aquí y hay que soltar al reconstruir

    const geometriaAnillo = new THREE.RingGeometry(0.94, 1, 64);
    const geometriaRelleno = new THREE.CircleGeometry(0.94, 64);
    const geometriaPunteada = fusionar(Array.from({ length: 24 }, (_, i) => new THREE.RingGeometry(0.92, 1.02, 3, 1, (i * Math.PI * 2) / 24, (Math.PI * 2) / 24 * 0.55)));
    const geometriaAnilloExterior = new THREE.RingGeometry(1.12, 1.18, 64);
    propios.push(geometriaAnillo, geometriaRelleno, geometriaPunteada, geometriaAnilloExterior);

    // Las sillas, platos y copas son iguales en todas las mesas: una geometría y muchas instancias.
    const silla = fusionar([cajaEn(0.5, 0.08, 0.5, 0, 0.46, 0), cajaEn(0.5, 0.5, 0.07, 0, 0.78, -0.235)]);
    const patas = fusionar([[-1, -1], [1, -1], [-1, 1], [1, 1]].map(([a, b]) => cilindroEn(0.022, 0.022, 0.43, a * 0.21, 0.215, b * 0.21, 6)));
    const plato = cilindroEn(0.16, 0.14, 0.016, 0, 0.813, 0, ligera ? 10 : 20);
    const copa = cilindroEn(0.03, 0.025, 0.13, 0, 0.87, 0, 8);
    propios.push(silla, patas, plato, copa);

    for (const numero of [1, 2]) {
        if (!salon.pisos[numero]) {
            continue;
        }
        const delPiso = mesas.filter((m) => m.piso === numero);
        const grupo = new THREE.Group();
        grupos[numero] = grupo;

        const piezas = { sombra: [], mantel: [], faldon: [], camino: [], vela: [], llama: [], florero: [], flor: [], hoja: [] };
        const matrices = { sillas: [], platos: [], copas: [] };
        const segmentos = ligera ? 24 : 40;

        for (const mesa of delPiso) {
            const forma = mesa.forma ?? 'redonda';
            const lado = ladoDe(salon, mesa.capacidad);
            const { largo, fondo } = medidasTablero(salon, forma, lado);
            const redonda = forma !== 'rectangular';
            const x = enX(mesa.pos_x);
            const z = enZ(mesa.pos_z);
            const mitadX = redonda ? lado / 2 : largo / 2;
            const mitadZ = redonda ? lado / 2 : fondo / 2;

            // Sombra suave en el suelo.
            const sombra = new THREE.PlaneGeometry((mitadX + 1.3) * 2, (mitadZ + 1.3) * 2);
            sombra.rotateX(-Math.PI / 2);
            sombra.translate(x, 0.015, z);
            piezas.sombra.push(sombra);

            // Mantel y faldón.
            if (redonda) {
                const tapa = new THREE.CylinderGeometry(lado / 2, lado / 2, 0.05, segmentos);
                tapa.translate(x, 0.78, z);
                const faldon = new THREE.CylinderGeometry((lado / 2) * 0.97, (lado / 2) * 1.03, 0.76, segmentos, 1, true);
                faldon.translate(x, 0.38, z);
                piezas.mantel.push(tapa);
                piezas.faldon.push(faldon);
            } else {
                piezas.mantel.push(cajaEn(largo, 0.05, fondo, x, 0.78, z));
                piezas.faldon.push(cajaEn(largo * 0.98, 0.76, fondo * 0.98, x, 0.38, z));
                piezas.camino.push(cajaEn(largo * 0.92, 0.004, 0.28, x, 0.807, z));
            }

            // Velas (una en las redondas, tres en las largas) y un florero junto a la primera.
            const velas = redonda ? [[0, 0]] : [[-largo * 0.3, 0], [0, 0], [largo * 0.3, 0]];
            velas.forEach(([dx, dz], i) => {
                piezas.vela.push(cilindroEn(0.04, 0.04, 0.14, x + dx, 0.875, z + dz, 10));
                const llama = new THREE.SphereGeometry(0.022, 8, 6);
                llama.translate(x + dx, 0.965, z + dz);
                piezas.llama.push(llama);

                if (!ligera) {
                    const brillo = new THREE.Sprite(new THREE.SpriteMaterial({ map: texturas.brillo, color: PALETA.brillo, blending: THREE.AdditiveBlending, transparent: true, depthWrite: false, opacity: 0.85 }));
                    brillo.position.set(x + dx, 0.97, z + dz);
                    brillo.scale.set(0.55, 0.55, 1);
                    brillo.renderOrder = 3;
                    grupo.add(brillo);
                }

                if (i === 0) {
                    const vx = x + dx + 0.17;
                    const vz = z + dz + 0.1;
                    piezas.florero.push(cilindroEn(0.045, 0.06, 0.11, vx, 0.86, vz, 10));
                    [[0, 0.05], [0.06, 0], [-0.05, 0.02]].forEach(([ox, oy], k) => {
                        const bola = new THREE.SphereGeometry(0.05, 8, 6);
                        bola.translate(vx + ox, 0.95 + oy, vz + ox * 0.4);
                        (k === 1 ? piezas.hoja : piezas.flor).push(bola);
                    });
                }
            });

            // Sillas (una por persona que admite), con su plato y su copa.
            for (const s of sillasDe(salon, forma, Number(mesa.pos_x), Number(mesa.pos_z), mesa.capacidad, lado)) {
                const giro = (-s.angulo * Math.PI) / 180;
                const sx = enX(s.x);
                const sz = enZ(s.z);
                matrices.sillas.push(matriz(sx, 0, sz, giro));
                const fx = Math.sin(giro);
                const fz = Math.cos(giro);
                const px = sx + fx * 0.74;
                const pz = sz + fz * 0.74;
                matrices.platos.push(matriz(px, 0, pz, 0));
                matrices.copas.push(matriz(px + Math.cos(giro) * 0.2 - fx * 0.03, 0, pz - Math.sin(giro) * 0.2 - fz * 0.03, 0));
            }

            // Anillos, relleno, número y zona de toque.
            const anillo = new THREE.Mesh(geometriaAnillo, pool.material('anillo:libre:0'));
            const anilloPunteado = new THREE.Mesh(geometriaPunteada, pool.material('anillo:apartada:0'));
            const anilloExterior = new THREE.Mesh(geometriaAnilloExterior, pool.material('anillo-exterior'));
            const relleno = new THREE.Mesh(geometriaRelleno, pool.material('relleno:libre:0'));
            for (const [pieza, y] of [[anillo, 0.03], [anilloPunteado, 0.03], [anilloExterior, 0.03], [relleno, 0.025]]) {
                pieza.rotation.x = -Math.PI / 2;
                pieza.position.set(x, y, z);
                pieza.scale.set(mitadX + 1.05, mitadZ + 1.05, 1);
                pieza.renderOrder = 2;
                grupo.add(pieza);
            }

            const insignia = new THREE.Sprite(new THREE.SpriteMaterial({ map: texturas.insignia(mesa.numero, 'libre'), transparent: true, depthWrite: false }));
            insignia.position.set(x, 1.9, z);
            insignia.scale.set(0.85, 0.85, 1);
            insignia.renderOrder = 10;
            grupo.add(insignia);

            const zonaDeToque = redonda
                ? new THREE.Mesh(new THREE.CylinderGeometry(mitadX + 0.9, mitadX + 0.9, 1.7, 16), materiales.zonaDeToque)
                : new THREE.Mesh(new THREE.BoxGeometry(largo + 1.8, 1.7, fondo + 1.8), materiales.zonaDeToque);
            zonaDeToque.position.set(x, 0.85, z);
            zonaDeToque.userData.mesaId = mesa.id;
            grupo.add(zonaDeToque);

            vistas.set(mesa.id, { id: mesa.id, piso: numero, anillo, anilloPunteado, anilloExterior, relleno, insignia, zonaDeToque, materialesDeInsignia: new Map() });
        }

        // Lo estático de este piso, fusionado por material.
        const fusionada = (lista, material, orden) => {
            const geometria = fusionar(lista);
            if (geometria) {
                const objeto = malla(geometria, material);
                if (orden) {
                    objeto.renderOrder = orden;
                }
                grupo.add(objeto);
            }
        };
        fusionada(piezas.sombra, materiales.sombra, 2);
        fusionada(piezas.mantel, materiales.mantel);
        fusionada(piezas.faldon, materiales.manteloLado);
        fusionada(piezas.camino, materiales.camino);
        fusionada(piezas.vela, materiales.vela);
        fusionada(piezas.llama, materiales.llama);
        fusionada(piezas.florero, materiales.laton);
        fusionada(piezas.flor, materiales.flor);
        fusionada(piezas.hoja, materiales.hoja);
        if (matrices.sillas.length) {
            grupo.add(instanciar(silla, materiales.terciopelo, matrices.sillas));
            grupo.add(instanciar(patas, materiales.laton, matrices.sillas));
            grupo.add(instanciar(plato, materiales.plato, matrices.platos));
            grupo.add(instanciar(copa, materiales.vidrio, matrices.copas));
        }
    }

    return {
        grupos,
        vistas,
        liberar() {
            for (const grupo of Object.values(grupos)) {
                grupo.traverse((objeto) => {
                    objeto.geometry?.dispose();
                    objeto.dispose?.();
                    if (objeto.isSprite) {
                        objeto.material.dispose();
                    }
                });
                grupo.removeFromParent();
            }
            propios.forEach((g) => g.dispose());
            for (const vista of vistas.values()) {
                vista.materialesDeInsignia.forEach((m) => m.dispose());
            }
            vistas.clear();
        },

        /** Los números se dibujan con la letra del sitio: al terminar de cargar, se rehacen (sus texturas ya no valen). */
        reiniciarInsignias() {
            for (const vista of vistas.values()) {
                vista.materialesDeInsignia.forEach((m) => m.dispose());
                vista.materialesDeInsignia.clear();
            }
        },
    };
}

/**
 * Pone a cada mesa el aspecto de su estado: color del anillo y del relleno (solo cambia qué material usan), anillo punteado para
 * «apartada», doble anillo para la elegida y el número con su distintivo. No crea ni destruye objetos: es lo único que se llama con
 * cada consulta de 10 s.
 *
 * @param {Map<number, object>} vistas lo que devolvió `construirMesas`
 * @param {object[]} mesas las mesas con su estado actual
 * @param {{ seleccionada: number|null, hover: number|null, pisosInteractivos: number[], texturas: object, pool: object }} opciones
 */
export function aplicarEstados(vistas, mesas, { seleccionada, hover, pisosInteractivos, texturas, pool }) {
    for (const mesa of mesas) {
        const vista = vistas.get(mesa.id);
        if (!vista) {
            continue;
        }
        const estilo = estiloDeMesa(mesa, seleccionada);
        const encima = hover === mesa.id ? 1 : 0;
        const punteado = estilo === 'apartada';

        vista.anillo.visible = !punteado && estilo !== 'no_cabe';
        vista.anilloPunteado.visible = punteado;
        vista.anilloExterior.visible = estilo === 'elegida';
        vista.anillo.material = pool.material(`anillo:${estilo}:${encima}`);
        vista.anilloPunteado.material = pool.material(`anillo:${estilo}:${encima}`);
        vista.relleno.material = pool.material(`relleno:${estilo}:${encima}`);

        // El número: la textura depende del estilo; el material, de si debe verse siempre encima (el del piso que se está mirando) o
        // detrás de lo que lo tape. Los números del piso de abajo no deben atravesar la losa: ni cuando el piso 2 es el único a la vista
        // (no interactivo), ni con «Ambos pisos», donde el mezzanine tapa parte del piso 1.
        const interactiva = pisosInteractivos.includes(vista.piso);
        const siempreEncima = interactiva && !(vista.piso === 1 && pisosInteractivos.length > 1);
        const clave = `${estilo}:${siempreEncima ? 1 : 0}`;
        if (!vista.materialesDeInsignia.has(clave)) {
            vista.materialesDeInsignia.set(clave, new THREE.SpriteMaterial({ map: texturas.insignia(mesa.numero, estilo), transparent: true, depthTest: !siempreEncima, depthWrite: false }));
        }
        vista.insignia.material = vista.materialesDeInsignia.get(clave);
        const escala = encima ? 1.1 : estilo === 'elegida' ? 0.95 : 0.85;
        vista.insignia.scale.set(escala, escala, 1);
    }
}

/** Las zonas de toque de las mesas de los pisos que se están mirando (lo único que responde al toque). */
export function zonasDeToque(vistas, pisos) {
    return [...vistas.values()].filter((v) => pisos.includes(v.piso)).map((v) => v.zonaDeToque);
}
