/*
 * Las mesas: tablero, pata, sillas y el número flotante con el distintivo de su estado. Las medidas de mesas y sillas salen de
 * geometria-mesa.js (las mismas que usa el plano 2D).
 */

import * as THREE from 'three';
import { ladoDe, medidasTablero, sillasDe } from '../geometria-mesa.js';
import { ESTILOS, ALTURA_MESA, ALTURA_SILLA } from './paleta.js';

/** Dibuja una mesa. Los tableros y números de un piso interactivo se agregan a `tocables` (lo único que responde al clic). */
export function dibujarMesa(ctx, mesa, { interactiva, seleccionada, tocables }) {
const { salon, enX, enZ, material, geometria, insigniaDe } = ctx;
    const grupo = new THREE.Group();
    const forma = mesa.forma ?? 'redonda';
    const lado = ladoDe(salon, mesa.capacidad);
    const { largo, fondo: fondoMesa } = medidasTablero(salon, forma, lado);
    const x = Number(mesa.pos_x);
    const z = Number(mesa.pos_z);
    const elegida = mesa.id === seleccionada;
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
