import { fileURLToPath } from 'node:url'
import vue from '@vitejs/plugin-vue'
import { defineConfig } from 'vitest/config'

export default defineConfig({
  plugins: [vue()],
  resolve: {
    alias: [
      { find: '#imports', replacement: fileURLToPath(new URL('./test/stubs/imports.ts', import.meta.url)) },
      { find: /^@cwa\/nuxt-ecommerce\/runtime$/, replacement: fileURLToPath(new URL('../../ecommerce/app/src/runtime/index.ts', import.meta.url)) },
    ],
  },
  test: {
    environment: 'happy-dom',
    include: ['test/**/*.spec.ts'],
  },
})
