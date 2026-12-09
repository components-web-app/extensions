import { describe, expect, it, vi } from 'vitest'
import { defineComponent } from 'vue'
import { entryFor, usableMethods, type PaymentMethodRegistry } from '../src/runtime/payment/registry'
import { paymentMethodRegistry } from '../src/runtime/payment/builtins'
import OfflinePayment from '../src/runtime/components/OfflinePayment.vue'
import type { OrderResource, PaymentMethodResource } from '../src/runtime/checkout/types'

const Card = defineComponent({ name: 'Card', render: () => null })
const Wallet = defineComponent({ name: 'Wallet', render: () => null })
const Offline = defineComponent({ name: 'Offline', render: () => null })

function method(code: string, gatewayFactory: string, kind: string): PaymentMethodResource {
  return { code, name: code, gatewayFactory, kind, publicConfig: {} }
}

const order = { '@id': '/_api/orders/o1' } as OrderResource

describe('entryFor', () => {
  const registry: PaymentMethodRegistry = {
    'acme:card': { component: Card, payButton: true },
    'offline': { component: Offline, payButton: true },
  }

  it('finds a method\'s component by its gateway and kind, else by its kind alone', () => {
    expect(entryFor(registry, method('card', 'acme', 'card'))?.component).toBe(Card)
    expect(entryFor(registry, method('bank', 'offline', 'offline'))?.component).toBe(Offline)
    expect(entryFor(registry, method('bank', 'acme', 'offline'))?.component).toBe(Offline)
  })

  it('finds nothing for a method no component takes', () => {
    expect(entryFor(registry, method('card', 'stripe', 'card'))).toBeUndefined()
  })
})

describe('usableMethods', () => {
  it('keeps the methods in the API\'s order, without those that have no component or cannot run here', async () => {
    const registry: PaymentMethodRegistry = {
      'acme:card': { component: Card, payButton: true },
      'acme:apple_pay': { component: Wallet, available: () => false },
      'acme:google_pay': { component: Wallet, available: async () => true },
      'acme:paypal': { component: Wallet, available: () => {
        throw new Error('no')
      } },
      'offline': { component: Offline, available: async () => {
        throw new Error('no')
      } },
    }
    const methods = [
      method('google', 'acme', 'google_pay'),
      method('apple', 'acme', 'apple_pay'),
      method('stripe', 'stripe', 'card'),
      method('card', 'acme', 'card'),
      method('paypal', 'acme', 'paypal'),
      method('bank', 'offline', 'offline'),
    ]

    const usable = await usableMethods(methods, registry, { order })

    expect(usable.map(({ method }) => method.code)).toEqual(['google', 'card'])
  })

  it('asks each method whether it can run with the method and the order', async () => {
    const available = vi.fn(() => true)
    const google = method('google', 'acme', 'google_pay')

    await usableMethods([google], { 'acme:google_pay': { component: Wallet, available } }, { order })

    expect(available).toHaveBeenCalledWith(google, { order })
  })

  it('gives up on a method that does not say in time', async () => {
    vi.useFakeTimers()
    const registry: PaymentMethodRegistry = { 'acme:google_pay': { component: Wallet, available: () => new Promise(() => undefined) }, 'acme:card': { component: Card } }

    const usable = usableMethods([method('google', 'acme', 'google_pay'), method('card', 'acme', 'card')], registry, { order }, 3000)
    await vi.advanceTimersByTimeAsync(3000)

    expect((await usable).map(({ method }) => method.code)).toEqual(['card'])
    vi.useRealTimers()
  })
})

describe('paymentMethodRegistry', () => {
  it('has only the offline method built in: providers add their own', () => {
    const registry = paymentMethodRegistry({})

    expect(Object.keys(registry)).toEqual(['offline'])
    expect(registry.offline).toEqual({ component: OfflinePayment, payButton: true, payLabel: 'Place order' })
  })

  it('lets the site add methods and replace the built-in ones', () => {
    const registry = paymentMethodRegistry({ 'offline': { component: Card }, 'stripe:card': { component: Wallet, payButton: true } })

    expect(registry.offline).toEqual({ component: Card })
    expect(registry['stripe:card']?.component).toBe(Wallet)
  })
})
