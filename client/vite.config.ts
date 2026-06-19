import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

// During dev, proxy API calls to the Laravel backend so the SPA can use a
// same-origin '/api' path (no CORS needed). In production the SPA is built and
// served behind the same domain / a gateway, or VITE_API_BASE_URL is set.
// https://vite.dev/config/
export default defineConfig({
  plugins: [react()],
  server: {
    proxy: {
      '/api': {
        target: process.env.VITE_API_PROXY_TARGET ?? 'http://localhost:8000',
        changeOrigin: true,
      },
    },
  },
})
