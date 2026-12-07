import { cpSync } from 'node:fs';
import { join } from 'node:path';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/pdf-preview.js'],
            refresh: true,
        }),
        {
            name: 'copy-pdfjs-assets',
            writeBundle({ dir }) {
                for (const directory of ['cmaps', 'iccs', 'standard_fonts', 'wasm']) {
                    cpSync(join('node_modules/pdfjs-dist', directory), join(dir, 'pdfjs', directory), { recursive: true });
                }
            },
        },
    ],
});
