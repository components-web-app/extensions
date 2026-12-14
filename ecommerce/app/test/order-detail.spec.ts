import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, onTestFinished, vi } from 'vitest'
import OrderDetail from '../src/runtime/components/OrderDetail.vue'
import { navigateTo, resetNuxt, useRuntimeConfig } from './stubs/imports'
import { api, global, httpError, routeApi } from './support'
import { accountOrder, download, orderId, orderIri } from './account-fixtures'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const readOrder = `GET ${api}${orderIri}`
const orderDownloads = `GET ${api}/_api/downloads?order=${encodeURIComponent(orderIri)}`
const uuid = '0b9c7ad2-2f5e-4c43-9d1e-5a51a6a0c0aa'

function rows(wrapper: ReturnType<typeof mount>) {
  return wrapper.findAll('table.ecommerce-order-detail__items tbody tr')
}

describe('OrderDetail', () => {
  beforeEach(() => resetNuxt())

  it('shows the order\'s postage in its totals', async () => {
    routeApi({ [readOrder]: () => accountOrder({ postage: 350, total: 3448 }), [orderDownloads]: () => ({ member: [] }) })

    const wrapper = mount(OrderDetail, { props: { orderId }, global })
    await flushPromises()

    const totals = wrapper.findAll('table.ecommerce-order-detail__items tfoot tr').map(row => row.text())
    expect(totals).toEqual([expect.stringMatching(/Subtotal.*£33\.98/), expect.stringMatching(/Discount \(SPRING\).*£3\.00/), expect.stringMatching(/Postage.*£3\.50/), expect.stringMatching(/Total.*£34\.48/)])
  })

  it('shows the order\'s lines in a table, with its totals, payment, billing address and receipt', async () => {
    routeApi({ [readOrder]: () => accountOrder(), [orderDownloads]: () => ({ member: [] }) })

    const wrapper = mount(OrderDetail, { props: { orderId }, global })
    await flushPromises()

    expect(wrapper.text()).toContain('20/11/2026')
    expect(wrapper.get('.ecommerce-order-state').text()).toBe('Paid')
    expect(wrapper.text()).toContain('GBP')
    expect(wrapper.findAll('table.ecommerce-order-detail__items thead th').map(cell => cell.text())).toEqual(['Item', 'Price', 'Qty', 'Subtotal'])
    const items = rows(wrapper)
    expect(items[0]!.findAll('td').map(cell => cell.text())).toEqual([expect.stringContaining('The Beekeeping Handbook'), '£12.99', '1', '£12.99'])
    expect(items[0]!.text()).toContain('PDF')
    expect(items[1]!.findAll('td').map(cell => cell.text())).toEqual([expect.stringContaining('Atlas of Coastal Birds'), '£20.99', '1', '£20.99'])
    const totals = wrapper.findAll('table.ecommerce-order-detail__items tfoot tr').map(row => row.text())
    expect(totals).toEqual([expect.stringMatching(/Subtotal.*£33\.98/), expect.stringMatching(/Discount \(SPRING\).*£3\.00/), expect.stringMatching(/Total.*£30\.98/)])
    expect(wrapper.get('.ecommerce-order-detail__payments').text()).toContain('Visa ending 0006')
    expect(wrapper.get('.ecommerce-order-detail__payments').text()).toContain('£30.98')
    expect(wrapper.get('address').text()).toContain('Ada Lovelace')
    expect(wrapper.get('address').text()).toContain('SW1Y 4JU')
    expect(wrapper.get('address').text()).toContain('United Kingdom')
    expect(wrapper.get(`a[href="/account/orders/${orderId}/receipt"]`).text()).toBe('View your receipt')
    expect(wrapper.find('button[data-action="download-receipt"]').exists()).toBe(true)
    expect(wrapper.find('button[data-action="download-refund-receipt"]').exists()).toBe(false)
    expect(wrapper.find('a[href="/account/downloads"]').exists()).toBe(false)
    expect(wrapper.find('a[data-action="pay"]').exists()).toBe(false)
  })

  it('shows how and when each payment was attempted, and when one was refunded', async () => {
    const when = (value: string) => new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
    const payments = [
      { status: 'failed', kind: 'paypal', methodName: 'PayPal', cardType: 'PayPal', amount: 3098, currency: 'GBP', requestedAt: '2026-12-08T19:40:00+00:00' },
      { status: 'refunded', kind: 'card', methodName: 'Credit or debit card', cardType: 'Visa', lastFourDigits: '0006', amount: 3098, currency: 'GBP', requestedAt: '2026-12-08T19:45:00+00:00', refundedAt: '2026-12-08T20:10:00+00:00' },
      { status: 'succeeded', kind: 'card', methodName: null, amount: 3098, currency: 'GBP', requestedAt: '2019-03-02T09:00:00+00:00' },
    ]
    routeApi({ [readOrder]: () => accountOrder({ state: 'refunded', payments }) })

    const wrapper = mount(OrderDetail, { props: { orderId }, global })
    await flushPromises()

    const shown = wrapper.findAll('.ecommerce-order-detail__payments li').map(node => node.text())
    expect(shown[0]).toMatch(/^PayPal\s*£30\.98/)
    expect(shown[0]).toContain(when(payments[0]!.requestedAt))
    expect(shown[1]).toContain('Credit or debit card, Visa ending 0006')
    expect(shown[1]).toContain(when(payments[1]!.requestedAt))
    expect(shown[1]).toContain(`Refunded ${when(payments[1]!.refundedAt!)}`)
    expect(shown[2]).toMatch(/^£30\.98/)
    expect(shown[2]).toContain(when(payments[2]!.requestedAt))
  })

  it('tells the page which order it shows', async () => {
    routeApi({ [readOrder]: () => accountOrder(), [orderDownloads]: () => ({ member: [] }) })

    const wrapper = mount(OrderDetail, { props: { orderId }, global })
    await flushPromises()

    expect(wrapper.emitted('loaded')?.[0]?.[0]).toMatchObject({ number: 'SHOP-000042' })
  })

  it('puts a Download file button on each paid line that has a file', async () => {
    routeApi({ [readOrder]: () => accountOrder(), [orderDownloads]: () => ({ member: [download('d1')] }) })

    const wrapper = mount(OrderDetail, { props: { orderId }, global })
    await flushPromises()

    const items = rows(wrapper)
    expect(items[0]!.findAll('button[data-action="download"]').map(button => button.text())).toEqual(['Download file'])
    expect(items[1]!.find('button[data-action="download"]').exists()).toBe(false)
  })

  it('shows the site\'s download notice with the buttons, and only on lines that have a file', async () => {
    const { ecommerce } = useRuntimeConfig().public as unknown as { ecommerce: Record<string, unknown> }
    ecommerce.downloadNotice = 'Downloading ends your right to cancel.'
    onTestFinished(() => {
      delete ecommerce.downloadNotice
    })
    routeApi({ [readOrder]: () => accountOrder(), [orderDownloads]: () => ({ member: [download('d1')] }) })

    const wrapper = mount(OrderDetail, { props: { orderId }, global })
    await flushPromises()

    const items = rows(wrapper)
    expect(items[0]!.get('.ecommerce-order-detail__download-notice').text()).toBe('Downloading ends your right to cancel.')
    expect(items[1]!.find('.ecommerce-order-detail__download-notice').exists()).toBe(false)
  })

  it('shows no download notice when the site sets none', async () => {
    routeApi({ [readOrder]: () => accountOrder(), [orderDownloads]: () => ({ member: [download('d1')] }) })

    const wrapper = mount(OrderDetail, { props: { orderId }, global })
    await flushPromises()

    expect(wrapper.find('button[data-action="download"]').exists()).toBe(true)
    expect(wrapper.find('.ecommerce-order-detail__download-notice').exists()).toBe(false)
  })

  it('puts the files of a bundle\'s components on the bundle\'s line', async () => {
    const bundle = { sku: 'ultimate', title: 'The Ultimate Bundle', format: 'PDF bundle', unitPrice: 4699, quantity: 1, subtotal: 4699, discount: 0, total: 4699, componentSkus: ['abc-pdf', 'bee-pdf'] }
    routeApi({
      [readOrder]: () => accountOrder({ lines: [bundle], subtotal: 4699, discount: 0, total: 4699, couponCode: null }),
      [orderDownloads]: () => ({ member: [download('d1'), download('d2', { sku: 'abc-pdf', title: 'Atlas of Coastal Birds' })] }),
    })

    const wrapper = mount(OrderDetail, { props: { orderId }, global })
    await flushPromises()

    expect(rows(wrapper)[0]!.findAll('button[data-action="download"]').map(button => button.attributes('aria-label'))).toEqual([
      'Download file: Atlas of Coastal Birds (PDF)',
      'Download file: The Beekeeping Handbook (PDF)',
    ])
  })

  it('offers Pay, and no receipt or downloads, for an order not paid yet', async () => {
    const calls = routeApi({ [readOrder]: () => accountOrder({ state: 'awaiting_payment', payments: [], paidAt: null }) })

    const wrapper = mount(OrderDetail, { props: { orderId }, global })
    await flushPromises()

    expect(wrapper.get('.ecommerce-order-state').text()).toBe('Awaiting payment')
    expect(wrapper.get('a[data-action="pay"]').attributes('href')).toBe(`/checkout?order=${orderId}`)
    expect(wrapper.get('a[data-action="pay"]').text()).toBe('Pay')
    expect(wrapper.find('a[href$="/receipt"]').exists()).toBe(false)
    expect(wrapper.find('button[data-action="download"]').exists()).toBe(false)
    expect(calls.map(call => call.key)).toEqual([readOrder])
  })

  it('keeps the receipt of a refunded order, without downloads', async () => {
    routeApi({ [readOrder]: () => accountOrder({ state: 'refunded', refunds: [{ number: 1, amount: 3098, refundedAt: '2026-11-22T09:00:00+00:00', reason: 'Bought twice' }] }) })

    const wrapper = mount(OrderDetail, { props: { orderId }, global })
    await flushPromises()

    expect(wrapper.get('[data-part="refunds"]').text()).toContain('Bought twice')
    expect(wrapper.get('.ecommerce-order-state').text()).toBe('Refunded')
    expect(wrapper.find('button[data-action="download-refund-receipt"]').exists()).toBe(true)
    expect(wrapper.find(`a[href="/account/orders/${orderId}/receipt"]`).exists()).toBe(true)
    expect(wrapper.find('button[data-action="download"]').exists()).toBe(false)
  })

  it('shows how many copies of a line were bought', async () => {
    const lines = accountOrder().lines
    routeApi({ [readOrder]: () => accountOrder({ lines: [{ ...lines[0], quantity: 3, subtotal: 3897, total: 3597 }, lines[1]] }), [orderDownloads]: () => ({ member: [] }) })

    const wrapper = mount(OrderDetail, { props: { orderId }, global })
    await flushPromises()

    expect(rows(wrapper)[0]!.findAll('td').map(cell => cell.text()).slice(1)).toEqual(['£12.99', '3', '£38.97'])
  })

  it('finds an order by its number, as old emails link to it, and moves to its own address', async () => {
    const calls = routeApi({ [`GET ${api}/_api/orders?mine=true&number=000004932`]: () => ({ member: [accountOrder({ '@id': `/_api/orders/${uuid}`, 'number': '000004932' })] }) })

    mount(OrderDetail, { props: { orderId: '000004932' }, global })
    await flushPromises()

    expect(calls.map(call => call.key)).toEqual([`GET ${api}/_api/orders?mine=true&number=000004932`])
    expect(navigateTo).toHaveBeenCalledWith(`/account/orders/${uuid}`, { replace: true })
  })

  it('says when no order of the customer\'s has that number', async () => {
    routeApi({ [`GET ${api}/_api/orders?mine=true&number=000004932`]: () => ({ member: [] }) })

    const wrapper = mount(OrderDetail, { props: { orderId: '000004932' }, global })
    await flushPromises()

    expect(navigateTo).not.toHaveBeenCalled()
    expect(wrapper.get('[role="alert"]').text()).toBe('We could not find this order in your account.')
  })

  it('shows the customer\'s notes, keeping their line breaks', async () => {
    routeApi({ [readOrder]: () => accountOrder({ notes: 'Invoice ACME Ltd\nPO 4471' }), [orderDownloads]: () => ({ member: [] }) })

    const wrapper = mount(OrderDetail, { props: { orderId }, global })
    await flushPromises()

    const notes = wrapper.get('section.ecommerce-order-notes')
    expect(notes.get('h2').text()).toBe('Extra notes')
    expect(notes.get('p').text()).toBe('Invoice ACME Ltd\nPO 4471')
    expect(notes.get('p').classes()).toContain('whitespace-pre-line')
  })

  it('shows no notes section for an order without notes', async () => {
    routeApi({ [readOrder]: () => accountOrder(), [orderDownloads]: () => ({ member: [] }) })

    const wrapper = mount(OrderDetail, { props: { orderId }, global })
    await flushPromises()

    expect(wrapper.find('.ecommerce-order-notes').exists()).toBe(false)
  })

  it('says when the order cannot be found', async () => {
    routeApi({ [readOrder]: () => {
      throw httpError(404)
    } })

    const wrapper = mount(OrderDetail, { props: { orderId }, global })
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toBe('We could not find this order in your account.')
  })

  it('refuses an order id that is not a single path segment', async () => {
    const calls = routeApi({})

    const wrapper = mount(OrderDetail, { props: { orderId: '../users/1' }, global })
    await flushPromises()

    expect(calls).toEqual([])
    expect(wrapper.get('[role="alert"]').text()).toBe('We could not find this order in your account.')
  })
})
