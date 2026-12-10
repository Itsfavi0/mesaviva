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

/*
 * Los colores de la escena nocturna. No salen de las variables del tema: la escena es una ilustración del local de noche y
 * se ve igual con la página clara u oscura (así los números y anillos siempre se leen).
 */
export const PALETA = {
    fondo: 0x120b0d,
    tinta: 0x1a0f12,
    vino: 0x6b1d2e,
    laton: 0xc9a45c,
    marfil: 0xf2e8d5,
    mantel: 0xf2e8d5,
    manteloSombra: 0xe0d3b8,
    terciopelo: 0x6b1d2e,
    maderaOscura: 0x2a1812,
    marmol: 0x1d1615,
    plato: 0xfaf6ee,
    vela: 0xf6ecd6,
    llama: 0xffd69a,
    luzCalida: 0xffcf94,
    flor: 0x9c2a43,
    hoja: 0x2e5a3d,
    hoja2: 0x3c6e48,
    cristal: 0xd5e8ee,
    panel: 0xbfd8d0,
    contrahuella: 0xe9dfcb,
    techo: 0x2a1912,
    losa: 0x1a1012,
    luzAmbiente: 0xffe6c8,
    suelo: 0x2a1618,
    sol: 0xfff1de,
    arana: 0xffc489,
    brillo: 0xffc07a,
};

/**
 * Cómo se ve cada estado de una mesa en la escena. El número lleva el mismo distintivo que el plano 2D (anillo sólido,
 * punteado, relleno, ninguno o doble), para quien no distingue bien los colores. `anillo2` es el segundo anillo del doble.
 */
export const ESTADOS = {
    libre: { anillo: '#7fcba0', relleno: '#16291f', texto: '#7fcba0', borde: 'solido' },
    apartada: { anillo: '#e0b050', relleno: '#2e2410', texto: '#e0b050', borde: 'punteado' },
    ocupada: { anillo: '#c9697c', relleno: '#c9697c', texto: '#1a0f12', borde: 'solido' },
    no_cabe: { anillo: '#8a8f98', relleno: '#262a31', texto: '#8a8f98', borde: 'ninguno' },
    elegida: { anillo: '#7fcba0', relleno: '#16291f', texto: '#7fcba0', borde: 'doble', anillo2: '#ffe6a8' },
};
