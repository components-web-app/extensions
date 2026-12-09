import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import ReceiptButton from '../src/runtime/components/ReceiptButton.vue'
import { navigateTo, resetNuxt } from './stubs/imports'
import { api, global, httpError, routeApi } from './support'
import { orderId, orderIri, receipt } from './account-fixtures'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const readReceipt = `GET ${api}${orderIri}/receipt`
const pdfUrl = `https://shop.test/_api/_ecommerce/orders/${orderId}/receipt/pdf`
const refundPdfUrl = `https://shop.test/_api/_ecommerce/orders/${orderId}/refunds/1/receipt/pdf`

describe('ReceiptButton', () => {
  beforeEach(() => resetNuxt())

  it.each([
    [undefined, 'Download receipt', pdfUrl],
    [1, 'Download refund receipt', refundPdfUrl],
  ])('downloads the PDF the API links to (refund: %s)', async (refund, label, url) => {
    routeApi({ [readReceipt]: () => receipt({ pdfUrl, refunds: [{ number: 'SHOP-000042-R1', refundedAt: '2026-11-22T09:00:00+00:00', amount: 500, pdfUrl: refundPdfUrl }] }) })
    const wrapper = mount(ReceiptButton, { props: { orderId, refund }, global })

    expect(wrapper.get('button').text()).toBe(label)
    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect(navigateTo).toHaveBeenCalledWith(url, { external: true })
  })

  it.each([
    ['a link away from the API', () => receipt({ pdfUrl: 'https://elsewhere.test/receipt.pdf' })],
    ['no link', () => receipt()],
    ['a failure', () => {
      throw httpError(500)
    }],
  ])('says so and stays on the page after %s', async (_, answer) => {
    routeApi({ [readReceipt]: answer })
    const wrapper = mount(ReceiptButton, { props: { orderId }, global })

    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect(navigateTo).not.toHaveBeenCalled()
    expect(wrapper.get('[role="alert"]').text()).toContain('could not be downloaded')
  })
})
