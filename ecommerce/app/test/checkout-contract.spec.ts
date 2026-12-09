import { describe, expect, it, vi } from 'vitest'
import type { ApiRequest } from '../src/runtime/basket/types'
import { createCheckoutApi } from '../src/runtime/checkout/api'
import contract from './contract/checkout-requests.json'

const orderIri = '/orders/00000000-0000-4000-8000-000000000001'

function api() {
  const request = vi.fn(async () => ({}))
  const sent = () => {
    const [path, options] = request.mock.calls[0] as unknown as [string, { method?: string, body?: unknown } | undefined]
    return { method: options?.method ?? 'GET', path, ...(options?.body ? { body: options.body } : {}) }
  }
  return { checkout: createCheckoutApi(request as unknown as ApiRequest), sent }
}

describe('the requests the API is tested to accept', () => {
  it('reads the payment methods', async () => {
    const { checkout, sent } = api()
    await checkout.paymentMethods()
    expect(sent()).toEqual(contract.paymentMethods)
  })

  it('prepares a payment', async () => {
    const { checkout, sent } = api()
    await checkout.preparePayment(orderIri, 'card')
    expect(sent()).toEqual(contract.preparePayment)
  })

  it('starts a payment', async () => {
    const { checkout, sent } = api()
    await checkout.startPayment(orderIri, contract.startPayment.body)
    expect(sent()).toEqual(contract.startPayment)
  })
})
