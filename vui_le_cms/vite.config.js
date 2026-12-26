import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import path from 'path';

export default defineConfig({
    plugins: [
        tailwindcss(),
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/filament-custom.css',
                'resources/css/cms-overrides.css',
                'resources/css/dashboard-insights.css',
                'resources/js/app.js',
            ],
            refresh: true,
        }),
    ],
    resolve: {
        alias: {
            'tailwindcss': path.resolve(__dirname, 'node_modules/tailwindcss'),
        },
    },
});
