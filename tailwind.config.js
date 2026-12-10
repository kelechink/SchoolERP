import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            // "indigo" is the school's brand colour: see App\Support\Brand.
            colors: {
                indigo: Object.fromEntries([50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950]
                    .map((s) => [s, `rgb(var(--brand-${s}) / <alpha-value>)`])),
            },
            fontFamily: {
                sans: ['"Inter Variable"', 'Inter', ...defaultTheme.fontFamily.sans],
            },
        },
    },

    plugins: [forms],
};
