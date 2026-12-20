import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        // Tailwind CSS v4 is CSS-first: tokens live in resources/css/app.css
        // (@theme), there is no tailwind.config.js in this project.
        tailwindcss(),
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                // POS offline queue (resources/js/pos-offline.js): a
                // separate entry, loaded only by the staff layout —
                // it is not needed on public pages.
                'resources/js/pos-offline.js',
            ],
            refresh: true,
        }),
    ],
});
