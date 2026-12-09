import { computed, type Ref } from 'vue'
import { DescribedError, describeError, errorStatus } from '../utils/errors'
import type { ApiRequest, BasketLine, BasketResource, BasketState } from './types'

const BASKET_FAILED = 'Your basket could not be updated. Please try again.'
const COUPON_FAILED = 'This code could not be applied. Please try again.'
const COUPON_REMOVE_FAILED = 'This code could not be removed. Please try again.'

async function described<T>(fallback: string, action: () => Promise<T>): Promise<T> {
  try {
    return await action()
  }
  catch (thrown) {
    throw new DescribedError(describeError(thrown, fallback), thrown)
  }
}

export function emptyBasketState(): BasketState {
  return { basket: null, loading: false, error: null, revision: 0 }
}

export interface BasketStoreOptions {
  state: Ref<BasketState>
  request: ApiRequest
  currentPath?: string
  createPath?: string
}

export function createBasketStore({ state, request, currentPath = '/baskets/current', createPath = '/baskets' }: BasketStoreOptions) {
  let queue: Promise<unknown> = Promise.resolve()
  let pendingLoad: Promise<void> | undefined
  let creating: Promise<string> | undefined
  let session = 0

  const lines = computed<BasketLine[]>(() => (state.value.basket?.lines ?? []).map(line => ({
    iri: line['@id'],
    variantIri: line.variant,
    quantity: line.quantity,
    title: line.title,
    format: line.format,
    unitPrice: line.unitPrice,
    total: line.total,
    imageUrl: line.imageUrl ?? null,
    pageUrl: line.pageUrl ?? null,
  })))
  const itemCount = computed(() => lines.value.reduce((count, line) => count + line.quantity, 0))
  const subtotal = computed(() => state.value.basket?.subtotal ?? 0)
  const discount = computed(() => state.value.basket?.discount ?? 0)
  const total = computed(() => state.value.basket?.total ?? subtotal.value - discount.value)
  const currency = computed(() => state.value.basket?.currency)
  const couponCode = computed(() => state.value.basket?.couponCode ?? null)
  const couponProblem = computed(() => state.value.basket?.couponProblem ?? null)
  const basketIri = computed(() => state.value.basket?.['@id'] ?? null)
  const isLoading = computed(() => state.value.loading)
  const error = computed(() => state.value.error)
  const revision = computed(() => state.value.revision)

  function enqueue<T>(task: (current: number) => Promise<T>): Promise<T> {
    const current = session
    const run = queue.then(() => current === session ? task(current) : undefined as T)
    queue = run.catch(() => undefined)
    return run
  }

  function show(current: number, basket: BasketResource | null, changed = false) {
    if (current !== session) {
      return
    }
    state.value.basket = basket
    if (changed) {
      state.value.revision++
    }
  }

  async function fetchCurrent(current: number) {
    try {
      show(current, await request<BasketResource>(currentPath))
    }
    catch (thrown) {
      if (errorStatus(thrown) !== 404) {
        throw thrown
      }
      show(current, null)
    }
  }

  async function refresh(current: number, iri: string) {
    try {
      show(current, await request<BasketResource>(iri), true)
    }
    catch (thrown) {
      if (errorStatus(thrown) !== 404) {
        throw thrown
      }
      show(current, null, true)
    }
  }

  function createBasket(current: number): Promise<string> {
    if (!creating) {
      const created = request<BasketResource>(createPath, { method: 'POST', body: {} }).then((basket) => {
        show(current, basket)
        return basket['@id']
      })
      creating = created
      created.finally(() => {
        if (creating === created) {
          creating = undefined
        }
      }).catch(() => undefined)
    }
    return creating
  }

  async function tracked<T>(current: number, fallback: string, action: () => Promise<T>): Promise<T> {
    if (current === session) {
      state.value.loading = true
      state.value.error = null
    }
    try {
      return await action()
    }
    catch (thrown) {
      if (current === session) {
        state.value.error = describeError(thrown, fallback)
      }
      throw thrown
    }
    finally {
      if (current === session) {
        state.value.loading = false
      }
    }
  }

  function load(): Promise<void> {
    if (!pendingLoad) {
      const loading = enqueue(current => tracked(current, BASKET_FAILED, () => fetchCurrent(current)))
      pendingLoad = loading
      loading.finally(() => {
        if (pendingLoad === loading) {
          pendingLoad = undefined
        }
      }).catch(() => undefined)
    }
    return pendingLoad
  }

  function contains(variantIri: string): boolean {
    return lines.value.some(line => line.variantIri === variantIri)
  }

  function quantityOf(variantIri: string): number {
    return lines.value.find(line => line.variantIri === variantIri)?.quantity ?? 0
  }

  function add(variantIri: string, quantity?: number): Promise<void> {
    const body = quantity === undefined ? { variant: variantIri } : { variant: variantIri, quantity }
    return enqueue(current => tracked(current, BASKET_FAILED, async () => {
      const postLine = (iri: string) => request(`${iri}/lines`, { method: 'POST', body })
      let iri = state.value.basket?.['@id'] ?? await createBasket(current)
      try {
        await postLine(iri)
      }
      catch (thrown) {
        if (errorStatus(thrown) !== 404) {
          throw thrown
        }
        show(current, null)
        iri = await createBasket(current)
        await postLine(iri)
      }
      await refresh(current, iri)
    }))
  }

  function setQuantity(lineIri: string, quantity: number): Promise<void> {
    return enqueue(current => tracked(current, BASKET_FAILED, async () => {
      await request(lineIri, { method: 'PATCH', body: { quantity } })
      const iri = state.value.basket?.['@id']
      if (iri) {
        await refresh(current, iri)
      }
    }))
  }

  function remove(lineIri: string): Promise<void> {
    return enqueue(current => tracked(current, BASKET_FAILED, async () => {
      try {
        await request(lineIri, { method: 'DELETE' })
      }
      catch (thrown) {
        if (errorStatus(thrown) !== 404) {
          throw thrown
        }
      }
      const iri = state.value.basket?.['@id']
      if (iri) {
        await refresh(current, iri)
      }
    }))
  }

  function applyCoupon(code: string): Promise<void> {
    return enqueue(current => described(COUPON_FAILED, async () => {
      const iri = state.value.basket?.['@id'] ?? await createBasket(current)
      show(current, await request<BasketResource>(`${iri}/coupon`, { method: 'POST', body: { code: code.trim() } }), true)
    }))
  }

  function removeCoupon(): Promise<void> {
    return enqueue(current => described(COUPON_REMOVE_FAILED, async () => {
      const iri = state.value.basket?.['@id']
      if (!iri) {
        return
      }
      try {
        await request(`${iri}/coupon`, { method: 'DELETE' })
      }
      catch (thrown) {
        if (errorStatus(thrown) !== 404) {
          throw thrown
        }
      }
      await refresh(current, iri)
    }))
  }

  function reset() {
    session++
    pendingLoad = undefined
    creating = undefined
    queue = Promise.resolve()
    state.value = { ...emptyBasketState(), revision: state.value.revision + 1 }
  }

  return {
    lines,
    itemCount,
    subtotal,
    discount,
    total,
    currency,
    couponCode,
    couponProblem,
    basketIri,
    loading: isLoading,
    error,
    revision,
    load,
    add,
    setQuantity,
    remove,
    applyCoupon,
    removeCoupon,
    contains,
    quantityOf,
    reset,
  }
}

export type BasketStore = ReturnType<typeof createBasketStore>
