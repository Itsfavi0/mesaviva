/*
 * El edificio: suelos, paredes con ventanas y puerta, muebles, escalera, baranda y letreros del salón. Todo sale de
 * config/salon.php (`ctx.salon`). Cada piso es un grupo con su suelo, sus paredes bajas y sus muebles; las mesas se
 * agregan aparte (mobiliario.js y map3d.js).
 */

import * as THREE from 'three';
import { ALTURA_PARED_BAJA, ALTURA_ANTEPECHO, GROSOR_PARED, GROSOR_LOSA } from './paleta.js';

/** @returns {{ pisos: Record<number, { grupo: THREE.Group, paredBaja: THREE.Group, mesas: THREE.Group }>, paredAlta: THREE.Group }} */
export function construirEdificio(ctx) {
    const { salon, ancho, fondo, entrepiso, alturaDe, enX, enZ, material, materiales, geometria, caja, letreroDeTexto } = ctx;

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
                    // La pared de Casa Alba: verde con molduras de latón (la textura se repite cada 4 m de largo).
                    grupo.add(caja(x, z, anchoTramo, largoTramo, alto, y, materiales.pared(Math.max(anchoTramo, largoTramo), alto)));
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
            materiales.madera(1 / 8, 1 / 8), // el UV de la extrusión está en metros: un tablero de 8 m por vuelta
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
        pisos[numero] = { grupo, paredBaja, mesas };
    }

    // Con el piso 2 a la vista, el piso 1 muestra sus paredes enteras (hasta la losa): el edificio se ve completo
    // y por el hueco de la baranda se sigue viendo el salón principal.
    const paredAlta = paredes(1, entrepiso);
    pisos[1].grupo.add(paredAlta, escalera());

    return { pisos, paredAlta };
}
