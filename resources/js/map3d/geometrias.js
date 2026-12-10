/*
 * Ayudas para armar la escena: formas con su posición ya aplicada, fusión de muchas formas en una sola malla (una sola llamada de
 * dibujo) y muebles repetidos con `InstancedMesh` (sillas, platos, copas, botellas).
 */

import * as THREE from 'three';
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js';

/** Una caja de `w` × `h` × `d` con su centro en (x, y, z). */
export function cajaEn(w, h, d, x, y, z) {
    const geometria = new THREE.BoxGeometry(w, h, d);
    geometria.translate(x, y, z);
    return geometria;
}

/** Un cilindro (o cono truncado) de radios `rs` arriba y `rb` abajo, con su centro en (x, y, z). */
export function cilindroEn(rs, rb, h, x, y, z, segmentos = 8) {
    const geometria = new THREE.CylinderGeometry(rs, rb, h, segmentos);
    geometria.translate(x, y, z);
    return geometria;
}

/** Una pieza de revolución (copa, florero, taburete): `perfil` es una lista de [radio, altura]. */
export function torno(perfil, segmentos = 24, x = 0, y = 0, z = 0) {
    const geometria = new THREE.LatheGeometry(perfil.map(([radio, altura]) => new THREE.Vector2(radio, altura)), segmentos);
    geometria.translate(x, y, z);
    return geometria;
}

/** Junta varias formas en una sola. Todas deben tener posición, normales y UV (las de Three.js los tienen). */
export function fusionar(lista) {
    return lista.length ? mergeGeometries(lista, false) : null;
}

/** Una malla con su posición. */
export function malla(geometria, material, x = 0, y = 0, z = 0) {
    const resultado = new THREE.Mesh(geometria, material);
    resultado.position.set(x, y, z);
    return resultado;
}

const _giro = new THREE.Quaternion();
const _euler = new THREE.Euler();
const _posicion = new THREE.Vector3();
const _escala = new THREE.Vector3(1, 1, 1);

/** Una matriz de posición (x, y, z) y giro `ry` sobre el eje vertical, para `instanciar`. */
export function matriz(x, y, z, ry = 0) {
    _giro.setFromEuler(_euler.set(0, ry, 0));
    return new THREE.Matrix4().compose(_posicion.set(x, y, z), _giro, _escala);
}

/** Muchas copias de la misma forma en una sola llamada de dibujo. */
export function instanciar(geometria, material, matrices) {
    const instancias = new THREE.InstancedMesh(geometria, material, matrices.length);
    matrices.forEach((m, i) => instancias.setMatrixAt(i, m));
    instancias.instanceMatrix.needsUpdate = true;
    instancias.frustumCulled = false; // las instancias están repartidas por todo el salón
    return instancias;
}
