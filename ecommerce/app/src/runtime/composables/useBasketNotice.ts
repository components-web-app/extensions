import type { Ref } from 'vue'
import { useState } from '#imports'

export interface BasketNotice {
  added: Ref<string | null>
  take: () => string | null
}

export function useBasketNotice(): BasketNotice {
  const added = useState<string | null>('cwa-ecommerce-basket-added', () => null)
  return {
    added,
    take() {
      const item = added.value
      added.value = null
      return item
    },
  }
}
