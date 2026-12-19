import { fileURLToPath } from 'node:url'
import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vitest/config'

export default defineConfig({
  plugins: [vue()],
  resolve: {
    alias: {
      '#cwa': fileURLToPath(new URL('./node_modules/@cwa/nuxt/dist/runtime', import.meta.url)),
      '#imports': fileURLToPath(new URL('./test/stubs/imports.ts', import.meta.url)),
      '#ecommerce-slots': fileURLToPath(new URL('./test/stubs/ecommerce-slots.ts', import.meta.url)),
      '#ecommerce-payment-methods': fileURLToPath(new URL('./test/stubs/ecommerce-payment-methods.ts', import.meta.url)),
    },
  },
  test: {
    environment: 'happy-dom',
    server: { deps: { inline: [/@cwa\/nuxt/] } },
    include: ['test/**/*.spec.ts'],
  },
})
