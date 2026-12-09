import { describe, expect, it } from 'vitest'
import { browserData, createCheckoutApi, orderIdOf } from '../src/runtime/checkout/api'
import { normaliseBillingAddress, validateBillingAddress } from '../src/runtime/checkout/billing'
import type { ApiRequestOptions } from '../src/runtime/basket/types'

const address = { firstName: 'Ada', lastName: 'Lovelace', address1: '1 St James’s Square', address2: '', city: 'London', postalCode: 'SW1Y 4JU', country: 'GB', state: '' }

describe('validateBillingAddress', () => {
  it('accepts a complete address', () => {
    expect(validateBillingAddress(address)).toEqual({})
  })

  it('needs a name, the first address line, the city, the postcode and a country', () => {
    expect(validateBillingAddress({ ...address, firstName: ' ', lastName: '', address1: '', city: '', postalCode: '', country: '' })).toEqual({
      firstName: 'Enter your first name.',
      lastName: 'Enter your last name.',
      address1: 'Enter the first line of your address.',
      city: 'Enter your town or city.',
      postalCode: 'Enter your postcode.',
      country: 'Choose your country.',
    })
  })

  it('needs no postcode for Ireland and a state for the United States', () => {
    expect(validateBillingAddress({ ...address, country: 'IE', postalCode: '' })).toEqual({})
    expect(validateBillingAddress({ ...address, country: 'US', postalCode: '10001', state: '' })).toEqual({ state: 'Choose your state.' })
  })

  it('keeps to the API\'s lengths', () => {
    expect(validateBillingAddress({ ...address, city: 'x'.repeat(81), postalCode: 'x'.repeat(21) })).toEqual({
      city: 'Use 80 characters or fewer.',
      postalCode: 'Use 20 characters or fewer.',
    })
  })
})

describe('normaliseBillingAddress', () => {
  it('trims the fields, drops empty optional ones and the state outside the US', () => {
    expect(normaliseBillingAddress({ ...address, firstName: ' Ada ', address2: ' ', state: 'NY', country: 'gb' })).toEqual({
      firstName: 'Ada',
      lastName: 'Lovelace',
      address1: '1 St James’s Square',
      city: 'London',
      postalCode: 'SW1Y 4JU',
      country: 'GB',
    })
    expect(normaliseBillingAddress({ ...address, country: 'US', state: 'ny' })).toMatchObject({ country: 'US', state: 'NY' })
  })
})

describe('browserData', () => {
  it('describes the browser for 3-D Secure', () => {
    const fakeWindow = {
      navigator: { language: 'en-GB', userAgent: 'Test/1.0', javaEnabled: () => false },
      screen: { colorDepth: 30, height: 900, width: 1440 },
    } as unknown as Window
    const data = browserData(fakeWindow, new Date('2026-07-01T12:00:00Z'))

    expect(data).toEqual({
      javascriptEnabled: true,
      javaEnabled: false,
      language: 'en-GB',
      colorDepth: 30,
      screenHeight: 900,
      screenWidth: 1440,
      timezoneOffset: new Date('2026-07-01T12:00:00Z').getTimezoneOffset(),
      userAgent: 'Test/1.0',
    })
  })
})

describe('createCheckoutApi', () => {
  function recorder(response: unknown = {}) {
    const calls: { path: string, options: ApiRequestOptions }[] = []
    const request = async <T>(path: string, options: ApiRequestOptions = {}) => {
      calls.push({ path, options })
      return response as T
    }
    return { calls, request }
  }

  it('places the order with a new idempotency key each time', async () => {
    const { calls, request } = recorder({ '@id': '/_api/orders/o1' })
    let key = 0
    const checkout = createCheckoutApi(request, () => `key-${++key}`)

    await checkout.placeOrder(address)
    await checkout.placeOrder(address)

    expect(calls.map(call => [call.path, call.options.method, call.options.headers])).toEqual([
      ['/checkout', 'POST', { 'idempotency-key': 'key-1' }],
      ['/checkout', 'POST', { 'idempotency-key': 'key-2' }],
    ])
    expect(calls[0]?.options.body).toEqual({ billingAddress: normaliseBillingAddress(address) })
  })

  it('sends the customer\'s notes with the order, trimmed, and leaves out blank ones', async () => {
    const { calls, request } = recorder({ '@id': '/_api/orders/o1' })
    const checkout = createCheckoutApi(request, () => 'key')

    await checkout.placeOrder(address, '  Gift for Sam\n ')
    await checkout.placeOrder(address, ' \n ')

    expect(calls[0]?.options.body).toEqual({ billingAddress: normaliseBillingAddress(address), notes: 'Gift for Sam' })
    expect(calls[1]?.options.body).toEqual({ billingAddress: normaliseBillingAddress(address) })
  })

  it('lists the enabled payment methods', async () => {
    const methods = [{ code: 'card', name: 'Card', description: null, gatewayFactory: 'acme', kind: 'card', publicConfig: { sandbox: true } }]
    const { calls, request } = recorder({ member: methods })

    expect(await createCheckoutApi(request).paymentMethods()).toEqual(methods)
    expect(calls).toEqual([{ path: '/payment_methods', options: {} }])
  })

  it('prepares a payment with the method and anything the method needs, giving back its client data', async () => {
    const { calls, request } = recorder({ method: 'apple', clientData: { merchantSessionKey: 'msk' } })
    const checkout = createCheckoutApi(request)

    expect(await checkout.preparePayment('/_api/orders/o1', 'apple', { validationUrl: 'https://apple.test/validate', domain: 'shop.test' })).toEqual({ merchantSessionKey: 'msk' })
    expect(await checkout.preparePayment('/_api/orders/o1', 'card')).toEqual({ merchantSessionKey: 'msk' })

    expect(calls.map(call => [call.path, call.options])).toEqual([
      ['/_api/orders/o1/payments/prepare', { method: 'POST', body: { validationUrl: 'https://apple.test/validate', domain: 'shop.test', method: 'apple' } }],
      ['/_api/orders/o1/payments/prepare', { method: 'POST', body: { method: 'card' } }],
    ])
  })

  it('starts a payment with the method, its payload, the browser, the agreements and a new idempotency key', async () => {
    const { calls, request } = recorder({ paymentId: 'p1', status: 'succeeded', statusDetail: null, action: null })
    let key = 0
    const checkout = createCheckoutApi(request, () => `key-${++key}`)
    const browser = browserData({ navigator: { language: 'en', userAgent: 'UA', javaEnabled: () => false }, screen: { colorDepth: 24, height: 1, width: 1 } } as unknown as Window)

    await checkout.startPayment('/_api/orders/o1', { method: 'card', payload: { merchantSessionKey: 'msk', cardIdentifier: 'card' }, browser, immediateAccessConsent: true, termsAccepted: true })
    await checkout.startPayment('/_api/orders/o1', { method: 'paypal' })

    expect(calls).toEqual([
      { path: '/_api/orders/o1/payments', options: { method: 'POST', body: { method: 'card', payload: { merchantSessionKey: 'msk', cardIdentifier: 'card' }, browser, immediateAccessConsent: true, termsAccepted: true }, headers: { 'idempotency-key': 'key-1' } } },
      { path: '/_api/orders/o1/payments', options: { method: 'POST', body: { method: 'paypal', payload: {}, browser: null, immediateAccessConsent: false, termsAccepted: false }, headers: { 'idempotency-key': 'key-2' } } },
    ])
  })

  it('takes the billing address of the customer\'s last order', async () => {
    const { calls, request } = recorder({ member: [{ '@id': '/_api/orders/o2', billingAddress: address }] })

    expect(await createCheckoutApi(request).lastBillingAddress()).toEqual(address)
    expect(calls.map(call => call.path)).toEqual(['/orders?mine=true'])
  })
})

describe('orderIdOf', () => {
  it('is the last segment of the order IRI', () => {
    expect(orderIdOf('/_api/orders/0b8f-11')).toBe('0b8f-11')
  })
})
