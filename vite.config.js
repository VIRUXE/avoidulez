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
                'resources/js/recheck/recheck.js',
                'resources/js/eligibility/eligibility.js',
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
    // The site can live under a sub-path (example.com/avoidulez), so files that
    // scripts load by themselves (the two workers) are found relative to the
    // script, never from the domain root.
    experimental: {
        renderBuiltUrl(filename, { hostType }) {
            if (hostType === 'js') return { relative: true };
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
