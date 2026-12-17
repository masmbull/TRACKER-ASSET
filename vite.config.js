import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            fonts: [
                // Lato is the ManageEngine Endpoint Central face. It ships
                // only 100/300/400/700/900, so every non-standard weight in
                // app.css (550/650/750) snaps to one of these three - the CSS
                // uses 400/700/900 on purpose for that reason.
                bunny('Lato', {
                    weights: [400, 700, 900],
                    preload: [{ weight: 400 }, { weight: 700 }],
                    // fontaine not installed; skip metric-matched fallbacks
                    optimizedFallbacks: false,
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
