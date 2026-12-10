/*
 * Lo que comparten los módulos del mapa 3D: las conversiones de metros del plano a metros de la escena, los materiales y
 * geometrías que se reutilizan, las texturas de los letreros y la forma de liberarlo todo. Una sola función crea el contexto
 * y otra lo libera: así `destroy()` no deja nada vivo.
 */

import * as THREE from 'three';
import { crearMateriales } from './materiales.js';
import { PALETA } from './paleta.js';
import { crearTexturas } from './texturas.js';

export function crearContexto({ container, salon, calidad = 'alta' }) {
    const ancho = Number(salon.ancho);
    const fondo = Number(salon.fondo);
    const entrepiso = Number(salon.altura_entrepiso ?? 3.2);
    const alturaDe = (piso) => (piso === 2 ? entrepiso : 0);
    const enX = (x) => Number(x) - ancho / 2;
    const enZ = (z) => Number(z) - fondo / 2;

    // La escena nocturna: texturas procedurales y materiales compartidos (ver texturas.js y materiales.js).
    const texturas = crearTexturas(calidad);
    const materiales = crearMateriales(texturas, calidad);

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
    const materialesDeTema = new Map();
    function material(nombre, extra = {}) {
        const clave = nombre + JSON.stringify(extra);
        if (!materialesDeTema.has(clave)) {
            const nuevo = new THREE.MeshStandardMaterial({ roughness: 0.85, metalness: 0, ...extra });
            nuevo.userData.nombreColor = nombre;
            nuevo.color.set(colorDe(nombre));
            materialesDeTema.set(clave, nuevo);
        }
        return materialesDeTema.get(clave);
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
    const letreros = new Map();
    function letrero(clave, dibujar, anchoPx, altoPx) {
        if (!letreros.has(clave)) {
            const lienzo = document.createElement('canvas');
            lienzo.width = anchoPx;
            lienzo.height = altoPx;
            dibujar(lienzo.getContext('2d'));
            const textura = new THREE.CanvasTexture(lienzo);
            textura.anisotropy = 4;
            letreros.set(clave, textura);
        }
        return letreros.get(clave);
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
        const tinta = '#f2e8d5';
        const contorno = '#120b0d';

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

    /** El número de una mesa en un círculo con el distintivo de su estado (ver texturas.js). */
    function insigniaDe(numero, nombreEstilo) {
        return texturas.insignia(numero, nombreEstilo);
    }

    /** Vuelve a pintar lo que depende del tema: colores de los materiales y letreros. */
    function repintar() {
        for (const mat of materialesDeTema.values()) {
            mat.color.set(colorDe(mat.userData.nombreColor));
        }
        // Los letreros llevan los colores pintados en su imagen: se rehacen.
        for (const textura of letreros.values()) {
            textura.dispose();
        }
        letreros.clear();
        texturas.invalidarInsignias();
        rotulos.forEach(pintarRotulo);
    }

    /** Libera lo que el contexto creó (geometrías, materiales, texturas y el elemento de muestra). */
    function liberar() {
        for (const g of geometrias.values()) g.dispose();
        for (const m of materialesDeTema.values()) m.dispose();
        for (const t of letreros.values()) t.dispose();
        texturas.liberar();
        materiales.liberar();
        muestra.remove();
    }

    return { salon, calidad, ancho, fondo, entrepiso, alturaDe, enX, enZ, colorDe, material, geometria, caja, letrero, letreroDeTexto, insigniaDe, texturas, materiales, repintar, liberar };
}
