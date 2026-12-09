import { nextTick } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { $fetch } from 'ofetch'
import { apiOrigin, createApiRequest, resolveApiUrl } from '../src/runtime/basket/api'
import { followSession } from '../src/runtime/basket/session'
import { useBasket } from '../src/runtime/composables/useBasket'
import { useEcommerceConfig } from '../src/runtime/composables/useEcommerceConfig'
import { cwa, resetNuxt, runtimeConfig } from './stubs/imports'
import { api, basket, basketIri, current, line, routeApi, variantIri } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

describe('useBasket', () => {
  beforeEach(() => resetNuxt())

  it('shares one basket across the app', () => {
    expect(useBasket()).toBe(useBasket())
  })

  it('sends credentials and JSON-LD to the API, keeping nothing in browser storage', async () => {
    routeApi({
      [current]: () => {
        throw Object.assign(new Error('HTTP 404'), { status: 404 })
      },
      [`POST ${api}/_api/baskets`]: () => basket(),
      [`POST ${api}${basketIri}/lines`]: () => line,
      [`GET ${api}${basketIri}`]: () => basket([line]),
    })

    await useBasket().load()
    await useBasket().add(variantIri)

    expect(vi.mocked($fetch)).toHaveBeenCalledWith(`${api}${basketIri}/lines`, {
      method: 'POST',
      body: { variant: variantIri },
      credentials: 'include',
      headers: { 'accept': 'application/ld+json', 'content-type': 'application/ld+json' },
    })
    expect(localStorage.length).toBe(0)
  })
})

describe('followSession', () => {
  beforeEach(() => resetNuxt())

  it('forgets the basket on sign-out and reloads it on sign-in', async () => {
    cwa.signInAs('reader@example.com')
    const calls = routeApi({ [current]: [() => basket([line]), () => basket([line])] })
    const store = useBasket()
    await store.load()
    followSession(store, cwa.auth.signedIn)

    cwa.signOutNow()
    await nextTick()
    expect(store.lines.value).toEqual([])

    cwa.signInAs('reader@example.com')
    await nextTick()
    await vi.waitFor(() => expect(store.itemCount.value).toBe(1))
    expect(calls.filter(call => call.key === current)).toHaveLength(2)
  })
})

describe('useEcommerceConfig', () => {
  beforeEach(() => resetNuxt())

  it('falls back to the CWA browser API URL and the module defaults', () => {
    const saved = runtimeConfig.public.ecommerce
    runtimeConfig.public.ecommerce = { locale: 'en-GB' }
    runtimeConfig.public.cwa = { apiUrlBrowser: 'https://example.com/_api' }
    try {
      expect(useEcommerceConfig()).toEqual({
        locale: 'en-GB',
        currency: 'GBP',
        apiUrl: 'https://example.com/_api',
        basketPath: '/basket',
        checkoutPath: '/checkout',
        accountPath: '/account',
        accountMenu: [
          { section: 'dashboard', label: 'Dashboard', path: '/account' },
          { section: 'profile', label: 'Personal information', path: '/account/profile' },
          { section: 'addresses', label: 'Address book', path: '/account/addresses' },
          { section: 'orders', label: 'Order history', path: '/account/orders' },
        ],
        accountHeadings: { dashboard: { title: 'My account' }, profile: { title: 'Your profile' }, password: { title: 'Change password' }, addresses: { title: 'Address book' }, orders: { title: 'Order history' }, order: { title: 'Order' }, receipt: { title: 'Receipt' } },
        accountHomeLabel: 'Home',
        registerForm: '',
        changePasswordForm: '',
        vatLabel: '',
        paymentProcessor: '',
        paymentGateway: '',
        cardBrands: ['visa', 'mastercard'],
        paymentInfoPath: '',
        paymentInfoLabel: '',
        paymentMerchantName: '',
        downloadNotice: '',
        receiptLabel: 'Download receipt',
        commonCountries: [],
        productLabel: { singular: 'product', plural: 'products' },
      })
    }
    finally {
      runtimeConfig.public.ecommerce = saved
      delete runtimeConfig.public.cwa
    }
  })
})

describe('resolveApiUrl', () => {
  it('requests IRIs from the API origin and other paths under the API prefix', () => {
    expect(resolveApiUrl('https://example.com/_api', '/_api/baskets/1')).toBe('https://example.com/_api/baskets/1')
    expect(resolveApiUrl('https://example.com/_api/', '/baskets')).toBe('https://example.com/_api/baskets')
    expect(resolveApiUrl('https://api.example.com', '/baskets')).toBe('https://api.example.com/baskets')
    expect(resolveApiUrl('/_api', '/baskets')).toBe('/_api/baskets')
    expect(resolveApiUrl('https://example.com/_api', 'https://example.com/_api/orders/1')).toBe('https://example.com/_api/orders/1')
  })

  it('refuses a URL outside the API origin', () => {
    expect(() => resolveApiUrl('https://example.com/_api', 'https://evil.test/_api/baskets')).toThrow()
    expect(() => resolveApiUrl('https://example.com/_api', '//evil.test/_api/baskets')).toThrow()
    expect(() => resolveApiUrl('https://example.com/_api', 'http://example.com/_api/baskets')).toThrow()
    expect(() => resolveApiUrl('/_api', 'https://evil.test/baskets')).toThrow()
    expect(() => resolveApiUrl('https://example.com/_api', 'baskets')).toThrow()
  })
})

describe('createApiRequest', () => {
  beforeEach(() => resetNuxt())

  it('never sends a credentialed request outside the API origin', async () => {
    const request = createApiRequest('https://example.com/_api')

    await expect(request('https://evil.test/_api/baskets')).rejects.toThrow()

    expect(vi.mocked($fetch)).not.toHaveBeenCalled()
  })

  it('sends the headers given', async () => {
    routeApi({ [`POST ${api}/_api/checkout`]: () => ({}) })

    await createApiRequest(`${api}/_api`)('/checkout', { method: 'POST', body: {}, headers: { 'idempotency-key': 'k1' } })

    expect(vi.mocked($fetch).mock.calls[0]?.[1]).toMatchObject({ headers: { 'idempotency-key': 'k1', 'accept': 'application/ld+json' } })
  })
})

describe('apiOrigin', () => {
  it('is the API URL\'s origin, or the page\'s for a relative API URL', () => {
    expect(apiOrigin('https://api.example.com/_api', 'https://example.com')).toBe('https://api.example.com')
    expect(apiOrigin('/_api', 'https://example.com')).toBe('https://example.com')
  })
})
