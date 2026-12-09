export default defineNuxtConfig({
  extends: ['@cwa/nuxt/layer'],
  modules: ['@cwa/nuxt', '@cwa/nuxt-ecommerce', '@cwa/nuxt-ecommerce-opayo'],
  runtimeConfig: {
    public: { cwa: { apiUrl: 'http://127.0.0.1:9/_api', apiUrlBrowser: 'http://127.0.0.1:9/_api' } },
  },
})
