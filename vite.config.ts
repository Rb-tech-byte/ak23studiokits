import { defineConfig, loadEnv } from 'vite'
import path from 'path'
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'

export default defineConfig(({ mode }) => {
  // Load env file based on `mode` in the current working directory.
  // Set the third parameter to '' to load all envs regardless of the `VITE_` prefix.
  const env = loadEnv(mode, process.cwd(), '');

  // Backend (PHP) base URL used for proxying dashboard/uploads/api in dev.
  // Falls back gracefully — no hardcoded subdir.
  const backendUrl = env.BACKEND_URL || env.API_INTERNAL_URL?.replace(/\/api\/?$/, '') || 'http://localhost';
  const normalizedBackend = backendUrl.startsWith('http') ? backendUrl.replace(/\/$/, '') : `http://${backendUrl.replace(/\/$/, '')}`;

  return {
    plugins: [
      react(),
      tailwindcss(),
    ],
    resolve: {
      alias: {
        '@': path.resolve(process.cwd(), './src'),
      },
    },

    assetsInclude: ['**/*.svg', '**/*.csv'],

    base: '',

    optimizeDeps: {
      include: ['lucide-react'],
    },

    server: {
      host: true, // Expose to local network for mobile testing
      proxy: {
        // Handle /api requests
        '^/api': {
          target: env.API_INTERNAL_URL || `${normalizedBackend}/api`,
          changeOrigin: true,
          secure: false,
          rewrite: (path) => path.replace(/^\/api/, ''),
          configure: (proxy) => {
            proxy.on('error', (err) => console.error('Proxy Error (API):', err));
          },
        },
        // Handle /dashboard requests (PHP admin area)
        '^/dashboard': {
          target: normalizedBackend,
          changeOrigin: true,
          secure: false,
          configure: (proxy) => {
            proxy.on('error', (err) => console.error('Proxy Error (Dashboard):', err));
          },
        },
        // Handle /uploads requests (static files served by PHP)
        '^/uploads': {
          target: normalizedBackend,
          changeOrigin: true,
          secure: false,
          configure: (proxy) => {
            proxy.on('error', (err) => console.error('Proxy Error (Uploads):', err));
          },
        },
      },
    },

    build: {
      outDir: 'dist',
      sourcemap: false,
      chunkSizeWarningLimit: 1500,
      rollupOptions: {
        output: {
          manualChunks: {
            vendor: ['react', 'react-dom', 'react-router'],
            motion: ['motion/react'],
            icons: ['lucide-react'],
          },
        },
      },
    },
  }
})
