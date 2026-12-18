import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.scss',
                'resources/js/app.js',
                'resources/js/planner/main.js',
                'resources/js/submissions/map-picker.js',
            ],
            refresh: true,
        }),
    ],
    css: {
        // govuk-frontend ships an old-browser media query hack the strict minifier rejects.
        lightningcss: { errorRecovery: true },
        preprocessorOptions: {
            scss: { quietDeps: true },
        },
    },
    // Workers are loaded as modules (the route-finder imports other files).
    worker: { format: 'es' },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
