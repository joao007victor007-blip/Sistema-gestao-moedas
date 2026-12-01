import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    // O CSP local libera exatamente http://localhost:5173 (CabecalhosSeguranca).
    server: {
        host: 'localhost',
        port: 5173,
        strictPort: true,
        hmr: { host: 'localhost' },
    },
});
