import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import OpayoGooglePayButton from '../src/runtime/components/GooglePayButton.vue'
import { GOOGLE_PAY_SCRIPT, googlePayAvailable, resetGooglePay } from '../src/runtime/google-pay'
import { loadScript } from '@cwa/nuxt-ecommerce/runtime'
import { resetNuxt, runtimeConfig } from './stubs/imports'
import { global, httpError } from './support'
import { installFakeGooglePay } from './fake-google-pay'

vi.mock('@cwa/nuxt-ecommerce/runtime', async original => ({
  ...await original<typeof import('@cwa/nuxt-ecommerce/runtime')>(),
  loadScript: vi.fn(async () => undefined),
}))

const order = { '@id': '/_api/orders/o1', number: 'SHOP-000001', state: 'awaiting_payment', email: 'reader@example.com', currency: 'GBP', subtotal: 1299, discount: 0, total: 1299, lines: [], payments: [] }
const method = { code: 'google-pay', name: 'Google Pay', description: null, gatewayFactory: 'opayo', kind: 'google_pay', publicConfig: { gatewayMerchantId: 'gm-1', environment: 'TEST' } }
const cardMethod = {
  type: 'CARD',
  parameters: { allowedAuthMethods: ['PAN_ONLY', 'CRYPTOGRAM_3DS'], allowedCardNetworks: ['AMEX', 'MASTERCARD', 'VISA'] },
}
const paymentData = { apiVersion: 2, apiVersionMinor: 0, paymentMethodData: { type: 'CARD', description: 'Visa •••• 0006', tokenizationData: { type: 'PAYMENT_GATEWAY', token: '{"signature":"s","protocolVersion":"ECv2","signedMessage":"m"}' } } }

let google: ReturnType<typeof installFakeGooglePay>
let wrapper: VueWrapper | undefined

async function mountButton(props: Record<string, unknown> = {}) {
  const submit = vi.fn(async () => ({ paymentId: 'p1', status: 'succeeded', statusDetail: null, action: null }))
  const prepare = vi.fn(async () => ({ merchantSessionKey: 'msk-1' }))
  const requireAgreements = vi.fn(() => true)
  wrapper = mount(OpayoGooglePayButton, { props: { order, method, prepare, submit, requireAgreements, busy: false, ...props }, global, attachTo: document.body })
  await flushPromises()
  return { submit: (props.submit ?? submit) as typeof submit, prepare: (props.prepare ?? prepare) as typeof prepare }
}

function press() {
  ;(wrapper!.get('.gpay-button').element as HTMLButtonElement).click()
}

describe('googlePayAvailable', () => {
  beforeEach(() => {
    resetGooglePay()
    vi.mocked(loadScript).mockClear()
  })
  afterEach(() => google?.uninstall())

  it('loads Google\'s script and asks whether the customer can pay with a card through Opayo', async () => {
    google = installFakeGooglePay()

    expect(await googlePayAvailable(method)).toBe(true)

    expect(vi.mocked(loadScript).mock.calls[0]?.[0]).toBe(GOOGLE_PAY_SCRIPT)
    expect(GOOGLE_PAY_SCRIPT).toBe('https://pay.google.com/gp/p/js/pay.js')
    expect(google.clients).toEqual([{ environment: 'TEST' }])
    expect(google.readyRequests).toEqual([{ apiVersion: 2, apiVersionMinor: 0, allowedPaymentMethods: [cardMethod] }])
  })

  it('uses the production environment only when the method says so', async () => {
    google = installFakeGooglePay()

    await googlePayAvailable({ ...method, publicConfig: { gatewayMerchantId: 'gm-1', environment: 'PRODUCTION' } })
    await googlePayAvailable({ ...method, publicConfig: { gatewayMerchantId: 'gm-1', environment: 'anything' } })

    expect(google.clients).toEqual([{ environment: 'PRODUCTION' }, { environment: 'TEST' }])
  })

  it('is false when Google says no, the script fails or the method has no gateway merchant ID', async () => {
    google = installFakeGooglePay({ ready: false })
    expect(await googlePayAvailable(method)).toBe(false)

    expect(await googlePayAvailable({ ...method, publicConfig: { environment: 'TEST' } })).toBe(false)

    vi.mocked(loadScript).mockRejectedValueOnce(new Error('offline'))
    resetGooglePay()
    expect(await googlePayAvailable(method)).toBe(false)
  })
})

describe('OpayoGooglePayButton', () => {
  beforeEach(() => {
    resetNuxt()
    resetGooglePay()
    google = installFakeGooglePay()
  })
  afterEach(() => {
    wrapper?.unmount()
    wrapper = undefined
    google.uninstall()
    ;(runtimeConfig.public.ecommerce as Record<string, unknown>).paymentMerchantName = ''
    document.body.innerHTML = ''
  })

  it('shows Google\'s own Pay button', async () => {
    await mountButton()

    expect(google.buttons).toHaveLength(1)
    expect(google.buttons[0]).toMatchObject({ buttonType: 'pay', buttonSizeMode: 'fill', buttonColor: 'default' })
    expect(wrapper!.find('.ecommerce-google-pay__button .gpay-button').exists()).toBe(true)
  })

  it('opens Google Pay for the order total through Opayo, then pays with its token', async () => {
    ;(runtimeConfig.public.ecommerce as Record<string, unknown>).paymentMerchantName = 'A Shop'
    const { prepare, submit } = await mountButton({ method: { ...method, publicConfig: { ...method.publicConfig, merchantId: 'BCR2DN4T' } } })

    press()

    expect(google.paymentRequests).toEqual([{
      apiVersion: 2,
      apiVersionMinor: 0,
      allowedPaymentMethods: [{ ...cardMethod, tokenizationSpecification: { type: 'PAYMENT_GATEWAY', parameters: { gateway: 'opayoelavon', gatewayMerchantId: 'gm-1' } } }],
      transactionInfo: { totalPriceStatus: 'FINAL', totalPrice: '12.99', currencyCode: 'GBP', countryCode: 'GB' },
      merchantInfo: { merchantName: 'A Shop', merchantId: 'BCR2DN4T' },
    }])
    expect(prepare).not.toHaveBeenCalled()

    google.answer!.resolve(paymentData)
    await flushPromises()

    expect(prepare).toHaveBeenCalledWith()
    expect(submit).toHaveBeenCalledWith({ merchantSessionKey: 'msk-1', token: paymentData.paymentMethodData.tokenizationData.token })
  })

  it('does not open Google Pay until the agreements are ticked, or while a payment is in progress', async () => {
    await mountButton({ requireAgreements: vi.fn(() => false) })
    press()
    wrapper!.unmount()
    await mountButton({ busy: true })
    press()

    expect(google.paymentRequests).toHaveLength(0)
  })

  it('does nothing when the customer closes Google Pay', async () => {
    const { prepare, submit } = await mountButton()
    press()

    google.answer!.reject({ statusCode: 'CANCELED' })
    await flushPromises()

    expect(prepare).not.toHaveBeenCalled()
    expect(submit).not.toHaveBeenCalled()
    expect(wrapper!.find('[role="alert"]').exists()).toBe(false)
  })

  it('says so when Google Pay or the API could not start the payment', async () => {
    const { submit } = await mountButton({ prepare: vi.fn(async () => {
      throw httpError(502)
    }) })
    press()
    google.answer!.resolve(paymentData)
    await flushPromises()

    expect(submit).not.toHaveBeenCalled()
    expect(wrapper!.get('[role="alert"]').text()).toBe('Google Pay could not be started. Please try again or choose another way to pay.')

    press()
    google.answer!.reject({ statusCode: 'DEVELOPER_ERROR' })
    await flushPromises()
    expect(wrapper!.get('[role="alert"]').text()).toBe('Google Pay could not be started. Please try again or choose another way to pay.')
  })
})
