/*
 * Lo que comparten los módulos del mapa 3D: las conversiones de metros del plano a metros de la escena, los materiales y
 * geometrías que se reutilizan, las texturas de los letreros y la forma de liberarlo todo. Una sola función crea el contexto
 * y otra lo libera: así `destroy()` no deja nada vivo.
 */

import * as THREE from 'three';
import { ESTILOS } from './paleta.js';

export function crearContexto({ container, salon }) {
    const ancho = Number(salon.ancho);
    const fondo = Number(salon.fondo);
    const entrepiso = Number(salon.altura_entrepiso ?? 3.2);
    const alturaDe = (piso) => (piso === 2 ? entrepiso : 0);
    const enX = (x) => Number(x) - ancho / 2;
    const enZ = (z) => Number(z) - fondo / 2;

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

    /** Vuelve a pintar lo que depende del tema: colores de los materiales y letreros. */
    function repintar() {
        for (const mat of materiales.values()) {
            mat.color.set(colorDe(mat.userData.nombreColor));
        }
        // Los letreros llevan los colores pintados en su imagen: se rehacen.
        for (const textura of texturas.values()) {
            textura.dispose();
        }
        texturas.clear();
        rotulos.forEach(pintarRotulo);
    }

    /** Libera lo que el contexto creó (geometrías, materiales, texturas y el elemento de muestra). */
    function liberar() {
        for (const g of geometrias.values()) g.dispose();
        for (const m of materiales.values()) m.dispose();
        for (const t of texturas.values()) t.dispose();
        muestra.remove();
    }

    return { salon, ancho, fondo, entrepiso, alturaDe, enX, enZ, colorDe, material, geometria, caja, letrero, letreroDeTexto, insigniaDe, repintar, liberar };
}
