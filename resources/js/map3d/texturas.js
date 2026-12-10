/*
 * Las texturas de la escena, todas dibujadas en un canvas (no hay imágenes que descargar): madera con veta, pared verde con
 * molduras, brillo de las lámparas, sombra suave bajo las mesas, la ciudad de noche de los ventanales, los cuadros y el número
 * de cada mesa. Portadas del prototipo «Casa Alba» (woodDraw, wallDraw, nightTex, artTex, badgeTex).
 *
 * La escena usa la tubería de color «de antes» (sin gestión de color, salida lineal), la del prototipo: por eso las texturas
 * no llevan espacio de color. Ver `createMap3D`.
 */

import * as THREE from 'three';
import { ESTADOS } from './paleta.js';

/** Un generador de números al azar con semilla: las texturas salen siempre iguales. */
function azar(semilla) {
    return function () {
        semilla |= 0;
        semilla = (semilla + 0x6d2b79f5) | 0;
        let t = Math.imul(semilla ^ (semilla >>> 15), 1 | semilla);
        t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

/**
 * Dibuja una textura en un canvas de `ancho` × `alto`. Con `logico` el dibujo se hace siempre en una cuadrícula de
 * `logico` × `logico` y se escala: así la versión ligera (más chica) se ve igual, solo con menos píxeles.
 */
function lienzo(ancho, alto, dibujar, repetir = true, logico = null) {
    const canvas = document.createElement('canvas');
    canvas.width = ancho;
    canvas.height = alto;
    const g = canvas.getContext('2d');
    if (logico) {
        g.scale(ancho / logico, alto / logico);
        dibujar(g, logico, logico);
    } else {
        dibujar(g, ancho, alto);
    }
    const textura = new THREE.CanvasTexture(canvas);
    textura.anisotropy = 4;
    if (repetir) {
        textura.wrapS = textura.wrapT = THREE.RepeatWrapping;
    }
    return textura;
}

/** Tablones de madera oscura con veta, nudos y juntas. */
function dibujarMadera(g, w, h) {
    const R = azar(7);
    const filas = 14;
    const alto = h / filas;
    for (let i = 0; i < filas; i++) {
        let x = -R() * 320;
        while (x < w) {
            const largo = 300 + R() * 420;
            const tono = 17 + R() * 9;
            const sat = 32 + R() * 16;
            const luz = 13 + R() * 9;
            const degradado = g.createLinearGradient(x, 0, x + largo, 0);
            degradado.addColorStop(0, `hsl(${tono},${sat}%,${luz}%)`);
            degradado.addColorStop(1, `hsl(${tono + 3},${sat}%,${luz + 3.5}%)`);
            g.fillStyle = degradado;
            g.fillRect(x, i * alto, largo, alto - 2);
            for (let k = 0; k < 30; k++) {
                const y = i * alto + R() * alto;
                const a = 0.03 + R() * 0.11;
                const oscura = R() > 0.35;
                g.strokeStyle = oscura ? `rgba(0,0,0,${a})` : `rgba(255,214,170,${a * 0.45})`;
                g.lineWidth = 0.6 + R() * 1.2;
                g.beginPath();
                g.moveTo(x, y);
                g.bezierCurveTo(x + largo * 0.3, y + R() * 5 - 2.5, x + largo * 0.65, y + R() * 5 - 2.5, x + largo, y + R() * 3 - 1.5);
                g.stroke();
            }
            if (R() < 0.22) {
                const kx = x + largo * (0.2 + R() * 0.6);
                const ky = i * alto + alto * 0.5;
                const nudo = g.createRadialGradient(kx, ky, 0, kx, ky, alto * 0.38);
                nudo.addColorStop(0, 'rgba(10,4,2,.55)');
                nudo.addColorStop(1, 'rgba(0,0,0,0)');
                g.fillStyle = nudo;
                g.beginPath();
                g.ellipse(kx, ky, alto * 0.42, alto * 0.26, 0, 0, 7);
                g.fill();
            }
            g.fillStyle = 'rgba(0,0,0,.55)';
            g.fillRect(x + largo - 1.5, i * alto, 2.5, alto);
            x += largo;
        }
        g.fillStyle = 'rgba(0,0,0,.5)';
        g.fillRect(0, i * alto + alto - 2.5, w, 2.5);
    }
}

/** Pared verde oscura con dos paneles de moldura de latón, zócalo de madera y cenefa. */
function dibujarPared(g, w, h) {
    const R = azar(11);
    const fondo = g.createLinearGradient(0, 0, 0, h);
    fondo.addColorStop(0, '#1f362c');
    fondo.addColorStop(0.7, '#16271f');
    fondo.addColorStop(1, '#12211b');
    g.fillStyle = fondo;
    g.fillRect(0, 0, w, h);
    for (let i = 0; i < 14000; i++) {
        const v = R();
        g.fillStyle = v > 0.5 ? `rgba(255,255,255,${R() * 0.035})` : `rgba(0,0,0,${R() * 0.06})`;
        g.fillRect(R() * w, R() * h, 2, 2);
    }
    for (let i = 0; i < 2; i++) {
        const px = i * 512 + 44;
        g.fillStyle = 'rgba(255,255,255,.03)';
        g.fillRect(px, 76, 424, 620);
        g.strokeStyle = 'rgba(201,164,92,.6)';
        g.lineWidth = 3;
        g.strokeRect(px, 76, 424, 620);
        g.strokeStyle = 'rgba(201,164,92,.28)';
        g.lineWidth = 2;
        g.strokeRect(px + 16, 92, 392, 588);
    }
    g.fillStyle = '#241612';
    g.fillRect(0, 750, w, h - 750);
    for (let i = 0; i < 16; i++) {
        g.fillStyle = 'rgba(0,0,0,.4)';
        g.fillRect(i * 64 + 3, 750, 5, h - 750);
    }
    g.fillStyle = '#c9a45c';
    g.fillRect(0, 742, w, 12);
    g.fillStyle = '#1a0f0c';
    g.fillRect(0, 990, w, 34);
}

function dibujarBrillo(g) {
    const d = g.createRadialGradient(64, 64, 0, 64, 64, 64);
    d.addColorStop(0, 'rgba(255,232,185,1)');
    d.addColorStop(0.25, 'rgba(255,192,112,.45)');
    d.addColorStop(1, 'rgba(255,170,90,0)');
    g.fillStyle = d;
    g.fillRect(0, 0, 128, 128);
}

function dibujarSombra(g) {
    const d = g.createRadialGradient(64, 64, 10, 64, 64, 64);
    d.addColorStop(0, 'rgba(0,0,0,.6)');
    d.addColorStop(0.6, 'rgba(0,0,0,.28)');
    d.addColorStop(1, 'rgba(0,0,0,0)');
    g.fillStyle = d;
    g.fillRect(0, 0, 128, 128);
}

/** La ciudad de noche que se ve por un ventanal: cielo, estrellas y edificios con ventanitas encendidas. */
function dibujarCiudad(semilla) {
    return (g, w, h) => {
        const R = azar(semilla);
        const cielo = g.createLinearGradient(0, 0, 0, h);
        cielo.addColorStop(0, '#070b1f');
        cielo.addColorStop(0.6, '#1a2a4d');
        cielo.addColorStop(1, '#4a3a4a');
        g.fillStyle = cielo;
        g.fillRect(0, 0, w, h);
        for (let i = 0; i < 40; i++) {
            g.fillStyle = `rgba(255,255,255,${0.2 + R() * 0.6})`;
            g.fillRect(R() * w, R() * h * 0.5, 1.5, 1.5);
        }
        let x = 0;
        while (x < w) {
            const bw = 18 + R() * 30;
            const bh = 60 + R() * 120;
            g.fillStyle = '#0a0a14';
            g.fillRect(x, h - bh, bw, bh);
            for (let k = 0; k < 14; k++) {
                if (R() > 0.45) {
                    g.fillStyle = 'rgba(255,196,110,.85)';
                    g.fillRect(x + 3 + R() * (bw - 8), h - bh + 6 + R() * (bh - 10), 3, 3);
                }
            }
            x += bw + 2;
        }
    };
}

/** Un cuadro abstracto: bandas de color sobre fondo oscuro. */
function dibujarCuadro(semilla) {
    return (g, w, h) => {
        const R = azar(semilla);
        const colores = ['#6b1d2e', '#c9a45c', '#1d3229', '#e6d6b6', '#3a2a4a', '#b5563a'];
        g.fillStyle = '#14100f';
        g.fillRect(0, 0, w, h);
        let y = 18;
        for (let i = 0; i < 3; i++) {
            const alto = (h - 36) / 3 - 8;
            g.fillStyle = colores[Math.floor(R() * colores.length)];
            g.fillRect(18 + R() * 14, y, w - 36 - R() * 30, alto);
            y += alto + 8;
        }
    };
}

/** El número de una mesa en un círculo con el distintivo de su estado (anillo sólido, punteado, relleno, ninguno o doble). */
function dibujarInsignia(numero, estado) {
    return (c) => {
        const centro = 64;
        c.beginPath();
        c.arc(centro, centro, 52, 0, Math.PI * 2);
        c.fillStyle = estado.relleno;
        c.globalAlpha = estado === ESTADOS.no_cabe ? 0.85 : 1;
        c.fill();
        c.globalAlpha = 1;
        if (estado.borde !== 'ninguno') {
            c.lineWidth = 10;
            c.strokeStyle = estado.anillo;
            c.setLineDash(estado.borde === 'punteado' ? [14, 10] : []);
            c.stroke();
            c.setLineDash([]);
        }
        if (estado.borde === 'doble') {
            c.beginPath();
            c.arc(centro, centro, 61, 0, Math.PI * 2);
            c.lineWidth = 5;
            c.strokeStyle = estado.anillo2;
            c.stroke();
        }
        c.fillStyle = estado.texto;
        c.font = '600 60px Jost Variable, Jost, sans-serif';
        c.textAlign = 'center';
        c.textBaseline = 'middle';
        c.fillText(String(numero), centro, centro + 3);
    };
}

/**
 * Crea las texturas de la escena. En calidad `ligera` la madera y la pared se dibujan a la mitad de tamaño.
 *
 * @param {'alta'|'ligera'} calidad
 */
export function crearTexturas(calidad = 'alta') {
    const ligera = calidad === 'ligera';
    const propias = []; // todas las texturas que se crean, para liberarlas
    const cache = new Map();
    const registrar = (textura) => {
        propias.push(textura);
        return textura;
    };
    const cacheada = (clave, crear) => {
        if (!cache.has(clave)) {
            cache.set(clave, registrar(crear()));
        }
        return cache.get(clave);
    };

    const madera = registrar(lienzo(ligera ? 256 : 512, ligera ? 256 : 512, dibujarMadera, true, 512));
    const pared = registrar(lienzo(ligera ? 512 : 1024, ligera ? 512 : 1024, dibujarPared, true, 1024));
    const brillo = registrar(lienzo(128, 128, dibujarBrillo, false));
    const sombra = registrar(lienzo(128, 128, dibujarSombra, false));

    return {
        madera,
        pared,
        brillo,
        sombra,

        /** Una copia de la textura que se repite `rx` × `ry` veces (para suelos y paredes de distinto tamaño). */
        repetida(textura, rx, ry) {
            const copia = registrar(textura.clone());
            copia.needsUpdate = true;
            copia.repeat.set(rx, ry);
            return copia;
        },

        ciudad: (semilla) => cacheada(`ciudad:${semilla}`, () => lienzo(256, 384, dibujarCiudad(semilla), false)),
        cuadro: (semilla) => cacheada(`cuadro:${semilla}`, () => lienzo(256, 320, dibujarCuadro(semilla), false)),

        /** El número de la mesa con el distintivo de su estado (`libre`, `apartada`, `ocupada`, `no_cabe` o `elegida`). */
        insignia: (numero, estilo) => cacheada(`insignia:${numero}:${estilo}`, () => lienzo(128, 128, dibujarInsignia(numero, ESTADOS[estilo] ?? ESTADOS.no_cabe), false)),

        /** Los números se dibujan con la letra del sitio; si todavía no había cargado, se rehacen cuando cargue. */
        invalidarInsignias() {
            for (const [clave, textura] of cache) {
                if (clave.startsWith('insignia:')) {
                    textura.dispose();
                    cache.delete(clave);
                }
            }
        },

        liberar() {
            for (const textura of propias) {
                textura.dispose();
            }
            propias.length = 0;
            cache.clear();
        },
    };
}
