import { defineNuxtPlugin, useCwa } from '#imports'
import { followSession } from '../basket/session'
import { useBasket } from '../composables/useBasket'

export default defineNuxtPlugin({
  name: 'cwa-ecommerce-basket-session',
  setup(nuxtApp) {
    nuxtApp.hook('app:mounted', () => {
      nuxtApp.runWithContext(() => followSession(useBasket(), useCwa().auth.signedIn))
    })
  },
})
