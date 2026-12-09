import { useNuxtApp, useState } from '#imports'
import { createApiRequest } from '../basket/api'
import { createBasketStore, emptyBasketState, type BasketStore } from '../basket/store'
import { useEcommerceConfig } from './useEcommerceConfig'

const stores = new WeakMap<object, BasketStore>()

export function useBasket(): BasketStore {
  const nuxtApp = useNuxtApp()
  let store = stores.get(nuxtApp)
  if (!store) {
    store = createBasketStore({
      state: useState('cwa-ecommerce-basket', emptyBasketState),
      request: createApiRequest(useEcommerceConfig().apiUrl),
    })
    stores.set(nuxtApp, store)
  }
  return store
}
