import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, onTestFinished, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import Checkout from '../src/runtime/components/Checkout.vue'
import CheckoutPage from '../src/runtime/pages/checkout.vue'
import pageSlots from './stubs/ecommerce-slots'
import { useBasket } from '../src/runtime/composables/useBasket'
import { cwa, navigateTo, resetNuxt, useRuntimeConfig } from './stubs/imports'
import { api, basket, basketIri, current, deferred, global, httpError, line, routeApi, type ApiCall } from './support'
import { testProvider } from './fixtures/test-provider'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const orderIri = '/_api/orders/o1'
const address = { firstName: 'Ada', lastName: 'Lovelace', address1: '1 St James’s Square', city: 'London', postalCode: 'SW1Y 4JU', country: 'GB' }

function order(extra: Record<string, unknown> = {}) {
  return { '@id': orderIri, number: 'SHOP-000001', state: 'awaiting_payment', email: 'reader@example.com', currency: 'GBP', subtotal: 1299, discount: 0, total: 1299, billingAddress: address, lines: [], payments: [], ...extra }
}

function session(key: string) {
  return () => ({ method: 'card', clientData: { session: key } })
}

const card = { code: 'card', name: 'Credit or debit card', description: null, gatewayFactory: 'test', kind: 'card', publicConfig: { sandbox: true } }
const paypal = { code: 'paypal', name: 'PayPal', description: 'You will be taken to PayPal to pay.', gatewayFactory: 'test', kind: 'paypal', publicConfig: { sandbox: true } }
const bank = { code: 'bank-transfer', name: 'Bank transfer', description: 'Pay from your bank account.', gatewayFactory: 'offline', kind: 'offline', publicConfig: {} }

function challenge(url = 'https://acs.bank.test') {
  return () => ({ paymentId: 'p1', status: 'challenge', statusDetail: null, action: { type: 'challenge', url, fields: { creq: 'creq', threeDSSessionData: 'p1' }, data: {} } })
}

const placeOrder = `POST ${api}/_api/checkout`
const startSession = `POST ${api}${orderIri}/payments/prepare`
const listMethods = `GET ${api}/_api/payment_methods`
const takePayment = `POST ${api}${orderIri}/payments`
const readOrder = `GET ${api}${orderIri}`
const myOrders = `GET ${api}/_api/orders?mine=true`

const mounted: VueWrapper[] = []

async function mountSignedIn(handlers: Parameters<typeof routeApi>[0]) {
  cwa.signInAs('reader@example.com')
  const calls = routeApi({
    [current]: () => basket([line]),
    [myOrders]: () => ({ member: [order()] }),
    [listMethods]: () => ({ member: [card] }),
    ...handlers,
  })
  const wrapper = mount(Checkout, { global, attachTo: document.body })
  mounted.push(wrapper)
  await flushPromises()
  return { calls, wrapper }
}

async function continueToPayment(wrapper: VueWrapper) {
  await wrapper.get('form[aria-label="Billing details"]').trigger('submit')
  await flushPromises()
}

function payButton(wrapper: VueWrapper) {
  return wrapper.get('button[data-action="pay"]')
}

async function pressPay(wrapper: VueWrapper, token = 'card-1') {
  await payButton(wrapper).trigger('click')
  testProvider.answer({ success: true, token })
  await flushPromises()
}

function ecommerceConfig() {
  return useRuntimeConfig().public.ecommerce as Record<string, unknown>
}

function keysOf(calls: ApiCall[], key: string) {
  return calls.filter(call => call.key === key).map(call => call.options.headers?.['idempotency-key'])
}

describe('Checkout', () => {
  beforeEach(() => {
    resetNuxt()
    testProvider.reset()
    ecommerceConfig().paymentProcessor = 'Example Payments'
  })
  afterEach(() => {
    delete ecommerceConfig().paymentProcessor
    mounted.splice(0).forEach(wrapper => wrapper.unmount())
    vi.restoreAllMocks()
    document.body.innerHTML = ''
  })

  it('asks a signed-out customer to sign in before anything else', async () => {
    routeApi({ [current]: () => basket([line]) })

    const wrapper = mount(Checkout, { global })
    await flushPromises()

    expect(wrapper.find('input[type="password"]').exists()).toBe(true)
    expect(wrapper.find('form[aria-label="Billing details"]').exists()).toBe(false)
    expect(wrapper.find('button[data-action="pay"]').exists()).toBe(false)
  })

  it('takes a signed-in customer from billing details to a paid order', async () => {
    const { calls, wrapper } = await mountSignedIn({
      [placeOrder]: () => order(),
      [startSession]: session('msk-1'),
      [takePayment]: () => ({ paymentId: 'p1', status: 'succeeded' }),
    })

    expect((wrapper.get('input[name="firstName"]').element as HTMLInputElement).value).toBe('Ada')
    await continueToPayment(wrapper)

    const checkout = calls.find(call => call.key === placeOrder)
    expect(checkout?.options.body).toEqual({ billingAddress: address })
    expect(checkout?.options.headers?.['idempotency-key']).toMatch(/^[0-9a-f-]{36}$/)
    expect(testProvider.mounted.map(mounted => mounted.session)).toEqual(['msk-1'])
    expect(payButton(wrapper).text()).toBe('Pay £12.99')

    await pressPay(wrapper)

    const payment = calls.find(call => call.key === takePayment)
    expect(payment?.options.body).toMatchObject({ method: 'card', payload: { session: 'msk-1', token: 'card-1' }, browser: { javascriptEnabled: true } })
    expect(calls.find(call => call.key === startSession)?.options.body).toEqual({ method: 'card' })
    expect(payment?.options.headers?.['idempotency-key']).toMatch(/^[0-9a-f-]{36}$/)
    expect(navigateTo).toHaveBeenCalledWith('/checkout/complete/o1')
  })

  it('resumes payment of an unpaid order from the account, whatever is in the basket', async () => {
    cwa.signInAs('reader@example.com')
    const calls = routeApi({
      [current]: () => basket([]),
      [myOrders]: () => ({ member: [order()] }),
      [listMethods]: () => ({ member: [card] }),
      [readOrder]: () => order({ lines: [{ sku: 'abc-pdf', title: 'Atlas of Coastal Birds', format: 'PDF', unitPrice: 1299, quantity: 1, subtotal: 1299, discount: 0, total: 1299 }] }),
      [startSession]: session('msk-1'),
      [takePayment]: () => ({ paymentId: 'p1', status: 'succeeded' }),
    })
    const wrapper = mount(Checkout, { props: { orderId: 'o1' }, global, attachTo: document.body })
    mounted.push(wrapper)
    await flushPromises()

    expect(wrapper.text()).not.toContain('Your basket is empty')
    expect(wrapper.find('form[aria-label="Billing details"]').exists()).toBe(false)
    expect(wrapper.get('[data-section="billing"] address').text()).toContain('Ada Lovelace')
    expect(wrapper.get('[data-section="billing"]').text()).not.toContain('Change')
    expect(wrapper.get('aside').text()).toContain('Atlas of Coastal Birds')
    expect(payButton(wrapper).text()).toBe('Pay £12.99')

    await pressPay(wrapper)

    expect(calls.filter(call => call.key === placeOrder)).toEqual([])
    expect(navigateTo).toHaveBeenCalledWith('/checkout/complete/o1')
  })

  it('resumes an unpaid order when the session check signs the customer in after the page has loaded', async () => {
    cwa.auth.init.mockImplementationOnce(async () => {
      cwa.signInAs('reader@example.com')
      return undefined
    })
    routeApi({ [current]: () => basket([]), [myOrders]: () => ({ member: [order()] }), [listMethods]: () => ({ member: [card] }), [readOrder]: () => order(), [startSession]: session('msk-1') })
    const wrapper = mount(Checkout, { props: { orderId: 'o1' }, global, attachTo: document.body })
    mounted.push(wrapper)
    await flushPromises()

    expect(cwa.auth.init).toHaveBeenCalled()
    expect(payButton(wrapper).text()).toBe('Pay £12.99')
  })

  it('takes a customer to the confirmation of an order already paid instead of paying it again', async () => {
    cwa.signInAs('reader@example.com')
    routeApi({ [current]: () => basket([line]), [myOrders]: () => ({ member: [] }), [readOrder]: () => order({ state: 'paid' }) })
    const wrapper = mount(Checkout, { props: { orderId: 'o1' }, global, attachTo: document.body })
    mounted.push(wrapper)
    await flushPromises()

    expect(navigateTo).toHaveBeenCalledWith('/checkout/complete/o1')
  })

  it('says when an order can no longer be paid', async () => {
    cwa.signInAs('reader@example.com')
    routeApi({ [current]: () => basket([line]), [myOrders]: () => ({ member: [] }), [readOrder]: () => order({ state: 'cancelled' }) })
    const wrapper = mount(Checkout, { props: { orderId: 'o1' }, global, attachTo: document.body })
    mounted.push(wrapper)
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toBe('This order can no longer be paid. Place a new order from your basket.')
    expect(wrapper.find('button[data-action="pay"]').exists()).toBe(false)
  })

  it('shows what is missing from the billing details without placing the order', async () => {
    const { calls, wrapper } = await mountSignedIn({ [myOrders]: () => ({ member: [] }) })

    await wrapper.get('input[name="firstName"]').setValue('Ada')
    await continueToPayment(wrapper)

    expect(calls.map(call => call.key)).not.toContain(placeOrder)
    expect(wrapper.get('#ecommerce-billing-lastName-error').text()).toBe('Enter your last name.')
    expect(wrapper.get('input[name="lastName"]').attributes('aria-invalid')).toBe('true')
    expect(document.activeElement).toBe(wrapper.get('input[name="lastName"]').element)
  })

  it('shows the API\'s reasons against the billing fields', async () => {
    const { wrapper } = await mountSignedIn({
      [placeOrder]: () => {
        throw httpError(422, { violations: [{ propertyPath: 'billingAddress.postalCode', message: 'This postcode is not valid.' }] })
      },
    })

    await continueToPayment(wrapper)

    expect(wrapper.get('#ecommerce-billing-postalCode-error').text()).toBe('This postcode is not valid.')
    expect(wrapper.find('button[data-action="pay"]').exists()).toBe(false)
  })

  it('shows why the basket cannot be checked out', async () => {
    const { wrapper } = await mountSignedIn({
      [placeOrder]: () => {
        throw httpError(422, { violations: [{ propertyPath: 'couponCode', message: 'This code has expired.' }], detail: 'couponCode: This code has expired.' })
      },
    })

    await continueToPayment(wrapper)

    expect(wrapper.get('[data-section="billing"] [role="alert"]').text()).toBe('This code has expired.')
  })

  it('takes optional extra notes with the order and shows them once it is placed', async () => {
    const { calls, wrapper } = await mountSignedIn({
      [placeOrder]: () => order({ notes: 'Invoice ACME Ltd\nPO 4471' }),
      [startSession]: session('msk-1'),
    })

    const notes = wrapper.get('[data-section="billing"] textarea[name="notes"]')
    expect(wrapper.get(`label[for="${notes.attributes('id')}"]`).text()).toBe('Extra notes (optional)')
    expect(notes.attributes('rows')).toBe('3')
    expect(notes.attributes('maxlength')).toBe('2000')
    expect(notes.attributes('required')).toBeUndefined()
    await notes.setValue('Invoice ACME Ltd\nPO 4471')
    await continueToPayment(wrapper)

    expect(calls.find(call => call.key === placeOrder)?.options.body).toEqual({ billingAddress: address, notes: 'Invoice ACME Ltd\nPO 4471' })
    expect(wrapper.get('[data-section="billing"] .ecommerce-order-notes h3').text()).toBe('Extra notes')
    expect(wrapper.get('[data-section="billing"] .ecommerce-order-notes p').text()).toBe('Invoice ACME Ltd\nPO 4471')

    await wrapper.get('[data-section="billing"] button[type="button"]').trigger('click')
    expect((wrapper.get('textarea[name="notes"]').element as HTMLTextAreaElement).value).toBe('Invoice ACME Ltd\nPO 4471')
  })

  it('shows the API\'s reason against the notes', async () => {
    const { wrapper } = await mountSignedIn({
      [placeOrder]: () => {
        throw httpError(422, { violations: [{ propertyPath: 'notes', message: 'Keep your notes to 2000 characters or fewer.' }] })
      },
    })

    await continueToPayment(wrapper)

    const notes = wrapper.get('textarea[name="notes"]')
    expect(notes.attributes('aria-invalid')).toBe('true')
    expect(wrapper.get(`#${notes.attributes('aria-describedby')}`).text()).toBe('Keep your notes to 2000 characters or fewer.')
    expect(wrapper.find('[data-section="billing"] [role="alert"]').exists()).toBe(false)
    expect(document.activeElement).toBe(notes.element)
  })

  it('goes straight to the confirmation for an order that costs nothing', async () => {
    const { wrapper } = await mountSignedIn({ [placeOrder]: () => order({ state: 'paid', total: 0 }) })

    await continueToPayment(wrapper)

    expect(navigateTo).toHaveBeenCalledWith('/checkout/complete/o1')
    expect(testProvider.mounted).toEqual([])
  })

  it('asks for agreement to immediate access before paying for downloads', async () => {
    const { calls, wrapper } = await mountSignedIn({
      [placeOrder]: () => order({ immediateAccessConsentRequired: true }),
      [startSession]: session('msk-1'),
      [takePayment]: () => ({ paymentId: 'p1', status: 'succeeded' }),
    })
    await continueToPayment(wrapper)
    const consent = wrapper.get('[data-section="pay"] input[type="checkbox"][name="immediateAccessConsent"]')
    expect(wrapper.get(`label[for="${consent.attributes('id')}"]`).text()).toBe('I want my downloads straight away, and I understand that I lose my right to cancel once they are available in my account.')

    await payButton(wrapper).trigger('click')
    await flushPromises()

    expect(wrapper.get('[data-section="pay"] [role="alert"]').text()).toBe('Tick the box to agree to getting your downloads straight away before you pay.')
    expect(testProvider.tokenised).toBe(0)
    expect(calls.filter(call => call.key === takePayment)).toHaveLength(0)

    await consent.setValue(true)
    await pressPay(wrapper)

    expect(calls.find(call => call.key === takePayment)?.options.body).toMatchObject({ immediateAccessConsent: true })
  })

  it('asks for agreement to the terms and conditions when the shop requires it', async () => {
    const { calls, wrapper } = await mountSignedIn({
      [placeOrder]: () => order({ termsAcceptanceRequired: true }),
      [startSession]: session('msk-1'),
      [takePayment]: () => ({ paymentId: 'p1', status: 'succeeded' }),
    })
    await continueToPayment(wrapper)
    expect(wrapper.find('input[name="immediateAccessConsent"]').exists()).toBe(false)
    const terms = wrapper.get('[data-section="pay"] input[type="checkbox"][name="termsAccepted"]')
    const label = wrapper.get(`label[for="${terms.attributes('id')}"]`)
    expect(label.text()).toBe('I agree to the Terms and Conditions (opens in a new tab)')
    expect([label.get('a').attributes('href'), label.get('a').attributes('target'), label.get('a').attributes('rel')]).toEqual(['/terms', '_blank', 'noopener'])

    await payButton(wrapper).trigger('click')
    await flushPromises()

    expect(wrapper.get('[data-section="pay"] [role="alert"]').text()).toBe('Tick the box to agree to the Terms and Conditions before you pay.')
    expect(terms.attributes('aria-invalid')).toBe('true')
    expect(testProvider.tokenised).toBe(0)
    expect(calls.filter(call => call.key === takePayment)).toHaveLength(0)

    await terms.setValue(true)
    await pressPay(wrapper)

    expect(calls.find(call => call.key === takePayment)?.options.body).toMatchObject({ termsAccepted: true, immediateAccessConsent: false })
  })

  it('lets a site link to its own terms', async () => {
    cwa.signInAs('reader@example.com')
    routeApi({
      [current]: () => basket([line]),
      [myOrders]: () => ({ member: [order()] }),
      [listMethods]: () => ({ member: [card] }),
      [placeOrder]: () => order({ termsAcceptanceRequired: true }),
      [startSession]: session('msk-1'),
    })
    const wrapper = mount(Checkout, { global, attachTo: document.body, props: { termsPath: '/conditions', termsLinkLabel: 'Conditions of Sale', termsLabel: 'I accept the' } })
    mounted.push(wrapper)
    await flushPromises()
    await continueToPayment(wrapper)

    const label = wrapper.get(`label[for="${wrapper.get('input[name="termsAccepted"]').attributes('id')}"]`)
    expect(label.text()).toBe('I accept the Conditions of Sale (opens in a new tab)')
    expect(label.get('a').attributes('href')).toBe('/conditions')
  })

  it('shows who processes the payment beside the card form', async () => {
    const { wrapper } = await mountSignedIn({
      [placeOrder]: () => order(),
      [startSession]: session('msk-1'),
    })
    expect(wrapper.find('.ecommerce-payment-assurance').exists()).toBe(false)

    await continueToPayment(wrapper)

    const pay = wrapper.get('[data-section="pay"]')
    expect(pay.get('.ecommerce-payment-assurance__processor').text()).toBe('Payments are processed by Example Payments.')
    const parts = pay.findAll('.ecommerce-payment-assurance, .ecommerce-test-card-form, button[data-action="pay"]').map(found => found.attributes('data-action') ?? found.classes()[0])
    expect(parts).toEqual(['ecommerce-payment-assurance', 'ecommerce-test-card-form', 'pay'])
  })

  it('lets a site replace the payment assurance through its slot', async () => {
    cwa.signInAs('reader@example.com')
    routeApi({
      [current]: () => basket([line]),
      [myOrders]: () => ({ member: [order()] }),
      [listMethods]: () => ({ member: [card] }),
      [placeOrder]: () => order(),
      [startSession]: session('msk-1'),
    })
    const wrapper = mount(Checkout, {
      global,
      attachTo: document.body,
      slots: { 'payment-assurance': '<template #payment-assurance="{ processor, cardBrands }"><p class="site-assurance">{{ processor }}: {{ cardBrands.join(\', \') }}</p></template>' },
    })
    mounted.push(wrapper)
    await flushPromises()
    await continueToPayment(wrapper)

    expect(wrapper.find('.ecommerce-payment-assurance').exists()).toBe(false)
    expect(wrapper.get('[data-section="pay"] .site-assurance').text()).toBe('Example Payments: visa, mastercard')
  })

  it('takes payment without asking when the order has no downloads', async () => {
    const { calls, wrapper } = await mountSignedIn({
      [placeOrder]: () => order({ immediateAccessConsentRequired: false }),
      [startSession]: session('msk-1'),
      [takePayment]: () => ({ paymentId: 'p1', status: 'succeeded' }),
    })
    await continueToPayment(wrapper)

    expect(wrapper.find('input[name="immediateAccessConsent"]').exists()).toBe(false)
    expect(wrapper.find('input[name="termsAccepted"]').exists()).toBe(false)
    await pressPay(wrapper)

    expect(calls.find(call => call.key === takePayment)?.options.body).toMatchObject({ immediateAccessConsent: false, termsAccepted: false })
  })

  it('lets a site word the immediate access agreement', async () => {
    cwa.signInAs('reader@example.com')
    routeApi({
      [current]: () => basket([line]),
      [myOrders]: () => ({ member: [order()] }),
      [listMethods]: () => ({ member: [card] }),
      [placeOrder]: () => order({ immediateAccessConsentRequired: true }),
      [startSession]: session('msk-1'),
    })
    const wrapper = mount(Checkout, { global, attachTo: document.body, props: { immediateAccessConsentLabel: 'Give me my books now.' } })
    mounted.push(wrapper)
    await flushPromises()
    await continueToPayment(wrapper)

    const consent = wrapper.get('input[name="immediateAccessConsent"]')
    expect(wrapper.get(`label[for="${consent.attributes('id')}"]`).text()).toBe('Give me my books now.')
  })

  it('disables Pay while a payment is in flight', async () => {
    let finish!: (value: unknown) => void
    const { calls, wrapper } = await mountSignedIn({
      [placeOrder]: () => order(),
      [startSession]: session('msk-1'),
      [takePayment]: () => new Promise((done) => {
        finish = done
      }),
    })
    await continueToPayment(wrapper)

    await pressPay(wrapper)
    expect(payButton(wrapper).attributes('disabled')).toBeDefined()
    expect(payButton(wrapper).attributes('aria-busy')).toBe('true')
    await payButton(wrapper).trigger('click')

    expect(testProvider.tokenised).toBe(1)
    expect(calls.filter(call => call.key === takePayment)).toHaveLength(1)
    finish({ paymentId: 'p1', status: 'succeeded' })
    await flushPromises()
  })

  it('shows a decline and lets the customer try again with a fresh session and key', async () => {
    const { calls, wrapper } = await mountSignedIn({
      [placeOrder]: () => order(),
      [startSession]: [session('msk-1'), session('msk-2')],
      [takePayment]: [() => ({ paymentId: 'p1', status: 'failed', statusDetail: '2000 : NOTAUTHED' }), () => ({ paymentId: 'p2', status: 'succeeded' })],
    })
    await continueToPayment(wrapper)

    await pressPay(wrapper)

    const alert = wrapper.get('[data-section="pay"] [role="alert"]').text()
    expect(alert).toBe('Your payment was declined. Check your card details and that the billing address is the one your card is registered to, or use another card.')
    expect(alert).not.toContain('NOTAUTHED')
    expect(testProvider.mounted.map(mounted => mounted.session)).toEqual(['msk-1', 'msk-2'])
    expect(payButton(wrapper).attributes('disabled')).toBeUndefined()

    await pressPay(wrapper, 'card-2')

    const [first, second] = keysOf(calls, takePayment)
    expect(first).not.toBe(second)
    expect(calls.filter(call => call.key === takePayment)[1]?.options.body).toMatchObject({ payload: { session: 'msk-2', token: 'card-2' } })
    expect(navigateTo).toHaveBeenCalledWith('/checkout/complete/o1')
  })

  it('shows the card issuer\'s challenge, then re-reads the order before confirming', async () => {
    vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => undefined)
    const { calls, wrapper } = await mountSignedIn({
      [placeOrder]: () => order(),
      [startSession]: session('msk-1'),
      [takePayment]: challenge(),
      [readOrder]: () => order({ state: 'paid' }),
    })
    await continueToPayment(wrapper)
    await pressPay(wrapper)

    expect(document.querySelector('[role="dialog"] iframe')).not.toBeNull()
    expect(navigateTo).not.toHaveBeenCalled()

    window.dispatchEvent(new MessageEvent('message', { origin: 'https://shop.test', data: { paymentId: 'p1', status: 'failed' } }))
    await flushPromises()

    expect(calls.map(call => call.key)).toContain(readOrder)
    expect(document.querySelector('[role="dialog"]')).toBeNull()
    expect(navigateTo).toHaveBeenCalledWith('/checkout/complete/o1')
  })

  it('shows a failed challenge from the order, not the message', async () => {
    vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => undefined)
    const { wrapper } = await mountSignedIn({
      [placeOrder]: () => order(),
      [startSession]: [session('msk-1'), session('msk-2')],
      [takePayment]: challenge(),
      [readOrder]: () => order({ payments: [{ status: 'failed', amount: 1299, currency: 'GBP' }] }),
    })
    await continueToPayment(wrapper)
    await pressPay(wrapper)

    window.dispatchEvent(new MessageEvent('message', { origin: 'https://shop.test', data: { paymentId: 'p1', status: 'succeeded' } }))
    await flushPromises()

    expect(navigateTo).not.toHaveBeenCalled()
    expect(wrapper.get('[data-section="pay"] [role="alert"]').text()).toBe('Your payment was declined. Check your card details and that the billing address is the one your card is registered to, or use another card.')
    expect(testProvider.mounted).toHaveLength(2)
  })

  it('shows the card form\'s field errors from the API and a generic message for a server error', async () => {
    const { wrapper } = await mountSignedIn({
      [placeOrder]: () => order(),
      [startSession]: [session('msk-1'), session('msk-2'), session('msk-3')],
      [takePayment]: [() => {
        throw httpError(422, { violations: [{ propertyPath: 'payload.token', message: 'The card token has expired.' }] })
      }, () => {
        throw httpError(500, { detail: 'The provider said: Invalid vendor' })
      }],
    })
    await continueToPayment(wrapper)

    await pressPay(wrapper)
    expect(wrapper.get('[data-section="pay"] [role="alert"]').text()).toBe('The card token has expired.')

    await pressPay(wrapper)
    expect(wrapper.get('[data-section="pay"] [role="alert"]').text()).toBe('Your payment could not be taken. Please try again.')
  })

  it('places the order again when the basket changes after it was placed', async () => {
    const { calls, wrapper } = await mountSignedIn({
      [placeOrder]: [() => order(), () => order({ '@id': '/_api/orders/o2', discount: 300, total: 999 })],
      [startSession]: session('msk-1'),
      [`POST ${api}/_api/orders/o2/payments/prepare`]: session('msk-2'),
      [`POST ${api}${basketIri}/coupon`]: () => basket([line], { couponCode: 'SPRING', discount: 300, total: 999 }),
    })
    await continueToPayment(wrapper)
    expect(wrapper.find('button[data-action="pay"]').exists()).toBe(true)

    await useBasket().applyCoupon('SPRING')
    await flushPromises()

    expect(wrapper.find('button[data-action="pay"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('Your basket has changed')
    await continueToPayment(wrapper)
    expect(calls.filter(call => call.key === placeOrder)).toHaveLength(2)
    expect(payButton(wrapper).text()).toBe('Pay £9.99')
  })

  it('shows one method without a choice', async () => {
    const { wrapper } = await mountSignedIn({ [placeOrder]: () => order(), [startSession]: session('msk-1') })
    await continueToPayment(wrapper)

    const pay = wrapper.get('[data-section="pay"]')
    expect(pay.find('input[type="radio"]').exists()).toBe(false)
    expect(pay.get('.ecommerce-payment-method-picker__name').text()).toBe('Credit or debit card')
  })

  it('lists the methods to choose from by position, the first chosen, and shows the chosen one below', async () => {
    const { calls, wrapper } = await mountSignedIn({
      [listMethods]: () => ({ member: [card, paypal, bank] }),
      [placeOrder]: () => order(),
      [startSession]: session('msk-1'),
    })
    await continueToPayment(wrapper)

    const picker = wrapper.get('[data-section="pay"] fieldset')
    expect(picker.get('legend').text()).toBe('How would you like to pay?')
    const radios = picker.findAll('input[type="radio"]')
    expect(radios.map(radio => wrapper.get(`label[for="${radio.attributes('id')}"]`).text())).toEqual(['Credit or debit card', 'PayPal', 'Bank transfer'])
    expect(radios.map(radio => (radio.element as HTMLInputElement).checked)).toEqual([true, false, false])
    expect(wrapper.get(`#${radios[1]!.attributes('aria-describedby')}`).text()).toBe('You will be taken to PayPal to pay.')
    expect(radios[0]!.attributes('aria-describedby')).toBeUndefined()
    expect(wrapper.find('.ecommerce-test-card-form').exists()).toBe(true)
    expect(payButton(wrapper).text()).toBe('Pay £12.99')

    await radios[1]!.setValue(true)
    await flushPromises()

    expect(wrapper.find('.ecommerce-test-card-form').exists()).toBe(false)
    expect(wrapper.find('button[data-action="pay"]').exists()).toBe(false)
    expect(wrapper.get('button[data-action="paypal"]').attributes('aria-label')).toBe('Pay with PayPal')

    await radios[2]!.setValue(true)
    await flushPromises()

    expect(wrapper.find('.ecommerce-offline-payment').exists()).toBe(true)
    expect(payButton(wrapper).text()).toBe('Place order')
    expect(calls.filter(call => call.key === startSession)).toHaveLength(1)
  })

  it('leaves out methods it has no component for and those that cannot run here', async () => {
    const apple = { code: 'apple', name: 'Apple Pay', description: null, gatewayFactory: 'test', kind: 'apple_pay', publicConfig: {} }
    const stripe = { code: 'stripe', name: 'Stripe', description: null, gatewayFactory: 'stripe', kind: 'card', publicConfig: {} }
    const { wrapper } = await mountSignedIn({
      [listMethods]: () => ({ member: [apple, stripe, paypal, bank] }),
      [placeOrder]: () => order(),
    })
    await continueToPayment(wrapper)

    expect(wrapper.findAll('[data-section="pay"] input[type="radio"]').map(radio => radio.attributes('value'))).toEqual(['paypal', 'bank-transfer'])
    expect(wrapper.find('button[data-action="paypal"]').exists()).toBe(true)
  })

  it('offers Apple Pay where it can run, as its own button, once the agreements are ticked', async () => {
    testProvider.walletAvailable = true
    const apple = { code: 'apple', name: 'Apple Pay', description: null, gatewayFactory: 'test', kind: 'apple_pay', publicConfig: {} }
    try {
      const { wrapper } = await mountSignedIn({
        [listMethods]: () => ({ member: [apple, card] }),
        [placeOrder]: () => order({ immediateAccessConsentRequired: true }),
      })
      await continueToPayment(wrapper)

      expect(wrapper.findAll('[data-section="pay"] input[type="radio"]').map(radio => radio.attributes('value'))).toEqual(['apple', 'card'])
      expect(wrapper.find('button[data-action="pay"]').exists()).toBe(false)
      await wrapper.get('button[data-action="apple-pay"]').trigger('click')

      expect(testProvider.walletSessions).toBe(0)
      expect(wrapper.get('[data-section="pay"] [role="alert"]').text()).toBe('Tick the box to agree to getting your downloads straight away before you pay.')

      await wrapper.get('input[name="immediateAccessConsent"]').setValue(true)
      await wrapper.get('button[data-action="apple-pay"]').trigger('click')
      expect(testProvider.walletSessions).toBe(1)
    }
    finally {
      testProvider.walletAvailable = false
    }
  })

  it('says when no way to pay is available', async () => {
    const { wrapper } = await mountSignedIn({ [listMethods]: () => ({ member: [] }), [placeOrder]: () => order() })
    await continueToPayment(wrapper)

    expect(wrapper.get('[data-section="pay"] [role="alert"]').text()).toBe('No way to pay is available right now. Please try again later.')
    expect(wrapper.find('button[data-action="pay"]').exists()).toBe(false)
  })

  it('offers to try again when the methods could not be loaded', async () => {
    const { wrapper } = await mountSignedIn({
      [listMethods]: [() => {
        throw httpError(500)
      }, () => ({ member: [card] })],
      [placeOrder]: () => order(),
      [startSession]: session('msk-1'),
    })
    await continueToPayment(wrapper)

    const alert = wrapper.get('[data-section="pay"] [role="alert"]')
    expect(alert.text()).toContain('The ways to pay could not be loaded.')
    await alert.get('button').trigger('click')
    await flushPromises()

    expect(payButton(wrapper).text()).toBe('Pay £12.99')
  })

  it('sends the customer to PayPal once the agreements are ticked', async () => {
    const assign = vi.spyOn(window.location, 'assign').mockImplementation(() => undefined)
    const { calls, wrapper } = await mountSignedIn({
      [listMethods]: () => ({ member: [paypal] }),
      [placeOrder]: () => order({ immediateAccessConsentRequired: true }),
      [takePayment]: () => ({ paymentId: 'p1', status: 'pending', statusDetail: null, action: { type: 'redirect', url: 'https://www.paypal.test/checkout?token=t', fields: {}, data: {} } }),
    })
    await continueToPayment(wrapper)

    await wrapper.get('button[data-action="paypal"]').trigger('click')
    await flushPromises()
    expect(wrapper.get('[data-section="pay"] [role="alert"]').text()).toBe('Tick the box to agree to getting your downloads straight away before you pay.')
    expect(calls.filter(call => call.key === takePayment)).toHaveLength(0)

    await wrapper.get('input[name="immediateAccessConsent"]').setValue(true)
    await wrapper.get('button[data-action="paypal"]').trigger('click')
    await flushPromises()

    expect(calls.find(call => call.key === takePayment)?.options.body).toMatchObject({ method: 'paypal', payload: {}, immediateAccessConsent: true })
    expect(assign).toHaveBeenCalledWith('https://www.paypal.test/checkout?token=t')
    expect(wrapper.get('button[data-action="paypal"]').attributes('disabled')).toBeDefined()
  })

  it('refuses a redirect that is not https', async () => {
    const assign = vi.spyOn(window.location, 'assign').mockImplementation(() => undefined)
    const { wrapper } = await mountSignedIn({
      [listMethods]: () => ({ member: [paypal] }),
      [placeOrder]: () => order(),
      [takePayment]: () => ({ paymentId: 'p1', status: 'pending', statusDetail: null, action: { type: 'redirect', url: 'http://paypal.test', fields: {}, data: {} } }),
    })
    await continueToPayment(wrapper)

    await wrapper.get('button[data-action="paypal"]').trigger('click')
    await flushPromises()

    expect(assign).not.toHaveBeenCalled()
    expect(wrapper.get('[data-section="pay"] [role="alert"]').text()).toBe('We could not confirm your payment with the card issuer. Check your orders before trying again.')
    expect(wrapper.get('[data-section="pay"] [role="alert"]').attributes('data-tone')).toBe('warning')
    expect(wrapper.get('button[data-action="paypal"]').attributes('disabled')).toBeUndefined()
  })

  it('shows a method that was not completed without blaming the card', async () => {
    const { wrapper } = await mountSignedIn({
      [listMethods]: () => ({ member: [paypal] }),
      [placeOrder]: () => order(),
      [takePayment]: () => ({ paymentId: 'p1', status: 'failed', statusDetail: 'The payment could not be started.', action: null }),
    })
    await continueToPayment(wrapper)

    await wrapper.get('button[data-action="paypal"]').trigger('click')
    await flushPromises()

    expect(wrapper.get('[data-section="pay"] [role="alert"]').text()).toBe('Your payment was not completed. Please try again or choose another way to pay.')
    expect(wrapper.get('[data-section="pay"] [role="alert"]').attributes('data-tone')).toBe('error')
  })

  it('places an order to pay offline and shows how to pay on the confirmation', async () => {
    const { calls, wrapper } = await mountSignedIn({
      [listMethods]: () => ({ member: [bank] }),
      [placeOrder]: () => order(),
      [takePayment]: () => ({ paymentId: 'p1', status: 'pending', statusDetail: null, action: null }),
    })
    await continueToPayment(wrapper)
    expect(wrapper.get('.ecommerce-payment-method-picker__description').text()).toBe('Pay from your bank account.')

    await payButton(wrapper).trigger('click')
    await flushPromises()

    expect(calls.find(call => call.key === takePayment)?.options.body).toMatchObject({ method: 'bank-transfer', payload: {} })
    expect(calls.map(call => call.key)).not.toContain(startSession)
    expect(navigateTo).toHaveBeenCalledWith('/checkout/complete/o1')
  })

  it.each([['ROLE_USER'], ['ROLE_ADMIN'], ['ROLE_SUPER_ADMIN']])('prefills a %s\'s billing details from their own orders only', async (role) => {
    cwa.signInAs('admin@example.com', [role])
    const calls = routeApi({
      [current]: () => basket([line]),
      [myOrders]: () => ({ member: [order({ email: 'admin@example.com' })] }),
    })
    const wrapper = mount(Checkout, { global, attachTo: document.body })
    mounted.push(wrapper)
    await flushPromises()

    expect((wrapper.get('input[name="firstName"]').element as HTMLInputElement).value).toBe('Ada')
    expect(calls.map(call => call.key)).toContain(myOrders)
    expect(calls.map(call => call.key)).not.toContain(`GET ${api}/_api/orders`)
  })

  it('prefills the billing details from the default saved address and offers the others', async () => {
    const saved = (id: string, address1: string, isDefault: boolean) => ({ '@id': `/_api/customer_addresses/${id}`, 'firstName': 'Ada', 'lastName': 'Lovelace', address1, 'address2': null, 'city': 'London', 'postalCode': 'SW1Y 4JH', 'country': 'GB', 'state': null, 'default': isDefault })
    const { calls, wrapper } = await mountSignedIn({
      [`GET ${api}/_api/customer_addresses`]: () => ({ member: [saved('a2', '2 Default Street', true), saved('a1', '1 Other Street', false)] }),
    })

    expect((wrapper.get('input[name="address1"]').element as HTMLInputElement).value).toBe('2 Default Street')
    expect(calls.map(call => call.key)).not.toContain(myOrders)
    const picker = wrapper.get('select[name="savedAddress"]')
    expect(wrapper.get('label[for="ecommerce-billing-savedAddress"]').text()).toBe('Saved addresses')
    expect(picker.findAll('option').map(option => option.text())).toEqual(['Choose…', 'Ada Lovelace, 2 Default Street, London, SW1Y 4JH, GB', 'Ada Lovelace, 1 Other Street, London, SW1Y 4JH, GB'])

    await picker.setValue('/_api/customer_addresses/a1')

    expect((wrapper.get('input[name="address1"]').element as HTMLInputElement).value).toBe('1 Other Street')
  })

  it('starts on the site\'s first common country, which a saved address replaces', async () => {
    const { ecommerce } = useRuntimeConfig().public as unknown as { ecommerce: Record<string, unknown> }
    ecommerce.commonCountries = ['GB', 'US']
    onTestFinished(() => {
      delete ecommerce.commonCountries
    })
    const country = (wrapper: VueWrapper) => (wrapper.get('select[name="country"]').element as HTMLSelectElement).value
    const fresh = await mountSignedIn({ [myOrders]: () => ({ member: [] }) })
    expect(country(fresh.wrapper)).toBe('GB')

    const saved = await mountSignedIn({ [`GET ${api}/_api/customer_addresses`]: () => ({ member: [{ ...address, '@id': '/_api/customer_addresses/a1', 'country': 'FR', 'default': true }] }) })
    expect(country(saved.wrapper)).toBe('FR')
  })

  it('forgets the billing details and their errors when the customer signs out', async () => {
    const { wrapper } = await mountSignedIn({
      [myOrders]: [() => ({ member: [order()] }), () => ({ member: [] })],
    })
    await wrapper.get('input[name="address1"]').setValue('')
    await continueToPayment(wrapper)
    expect(wrapper.find('#ecommerce-billing-address1-error').exists()).toBe(true)

    cwa.signOutNow()
    await flushPromises()
    cwa.signInAs('next@example.com')
    await flushPromises()

    expect((wrapper.get('input[name="firstName"]').element as HTMLInputElement).value).toBe('')
    expect(wrapper.find('#ecommerce-billing-address1-error').exists()).toBe(false)
  })

  it.each([
    [401, 'You have been signed out. Sign in again to continue.'],
    [409, 'A payment for this order is already being processed. Wait a few minutes and check your orders before trying again.'],
  ])('explains a %i when continuing to payment', async (status, message) => {
    const { wrapper } = await mountSignedIn({
      [placeOrder]: () => {
        throw httpError(status, { detail: 'internal detail' })
      },
    })

    await continueToPayment(wrapper)

    expect(wrapper.get('[data-section="billing"] [role="alert"]').text()).toBe(message)
  })

  it.each([
    [401, 'You have been signed out. Sign in again to continue.', () => order()],
    [409, 'A payment for this order is already being processed. Wait a few minutes and check your orders before trying again.', () => order({ payments: [{ status: 'pending', amount: 1299, currency: 'GBP' }] })],
    [502, 'We could not confirm your payment with the card issuer. Check your orders before trying again.', () => order()],
  ])('explains a %i from the payment', async (status, message, latest) => {
    const { wrapper } = await mountSignedIn({
      [placeOrder]: () => order(),
      [startSession]: session('msk-1'),
      [takePayment]: () => {
        throw httpError(status, { detail: 'internal detail' })
      },
      [readOrder]: latest,
    })
    await continueToPayment(wrapper)

    await pressPay(wrapper)

    expect(wrapper.get('[data-section="pay"] [role="alert"]').text()).toBe(message)
    expect(navigateTo).not.toHaveBeenCalled()
  })

  it('refuses a challenge whose card issuer page is not https', async () => {
    const submit = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => undefined)
    const { wrapper } = await mountSignedIn({
      [placeOrder]: () => order(),
      [startSession]: session('msk-1'),
      [takePayment]: challenge('http://acs.bank.test'),
    })
    await continueToPayment(wrapper)

    await pressPay(wrapper)

    expect(document.querySelector('[role="dialog"]')).toBeNull()
    expect(submit).not.toHaveBeenCalled()
    expect(wrapper.get('[data-section="pay"] [role="alert"]').text()).toBe('We could not confirm your payment with the card issuer. Check your orders before trying again.')
    expect(payButton(wrapper).attributes('disabled')).toBeUndefined()
  })

  it('drops the order when the basket changed while a payment was declined', async () => {
    const declined = deferred<unknown>()
    const { wrapper } = await mountSignedIn({
      [placeOrder]: () => order(),
      [startSession]: [session('msk-1'), session('msk-2')],
      [takePayment]: () => declined.promise,
      [`POST ${api}${basketIri}/coupon`]: () => basket([line], { couponCode: 'SPRING', discount: 300, total: 999 }),
    })
    await continueToPayment(wrapper)
    await pressPay(wrapper)

    await useBasket().applyCoupon('SPRING')
    await flushPromises()
    expect(wrapper.find('button[data-action="pay"]').exists()).toBe(true)
    declined.resolve({ paymentId: 'p1', status: 'failed' })
    await flushPromises()

    expect(wrapper.find('button[data-action="pay"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('Your basket has changed')
  })

  it('drops the order when the basket changed while the challenge was open', async () => {
    vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => undefined)
    const { wrapper } = await mountSignedIn({
      [placeOrder]: () => order(),
      [startSession]: [session('msk-1'), session('msk-2')],
      [takePayment]: challenge(),
      [readOrder]: () => order({ payments: [{ status: 'failed', amount: 1299, currency: 'GBP' }] }),
      [`POST ${api}${basketIri}/coupon`]: () => basket([line], { couponCode: 'SPRING', discount: 300, total: 999 }),
    })
    await continueToPayment(wrapper)
    await pressPay(wrapper)

    await useBasket().applyCoupon('SPRING')
    await flushPromises()
    ;(document.querySelector('[role="dialog"] button') as HTMLButtonElement).click()
    await flushPromises()

    expect(navigateTo).not.toHaveBeenCalled()
    expect(wrapper.find('button[data-action="pay"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('Your basket has changed')
  })
})

describe('the checkout page', () => {
  const ClientOnly = defineComponent({ setup: (_, { slots }) => () => slots.default?.() })

  beforeEach(() => {
    resetNuxt()
    testProvider.reset()
    ecommerceConfig().paymentProcessor = 'Example Payments'
  })
  afterEach(() => {
    delete ecommerceConfig().paymentProcessor
    delete pageSlots.checkout
    document.body.innerHTML = ''
  })

  it('fills the checkout\'s slots with the components the site configured', async () => {
    cwa.signInAs('reader@example.com')
    routeApi({
      [current]: () => basket([line]),
      [myOrders]: () => ({ member: [order()] }),
      [listMethods]: () => ({ member: [card] }),
      [placeOrder]: () => order(),
      [startSession]: session('msk-1'),
    })
    pageSlots.checkout = {
      'payment-assurance': defineComponent({
        props: { processor: { type: String, required: true } },
        setup: props => () => h('p', { class: 'site-assurance' }, `Paid through ${props.processor}`),
      }),
    }

    const wrapper = mount(CheckoutPage, { global: { stubs: { ...global.stubs, ClientOnly } }, attachTo: document.body })
    await flushPromises()
    await continueToPayment(wrapper)

    expect(wrapper.get('.site-assurance').text()).toBe('Paid through Example Payments')
    wrapper.unmount()
  })
})
