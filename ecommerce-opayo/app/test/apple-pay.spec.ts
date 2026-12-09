import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import OpayoApplePayButton from '../src/runtime/components/ApplePayButton.vue'
import { applePayAvailable } from '../src/runtime/apple-pay'
import { resetNuxt, runtimeConfig } from './stubs/imports'
import { global, httpError } from './support'
import { installFakeApplePay } from './fake-apple-pay'

const order = { '@id': '/_api/orders/o1', number: 'SHOP-000001', state: 'awaiting_payment', email: 'reader@example.com', currency: 'GBP', subtotal: 1299, discount: 0, total: 1299, lines: [], payments: [] }
const method = { code: 'apple-pay', name: 'Apple Pay', description: null, gatewayFactory: 'opayo', kind: 'apple_pay', publicConfig: {} }
const applePaySession = { epochTimestamp: 1, expiresAt: 2, merchantSessionIdentifier: 'msi', nonce: 'n', merchantIdentifier: 'mid', domainName: 'shop.test', displayName: 'A Shop', signature: 'sig' }
const token = { paymentData: { version: 'EC_v1', data: 'encrypted', signature: 's', header: { applicationData: 'app' } }, paymentMethod: { displayName: 'Visa 0006', network: 'Visa', type: 'debit' }, transactionIdentifier: 't1' }

let apple: ReturnType<typeof installFakeApplePay>
let wrapper: VueWrapper | undefined

function mountButton(props: Record<string, unknown> = {}) {
  const submit = vi.fn(async () => ({ paymentId: 'p1', status: 'succeeded', statusDetail: null, action: null }))
  const prepare = vi.fn(async () => ({ merchantSessionKey: 'msk-1', applePaySession: { ...applePaySession, status: 'OK', statusDetail: 'Session created', sessionValidationToken: 'svt' } }))
  const requireAgreements = vi.fn(() => true)
  wrapper = mount(OpayoApplePayButton, { props: { order, method, prepare, submit, requireAgreements, busy: false, ...props }, global, attachTo: document.body })
  return { submit: (props.submit ?? submit) as typeof submit, prepare: (props.prepare ?? prepare) as typeof prepare, requireAgreements: (props.requireAgreements ?? requireAgreements) as typeof requireAgreements }
}

describe('applePayAvailable', () => {
  afterEach(() => apple?.uninstall())

  it('is true only where Apple Pay can make payments', () => {
    expect(applePayAvailable()).toBe(false)
    apple = installFakeApplePay({ canMakePayments: false })
    expect(applePayAvailable()).toBe(false)
    apple = installFakeApplePay({ canMakePayments: () => {
      throw new Error('insecure')
    } })
    expect(applePayAvailable()).toBe(false)
    apple = installFakeApplePay()
    expect(applePayAvailable()).toBe(true)
  })
})

describe('OpayoApplePayButton', () => {
  beforeEach(() => {
    resetNuxt()
    apple = installFakeApplePay()
  })
  afterEach(() => {
    wrapper?.unmount()
    wrapper = undefined
    apple.uninstall()
    ;(runtimeConfig.public.ecommerce as Record<string, unknown>).paymentMerchantName = ''
    document.body.innerHTML = ''
  })

  it('is Apple\'s button, labelled for screen readers', () => {
    mountButton()

    const button = wrapper!.get('button')
    expect(button.classes()).toContain('ecommerce-apple-pay-button')
    expect(button.attributes('aria-label')).toBe('Pay with Apple Pay')
    expect(button.attributes('type')).toBe('button')
  })

  it('opens Apple Pay\'s sheet for the order total, with the merchant\'s name', async () => {
    ;(runtimeConfig.public.ecommerce as Record<string, unknown>).paymentMerchantName = 'A Shop'
    mountButton()

    await wrapper!.get('button').trigger('click')

    expect(apple.sessions).toHaveLength(1)
    const [session] = apple.sessions
    expect(session!.version).toBe(3)
    expect(session!.request).toEqual({
      countryCode: 'GB',
      currencyCode: 'GBP',
      supportedNetworks: ['visa', 'masterCard', 'amex', 'maestro'],
      merchantCapabilities: ['supports3DS'],
      total: { label: 'A Shop', amount: '12.99', type: 'final' },
    })
    expect(session!.began).toBe(true)
  })

  it('takes the country and networks from the method', async () => {
    mountButton({ method: { ...method, publicConfig: { countryCode: 'IE', supportedNetworks: ['visa'] } } })

    await wrapper!.get('button').trigger('click')

    expect(apple.sessions[0]!.request).toMatchObject({ countryCode: 'IE', supportedNetworks: ['visa'], total: { label: 'Apple Pay' } })
  })

  it('does not open the sheet until the agreements are ticked', async () => {
    const { prepare } = mountButton({ requireAgreements: vi.fn(() => false) })

    await wrapper!.get('button').trigger('click')

    expect(apple.sessions).toHaveLength(0)
    expect(prepare).not.toHaveBeenCalled()
  })

  it('does nothing while a payment is in progress', async () => {
    mountButton({ busy: true })

    await wrapper!.get('button').trigger('click')

    expect(apple.sessions).toHaveLength(0)
    expect(wrapper!.get('button').attributes('disabled')).toBeDefined()
  })

  it('has the API validate the merchant, then passes Apple\'s session to the sheet without Opayo\'s own fields', async () => {
    const { prepare } = mountButton()
    await wrapper!.get('button').trigger('click')
    const [session] = apple.sessions

    await session!.onvalidatemerchant!({ validationURL: 'https://apple-pay-gateway.apple.com/paymentservices/startSession' })
    await flushPromises()

    expect(prepare).toHaveBeenCalledWith({ validationUrl: 'https://apple-pay-gateway.apple.com/paymentservices/startSession', domain: window.location.hostname })
    expect(session!.validated).toEqual(applePaySession)
  })

  it('pays with Apple\'s payment data and tells the sheet it succeeded', async () => {
    const { submit } = mountButton()
    await wrapper!.get('button').trigger('click')
    const [session] = apple.sessions
    await session!.onvalidatemerchant!({ validationURL: 'https://apple.test/validate' })
    await flushPromises()

    await session!.onpaymentauthorized!({ payment: { token } })
    await flushPromises()

    expect(submit).toHaveBeenCalledWith({ merchantSessionKey: 'msk-1', paymentData: token.paymentData, displayName: 'Visa 0006', sessionValidationToken: 'svt' })
    expect(session!.completed).toBe(0)
  })

  it.each([
    [{ paymentId: 'p1', status: 'failed', statusDetail: null, action: null }],
    [null],
  ])('tells the sheet the payment failed when it was not taken (%j)', async (result) => {
    mountButton({ submit: vi.fn(async () => result) })
    await wrapper!.get('button').trigger('click')
    const [session] = apple.sessions
    await session!.onvalidatemerchant!({ validationURL: 'https://apple.test/validate' })
    await flushPromises()

    await session!.onpaymentauthorized!({ payment: { token } })
    await flushPromises()

    expect(session!.completed).toBe(1)
  })

  it('closes the sheet and says so when Apple Pay could not be started', async () => {
    const { submit } = mountButton({ prepare: vi.fn(async () => {
      throw httpError(502)
    }) })
    await wrapper!.get('button').trigger('click')
    const [session] = apple.sessions

    await session!.onvalidatemerchant!({ validationURL: 'https://apple.test/validate' })
    await flushPromises()

    expect(session!.aborted).toBe(true)
    expect(wrapper!.get('[role="alert"]').text()).toBe('Apple Pay could not be started. Please try again or choose another way to pay.')
    expect(submit).not.toHaveBeenCalled()
  })
})
