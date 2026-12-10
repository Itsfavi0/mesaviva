/*
 * La calidad del mapa 3D: «alta» (todo el detalle, luces puntuales, brillos) o «ligera» (sin luces puntuales ni brillos, texturas a
 * la mitad, botellas y copas reducidas). Se elige sola según el aparato y, si la alta va lenta, se baja a la ligera una sola vez.
 * Nunca vuelve a subir: subir y bajar de calidad a cada rato sería peor que quedarse en la ligera.
 */

const LADO_MENOR_DE_CELULAR = 820; // px: un aparato táctil con la pantalla más chica que esto arranca en «ligera»

/**
 * La calidad con la que arranca el mapa.
 *
 * @param {{ ancho: number, alto: number, tactil: boolean, forzada: 'alta'|'ligera'|null }} entorno
 * @returns {'alta'|'ligera'}
 */
export function elegirCalidad({ ancho, alto, tactil, forzada }) {
    if (forzada === 'alta' || forzada === 'ligera') {
        return forzada;
    }

    return tactil && Math.min(ancho, alto) <= LADO_MENOR_DE_CELULAR ? 'ligera' : 'alta';
}

/**
 * Mide cuánto tardan los cuadros durante los primeros segundos y avisa, una sola vez, si van lentos.
 *
 * Se alimenta con la hora de cada cuadro (el `ahora` de requestAnimationFrame): lo que cuenta es el tiempo ENTRE cuadros, que
 * incluye lo que tarda la tarjeta gráfica, no solo lo que tarda el navegador en prepararlos. Los primeros cuadros se descartan
 * (compilar los programas de la GPU siempre es lento) y también las pausas largas (pestaña oculta, nada que dibujar).
 *
 * @param {{ ventanaMs?: number, umbralMs?: number, alLento: () => void }} opciones
 * @returns {{ cuadro(ahoraMs: number): void, detener(): void, activo(): boolean }}
 */
export function vigilarCuadros({ ventanaMs = 4000, umbralMs = 40, alLento }) {
    const CUADROS_DE_CALENTAMIENTO = 5;
    const PAUSA_MAXIMA_MS = 250;
    let activo = true;
    let anterior = null;
    let inicio = null;
    let cuadros = 0;
    let suma = 0;
    let medidos = 0;

    function detener() {
        activo = false;
    }

    function cuadro(ahoraMs) {
        if (!activo) {
            return;
        }

        const intervalo = anterior === null ? null : ahoraMs - anterior;
        anterior = ahoraMs;
        cuadros++;

        // La ventana empieza cuando termina el calentamiento.
        if (cuadros <= CUADROS_DE_CALENTAMIENTO) {
            return;
        }
        inicio ??= ahoraMs;

        if (intervalo !== null && intervalo <= PAUSA_MAXIMA_MS) {
            suma += intervalo;
            medidos++;
        }

        if (ahoraMs - inicio >= ventanaMs) {
            activo = false;
            if (medidos > 0 && suma / medidos > umbralMs) {
                alLento();
            }
        }
    }

    return { cuadro, detener, activo: () => activo };
}
