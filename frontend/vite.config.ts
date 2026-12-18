import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { fileURLToPath, URL } from 'node:url';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [react(), tailwindcss()],
    resolve: {
        alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
    },
    server: {
        // Always "localhost" (never 127.0.0.1 or [::1]): the API at http://localhost:8000
        // shares its session cookie with this origin only when both use the same host name.
        host: 'localhost',
        port: 5173,
        strictPort: true,
    },
    build: {
        // The shared chunk holds React, Redux Toolkit, React Router, Radix and axios; screens are split per page.
        chunkSizeWarningLimit: 600,
    },
    preview: {
        host: 'localhost',
        port: 5173,
        strictPort: true,
    },
});
