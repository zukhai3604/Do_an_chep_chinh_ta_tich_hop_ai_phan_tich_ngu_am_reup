/** @type {import('tailwindcss').Config} */
export default {
    content: [
        "./resources/**/*.blade.php",
        "./resources/**/*.js",
        "./app/Filament/**/*.php",
        "./vendor/filament/**/*.blade.php",
    ],
    theme: {
        extend: {
            colors: {
                primary: {
                    50: '#fdf2f2',
                    100: '#fbe4e4',
                    200: '#f7cdcd',
                    300: '#f1abab',
                    400: '#e57d7d',
                    500: '#d55555',
                    600: '#c13f3f',
                    700: '#a13131',
                    800: '#862c2c',
                    900: '#712929',
                    950: '#3d1212',
                },
            },
        },
    },
    plugins: [
        require('@tailwindcss/forms'),
        require('@tailwindcss/typography'),
    ],
}
