import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, onTestFinished, vi } from 'vitest'
import OrderConfirmation from '../src/runtime/components/OrderConfirmation.vue'
import { cwa, resetNuxt, route, useRuntimeConfig } from './stubs/imports'
import { download } from './account-fixtures'
import { api, basket, current, global, httpError, routeApi } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const paidOrder = {
  '@id': '/_api/orders/o1',
  number: 'SHOP-000001',
  state: 'paid',
  email: 'reader@example.com',
  currency: 'GBP',
  subtotal: 1299,
  discount: 300,
  total: 999,
  couponCode: 'SPRING',
  lines: [{ sku: 'bee1-pdf', title: 'The Beekeeping Handbook', format: 'PDF download', unitPrice: 1299, quantity: 1, subtotal: 1299, discount: 300, total: 999 }],
  payments: [{ status: 'succeeded', amount: 999, currency: 'GBP', cardType: 'Visa', lastFourDigits: '0006' }],
}

const orderDownloads = `GET ${api}/_api/downloads?order=${encodeURIComponent('/_api/orders/o1')}`

describe('OrderConfirmation', () => {
  beforeEach(() => resetNuxt())

  it('shows the paid order and refreshes the basket', async () => {
    const calls = routeApi({ [`GET ${api}/_api/orders/o1`]: () => paidOrder, [current]: () => basket() })

    const wrapper = mount(OrderConfirmation, { props: { orderId: 'o1' }, global })
    await flushPromises()

    expect(wrapper.get('h1').text()).toBe('Payment successful')
    expect(wrapper.get('[data-tone]').attributes('data-tone')).toBe('success')
    expect(wrapper.text()).toContain('SHOP-000001')
    expect(wrapper.text()).toContain('reader@example.com')
    expect(wrapper.get('li').text()).toContain('The Beekeeping Handbook')
    expect(wrapper.get('li').text()).toContain('PDF download')
    expect(wrapper.text()).toContain('£9.99')
    expect(wrapper.text()).toContain('Visa ending 0006')
    expect(calls.map(call => call.key)).toContain(current)
  })

  it('shows the order\'s postage when there is any', async () => {
    routeApi({ [`GET ${api}/_api/orders/o1`]: () => ({ ...paidOrder, postage: 350, total: 1349 }), [current]: () => basket(), [orderDownloads]: () => ({ member: [] }) })

    const wrapper = mount(OrderConfirmation, { props: { orderId: 'o1' }, global })
    await flushPromises()

    expect(wrapper.text()).toMatch(/Postage\s*£3\.50/)
    expect(wrapper.text()).toContain('£13.49')
  })

  it('shows no postage for an order without it', async () => {
    routeApi({ [`GET ${api}/_api/orders/o1`]: () => paidOrder, [current]: () => basket(), [orderDownloads]: () => ({ member: [] }) })

    const wrapper = mount(OrderConfirmation, { props: { orderId: 'o1' }, global })
    await flushPromises()

    expect(wrapper.text()).not.toContain('Postage')
  })

  it('offers a paid order\'s downloads with the site\'s notice, and a way to the order', async () => {
    const { ecommerce } = useRuntimeConfig().public as unknown as { ecommerce: Record<string, unknown> }
    ecommerce.downloadNotice = 'Downloading ends your right to cancel.'
    onTestFinished(() => {
      delete ecommerce.downloadNotice
    })
    routeApi({ [`GET ${api}/_api/orders/o1`]: () => paidOrder, [current]: () => basket(), [orderDownloads]: () => ({ member: [download('d1'), download('d2', { title: 'Atlas of Coastal Birds' })] }) })

    const wrapper = mount(OrderConfirmation, { props: { orderId: 'o1' }, global })
    await flushPromises()

    const downloads = wrapper.get('.ecommerce-order-confirmation__downloads')
    expect(downloads.findAll('li').map(node => node.text())).toEqual([expect.stringContaining('The Beekeeping Handbook'), expect.stringContaining('Atlas of Coastal Birds')])
    expect(downloads.findAll('button[data-action="download"]')).toHaveLength(2)
    expect(downloads.text()).toContain('Downloading ends your right to cancel.')
    expect(downloads.text()).toContain('any time from the order in your account')
    expect(wrapper.get('a[data-action="view-order"]').attributes('href')).toBe('/account/orders/o1')
    expect(wrapper.get('a[data-action="view-order"]').text()).toBe('View your order')
    expect(wrapper.find('button[data-action="download-receipt"]').exists()).toBe(true)
  })

  it('still links to the order when the downloads can\'t be loaded', async () => {
    routeApi({ [`GET ${api}/_api/orders/o1`]: () => paidOrder, [current]: () => basket(), [orderDownloads]: () => {
      throw httpError(500)
    } })

    const wrapper = mount(OrderConfirmation, { props: { orderId: 'o1' }, global })
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toContain('Your downloads could not be loaded')
    expect(wrapper.find('a[data-action="view-order"]').exists()).toBe(true)
    expect(wrapper.get('h1').text()).toBe('Payment successful')
  })

  it('asks for no downloads until the order is paid', async () => {
    const calls = routeApi({ [`GET ${api}/_api/orders/o1`]: () => ({ ...paidOrder, state: 'awaiting_payment', payments: [] }) })

    const wrapper = mount(OrderConfirmation, { props: { orderId: 'o1' }, global })
    await flushPromises()

    expect(calls.map(call => call.key)).not.toContain(orderDownloads)
    expect(wrapper.find('.ecommerce-order-confirmation__downloads').exists()).toBe(false)
  })

  it('says when the order is not paid yet', async () => {
    routeApi({ [`GET ${api}/_api/orders/o1`]: () => ({ ...paidOrder, state: 'awaiting_payment', payments: [] }) })

    const wrapper = mount(OrderConfirmation, { props: { orderId: 'o1' }, global })
    await flushPromises()

    expect(wrapper.get('h1').text()).toBe('Payment needed')
    expect(wrapper.get('[data-tone]').attributes('data-tone')).toBe('warning')
    expect(wrapper.text()).toContain('We have not received payment for this order yet.')
    expect(wrapper.find('a[href="/checkout"]').exists()).toBe(true)
  })

  it('shows how to pay an order placed to pay offline, without sending the customer back to the checkout', async () => {
    routeApi({ [`GET ${api}/_api/orders/o1`]: () => ({
      ...paidOrder,
      state: 'awaiting_payment',
      payments: [{ status: 'pending', kind: 'offline', methodName: 'Bank transfer', label: 'Bank transfer', instructions: 'Sort code 00-00-00\nAccount 12345678', amount: 999, currency: 'GBP' }],
    }) })

    const wrapper = mount(OrderConfirmation, { props: { orderId: 'o1' }, global })
    await flushPromises()

    expect(wrapper.get('h1').text()).toBe('Order placed')
    expect(wrapper.get('[data-tone="info"]').text()).toContain('To complete it, pay by Bank transfer:')
    expect(wrapper.get('.ecommerce-order-confirmation__instructions').text()).toBe('Sort code 00-00-00\nAccount 12345678')
    expect(wrapper.find('a[href="/checkout"]').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('We have not received payment')
  })

  it('says a payment that is still being confirmed is in progress', async () => {
    routeApi({ [`GET ${api}/_api/orders/o1`]: () => ({ ...paidOrder, state: 'awaiting_payment', payments: [{ status: 'pending', kind: 'paypal', methodName: 'PayPal', amount: 999, currency: 'GBP' }] }) })

    const wrapper = mount(OrderConfirmation, { props: { orderId: 'o1' }, global })
    await flushPromises()

    expect(wrapper.get('h1').text()).toBe('Confirming your payment')
    expect(wrapper.get('[data-tone="warning"]').text()).toContain('Please don’t pay again.')
    expect(wrapper.find('a[href="/checkout"]').exists()).toBe(false)
    wrapper.unmount()
  })

  it('turns to success by itself once a payment being confirmed is paid, and stops checking', async () => {
    vi.useFakeTimers()
    onTestFinished(() => {
      vi.useRealTimers()
    })
    const pending = { ...paidOrder, state: 'awaiting_payment', payments: [{ status: 'pending', kind: 'paypal', methodName: 'PayPal', amount: 999, currency: 'GBP' }] }
    const calls = routeApi({
      [`GET ${api}/_api/orders/o1`]: [() => pending, () => {
        throw httpError(500)
      }, () => paidOrder],
      [current]: () => basket(),
      [orderDownloads]: () => ({ member: [download('d1')] }),
    })
    const wrapper = mount(OrderConfirmation, { props: { orderId: 'o1' }, global })
    await flushPromises()

    await vi.advanceTimersByTimeAsync(10_000)
    expect(wrapper.get('h1').text()).toBe('Confirming your payment')
    await vi.advanceTimersByTimeAsync(10_000)
    await flushPromises()
    expect(wrapper.get('h1').text()).toBe('Payment successful')
    expect(wrapper.findAll('button[data-action="download"]')).toHaveLength(1)
    await vi.advanceTimersByTimeAsync(60_000)
    expect(calls.filter(call => call.key === `GET ${api}/_api/orders/o1`)).toHaveLength(3)
  })

  it.each([['failed', 'Payment unsuccessful'], ['abandoned', 'Payment not completed']])('says a %s payment did not go through, whatever the return said', async (status, title) => {
    route.query = { payment: 'p1', status: 'succeeded' }
    routeApi({ [`GET ${api}/_api/orders/o1`]: () => ({ ...paidOrder, state: 'awaiting_payment', payments: [{ status, kind: 'paypal', methodName: 'PayPal', amount: 999, currency: 'GBP' }] }) })

    const wrapper = mount(OrderConfirmation, { props: { orderId: 'o1' }, global })
    await flushPromises()

    expect(wrapper.get('h1').text()).toBe(title)
    expect(wrapper.get('[data-tone="error"]').attributes('role')).toBe('alert')
    expect(wrapper.get('[data-tone="error"]').text()).toContain('your order is not complete')
    expect(wrapper.get('a[data-action="retry-payment"]').attributes('href')).toBe('/checkout')
    expect(wrapper.get('a[data-action="retry-payment"]').text()).toBe('Try paying again')
  })

  it('calls a free order complete, not paid', async () => {
    routeApi({ [`GET ${api}/_api/orders/o1`]: () => ({ ...paidOrder, total: 0, payments: [] }), [current]: () => basket() })

    const wrapper = mount(OrderConfirmation, { props: { orderId: 'o1' }, global })
    await flushPromises()

    expect(wrapper.get('h1').text()).toBe('Order complete')
  })

  it.each(['awaiting_payment', 'cancelled', 'refunded'])('says a confirmation was emailed only for a paid order, not a %s one', async (state) => {
    routeApi({ [`GET ${api}/_api/orders/o1`]: () => ({ ...paidOrder, state }) })

    const wrapper = mount(OrderConfirmation, { props: { orderId: 'o1' }, global })
    await flushPromises()

    expect(wrapper.text()).not.toContain('sent a confirmation')
    expect(wrapper.text()).not.toContain('reader@example.com')
  })

  it('shows the customer\'s notes when the order has them', async () => {
    routeApi({ [`GET ${api}/_api/orders/o1`]: () => ({ ...paidOrder, notes: 'Gift for Sam' }), [current]: () => basket() })

    const wrapper = mount(OrderConfirmation, { props: { orderId: 'o1' }, global })
    await flushPromises()

    expect(wrapper.get('.ecommerce-order-notes h2').text()).toBe('Extra notes')
    expect(wrapper.get('.ecommerce-order-notes p').text()).toBe('Gift for Sam')
  })

  it('shows no notes section for an order without notes', async () => {
    routeApi({ [`GET ${api}/_api/orders/o1`]: () => paidOrder, [current]: () => basket() })

    const wrapper = mount(OrderConfirmation, { props: { orderId: 'o1' }, global })
    await flushPromises()

    expect(wrapper.find('.ecommerce-order-notes').exists()).toBe(false)
  })

  it('says when the order cannot be found', async () => {
    routeApi({ [`GET ${api}/_api/orders/missing`]: () => {
      throw httpError(404)
    } })

    const wrapper = mount(OrderConfirmation, { props: { orderId: 'missing' }, global })
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toContain('We could not find this order. Sign in with the account you ordered with to see it.')
  })

  it('refuses an order id that is not a single path segment', async () => {
    const calls = routeApi({})

    const wrapper = mount(OrderConfirmation, { props: { orderId: '../users/1' }, global })
    await flushPromises()

    expect(calls.map(call => call.key)).not.toContain(`GET ${api}/_api/users/1`)
    expect(calls.every(call => !call.key.includes('users'))).toBe(true)
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)
  })

  it('hides the order and shows how to see it once the customer signs out', async () => {
    cwa.signInAs('reader@example.com')
    routeApi({ [`GET ${api}/_api/orders/o1`]: () => paidOrder, [current]: () => basket(), [orderDownloads]: () => ({ member: [download('d1')] }) })
    const wrapper = mount(OrderConfirmation, { props: { orderId: 'o1' }, global })
    await flushPromises()
    expect(wrapper.text()).toContain('reader@example.com')

    cwa.signOutNow()
    await flushPromises()

    expect(wrapper.text()).not.toContain('reader@example.com')
    expect(wrapper.text()).not.toContain('SHOP-000001')
    expect(wrapper.text()).not.toContain('The Beekeeping Handbook')
    expect(wrapper.find('.ecommerce-order-confirmation__downloads').exists()).toBe(false)
    expect(wrapper.find('button[data-action="download"]').exists()).toBe(false)
    expect(wrapper.find('button[data-action="download-receipt"]').exists()).toBe(false)
    expect(wrapper.get('[role="alert"]').text()).toContain('Order not found')
    expect(wrapper.get('[role="alert"]').text()).toContain('Sign in with the account you ordered with to see it.')
    expect(wrapper.get('[role="alert"] a').text()).toBe('Go to your account')
  })

  it('stops checking a payment being confirmed once the customer signs out', async () => {
    vi.useFakeTimers()
    onTestFinished(() => {
      vi.useRealTimers()
    })
    cwa.signInAs('reader@example.com')
    const pending = { ...paidOrder, state: 'awaiting_payment', payments: [{ status: 'pending', kind: 'paypal', methodName: 'PayPal', amount: 999, currency: 'GBP' }] }
    const calls = routeApi({ [`GET ${api}/_api/orders/o1`]: () => pending })
    const wrapper = mount(OrderConfirmation, { props: { orderId: 'o1' }, global })
    await flushPromises()

    cwa.signOutNow()
    await flushPromises()
    await vi.advanceTimersByTimeAsync(60_000)

    expect(calls.filter(call => call.key === `GET ${api}/_api/orders/o1`)).toHaveLength(1)
    expect(wrapper.text()).not.toContain('SHOP-000001')
    wrapper.unmount()
  })

  it('does not show an order that arrives after the customer signed out', async () => {
    cwa.signInAs('reader@example.com')
    let arrive: (order: unknown) => void = () => undefined
    routeApi({ [`GET ${api}/_api/orders/o1`]: () => new Promise((resolve) => {
      arrive = resolve
    }), [current]: () => basket(), [orderDownloads]: () => ({ member: [download('d1')] }) })
    const wrapper = mount(OrderConfirmation, { props: { orderId: 'o1' }, global })
    await flushPromises()

    cwa.signOutNow()
    await flushPromises()
    arrive(paidOrder)
    await flushPromises()

    expect(wrapper.text()).not.toContain('reader@example.com')
    expect(wrapper.text()).not.toContain('SHOP-000001')
    expect(wrapper.get('[role="alert"]').text()).toContain('Order not found')
  })

  it('still shows the order to a customer who never signed in, such as a guest', async () => {
    routeApi({ [`GET ${api}/_api/orders/o1`]: () => paidOrder, [current]: () => basket(), [orderDownloads]: () => ({ member: [] }) })

    const wrapper = mount(OrderConfirmation, { props: { orderId: 'o1' }, global })
    await flushPromises()

    expect(wrapper.get('h1').text()).toBe('Payment successful')
    expect(wrapper.text()).toContain('reader@example.com')
    expect(wrapper.text()).toContain('SHOP-000001')
  })
})
