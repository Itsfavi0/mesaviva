/*
 * Gráficas del reporte de ventas (T20) con Chart.js.
 *
 * Los datos ya calculados llegan en `data-reporte` (los arma ReportController con SalesReport): aquí solo
 * se dibujan. Cada gráfica tiene al lado su tabla o lista con los mismos números, para quien no ve el canvas.
 *
 * Los colores no están aquí: se leen de las variables del tema (--c-primary, --c-muted...) y se vuelven a
 * leer cuando cambia el tema claro/oscuro, como en el mapa 3D.
 */

import {
    BarController,
    BarElement,
    CategoryScale,
    Chart,
    Filler,
    LinearScale,
    LineController,
    LineElement,
    PointElement,
    Tooltip,
} from 'chart.js';

// Solo las piezas que se usan: el archivo queda mucho más chico que con `chart.js/auto`.
Chart.register(BarController, BarElement, CategoryScale, Filler, LinearScale, LineController, LineElement, PointElement, Tooltip);
Chart.defaults.font.family = "'Jost Variable', system-ui, sans-serif";

const raiz = document.getElementById('reporte');

if (raiz) {
    iniciar(raiz);
}

function iniciar(raiz) {
    const datos = JSON.parse(raiz.dataset.reporte);
    const soles = new Intl.NumberFormat('es-PE', { style: 'currency', currency: 'PEN' });
    const solesRedondos = new Intl.NumberFormat('es-PE', { style: 'currency', currency: 'PEN', maximumFractionDigits: 0 });

    // Las variables usan light-dark(): el navegador da el color ya resuelto a un elemento de muestra.
    const muestra = document.createElement('span');
    muestra.hidden = true;
    raiz.append(muestra);
    const colorDe = (nombre) => {
        muestra.style.color = `var(--c-${nombre})`;
        return getComputedStyle(muestra).color;
    };
    const conTransparencia = (color, alfa) => color.replace(/^rgb\((.+)\)$/, `rgba($1, ${alfa})`);

    const definiciones = {
        ventas: (c) => ({
            type: 'bar',
            data: {
                labels: datos.ventas.etiquetas,
                datasets: [{ label: 'Vendido', data: datos.ventas.valores, backgroundColor: c.primary, borderRadius: 4, maxBarThickness: 48 }],
            },
            options: opciones(c, {
                // `entero`: con pocas ventas (o ninguna) Chart.js parte el eje en décimas y «S/ 0» saldría repetido.
                entero: true,
                eje: (valor) => solesRedondos.format(valor),
                tooltip: (valor) => soles.format(valor),
            }),
        }),
        platos: (c) => ({
            type: 'bar',
            data: {
                labels: datos.platos.etiquetas,
                datasets: [{ label: 'Unidades', data: datos.platos.valores, backgroundColor: c.brass, borderRadius: 4, maxBarThickness: 28 }],
            },
            options: opciones(c, {
                horizontal: true,
                entero: true,
                tooltip: (valor) => `${valor} ${valor === 1 ? 'unidad' : 'unidades'}`,
            }),
        }),
        ocupacion: (c) => ({
            type: 'line',
            data: {
                labels: datos.ocupacion.etiquetas,
                datasets: [{
                    label: 'Ocupación',
                    data: datos.ocupacion.valores,
                    borderColor: c.libre,
                    backgroundColor: conTransparencia(c.libre, 0.15),
                    pointBackgroundColor: c.libre,
                    fill: true,
                    tension: 0.25,
                    spanGaps: false, // un día cerrado corta la línea
                }],
            },
            options: opciones(c, {
                maximo: 100,
                eje: (valor) => `${valor} %`,
                tooltip: (valor) => (valor === null ? 'Cerrado' : `${valor} %`),
            }),
        }),
    };

    const graficas = [];

    function dibujar() {
        graficas.splice(0).forEach((grafica) => grafica.destroy());
        const colores = { primary: colorDe('primary'), brass: colorDe('brass'), libre: colorDe('libre'), muted: colorDe('muted'), line: colorDe('line'), fg: colorDe('fg'), surface: colorDe('surface') };

        raiz.querySelectorAll('canvas[data-grafica]').forEach((lienzo) => {
            const definir = definiciones[lienzo.dataset.grafica];
            if (definir) graficas.push(new Chart(lienzo, definir(colores)));
        });
    }

    dibujar();

    // El tema cambia con el botón (meta color-scheme) o con el dispositivo: se redibuja con los colores nuevos.
    const metaTema = document.querySelector('meta[name="color-scheme"]');
    if (metaTema) new MutationObserver(dibujar).observe(metaTema, { attributes: true, attributeFilter: ['content'] });
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', dibujar);
}

/** Opciones comunes: sin leyenda (cada gráfica tiene su título), ejes y textos con los colores del tema. */
function opciones(c, { horizontal = false, entero = false, maximo, eje, tooltip }) {
    const ejeValores = {
        beginAtZero: true,
        max: maximo,
        grid: { color: c.line },
        border: { display: false },
        // Ojo: `callback: undefined` no deja el formato por defecto (Chart.js pondría la posición), por eso
        // la clave solo se agrega cuando hay una función.
        ticks: { color: c.muted, ...(entero ? { precision: 0 } : {}), ...(eje ? { callback: (valor) => eje(valor) } : {}) },
    };
    const ejeCategorias = {
        grid: { display: false },
        border: { color: c.line },
        ticks: {
            color: horizontal ? c.fg : c.muted,
            autoSkip: !horizontal,
            maxRotation: 0,
            // En pantallas angostas los nombres de los platos no caben: se pone su puesto (1, 2...),
            // que es el mismo número de la lista de abajo.
            ...(horizontal
                ? { callback(valor, indice) { return this.chart.width < 480 ? `${indice + 1}.` : this.getLabelForValue(valor); } }
                : {}),
        },
    };

    return {
        indexAxis: horizontal ? 'y' : 'x',
        responsive: true,
        maintainAspectRatio: false,
        animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : undefined,
        scales: horizontal ? { x: ejeValores, y: ejeCategorias } : { x: ejeCategorias, y: ejeValores },
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: c.surface,
                titleColor: c.fg,
                bodyColor: c.fg,
                borderColor: c.line,
                borderWidth: 1,
                callbacks: { label: (contexto) => tooltip(contexto.parsed[horizontal ? 'x' : 'y']) },
            },
        },
    };
}
