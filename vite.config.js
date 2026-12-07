import tailwindcss from '@tailwindcss/vite';
import laravel from 'laravel-vite-plugin';
import { fontsource } from 'laravel-vite-plugin/fonts';
import { defineConfig, lazyPlugins } from 'vite-plus';

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
            ],
            refresh: true,
            fonts: [
                // Self-hosted from the @fontsource npm packages (docs/design/DESIGN.md):
                // Plus Jakarta Sans for Latin text and amounts, IBM Plex Sans Arabic for Arabic.
                fontsource('Plus Jakarta Sans', {
                    weights: [400, 500, 600, 700, 800],
                    subsets: ['latin'],
                    preload: [{ weight: 600 }, { weight: 800 }],
                }),
                fontsource('IBM Plex Sans Arabic', {
                    weights: [400, 500, 600, 700],
                    subsets: ['arabic', 'latin'],
                    preload: false,
                }),
            ],
        }),
        tailwindcss(),
    ]),
    server: {
        cors: true,
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/storage/framework/views/**',
                '**/vendor/**',
            ],
        },
    },
});
