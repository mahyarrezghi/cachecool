import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['"Noto Sans"', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                brand: {
                    50: '#ebf8ff',
                    100: '#d7f0fe',
                    200: '#b1e0fb',
                    300: '#7cc8f4',
                    400: '#4eb0e9',
                    500: '#2d9cdb',
                    600: '#1c7ab0',
                    700: '#13699a',
                    800: '#135276',
                    900: '#13425d',
                    950: '#0b2a3d',
                },
            },
        },
    },

    plugins: [forms],
};
