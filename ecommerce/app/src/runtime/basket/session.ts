import { watch, type Ref } from 'vue'
import type { BasketStore } from './store'

export function followSession(store: Pick<BasketStore, 'load' | 'reset'>, signedIn: Readonly<Ref<boolean>>) {
  return watch(signedIn, (now, before) => {
    if (before && !now) {
      store.reset()
    }
    else if (now && !before) {
      store.load().catch(() => undefined)
    }
  })
}
