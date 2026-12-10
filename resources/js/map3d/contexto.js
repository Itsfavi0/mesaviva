/*
 * Lo que comparten los módulos del mapa 3D: las medidas del salón en metros de la escena, la calidad, y las texturas y materiales
 * compartidos. Una función crea el contexto y otra lo libera, para que `destroy()` no deje nada vivo.
 */

import { crearMateriales } from './materiales.js';
import { crearTexturas } from './texturas.js';

/**
 * @param {{ salon: object, calidad?: 'alta'|'ligera' }} opciones `salon` es config/salon.php tal como llega a la página
 */
export function crearContexto({ salon, calidad = 'alta' }) {
    const ancho = Number(salon.ancho);
    const fondo = Number(salon.fondo);
    const entrepiso = Number(salon.altura_entrepiso ?? 5.4);
    const alturaDe = (piso) => (piso === 2 ? entrepiso : 0);

    // La escena usa el centro del salón como origen: se pasan los metros del plano (esquina superior izquierda) a metros de la escena.
    const enX = (x) => Number(x) - ancho / 2;
    const enZ = (z) => Number(z) - fondo / 2;

    const texturas = crearTexturas(calidad);
    const materiales = crearMateriales(texturas, calidad);

    return {
        salon,
        calidad,
        ancho,
        fondo,
        entrepiso,
        alturaDe,
        enX,
        enZ,
        texturas,
        materiales,

        /** Los números de las mesas se dibujan con la letra del sitio: al terminar de cargar, sus texturas se rehacen. */
        repintar() {
            texturas.invalidarInsignias();
        },

        /** Libera las texturas y los materiales. */
        liberar() {
            texturas.liberar();
            materiales.liberar();
        },
    };
}
