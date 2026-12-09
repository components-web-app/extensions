import { defineComponent, h } from 'vue'
import { vi } from 'vitest'
import { $fetch } from 'ofetch'

export const NuxtLink = defineComponent({
  props: { to: { type: String, required: true } },
  setup(props, { slots, attrs }) {
    return () => h('a', { ...attrs, href: props.to }, slots.default?.())
  },
})

export const global = { stubs: { NuxtLink } }

type Handler = (body?: Record<string, unknown>, headers?: Record<string, string>) => unknown

export function httpError(status: number, data?: unknown) {
  return Object.assign(new Error(`HTTP ${status}`), { status, data })
}

export interface ApiCall {
  key: string
  options: { method?: string, body?: Record<string, unknown>, headers?: Record<string, string>, credentials?: string }
}

export function routeApi(handlers: Record<string, Handler | Handler[]>) {
  const calls: ApiCall[] = []
  vi.mocked($fetch).mockImplementation((async (url: string, options: ApiCall['options'] = {}) => {
    const key = `${options.method ?? 'GET'} ${url}`
    calls.push({ key, options })
    const entry = handlers[key]
    const handler = Array.isArray(entry) ? entry.shift() : entry
    if (!handler) {
      throw httpError(404)
    }
    return handler(options.body, options.headers)
  }) as unknown as typeof $fetch)
  return calls
}

export const api = 'https://shop.test'
export const basketIri = '/_api/baskets/b1'
export const current = `GET ${api}/_api/baskets/current`
export const variantIri = '/_api/product_variants/v1'
export const line = { '@id': '/_api/basket_lines/l1', variant: variantIri, quantity: 1, title: 'The Beekeeping Handbook', format: 'PDF', unitPrice: 1299, total: 1299 }

export function basket(lines: unknown[] = [], extra: Record<string, unknown> = {}) {
  const subtotal = (lines as { total: number }[]).reduce((sum, item) => sum + item.total, 0)
  return { '@id': basketIri, currency: 'GBP', subtotal, discount: 0, total: subtotal, couponCode: null, couponProblem: null, lines, ...extra }
}

export function deferred<T = void>() {
  let resolve!: (value: T) => void
  let reject!: (reason: unknown) => void
  const promise = new Promise<T>((done, fail) => {
    resolve = done
    reject = fail
  })
  return { promise, resolve, reject }
}
