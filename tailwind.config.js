import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class', // Activation manuelle via la classe 'dark'
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                primary: {
                    DEFAULT: '#2563EB',
                },
                dark: {
                    bg: '#0f172a',    // slate-900
                    card: '#1e293b',  // slate-800
                    text: '#f1f5f9',  // slate-100
                    muted: '#94a3b8', // slate-400
                }
            },
        },
    },

    plugins: [forms],
};
