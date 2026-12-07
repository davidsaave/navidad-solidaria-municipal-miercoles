import react from '@vitejs/plugin-react'
import { defineConfig, loadEnv } from 'vite'

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')
  const backend = env.VITE_BACKEND_URL || 'http://127.0.0.1:8000'
  const proxy = Object.fromEntries(['/api', '/sanctum', '/up'].map((path) => [path, { target: backend, changeOrigin: false, xfwd: true }]))

  return {
    plugins: [react()],
    server: { proxy },
    preview: { proxy },
  }
})
