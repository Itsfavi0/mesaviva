/*
 * Medidas de las mesas del mapa 3D (map3d.js); App\Support\GeometriaMesa las repite para los planos pequeños del servidor.
 *
 * Son las mismas de App\Support\GeometriaMesa (PHP), que dibuja los planos del servidor:
 * si cambia una cuenta aquí, cambia también allá.
 */

export const ESCALA_MESA = 1.2; // las mesas se dibujan un 20 % más grandes que su medida base
export const SEPARACION_SILLA = 0.36; // cuánto se separa una silla del borde del tablero

/** El lado (o el diámetro) de una mesa según su capacidad, con la tabla de config/salon.php. */
export function ladoDe(salon, capacidad) {
    return (salon.tamano_mesa[capacidad] ?? 1.2) * ESCALA_MESA;
}

/** Largo (eje x) y fondo (eje z) del tablero de una mesa. */
export function medidasTablero(salon, forma, lado) {
    if (forma === 'rectangular') {
        return { largo: lado * salon.proporcion_rectangular.largo, fondo: lado * salon.proporcion_rectangular.ancho };
    }
    return { largo: lado, fondo: lado };
}

/**
 * Dónde va cada silla de una mesa (una por persona que admite): [{ x, z, angulo }], con el ángulo en grados.
 * Igual que GeometriaMesa::sillas.
 */
export function sillasDe(salon, forma, x, z, capacidad, lado) {
    const sillas = [];

    if (forma === 'rectangular') {
        const { largo, fondo: alto } = medidasTablero(salon, forma, lado);
        const extremos = capacidad >= 4 ? 2 : 0;
        const arriba = Math.ceil((capacidad - extremos) / 2);
        const abajo = capacidad - extremos - arriba;

        for (const [cantidad, sentido, angulo] of [[arriba, -1, 0], [abajo, 1, 180]]) {
            for (let i = 0; i < cantidad; i++) {
                sillas.push({ x: x - largo / 2 + (largo * (i + 0.5)) / cantidad, z: z + sentido * (alto / 2 + SEPARACION_SILLA), angulo });
            }
        }
        if (extremos) {
            sillas.push({ x: x - largo / 2 - SEPARACION_SILLA, z, angulo: 270 });
            sillas.push({ x: x + largo / 2 + SEPARACION_SILLA, z, angulo: 90 });
        }
        return sillas;
    }

    const distancia = lado / 2 + SEPARACION_SILLA;
    const desfase = capacidad % 2 === 0 && capacidad > 2 ? 180 / capacidad : 0;
    for (let i = 0; i < capacidad; i++) {
        const angulo = -90 + (360 * i) / capacidad + desfase;
        const radianes = (angulo * Math.PI) / 180;
        sillas.push({ x: x + distancia * Math.cos(radianes), z: z + distancia * Math.sin(radianes), angulo: angulo + 90 });
    }
    return sillas;
}
