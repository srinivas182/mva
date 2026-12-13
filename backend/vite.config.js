import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import {
    defineConfig
} from 'vite';
import tailwindcss from "@tailwindcss/vite";
import { fileURLToPath } from 'node:url';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx', 'resources/js/playtest.ts'],
            ssr: 'resources/js/ssr.jsx',
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    resolve: {
        alias: {
            // One scene engine for the HQ builder, the video renderer and the student app
            '@mva/scene-engine': fileURLToPath(new URL('../packages/scene-engine/src/index.ts', import.meta.url)),
        },
    },
    esbuild: {
        jsx: 'automatic',
    },
});