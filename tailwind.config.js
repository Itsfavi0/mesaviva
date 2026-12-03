import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js', // kitchen.js escribe clases de Tailwind en el DOM
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['"Jost Variable"', 'Jost', ...defaultTheme.fontFamily.sans],
                display: ['"Cormorant Garamond"', 'Georgia', 'serif'],
            },
            // Los colores salen de las variables de resources/css/app.css (claro y oscuro a la vez).
            colors: {
                canvas: 'var(--c-canvas)',
                surface: 'var(--c-surface)',
                surface2: 'var(--c-surface2)',
                line: 'var(--c-line)',
                'line-strong': 'var(--c-line-strong)',
                fg: 'var(--c-fg)',
                muted: 'var(--c-muted)',
                primary: 'var(--c-primary)',
                'on-primary': 'var(--c-on-primary)',
                'primary-hover': 'var(--c-primary-hover)',
                'primary-tint': 'var(--c-primary-tint)',
                brass: 'var(--c-brass)',
                link: 'var(--c-link)',
                focus: 'var(--c-focus)',
                libre: 'var(--c-libre)',
                'libre-bg': 'var(--c-libre-bg)',
                apartada: 'var(--c-apartada)',
                'apartada-bg': 'var(--c-apartada-bg)',
                ocupada: 'var(--c-ocupada)',
                'ocupada-bg': 'var(--c-ocupada-bg)',
                nocabe: 'var(--c-nocabe)',
                'nocabe-bg': 'var(--c-nocabe-bg)',
                scrim: 'var(--c-scrim)',
            },
        },
    },

    plugins: [forms],
};
