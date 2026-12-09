import { describe, expect, it } from 'vitest'
import { ref } from 'vue'
import { createBasketStore, emptyBasketState } from '../src/runtime/basket/store'
import type { ApiRequestOptions, BasketResource } from '../src/runtime/basket/types'

type Handler = (body?: Record<string, unknown>) => unknown

function httpError(status: number, data?: unknown) {
  return Object.assign(new Error(`HTTP ${status}`), { status, data })
}

function deferred<T>() {
  let resolve!: (value: T) => void
  const promise = new Promise<T>((done) => {
    resolve = done
  })
  return { promise, resolve }
}

function fakeApi(handlers: Record<string, Handler | Handler[]>) {
  const calls: string[] = []
  const bodies: Record<string, unknown[]> = {}
  const request = async <T>(path: string, options: ApiRequestOptions = {}): Promise<T> => {
    const key = `${options.method ?? 'GET'} ${path}`
    calls.push(key)
    ;(bodies[key] ??= []).push(options.body)
    const entry = handlers[key]
    const handler = Array.isArray(entry) ? entry.shift() : entry
    if (!handler) {
      throw httpError(404)
    }
    return await handler(options.body) as T
  }
  return { request, calls, bodies }
}

const variantIri = '/_api/product_variants/v1'
const otherVariant = '/_api/product_variants/v2'
const basketIri = '/_api/baskets/b1'

const line = { '@id': '/_api/basket_lines/l1', variant: variantIri, quantity: 1, title: 'The Beekeeping Handbook', format: 'PDF', unitPrice: 1299, total: 1299 }
const otherLine = { '@id': '/_api/basket_lines/l2', variant: otherVariant, quantity: 1, title: 'ABC', format: 'ePub', unitPrice: 2099, total: 2099 }

function basket(lines: BasketResource['lines'] = [], extra: Partial<BasketResource> = {}, iri = basketIri): BasketResource {
  const subtotal = lines.reduce((sum, item) => sum + item.total, 0)
  return { '@id': iri, currency: 'GBP', subtotal, discount: 0, total: subtotal, couponCode: null, couponProblem: null, lines, ...extra }
}

function setup(handlers: Record<string, Handler | Handler[]>) {
  const api = fakeApi(handlers)
  const state = ref(emptyBasketState())
  const store = createBasketStore({ state, request: api.request })
  return { api, state, store }
}

describe('basket store', () => {
  it('loads the requester\'s current basket', async () => {
    const { api, store } = setup({ 'GET /baskets/current': () => basket([line]) })

    await store.load()

    expect(api.calls).toEqual(['GET /baskets/current'])
    expect(store.lines.value).toEqual([{ iri: line['@id'], variantIri, quantity: 1, title: 'The Beekeeping Handbook', format: 'PDF', unitPrice: 1299, total: 1299, imageUrl: null, pageUrl: null }])
    expect(store.itemCount.value).toBe(1)
    expect(store.subtotal.value).toBe(1299)
    expect(store.currency.value).toBe('GBP')
    expect(store.contains(variantIri)).toBe(true)
  })

  it('takes line titles and formats from the basket without fetching variants or products', async () => {
    const { api, store } = setup({ 'GET /baskets/current': () => basket([line, otherLine]) })

    await store.load()

    expect(store.lines.value.map(item => [item.title, item.format])).toEqual([['The Beekeeping Handbook', 'PDF'], ['ABC', 'ePub']])
    expect(api.calls).toEqual(['GET /baskets/current'])
  })

  it('shows an empty basket without an error when the requester has none', async () => {
    const { store } = setup({})

    await store.load()

    expect(store.lines.value).toEqual([])
    expect(store.total.value).toBe(0)
    expect(store.error.value).toBeNull()
  })

  it('loads once for concurrent callers', async () => {
    const { api, store } = setup({ 'GET /baskets/current': () => basket() })

    await Promise.all([store.load(), store.load()])

    expect(api.calls).toEqual(['GET /baskets/current'])
  })

  it('creates a basket on the first add after a load found none', async () => {
    const { api, store } = setup({
      'POST /baskets': () => basket(),
      [`POST ${basketIri}/lines`]: () => line,
      [`GET ${basketIri}`]: () => basket([line]),
    })

    await store.load()
    await store.add(variantIri)

    expect(api.calls).toEqual(['GET /baskets/current', 'POST /baskets', `POST ${basketIri}/lines`, `GET ${basketIri}`])
    expect(api.bodies[`POST ${basketIri}/lines`]).toEqual([{ variant: variantIri }])
    expect(store.itemCount.value).toBe(1)
  })

  it('adds to the basket it already has', async () => {
    const { api, store } = setup({
      'GET /baskets/current': () => basket([otherLine]),
      [`POST ${basketIri}/lines`]: () => line,
      [`GET ${basketIri}`]: () => basket([otherLine, line]),
    })

    await store.load()
    await store.add(variantIri)

    expect(api.calls).not.toContain('POST /baskets')
    expect(store.itemCount.value).toBe(2)
  })

  it('recreates the basket when the loaded one has gone and retries the add', async () => {
    const fresh = '/_api/baskets/b2'
    const { api, store } = setup({
      'GET /baskets/current': () => basket([otherLine]),
      [`POST ${basketIri}/lines`]: () => {
        throw httpError(404)
      },
      'POST /baskets': () => basket([], {}, fresh),
      [`POST ${fresh}/lines`]: () => line,
      [`GET ${fresh}`]: () => basket([line], {}, fresh),
    })

    await store.load()
    await store.add(variantIri)

    expect(api.calls).toEqual(['GET /baskets/current', `POST ${basketIri}/lines`, 'POST /baskets', `POST ${fresh}/lines`, `GET ${fresh}`])
    expect(store.lines.value.map(item => item.iri)).toEqual([line['@id']])
    expect(store.error.value).toBeNull()
  })

  it('creates one basket for two overlapping adds', async () => {
    const created = deferred<BasketResource>()
    const { api, store } = setup({
      'POST /baskets': () => created.promise,
      [`POST ${basketIri}/lines`]: [() => line, () => otherLine],
      [`GET ${basketIri}`]: [() => basket([line]), () => basket([line, otherLine])],
    })

    const first = store.add(variantIri)
    const second = store.add(otherVariant)
    created.resolve(basket())
    await Promise.all([first, second])

    expect(api.calls.filter(call => call === 'POST /baskets')).toHaveLength(1)
    expect(api.bodies[`POST ${basketIri}/lines`]).toEqual([{ variant: variantIri }, { variant: otherVariant }])
    expect(store.itemCount.value).toBe(2)
  })

  it('adds another copy of a variant already in the basket', async () => {
    const twice = { ...line, quantity: 2, total: 2598 }
    const { api, store } = setup({
      'GET /baskets/current': () => basket([line, otherLine]),
      [`POST ${basketIri}/lines`]: () => twice,
      [`GET ${basketIri}`]: () => basket([twice, otherLine]),
    })

    await store.load()
    expect(store.quantityOf(variantIri)).toBe(1)
    await store.add(variantIri)

    expect(api.calls).toEqual(['GET /baskets/current', `POST ${basketIri}/lines`, `GET ${basketIri}`])
    expect(store.quantityOf(variantIri)).toBe(2)
    expect(store.quantityOf('/_api/product_variants/none')).toBe(0)
    expect(store.lines.value.map(item => [item.quantity, item.total])).toEqual([[2, 2598], [1, 2099]])
    expect(store.itemCount.value).toBe(3)
  })

  it('adds several copies at once when given a quantity', async () => {
    const thrice = { ...line, quantity: 3, total: 3897 }
    const { api, store } = setup({
      'GET /baskets/current': () => basket([otherLine]),
      [`POST ${basketIri}/lines`]: () => thrice,
      [`GET ${basketIri}`]: () => basket([otherLine, thrice]),
    })

    await store.load()
    await store.add(variantIri, 3)

    expect(api.bodies[`POST ${basketIri}/lines`]).toEqual([{ variant: variantIri, quantity: 3 }])
    expect(store.quantityOf(variantIri)).toBe(3)
  })

  it('takes each line\'s image and page from the basket', async () => {
    const linked = { ...line, imageUrl: 'https://cdn.test/bee.webp', pageUrl: '/books/bee' }
    const { store } = setup({ 'GET /baskets/current': () => basket([linked, { ...otherLine, imageUrl: null, pageUrl: null }]) })

    await store.load()

    expect(store.lines.value.map(item => [item.imageUrl, item.pageUrl])).toEqual([['https://cdn.test/bee.webp', '/books/bee'], [null, null]])
  })

  it('changes the quantity of a line', async () => {
    const thrice = { ...line, quantity: 3, total: 3897 }
    const { api, store } = setup({
      'GET /baskets/current': () => basket([line]),
      [`PATCH ${line['@id']}`]: () => thrice,
      [`GET ${basketIri}`]: () => basket([thrice]),
    })

    await store.load()
    await store.setQuantity(line['@id'], 3)

    expect(api.bodies[`PATCH ${line['@id']}`]).toEqual([{ quantity: 3 }])
    expect(store.quantityOf(variantIri)).toBe(3)
    expect(store.subtotal.value).toBe(3897)
  })

  it('reports why a quantity was refused and keeps the basket as it was', async () => {
    const { store } = setup({
      'GET /baskets/current': () => basket([line]),
      [`PATCH ${line['@id']}`]: () => {
        throw httpError(422, { violations: [{ propertyPath: 'quantity', message: 'You can buy up to 99 of each item.' }] })
      },
    })

    await store.load()
    await expect(store.setQuantity(line['@id'], 100)).rejects.toThrow()

    expect(store.error.value).toBe('You can buy up to 99 of each item.')
    expect(store.quantityOf(variantIri)).toBe(1)
  })

  it('removes a line', async () => {
    const { api, store } = setup({
      'GET /baskets/current': () => basket([line]),
      [`DELETE ${line['@id']}`]: () => undefined,
      [`GET ${basketIri}`]: () => basket(),
    })

    await store.load()
    await store.remove(line['@id'])

    expect(api.calls).toContain(`DELETE ${line['@id']}`)
    expect(store.itemCount.value).toBe(0)
  })

  it('reloads the basket when a line is already gone', async () => {
    const { store } = setup({
      'GET /baskets/current': () => basket([line]),
      [`DELETE ${line['@id']}`]: () => {
        throw httpError(404)
      },
      [`GET ${basketIri}`]: () => basket(),
    })

    await store.load()
    await store.remove(line['@id'])

    expect(store.lines.value).toEqual([])
    expect(store.error.value).toBeNull()
  })

  it('reports the API\'s violation messages for a refused request', async () => {
    const { store } = setup({
      'POST /baskets': () => basket(),
      [`POST ${basketIri}/lines`]: () => {
        throw httpError(422, { violations: [{ propertyPath: 'variant', message: 'This variant is not available.' }], detail: 'variant: This variant is not available.' })
      },
    })

    await expect(store.add(variantIri)).rejects.toThrow()

    expect(store.error.value).toBe('This variant is not available.')
    expect(store.loading.value).toBe(false)
  })

  it('never shows the API\'s detail, only a generic message, for a server error or a refusal without violations', async () => {
    const { store } = setup({
      'POST /baskets': [() => {
        throw httpError(500, { detail: 'SQLSTATE[42P01]: relation "ecommerce_basket" does not exist' })
      }, () => {
        throw httpError(403, { detail: 'Access Denied.' })
      }],
    })

    await expect(store.add(variantIri)).rejects.toThrow()
    expect(store.error.value).toBe('Your basket could not be updated. Please try again.')

    await expect(store.add(variantIri)).rejects.toThrow()
    expect(store.error.value).toBe('Your basket could not be updated. Please try again.')
  })

  it('applies a coupon and shows the discount', async () => {
    const { api, store } = setup({
      'GET /baskets/current': () => basket([line]),
      [`POST ${basketIri}/coupon`]: () => basket([line], { couponCode: 'SPRING', discount: 300, total: 999 }),
    })

    await store.load()
    await store.applyCoupon('spring ')

    expect(api.bodies[`POST ${basketIri}/coupon`]).toEqual([{ code: 'spring' }])
    expect(store.couponCode.value).toBe('SPRING')
    expect(store.discount.value).toBe(300)
    expect(store.total.value).toBe(999)
  })

  it('keeps the basket as it was when a coupon is refused', async () => {
    const { store } = setup({
      'GET /baskets/current': () => basket([line]),
      [`POST ${basketIri}/coupon`]: () => {
        throw httpError(422, { violations: [{ propertyPath: 'code', message: 'This code is not valid.' }] })
      },
    })

    await store.load()

    await expect(store.applyCoupon('NOPE')).rejects.toMatchObject({ message: 'This code is not valid.' })
    expect(store.couponCode.value).toBeNull()
    expect(store.total.value).toBe(1299)
  })

  it('removes the coupon', async () => {
    const { api, store } = setup({
      'GET /baskets/current': () => basket([line], { couponCode: 'SPRING', discount: 300, total: 999 }),
      [`DELETE ${basketIri}/coupon`]: () => undefined,
      [`GET ${basketIri}`]: () => basket([line]),
    })

    await store.load()
    await store.removeCoupon()

    expect(api.calls).toContain(`DELETE ${basketIri}/coupon`)
    expect(store.couponCode.value).toBeNull()
    expect(store.total.value).toBe(1299)
  })

  it('shows only a generic message when the basket cannot be read after the coupon was removed', async () => {
    const { store } = setup({
      'GET /baskets/current': () => basket([line], { couponCode: 'SPRING', discount: 300, total: 999 }),
      [`DELETE ${basketIri}/coupon`]: () => undefined,
      [`GET ${basketIri}`]: () => {
        throw httpError(500, { detail: 'SQLSTATE[08006]: connection failure' })
      },
    })

    await store.load()

    await expect(store.removeCoupon()).rejects.toMatchObject({ message: 'This code could not be removed. Please try again.' })
  })

  it('shows only a generic message when a basket for the coupon cannot be created', async () => {
    const { store } = setup({
      'POST /baskets': () => {
        throw httpError(500, { detail: 'SQLSTATE[08006]: connection failure' })
      },
    })

    await expect(store.applyCoupon('SPRING')).rejects.toMatchObject({ message: 'This code could not be applied. Please try again.' })
  })

  it('shows why a coupon no longer applies', async () => {
    const { store } = setup({ 'GET /baskets/current': () => basket([line], { couponCode: 'BIG', couponProblem: 'Spend at least £20.00 to use this code.' }) })

    await store.load()

    expect(store.couponProblem.value).toBe('Spend at least £20.00 to use this code.')
  })

  it('counts each change to the basket', async () => {
    const { store } = setup({
      'GET /baskets/current': () => basket(),
      'POST /baskets': () => basket(),
      [`POST ${basketIri}/lines`]: () => line,
      [`GET ${basketIri}`]: () => basket([line]),
    })

    await store.load()
    const before = store.revision.value
    await store.add(variantIri)

    expect(store.revision.value).toBe(before + 1)
  })

  it('forgets the basket on reset, ignoring a load still in flight', async () => {
    const loaded = deferred<BasketResource>()
    const { store } = setup({ 'GET /baskets/current': () => loaded.promise })

    const loading = store.load()
    store.reset()
    loaded.resolve(basket([line]))
    await loading

    expect(store.lines.value).toEqual([])
    expect(store.loading.value).toBe(false)
  })
})
