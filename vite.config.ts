import { defineConfig, loadEnv } from 'vite'
import react from '@vitejs/plugin-react'

export default defineConfig(({ mode }) => ({
  plugins: [react()],
  base: '/ie-22627/',
  server: {
    proxy: {
      '/ie-22627/api': {
        target: loadEnv(mode, '.', 'IE22627_').IE22627_DEV_ORIGIN || 'http://127.0.0.1:8088',
        changeOrigin: true,
      },
    },
  },
}))
