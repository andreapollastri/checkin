import tailwindcss from '@tailwindcss/vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { defineConfig } from 'vite';

// Keep in step with App\Branding\Font: the alias of a family is its name in lower case, with dashes.
const brandFonts = [
    'Instrument Sans',
    'Inter',
    'Geist',
    'IBM Plex Sans',
    'DM Sans',
    'Manrope',
    'Source Sans 3',
    'Open Sans',
    'Poppins',
    'Montserrat',
    'Lora',
];

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/passkeys.js',
            ],
            refresh: true,
            // The typefaces of Administration → Branding (App\Branding\Font): downloaded once, at build time,
            // and served from public/build. A page loads only the one chosen; no visitor reaches a font host.
            fonts: brandFonts.map((family) => bunny(family, { weights: [400, 500, 600] })),
        }),
        tailwindcss(),
    ],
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
