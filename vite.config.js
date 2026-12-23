// vite.config.js
import { defineConfig } from "vite";
import laravel from "laravel-vite-plugin";

export default defineConfig({
    plugins: [
        laravel({
            input: [
                "resources/css/app.css",
                "resources/js/app.js",
                "resources/css/filament/admin/theme.css", // <--- TAMBAHKAN BARIS INI
            ],
            refresh: true,
        }),
    ],
    server: {
        host: "127.0.0.1",
        port: 5173,
        strictPort: true,
        hmr: {
            host: "127.0.0.1",
        },
        cors: {
            origin: /^https?:\/\/(?:(?:[^:]+\.)?geodingis\.test|localhost|127\.0\.0\.1)(?::\d+)?$/,
        },
    },
});
