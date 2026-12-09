import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    // map3d.js lleva Three.js (~600 kB, 150 kB comprimido). Se descarga aparte y solo al abrir la vista 3D.
    build: { chunkSizeWarningLimit: 700 },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/reserve-map-2d.js', 'resources/js/kitchen.js', 'resources/js/report-chart.js'],
            refresh: true,
        }),
    ],
});
