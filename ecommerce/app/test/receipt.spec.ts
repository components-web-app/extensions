import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { flushPromises, mount } from '@vue/test-utils'
import { parse } from 'vue/compiler-sfc'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Receipt from '../src/runtime/components/Receipt.vue'
import { resetNuxt } from './stubs/imports'
import { api, global, httpError, routeApi } from './support'
import { orderId, orderIri, receipt } from './account-fixtures'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const readReceipt = `GET ${api}${orderIri}/receipt`

function printSelectors(): string[] {
  const source = readFileSync(join(dirname(fileURLToPath(import.meta.url)), '../src/runtime/components/Receipt.vue'), 'utf8')
  const style = document.createElement('style')
  style.textContent = parse(source).descriptor.styles.map(block => block.content).join('\n')
  document.head.append(style)
  const sheet = style.sheet as CSSStyleSheet
  const selectors = [...sheet.cssRules]
    .filter((rule): rule is CSSMediaRule => rule instanceof CSSMediaRule && rule.media.mediaText.includes('print'))
    .flatMap(rule => [...rule.cssRules].map(inner => (inner as CSSStyleRule).selectorText))
    .flatMap(text => text.split(',').map(selector => selector.trim()))
  style.remove()
  return selectors
}

describe('Receipt', () => {
  beforeEach(() => resetNuxt())
  afterEach(() => vi.unstubAllGlobals())

  it('takes a lower heading level inside a page that has its own heading', async () => {
    routeApi({ [readReceipt]: () => receipt() })

    const wrapper = mount(Receipt, { props: { orderId, titleTag: 'h2' }, global })
    await flushPromises()

    expect(wrapper.find('h1').exists()).toBe(false)
    expect(wrapper.get('h2').text()).toBe('Receipt SHOP-000042')
  })

  it('shows the seller, the buyer, the lines and the totals', async () => {
    routeApi({ [readReceipt]: () => receipt() })

    const wrapper = mount(Receipt, { props: { orderId }, global })
    await flushPromises()

    expect(wrapper.get('h1').text()).toBe('Receipt SHOP-000042')
    const text = wrapper.text()
    expect(text).toContain('Example Shop')
    expect(text).toContain('1 Publisher Row')
    expect(text).toContain('VAT number: GB123456789')
    expect(text).toContain('Paid on 20 November 2026')
    expect(wrapper.get('[data-part="buyer"]').text()).toContain('Ada Lovelace')
    expect(wrapper.get('[data-part="buyer"]').text()).toContain('United Kingdom')
    expect(wrapper.get('[data-part="buyer"]').text()).toContain('reader@example.com')
    const rows = wrapper.findAll('tbody tr')
    expect(rows).toHaveLength(2)
    expect(rows[0]!.findAll('td').map(cell => cell.text())).toEqual(['The Beekeeping HandbookPDF', '1', '£12.99', '£9.99'])
    expect(text).toContain('Discount (SPRING)')
    expect(text).toContain('£30.98')
    expect(text).toContain('VAT: zero-rated')
    expect(text).toContain('Paid by Visa ending 0006')
    expect(text).not.toContain('Refunded')
  })

  it('shows postage as its own total when there is any', async () => {
    routeApi({ [readReceipt]: () => receipt({ postage: 350, total: 3448 }) })

    const wrapper = mount(Receipt, { props: { orderId }, global })
    await flushPromises()

    expect(wrapper.text()).toMatch(/Postage\s*£3\.50/)
    expect(wrapper.text()).toContain('£34.48')
  })

  it('shows no postage when there is none', async () => {
    routeApi({ [readReceipt]: () => receipt({ postage: 0 }) })

    const wrapper = mount(Receipt, { props: { orderId }, global })
    await flushPromises()

    expect(wrapper.text()).not.toContain('Postage')
  })

  it('offers a refund\'s own receipt, and prints the original as issued', async () => {
    routeApi({ [readReceipt]: () => receipt({ refunds: [{ number: 'SHOP-000042-R1', refundedAt: '2026-11-22T09:00:00+00:00', amount: 500, reason: 'Goodwill gesture' }] }) })

    const wrapper = mount(Receipt, { props: { orderId }, global })
    await flushPromises()

    const refund = wrapper.get('[data-part="refunds"]')
    expect(refund.text()).toContain('£5.00 refunded on 22 November 2026: Goodwill gesture')
    expect(refund.classes()).toContain('ecommerce-receipt__print')
    expect(refund.find('button[data-action="download-refund-receipt"]').exists()).toBe(true)
  })

  it('prints the receipt', async () => {
    routeApi({ [readReceipt]: () => receipt() })
    const print = vi.fn()
    vi.stubGlobal('print', print)
    const wrapper = mount(Receipt, { props: { orderId }, global })
    await flushPromises()

    await wrapper.get('button[data-action="print"]').trigger('click')

    expect(print).toHaveBeenCalledOnce()
    expect(wrapper.get('button[data-action="print"]').element.closest('.ecommerce-receipt__print')).not.toBeNull()
  })

  it('keeps its print styles off pages without a receipt', () => {
    const selectors = printSelectors()
    document.body.innerHTML = '<header><nav>Menu</nav></header><main><h1>Basket</h1><p>Your basket</p></main>'

    expect(selectors.length).toBeGreaterThan(0)
    for (const selector of selectors) {
      expect(selector).toMatch(/^body:has\(\.ecommerce-receipt\)/)
      expect(document.querySelectorAll(selector)).toHaveLength(0)
    }

    document.body.innerHTML = '<header><nav>Menu</nav></header><main><article class="ecommerce-receipt"><button class="ecommerce-receipt__print">Print</button></article></main>'
    for (const selector of selectors) {
      expect(document.querySelectorAll(selector).length).toBeGreaterThan(0)
    }
    document.body.innerHTML = ''
  })

  it('explains that an unpaid order has no receipt', async () => {
    routeApi({ [readReceipt]: () => {
      throw httpError(404)
    } })

    const wrapper = mount(Receipt, { props: { orderId }, global })
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toBe('There is no receipt for this order. An order has a receipt once it is paid.')
    expect(wrapper.find('button[data-action="print"]').exists()).toBe(false)
  })

  it('refuses an order id that is not a single path segment', async () => {
    const calls = routeApi({})

    mount(Receipt, { props: { orderId: 'a/b' }, global })
    await flushPromises()

    expect(calls).toEqual([])
  })
})
