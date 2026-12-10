/*
 * Los materiales de la escena nocturna, creados una vez y compartidos. Portados de `M` del prototipo «Casa Alba».
 * Las funciones `madera` y `pared` crean un material con la textura repetida las veces que pida la superficie.
 */

import * as THREE from 'three';
import { PALETA } from './paleta.js';

/**
 * @param {ReturnType<import('./texturas.js').crearTexturas>} texturas
 * @param {'alta'|'ligera'} calidad
 */
export function crearMateriales(texturas, calidad = 'alta') {
    const propios = [];
    const registrar = (material) => {
        propios.push(material);
        return material;
    };
    const estandar = (color, extra = {}) => registrar(new THREE.MeshStandardMaterial({ color, roughness: 0.8, metalness: 0, ...extra }));
    const basico = (color, extra = {}) => registrar(new THREE.MeshBasicMaterial({ color, ...extra }));

    const fijos = {
        mantel: estandar(PALETA.mantel, { roughness: 0.95 }),
        manteloLado: estandar(PALETA.manteloSombra, { roughness: 0.95, side: THREE.DoubleSide }),
        laton: estandar(PALETA.laton, { metalness: 0.5, roughness: 0.4, emissive: new THREE.Color(0x2b200a) }),
        terciopelo: estandar(PALETA.terciopelo, { roughness: 0.9 }),
        maderaOscura: estandar(PALETA.maderaOscura, { roughness: 0.6 }),
        plato: estandar(PALETA.plato, { roughness: 0.25 }),
        vidrio: estandar(PALETA.cristal, { roughness: 0.1, transparent: true, opacity: 0.5 }),
        vela: estandar(PALETA.vela, { roughness: 0.6 }),
        llama: basico(PALETA.llama),
        flor: estandar(PALETA.flor),
        hoja: estandar(PALETA.hoja, { roughness: 0.85 }),
        hoja2: estandar(PALETA.hoja2, { roughness: 0.85 }),
        marmol: estandar(PALETA.marmol, { roughness: 0.3, metalness: 0.1 }),
        camino: estandar(PALETA.terciopelo, { roughness: 0.9 }),
        panel: estandar(PALETA.panel, { roughness: 0.1, transparent: true, opacity: 0.18, side: THREE.DoubleSide, depthWrite: false }),
        luz: basico(PALETA.luzCalida),
        contrahuella: estandar(PALETA.contrahuella, { roughness: 0.7 }),
        techo: estandar(PALETA.techo),
        losa: estandar(PALETA.losa, { roughness: 0.9 }),
        sombra: registrar(new THREE.MeshBasicMaterial({ map: texturas.sombra, transparent: true, depthWrite: false })),
        zonaDeToque: registrar(new THREE.MeshBasicMaterial({ visible: false })),
    };

    // Las paredes con la misma medida comparten material (y la misma textura repetida).
    const paredes = new Map();

    return {
        ...fijos,

        /** El suelo o los peldaños de madera: la veta se repite `rx` × `ry` veces. */
        madera(rx, ry, rugosidad = 0.5) {
            return estandar(0xffffff, { map: texturas.repetida(texturas.madera, rx, ry), roughness: rugosidad });
        },

        /** Una pared de `ancho` × `alto` metros: el panel se repite cada 4 m a lo ancho y cada 5,4 m a lo alto. */
        pared(ancho, alto) {
            const rx = ancho / 4;
            const ry = alto / 5.4;
            const clave = `${rx.toFixed(2)}|${ry.toFixed(2)}`;
            if (!paredes.has(clave)) {
                paredes.set(clave, estandar(0xffffff, { map: texturas.repetida(texturas.pared, rx, ry), roughness: 0.9 }));
            }
            return paredes.get(clave);
        },

        /** Un material de color suelto (por ejemplo, el de las bombillas o el cartel de una ventana). */
        estandar,
        basico,

        liberar() {
            for (const material of propios) {
                material.dispose();
            }
            propios.length = 0;
            paredes.clear();
        },
    };
}
