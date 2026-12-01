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
            fontFamily: {
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                navy: {
                    50: '#F0F4F9',
                    100: '#D9E4F0',
                    200: '#B3C8E1',
                    300: '#82A6CE',
                    400: '#5380B5',
                    500: '#315E96',
                    600: '#244A7B',
                    700: '#1B365D',
                    800: '#152B4A',
                    900: '#0F1F36',
                    950: '#091322',
                },
                brand: {
                    navy: '#1B365D',
                    teal: '#0D9488',
                },
            },
        },
    },

    plugins: [forms],
};
