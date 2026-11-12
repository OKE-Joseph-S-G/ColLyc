import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'
import { defineConfig } from 'vite'

// https://vite.dev/config/
export default defineConfig({
  plugins: [vue(), tailwindcss()],
  server: {
    port: 5174,
    host: '0.0.0.0',
    // Autorise les hôtes externes (ngrok, LAN) à ouvrir le serveur de dev.
    allowedHosts: true,
    // Le frontend appelle l'API en relatif (/api/v1) : le proxy la renvoie
    // vers Laravel, ce qui évite tout souci de CORS derrière un tunnel.
    // /sanctum est proxifié aussi : c'est lui qui pose le cookie CSRF et le
    // cookie de session HttpOnly sur l'origine du SPA.
    proxy: {
      '/api': {
        target: 'http://127.0.0.1:8000',
        changeOrigin: true,
      },
      '/sanctum': {
        target: 'http://127.0.0.1:8000',
        changeOrigin: true,
      },
    },
  },
})
