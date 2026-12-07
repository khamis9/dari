import tailwindcss from '@tailwindcss/vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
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
                // Same fonts as Zawaya (docs/design.md): Plex Sans Arabic for all UI text,
                // Playfair Display and Noto Naskh Arabic for headings only.
                bunny('IBM Plex Sans Arabic', {
                    weights: [400, 500, 600, 700],
                    subsets: ['latin', 'arabic'],
                    preload: [{ weight: 400 }, { weight: 500 }],
                }),
                bunny('Playfair Display', {
                    weights: [500, 600, 700],
                    subsets: ['latin'],
                    preload: false,
                }),
                bunny('Noto Naskh Arabic', {
                    weights: [500, 600, 700],
                    subsets: ['arabic'],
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
