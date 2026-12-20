import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import { resolve } from 'path'

export default defineConfig({
  plugins: [vue()],
  
  // Root directory for source files
  root: 'resources',
  
  // Build configuration
  build: {
    outDir: '../public/assets',
    emptyOutDir: true,
    manifest: true,
    rollupOptions: {
      input: resolve(__dirname, 'resources/js/main.js'),
      output: {
        entryFileNames: 'js/[name]-[hash].js',
        chunkFileNames: 'js/[name]-[hash].js',
        assetFileNames: 'assets/[name]-[hash].[ext]'
      }
    }
  },
  
  // Development server configuration
  server: {
    port: 5173,
    strictPort: false, // Allow Vite to use next available port if 5173 is busy
    proxy: {
      '/api': {
        target: process.env.VITE_PHP_PROXY || 'http://localhost:8080',
        changeOrigin: true,
        secure: false
      },
      '/oauth': {
        target: process.env.VITE_PHP_PROXY || 'http://localhost:8080',
        changeOrigin: true,
        secure: false
      }
    }
  },
  
  // Path aliases
  resolve: {
    alias: {
      '@': resolve(__dirname, 'resources/js'),
      '@components': resolve(__dirname, 'resources/js/components'),
      '@composables': resolve(__dirname, 'resources/js/composables'),
      '@utils': resolve(__dirname, 'resources/js/utils')
    }
  },

  test: {
    environment: 'jsdom',
    include: ['js/**/__tests__/**/*.test.js'],
    coverage: {
      include: ['js/**/*.{js,vue}'],
      exclude: ['js/**/__tests__/**']
    }
  }
})
