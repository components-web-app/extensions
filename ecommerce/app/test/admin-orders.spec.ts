import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
import Orders from '../src/runtime/admin/orders.vue'
import Order from '../src/runtime/admin/order.vue'
import { cwa, resetNuxt, route, router, runtimeConfig } from './stubs/imports'
import { adminItem, adminStubs, CwaAdminList, listRows, showItem } from './stubs/cwa-admin'

const global = { stubs: adminStubs }
const orderIri = '/_api/orders/o1'

function order(extra: Record<string, unknown> = {}) {
  return {
    '@id': orderIri,
    '@type': 'Order',
    'number': 'SHOP-000042',
    'state': 'paid',
    'email': 'ada@example.com',
    'currency': 'GBP',
    'subtotal': 3398,
    'discount': 300,
    'total': 3098,
    'couponCode': 'SPRING',
    'billingAddress': { firstName: 'Ada', lastName: 'Lovelace', address1: '12 St James\'s Square', address2: null, city: 'London', postalCode: 'SW1Y 4JU', country: 'GB', state: null },
    'notes': 'Please send a VAT receipt.',
    'lines': [
      { sku: 'BEE-PDF', title: 'The Beekeeping Handbook', format: 'PDF', unitPrice: 1299, quantity: 1, subtotal: 1299, discount: 300, total: 999 },
      { sku: 'ABC-PDF', title: 'Atlas of Coastal Birds', format: 'PDF', unitPrice: 2099, quantity: 1, subtotal: 2099, discount: 0, total: 2099 },
    ],
    'payments': [
      { gateway: 'acme_pay', method: 'card', status: 'succeeded', amount: 3098, currency: 'GBP', transactionId: 'T-123', cardType: 'Visa', lastFourDigits: '0006', requestedAt: '2026-11-20T10:00:00+00:00', completedAt: '2026-11-20T10:01:00+00:00' },
    ],
    'createdAt': '2026-11-20T10:00:00+00:00',
    'paidAt': '2026-11-20T10:01:00+00:00',
    ...extra,
  }
}

function texts(wrapper: ReturnType<typeof mount>, selector: string) {
  return wrapper.findAll(selector).map(node => node.text())
}

function button(wrapper: ReturnType<typeof mount>, label: string) {
  return wrapper.findAll('button').find(node => node.text() === label)
}

describe('the orders admin list', () => {
  beforeEach(() => resetNuxt())

  it('lists /orders newest first, sorted by date or total from their headings, with search and columns', () => {
    const wrapper = mount(Orders, { global })

    const list = wrapper.findComponent(CwaAdminList)
    expect(list.props()).toMatchObject({ title: 'Orders', fetchUrl: '/orders', noun: 'orders', searchLabel: 'Search by order number or email' })
    expect(list.props('createNoun')).toBeUndefined()
    expect(list.props('defaultOrder')).toEqual({ createdAt: 'desc' })
    expect((list.props('columns') as { label: string, sort?: string }[]).map(column => [column.label, column.sort])).toEqual([['Order', undefined], ['Date', 'createdAt'], ['Customer', undefined], ['Total', 'total'], ['State', undefined]])
  })

  it('shows each order\'s number, date, customer, total and state badge', () => {
    listRows.value = [order(), order({ '@id': '/_api/orders/o2', 'number': 'SHOP-000043', 'state': 'awaiting_payment', 'billingAddress': undefined, 'email': 'bob@example.com' })]
    const wrapper = mount(Orders, { global })

    const [first, second] = wrapper.findAll('[data-stub="row"]')
    expect(first!.find('strong').text()).toBe('SHOP-000042')
    expect(texts(first!, '[data-stub="cell"]')).toEqual(['20/11/2026', expect.stringMatching(/Ada Lovelace.*ada@example\.com/), '£30.98', 'Paid'])
    expect(first!.get('[data-stub="badge"]').attributes('data-tone')).toBe('success')
    expect(texts(second!, '[data-stub="cell"]')[1]).toBe('bob@example.com')
    expect(second!.get('[data-stub="badge"]').text()).toBe('Awaiting payment')
    expect(second!.get('[data-stub="badge"]').attributes('data-tone')).toBe('warning')
  })

  function serveStatus(appOriginProblem: string | null) {
    cwa.fetch.mockImplementation(({ path }: { path: string }) => ({ response: Promise.resolve({ _data: path === '/shop_status' ? { appOriginProblem } : {} }) }))
  }

  it('warns that order emails can\'t be sent while the shop has no valid web address, with how to fix it', async () => {
    serveStatus('The shop\'s web address is not set. Set ECOMMERCE_APP_ORIGIN.')
    const wrapper = mount(Orders, { global })
    await flushPromises()

    const alert = wrapper.get('[data-stub="alert"]')
    expect(alert.attributes('data-tone')).toBe('danger')
    expect(alert.get('strong').text()).toBe('Order emails can\'t be sent: the shop doesn\'t know its web address')
    expect(alert.text()).toContain('The shop\'s web address is not set. Set ECOMMERCE_APP_ORIGIN.')
  })

  it('shows no warning when the address is set, or when the API can\'t say', async () => {
    serveStatus(null)
    const known = mount(Orders, { global })
    await flushPromises()
    expect(known.find('[data-stub="alert"]').exists()).toBe(false)

    cwa.fetch.mockImplementation(() => ({ response: Promise.reject(new Error('404')) }))
    const older = mount(Orders, { global })
    await flushPromises()
    expect(older.find('[data-stub="alert"]').exists()).toBe(false)
  })

  it('filters by state through state[] in the query', async () => {
    const wrapper = mount(Orders, { global })

    const states = wrapper.findComponent({ name: 'CwaUiMultiSelect' })
    expect(states.props('options')).toEqual([
      { label: 'Awaiting payment', value: 'awaiting_payment' },
      { label: 'Paid', value: 'paid' },
      { label: 'Cancelled', value: 'cancelled' },
      { label: 'Refunded', value: 'refunded' },
    ])
    states.vm.$emit('update:modelValue', ['paid', 'refunded'])
    await flushPromises()

    expect(route.query['state[]']).toEqual(['paid', 'refunded'])
  })

  it('filters by a date range through createdAt[after] and createdAt[before], inclusive of the last day', async () => {
    route.query = { 'createdAt[after]': '2026-11-01', 'createdAt[before]': '2026-11-30T23:59:59', 'search': 'ada' }
    const wrapper = mount(Orders, { global })

    const dates = wrapper.findComponent({ name: 'CwaUiDayRangePicker' })
    expect(dates.props('modelValue')).toEqual(['2026-11-01', '2026-11-30'])

    dates.vm.$emit('update:modelValue', ['2026-10-01', '2026-10-31'])
    await flushPromises()
    expect(router.replace).toHaveBeenLastCalledWith({ query: { 'search': 'ada', 'createdAt[after]': '2026-10-01', 'createdAt[before]': '2026-10-31T23:59:59' } })

    dates.vm.$emit('update:modelValue', null)
    await flushPromises()
    expect(route.query).toEqual({ search: 'ada' })
  })
})

describe('the order dialog', () => {
  beforeEach(() => {
    resetNuxt()
    route.params = { iri: orderIri }
  })

  function mountOrder(data: Record<string, unknown> = order(), downloads: unknown[] = []) {
    cwa.fetch.mockImplementation(({ path }: { path: string }) => ({ response: Promise.resolve({ _data: path === `${orderIri}/downloads` ? { member: downloads, totalItems: downloads.length } : {} }) }))
    showItem(data)
    return mount(Order, { global })
  }

  it('reads the order as an Order from /orders', () => {
    mountOrder()

    expect(adminItem.ops).toMatchObject({ createEndpoint: '/orders', resourceType: 'Order' })
  })

  it('shows the order\'s summary, lines, totals, billing address and notes', async () => {
    const wrapper = mountOrder()
    await flushPromises()

    expect(wrapper.get('h2').text()).toBe('Order SHOP-000042')
    const details = wrapper.get('[data-tab="details"]')
    expect(details.text()).toContain('Paid')
    expect(details.text()).toContain('ada@example.com')
    expect(details.text()).toContain('SPRING')
    const lines = details.get('table[data-table="Order lines"]')
    expect(texts(lines, 'th')).toEqual(['Item', 'SKU', 'Price', 'Qty', 'Discount', 'Total'])
    expect(texts(lines, 'tbody tr')[0]).toMatch(/The Beekeeping Handbook \(PDF\).*BEE-PDF.*£12\.99.*1.*£3\.00.*£9\.99/)
    expect(texts(lines, 'th[data-nowrap]')).toEqual(['SKU', 'Price', 'Qty', 'Discount', 'Total'])
    expect(details.get('[data-section="Totals"]').text()).toMatch(/Subtotal.*£33\.98.*Discount.*£3\.00.*Total.*£30\.98/)
    expect(details.get('[data-section="Billing address"]').text()).toMatch(/Ada Lovelace.*12 St James's Square.*London.*SW1Y 4JU.*GB/)
    expect(details.get('[data-section="Notes"]').text()).toContain('Please send a VAT receipt.')
  })

  it('leaves out the notes when there are none', async () => {
    const wrapper = mountOrder(order({ notes: null }))
    await flushPromises()

    expect(wrapper.find('[data-section="Notes"]').exists()).toBe(false)
  })

  it('lists the payments with their gateway, method, status, amount and reference', async () => {
    const wrapper = mountOrder()
    await flushPromises()

    const payments = wrapper.get('[data-tab="payments"] table[data-table="Payments"]')
    expect(texts(payments, 'th')).toEqual(['Date', 'Gateway', 'Method', 'Status', 'Amount', 'Reference'])
    expect(texts(payments, 'th[data-nowrap]')).toEqual(['Date', 'Status', 'Amount', 'Reference'])
    expect(texts(payments, 'tbody tr[data-row]')[0]).toMatch(/acme_pay.*Card \(Visa ending 0006\).*Succeeded.*£30\.98.*T-123/)
    expect(payments.findAll('tbody tr[data-note]')).toHaveLength(0)
  })

  it('shows why the gateway refused a payment', async () => {
    const wrapper = mountOrder(order({ payments: [{ gateway: 'acme', method: 'paypal', status: 'failed', amount: 3098, currency: 'GBP', gatewayMessage: 'HTTP 500, 1030: Vendor not enrolled with this wallet type' }] }))
    await flushPromises()

    expect(texts(wrapper.get('table[data-table="Payments"]'), 'tbody tr[data-note]')).toEqual(['Gateway message: HTTP 500, 1030: Vendor not enrolled with this wallet type'])
  })

  it('lists the order\'s downloads from /orders/{id}/downloads', async () => {
    const wrapper = mountOrder(order(), [
      { '@id': '/_api/downloads/d1', 'title': 'The Beekeeping Handbook', 'format': 'PDF', 'sku': 'BEE-PDF', 'grantedAt': '2026-11-20T10:01:00+00:00', 'downloadCount': 3, 'lastDownloadedAt': '2026-11-21T09:00:00+00:00', 'revokedAt': null },
      { '@id': '/_api/downloads/d2', 'title': 'Atlas of Coastal Birds', 'format': 'PDF', 'sku': 'ABC-PDF', 'grantedAt': '2026-11-20T10:01:00+00:00', 'downloadCount': 0, 'lastDownloadedAt': null, 'revokedAt': '2026-11-22T09:00:00+00:00' },
    ])
    await flushPromises()

    expect(cwa.fetch).toHaveBeenCalledWith({ path: `${orderIri}/downloads`, noQuery: true })
    const downloads = wrapper.get('[data-tab="downloads"] table[data-table="Downloads"]')
    expect(texts(downloads, 'th')).toEqual(['Item', 'SKU', 'Granted', 'Downloads', 'Last downloaded', 'Revoked'])
    expect(texts(downloads, 'th[data-nowrap]')).toEqual(['SKU', 'Granted', 'Downloads', 'Last downloaded', 'Revoked'])
    const [first, second] = texts(downloads, 'tbody tr')
    expect(first).toMatch(/The Beekeeping Handbook \(PDF\).*BEE-PDF.*20\/11\/2026.*3.*21\/11\/2026/)
    expect(second).toMatch(/0.*—.*22\/11\/2026/)
  })

  it('resends the confirmation email and regrants the downloads of a paid order, then reloads its downloads', async () => {
    const wrapper = mountOrder()
    await flushPromises()

    await button(wrapper, 'Resend confirmation email')!.trigger('click')
    expect(adminItem.runAction).toHaveBeenLastCalledWith({ endpoint: `${orderIri}/confirmation-email`, success: 'Confirmation email sent' })

    const loads = cwa.fetch.mock.calls.length
    await button(wrapper, 'Regrant downloads')!.trigger('click')
    await flushPromises()
    expect(adminItem.runAction).toHaveBeenLastCalledWith({ endpoint: `${orderIri}/downloads/regrant`, success: 'Missing downloads granted' })
    expect(cwa.fetch.mock.calls.length).toBeGreaterThan(loads)
  })

  function lineFields(wrapper: ReturnType<typeof mount>, position: number) {
    const line = wrapper.get(`[data-refund-line="${position}"]`)
    return { toggle: line.findComponent({ name: 'CwaUiToggle' }), amount: () => line.findComponent({ name: 'CwaUiInput' }) }
  }

  function field(wrapper: ReturnType<typeof mount>, name: string, label: string) {
    return wrapper.findAllComponents({ name }).find(node => node.props('label') === label)!
  }

  it('refunds part of one product with a reason and a private note, keeping the downloads', async () => {
    const wrapper = mountOrder()
    await flushPromises()
    expect(button(wrapper, 'Refund')!.attributes('disabled')).toBeDefined()

    const line = lineFields(wrapper, 0)
    await line.toggle.vm.$emit('update:modelValue', true)
    await flushPromises()
    expect(line.amount().props('modelValue')).toBe('9.99')
    expect(line.amount().props('prefix')).toBe('£')
    expect(field(wrapper, 'CwaUiToggle', 'Remove downloads').props('modelValue')).toBe(true)
    line.amount().vm.$emit('update:modelValue', '5')
    field(wrapper, 'CwaUiInput', 'Reason').vm.$emit('update:modelValue', 'Goodwill gesture')
    field(wrapper, 'CwaUiTextarea', 'Private note').vm.$emit('update:modelValue', 'Rang on Monday')
    await flushPromises()
    expect(field(wrapper, 'CwaUiToggle', 'Remove downloads').props('modelValue')).toBe(false)
    await button(wrapper, 'Refund £5.00')!.trigger('click')

    expect(adminItem.runAction).toHaveBeenLastCalledWith({
      endpoint: `${orderIri}/refund`,
      body: { lines: [{ position: 0, amount: 500 }], reason: 'Goodwill gesture', note: 'Rang on Monday', removeDownloads: false, refundedTotal: 0 },
      confirm: expect.objectContaining({ title: 'Refund £5.00 of order SHOP-000042?', go: 'Refund £5.00', keep: 'Don\'t refund', tone: 'danger' }),
      success: '£5.00 refunded',
    })
  })

  it('refunds every product in full, removing the downloads', async () => {
    const wrapper = mountOrder()
    await flushPromises()

    lineFields(wrapper, 0).toggle.vm.$emit('update:modelValue', true)
    lineFields(wrapper, 1).toggle.vm.$emit('update:modelValue', true)
    await flushPromises()
    await button(wrapper, 'Refund £30.98')!.trigger('click')

    expect(adminItem.runAction).toHaveBeenLastCalledWith(expect.objectContaining({ body: { lines: [{ position: 0, amount: 999 }, { position: 1, amount: 2099 }], reason: null, note: null, removeDownloads: true, refundedTotal: 0 } }))
  })

  it.each(['', '0', '-1', 'abc', '10.00'])('won\'t refund "%s" when £9.99 is left', async (value) => {
    const wrapper = mountOrder()
    await flushPromises()

    const line = lineFields(wrapper, 0)
    line.toggle.vm.$emit('update:modelValue', true)
    await flushPromises()
    line.amount().vm.$emit('update:modelValue', value)
    await flushPromises()

    expect(wrapper.get('[data-refund-problem], [data-stub="alert"]').text()).toContain('Enter an amount up to £9.99')
    expect(button(wrapper, 'Refund')!.attributes('disabled')).toBeDefined()
  })

  it('shows a partly refunded order\'s refunds and only what is left', async () => {
    const [first, second] = order().lines
    const wrapper = mountOrder(order({
      refundedTotal: 1499,
      lines: [{ ...first, position: 0, refundedAmount: 999 }, { ...second, position: 1, refundedAmount: 500 }],
      refunds: [{ number: 1, amount: 1499, reason: 'Bought twice', note: 'Rang on Monday', refundedAt: '2026-11-22T09:00:00+00:00', lines: [{ title: 'The Beekeeping Handbook', format: 'PDF', amount: 999 }, { title: 'Atlas of Coastal Birds', format: 'PDF', amount: 500 }] }],
    }))
    await flushPromises()

    expect(wrapper.get('[data-section="Order"]').text()).toContain('Partly refunded')
    const refunds = wrapper.get('table[data-table="Refunds"]')
    expect(texts(refunds, 'th')).toEqual(['Receipt', 'Date', 'Products', 'Amount', 'Reason'])
    expect(texts(refunds, 'th[data-nowrap]')).toEqual(['Receipt', 'Date', 'Amount'])
    expect(texts(refunds, 'tbody tr[data-row]')[0]).toMatch(/SHOP-000042-R1.*22\/11\/2026.*£14\.99.*Bought twice/)
    expect(texts(refunds, 'tbody tr[data-note]')).toEqual(['Private note: Rang on Monday'])
    expect(wrapper.find('[data-refund-line="0"]').exists()).toBe(false)
    expect(wrapper.get('[data-refund-line="1"]').text()).toContain('£15.99 left of £20.99')
  })

  function postageFields(wrapper: ReturnType<typeof mount>) {
    const postage = wrapper.get('[data-refund-postage]')
    return { postage, toggle: postage.findComponent({ name: 'CwaUiToggle' }), amount: () => postage.findComponent({ name: 'CwaUiInput' }) }
  }

  it('shows an order\'s postage in its totals and in the refunds that gave it back', async () => {
    const wrapper = mountOrder(order({
      postage: 350,
      total: 3448,
      refundedTotal: 350,
      refundedPostage: 350,
      refunds: [{ number: 1, amount: 350, postage: 350, reason: 'Arrived late', refundedAt: '2026-11-22T09:00:00+00:00', lines: [] }],
    }))
    await flushPromises()

    expect(wrapper.get('[data-section="Totals"]').text()).toMatch(/Subtotal.*£33\.98.*Discount.*£3\.00.*Postage.*£3\.50.*Total.*£34\.48/)
    expect(texts(wrapper.get('table[data-table="Refunds"]'), 'tbody tr[data-row]')[0]).toMatch(/SHOP-000042-R1.*Postage £3\.50.*£3\.50.*Arrived late/)
    expect(wrapper.find('[data-refund-postage]').exists()).toBe(false)
  })

  it('shows no postage for an order without it', async () => {
    const wrapper = mountOrder()
    await flushPromises()

    expect(wrapper.get('[data-section="Totals"]').text()).not.toContain('Postage')
    expect(wrapper.find('[data-refund-postage]').exists()).toBe(false)
  })

  it('refunds postage with a product', async () => {
    const wrapper = mountOrder(order({ postage: 350, total: 3448 }))
    await flushPromises()

    expect(postageFields(wrapper).postage.text()).toContain('Postage, £3.50')
    lineFields(wrapper, 0).toggle.vm.$emit('update:modelValue', true)
    postageFields(wrapper).toggle.vm.$emit('update:modelValue', true)
    await flushPromises()
    expect(postageFields(wrapper).amount().props('modelValue')).toBe('3.50')
    await button(wrapper, 'Refund £13.49')!.trigger('click')

    expect(adminItem.runAction).toHaveBeenLastCalledWith(expect.objectContaining({ body: { lines: [{ position: 0, amount: 999 }], postage: 350, reason: null, note: null, removeDownloads: true, refundedTotal: 0 } }))
  })

  it('refunds part of the postage on its own, keeping the downloads', async () => {
    const wrapper = mountOrder(order({ postage: 350, total: 3448 }))
    await flushPromises()

    postageFields(wrapper).toggle.vm.$emit('update:modelValue', true)
    await flushPromises()
    postageFields(wrapper).amount().vm.$emit('update:modelValue', '2')
    await flushPromises()
    expect(wrapper.findAllComponents({ name: 'CwaUiToggle' }).some(node => node.props('label') === 'Remove downloads')).toBe(false)
    await button(wrapper, 'Refund £2.00')!.trigger('click')

    expect(adminItem.runAction).toHaveBeenLastCalledWith(expect.objectContaining({ body: { lines: [], postage: 200, reason: null, note: null, removeDownloads: false, refundedTotal: 0 } }))
  })

  it.each(['', '0', '-1', '1.51'])('won\'t refund "%s" of postage when £1.50 is left', async (value) => {
    const wrapper = mountOrder(order({ postage: 350, total: 3448, refundedTotal: 200, refundedPostage: 200 }))
    await flushPromises()

    expect(postageFields(wrapper).postage.text()).toContain('Postage, £1.50 left of £3.50')
    postageFields(wrapper).toggle.vm.$emit('update:modelValue', true)
    await flushPromises()
    postageFields(wrapper).amount().vm.$emit('update:modelValue', value)
    await flushPromises()

    expect(wrapper.get('[data-refund-problem], [data-stub="alert"]').text()).toContain('Enter an amount up to £1.50 for postage.')
    expect(button(wrapper, 'Refund')!.attributes('disabled')).toBeDefined()
  })

  const recordOnlyWarning = (processor: string) => `This records the refund on the website only. Refund the money yourself in ${processor}.`

  function confirmTexts() {
    const call = adminItem.runAction.mock.lastCall![0] as { confirm: { lines: { text: string }[] } }
    return call.confirm.lines.map(line => line.text)
  }

  function setProcessor(processor: string | undefined) {
    (runtimeConfig.public.ecommerce as Record<string, unknown>).paymentProcessor = processor
  }

  it('records a refund on the website only for an order its provider cannot refund, warning to refund it in the processor', async () => {
    setProcessor('Opayo')
    const wrapper = mountOrder(order({ refundableThroughProvider: false }))
    await flushPromises()

    lineFields(wrapper, 0).toggle.vm.$emit('update:modelValue', true)
    await flushPromises()
    expect(wrapper.get('[data-refund-record-only]').text()).toContain(recordOnlyWarning('Opayo'))
    expect(button(wrapper, 'Record refund of £9.99')!.attributes('disabled')).toBeDefined()
    field(wrapper, 'CwaUiInput', 'Reason').vm.$emit('update:modelValue', 'Refunded in MyOpayo')
    await flushPromises()
    await button(wrapper, 'Record refund of £9.99')!.trigger('click')

    expect(adminItem.runAction).toHaveBeenLastCalledWith({
      endpoint: `${orderIri}/refund`,
      body: { lines: [{ position: 0, amount: 999 }], reason: 'Refunded in MyOpayo', note: null, removeDownloads: true, refundedTotal: 0, recordOnly: true },
      confirm: expect.objectContaining({ title: 'Record a refund of £9.99 for order SHOP-000042?', go: 'Record refund of £9.99', keep: 'Don\'t record it', tone: 'danger' }),
      success: '£9.99 refund recorded',
    })
    expect(confirmTexts()).toContain(recordOnlyWarning('Opayo'))
    setProcessor(undefined)
  })

  it('names your payment provider when the site names no processor', async () => {
    setProcessor(undefined)
    const wrapper = mountOrder(order({ refundableThroughProvider: false }))
    await flushPromises()

    lineFields(wrapper, 0).toggle.vm.$emit('update:modelValue', true)
    await flushPromises()

    expect(wrapper.get('[data-refund-record-only]').text()).toContain(recordOnlyWarning('your payment provider'))
  })

  it('shows no record-only warning for a refund through the provider', async () => {
    const wrapper = mountOrder(order({ refundableThroughProvider: true }))
    await flushPromises()

    lineFields(wrapper, 0).toggle.vm.$emit('update:modelValue', true)
    await flushPromises()
    expect(wrapper.find('[data-refund-record-only]').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('website only')
    await button(wrapper, 'Refund £9.99')!.trigger('click')

    expect(adminItem.runAction.mock.lastCall![0]).toMatchObject({ body: { lines: [{ position: 0, amount: 999 }], reason: null, note: null, removeDownloads: true, refundedTotal: 0 } })
    expect(adminItem.runAction.mock.lastCall![0].body).not.toHaveProperty('recordOnly')
    expect(confirmTexts().join(' ')).not.toContain('website only')
  })

  it('shows why the provider did not refund and offers to record it on the website only', async () => {
    setProcessor('Opayo')
    const wrapper = mountOrder(order({ refundableThroughProvider: true }))
    await flushPromises()
    adminItem.runAction.mockImplementationOnce(async ({ endpoint }: { endpoint: string }) => {
      cwa.resourcesManager.errors.push({ event: { endpoint }, statusCode: 424, detail: 'The fake provider refused the refund.', timestamp: 1 })
      return false
    })

    lineFields(wrapper, 0).toggle.vm.$emit('update:modelValue', true)
    await flushPromises()
    await button(wrapper, 'Refund £9.99')!.trigger('click')
    await flushPromises()

    const failure = wrapper.get('[data-refund-provider-failed]')
    expect(failure.text()).toContain('The fake provider refused the refund.')
    expect(failure.text()).toContain(recordOnlyWarning('Opayo'))
    expect(button(wrapper, 'Record it on the website only')!.attributes('disabled')).toBeDefined()
    field(wrapper, 'CwaUiInput', 'Reason').vm.$emit('update:modelValue', 'Refunded in MyOpayo')
    await flushPromises()
    await button(wrapper, 'Record it on the website only')!.trigger('click')

    expect(adminItem.runAction).toHaveBeenLastCalledWith(expect.objectContaining({
      body: { lines: [{ position: 0, amount: 999 }], reason: 'Refunded in MyOpayo', note: null, removeDownloads: true, refundedTotal: 0, recordOnly: true },
      success: '£9.99 refund recorded',
    }))
    expect(confirmTexts()).toContain(recordOnlyWarning('Opayo'))
    setProcessor(undefined)
  })

  it('offers no record-only refund when the refund failed for another reason', async () => {
    const wrapper = mountOrder(order({ refundableThroughProvider: true }))
    await flushPromises()
    adminItem.runAction.mockImplementationOnce(async ({ endpoint }: { endpoint: string }) => {
      cwa.resourcesManager.errors.push({ event: { endpoint }, statusCode: 409, detail: 'This order was refunded since you opened it.', timestamp: 1 })
      return false
    })

    lineFields(wrapper, 0).toggle.vm.$emit('update:modelValue', true)
    await flushPromises()
    await button(wrapper, 'Refund £9.99')!.trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-refund-provider-failed]').exists()).toBe(false)
    expect(button(wrapper, 'Record it on the website only')).toBeUndefined()
  })

  it('marks a refund that was recorded on the website only', async () => {
    const wrapper = mountOrder(order({
      refundedTotal: 999,
      refunds: [
        { number: 1, amount: 500, reason: 'Goodwill', refundedAt: '2026-11-22T09:00:00+00:00', recordedOnly: false, lines: [{ title: 'The Beekeeping Handbook', format: 'PDF', amount: 500 }] },
        { number: 2, amount: 499, reason: 'Refunded in MyOpayo', note: 'Opayo was down', refundedAt: '2026-11-23T09:00:00+00:00', recordedOnly: true, recordedBy: 'admin@example.com', lines: [{ title: 'The Beekeeping Handbook', format: 'PDF', amount: 499 }] },
      ],
    }))
    await flushPromises()

    expect(texts(wrapper.get('table[data-table="Refunds"]'), 'tbody tr[data-note] p')).toEqual(['Recorded only, by admin@example.com', 'Private note: Opayo was down'])
  })

  const transfer = { gateway: 'offline', kind: 'offline', method: 'bank_transfer', label: 'Bank transfer', status: 'pending', amount: 3098, currency: 'GBP', requestedAt: '2026-11-20T10:00:00+00:00' }

  it('offers to mark an order paid while it waits for an offline payment', async () => {
    const wrapper = mountOrder(order({ state: 'awaiting_payment', paidAt: null, payments: [{ ...transfer, label: 'Cheque', status: 'failed' }, transfer] }))
    await flushPromises()

    expect(wrapper.text()).toContain('Waiting for £30.98 by Bank transfer. Mark the order paid once the money has arrived.')
    expect(button(wrapper, 'Mark paid')).toBeDefined()
  })

  it.each([
    ['a paid order', { state: 'paid', payments: [{ ...transfer, status: 'succeeded' }] }],
    ['a refunded order', { state: 'refunded', payments: [{ ...transfer, status: 'refunded' }] }],
    ['a cancelled order', { state: 'cancelled', payments: [transfer] }],
    ['a card payment in progress', { state: 'awaiting_payment', payments: [{ ...transfer, gateway: 'acme_pay', kind: 'card' }] }],
    ['a PayPal payment in progress', { state: 'awaiting_payment', payments: [{ ...transfer, gateway: 'acme_pay', kind: 'paypal' }] }],
    ['an offline payment that failed', { state: 'awaiting_payment', payments: [{ ...transfer, status: 'failed' }] }],
    ['no payment yet', { state: 'awaiting_payment', payments: [] }],
  ])('does not offer to mark paid: %s', async (_case, extra) => {
    const wrapper = mountOrder(order(extra))
    await flushPromises()

    expect(button(wrapper, 'Mark paid')).toBeUndefined()
  })

  it('asks before marking an order paid, saying what happens, then loads its downloads', async () => {
    const wrapper = mountOrder(order({ state: 'awaiting_payment', paidAt: null, payments: [transfer] }))
    await flushPromises()
    cwa.fetch.mockClear()

    await button(wrapper, 'Mark paid')!.trigger('click')
    await flushPromises()

    expect(adminItem.runAction).toHaveBeenCalledTimes(1)
    expect(adminItem.runAction).toHaveBeenCalledWith({
      endpoint: `${orderIri}/mark-paid`,
      confirm: {
        title: 'Mark order SHOP-000042 as paid?',
        lines: [
          { text: 'Only do this once £30.98 has arrived.' },
          { text: 'The customer is emailed their confirmation and given any downloads.' },
          { text: 'This can\'t be undone.' },
        ],
        keep: 'Not yet',
        go: 'Mark paid',
        tone: 'accent',
      },
      success: 'Order marked as paid',
    })
    expect(cwa.fetch).toHaveBeenCalledWith({ path: `${orderIri}/downloads`, noQuery: true })
  })

  it('leaves the order awaiting payment when marking it paid is cancelled or refused', async () => {
    const wrapper = mountOrder(order({ state: 'awaiting_payment', paidAt: null, payments: [transfer] }))
    await flushPromises()
    cwa.fetch.mockClear()
    adminItem.runAction.mockResolvedValue(false)

    await button(wrapper, 'Mark paid')!.trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('Awaiting payment')
    expect(button(wrapper, 'Mark paid')).toBeDefined()
    expect(cwa.fetch).not.toHaveBeenCalled()
  })

  it('offers no actions for an order that is not paid', async () => {
    const wrapper = mountOrder(order({ state: 'refunded' }))
    await flushPromises()

    expect(button(wrapper, 'Resend confirmation email')).toBeUndefined()
    expect(button(wrapper, 'Regrant downloads')).toBeUndefined()
    expect(button(wrapper, 'Refund')).toBeUndefined()
  })

  it('shows the IRI on the Info tab', async () => {
    const wrapper = mountOrder()
    await flushPromises()

    expect(wrapper.get('[data-tab="info"] [data-stub="resource-id"]').text()).toBe(orderIri)
  })
})
