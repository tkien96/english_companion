import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    publicDir: false,
    plugins: [
        laravel({
            input: ['public/companion.css', 'public/player.js'],
            refresh: true,
        }),
    ],
});
