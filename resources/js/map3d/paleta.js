/*
 * Medidas y estilos del mapa 3D. Los colores de la escena nocturna se agregan aquí en la tarea 3.
 */

export const ALTURA_PARED_BAJA = 1.1; // paredes recortadas («casa de muñecas»): se ve el salón por encima
export const ALTURA_ANTEPECHO = 0.45; // muro bajo debajo de cada ventana
export const GROSOR_PARED = 0.2;
export const GROSOR_LOSA = 0.25;
export const ALTURA_MESA = 0.75;
export const ALTURA_SILLA = 0.45;

// Cómo se ve cada estado. Además del color del tablero, el número que flota sobre la mesa lleva el mismo
// distintivo que el plano 2D (anillo, punteado o relleno), para quien no distingue bien los colores.
export const ESTILOS = {
    libre: { color: 'libre', fondo: 'surface', texto: 'libre', borde: 'solido' },
    apartada: { color: 'apartada', fondo: 'apartada-bg', texto: 'apartada', borde: 'punteado' },
    ocupada: { color: 'ocupada', fondo: 'ocupada', texto: 'on-ocupada', borde: 'solido' },
    no_cabe: { color: 'nocabe', fondo: 'nocabe-bg', texto: 'nocabe', borde: 'ninguno' },
    // La mesa elegida sigue siendo una mesa libre (verde, como en el plano 2D) con un doble anillo; el halo del suelo es
    // el color de la marca. Antes era del color de la marca y se confundía con una ocupada (claro) o apartada (oscuro).
    elegida: { color: 'libre', fondo: 'libre-bg', texto: 'libre', borde: 'doble' },
};
