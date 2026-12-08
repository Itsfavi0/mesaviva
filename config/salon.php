<?php

/*
|--------------------------------------------------------------------------
| El salón: tamaño, pisos y escalera
|--------------------------------------------------------------------------
|
| Todo en metros, con el origen en la esquina superior izquierda del salón:
| x crece hacia la derecha y z hacia abajo (la entrada queda abajo). Es la misma
| convención de las columnas `mesas.pos_x` y `mesas.pos_z`.
|
| Este archivo lo leen el plano 2D (T14) y el mapa 3D (T18), así los dos dibujan
| el mismo salón. Las paredes y la escalera NO están en la base de datos: lo que
| el administrador mueve desde el panel son las mesas, no el edificio.
|
| `MesaRequest` también lo usa: una mesa no puede quedar fuera de estas medidas.
|
*/

return [

    // Ancho (eje x) y fondo (eje z) del salón.
    'ancho' => 26,
    'fondo' => 18,

    // Altura del piso 2 sobre el piso 1 (entrepiso), en metros. La usa el mapa 3D (T18).
    'altura_entrepiso' => 3.2,

    // Cada piso tiene un nombre, una escalera (un rectángulo) y su decoración (ventanas, puerta, barra, muebles,
    // plantas, alfombra, baranda y rótulos de zona): todo lo que no es mesa pero se dibuja en el plano. La escalera une los dos pisos,
    // por eso queda en el mismo sitio en ambos.
    'pisos' => [
        1 => [
            'nombre' => 'Salón principal',
            'escalera' => ['x' => 24.0, 'z' => 10.5, 'ancho' => 1.8, 'largo' => 6.0, 'etiqueta' => 'Sube al piso 2'],
            'decoracion' => [
                // Ventanas: la pared y el tramo (en metros, medido a lo largo de esa pared).
                'ventanas' => [
                    ['pared' => 'izquierda', 'desde' => 6.2, 'hasta' => 11.6],
                    ['pared' => 'izquierda', 'desde' => 12.2, 'hasta' => 15.6],
                    ['pared' => 'derecha', 'desde' => 2.6, 'hasta' => 6.2],
                    ['pared' => 'derecha', 'desde' => 7.6, 'hasta' => 10.8],
                    ['pared' => 'derecha', 'desde' => 12.4, 'hasta' => 15.6],
                ],
                'puerta' => ['pared' => 'abajo', 'desde' => 11.6, 'hasta' => 14.4, 'etiqueta' => 'Entrada'],
                'barra' => ['x' => 6.4, 'z' => 0.55, 'ancho' => 8.6, 'largo' => 1.25, 'taburetes' => 7, 'etiqueta' => 'Barra'],
                'muebles' => [
                    ['x' => 15.4, 'z' => 16.3, 'ancho' => 2.2, 'largo' => 0.8, 'etiqueta' => 'Recepción'],
                ],
                'plantas' => [[1.2, 1.2], [24.8, 1.2]],
                'alfombra' => null,
                'baranda' => [],
                'rotulos' => [],
            ],
        ],
        2 => [
            'nombre' => 'Mezzanine y salón privado',
            'escalera' => ['x' => 24.0, 'z' => 10.5, 'ancho' => 1.8, 'largo' => 6.0, 'etiqueta' => 'Baja al piso 1'],
            // Contorno de la losa (los puntos [x, z] en orden): el piso 2 no cubre todo el salón. Lo que falta, junto a
            // la baranda, es el hueco abierto sobre el salón principal. Solo lo usa el mapa 3D; el hueco de la escalera
            // lo abre el propio mapa.
            'losa' => [[0, 0], [26, 0], [26, 18], [22.8, 18], [22.8, 12.4], [0.6, 12.4], [0.6, 18], [0, 18]],
            'decoracion' => [
                // Ventanas: la pared y el tramo (en metros, medido a lo largo de esa pared).
                'ventanas' => [
                    ['pared' => 'izquierda', 'desde' => 6.2, 'hasta' => 11.6],
                    ['pared' => 'izquierda', 'desde' => 12.2, 'hasta' => 15.6],
                    ['pared' => 'derecha', 'desde' => 2.6, 'hasta' => 6.2],
                    ['pared' => 'derecha', 'desde' => 7.6, 'hasta' => 10.8],
                    ['pared' => 'derecha', 'desde' => 12.4, 'hasta' => 15.6],
                ],
                'puerta' => null,
                'barra' => null,
                'muebles' => [],
                'plantas' => [[1.2, 0.9]],
                'alfombra' => ['x' => 17.6, 'z' => 1.4, 'ancho' => 8.0, 'largo' => 6.4],
                'baranda' => [[22.8, 12.4], [0.6, 12.4], [0.6, 17.0]],
                'rotulos' => [
                    ['texto' => 'Mezzanine', 'x' => 9.8, 'z' => 0.95],
                    ['texto' => 'Salón privado', 'x' => 21.6, 'z' => 1.1],
                    ['texto' => 'Vista al salón principal', 'x' => 9.0, 'z' => 14.8],
                ],
            ],
        ],
    ],

    // Tamaño base de cada mesa según su capacidad (diámetro si es redonda, lado si es cuadrada).
    // La rectangular mide ese valor multiplicado por `largo` de un lado y por `ancho` del otro.
    'proporcion_rectangular' => ['largo' => 1.5, 'ancho' => 0.7],

    'tamano_mesa' => [
        1 => 0.8, 2 => 0.9, 3 => 1.1, 4 => 1.3,
        5 => 1.5, 6 => 1.7, 7 => 1.9, 8 => 2.1,
    ],

];
