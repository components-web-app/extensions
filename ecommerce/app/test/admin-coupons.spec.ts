import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { WritableComputedRef } from 'vue'
import Coupons from '../src/runtime/admin/coupons.vue'
import Coupon from '../src/runtime/admin/coupon.vue'
import { cwa, resetNuxt, route } from './stubs/imports'
import { adminItem, adminStubs, confirm, CwaAdminList, listRows, showItem } from './stubs/cwa-admin'

const global = { stubs: adminStubs }
const couponIri = '/_api/coupons/c1'

function coupon(extra: Record<string, unknown> = {}) {
  return {
    '@id': couponIri,
    '@type': 'Coupon',
    'code': 'SUMMER15',
    'type': 'percentage',
    'value': 15,
    'minimumSubtotal': 2000,
    'variants': ['/_api/product_variants/v1'],
    'usageLimit': 100,
    'usageLimitPerCustomer': 1,
    'startsAt': '2026-06-01T00:00:00+00:00',
    'endsAt': '2026-09-01T00:00:00+00:00',
    ...extra,
  }
}

type Field = { field: string, model: WritableComputedRef<unknown> }

function fieldOf(wrapper: ReturnType<typeof mount>, name: string) {
  const found = wrapper.findAll('[data-field]').find(node => node.attributes('data-field') === name)
  return found
}

function modelOf(wrapper: ReturnType<typeof mount>, label: string): Field {
  const component = wrapper.findAllComponents({ name: 'CwaUiInput' }).find(input => input.props('label') === label)
  return component!.props('model') as Field
}

function button(wrapper: ReturnType<typeof mount>, label: string) {
  return wrapper.findAll('button').find(node => node.text() === label)
}

describe('the coupons admin list', () => {
  beforeEach(() => {
    resetNuxt()
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date('2026-07-01T12:00:00Z'))
  })

  afterEach(() => vi.useRealTimers())

  it('lists /coupons by code, sorted by code or end date from their headings, with create and search', () => {
    const wrapper = mount(Coupons, { global })

    const list = wrapper.findComponent(CwaAdminList)
    expect(list.props()).toMatchObject({ title: 'Coupons', fetchUrl: '/coupons', noun: 'coupons', createNoun: 'coupon', searchLabel: 'Search codes' })
    expect(list.props('defaultOrder')).toEqual({ code: 'asc' })
    expect((list.props('columns') as { label: string, sort?: string }[]).map(column => [column.label, column.sort])).toEqual([['Coupon', 'code'], ['Minimum', undefined], ['Window', 'endsAt'], ['Status', undefined]])
  })

  it('shows each coupon\'s code, discount, minimum, window and whether it is live', () => {
    listRows.value = [
      coupon(),
      coupon({ '@id': '/_api/coupons/c2', 'code': 'TAKE5', 'type': 'fixed', 'value': 500, 'minimumSubtotal': 0, 'startsAt': null, 'endsAt': null }),
      coupon({ '@id': '/_api/coupons/c3', 'code': 'SPRING', 'endsAt': '2026-05-01T00:00:00+00:00', 'startsAt': null }),
      coupon({ '@id': '/_api/coupons/c4', 'code': 'XMAS', 'startsAt': '2026-12-01T00:00:00+00:00', 'endsAt': null }),
    ]
    const wrapper = mount(Coupons, { global })

    const rows = wrapper.findAll('[data-stub="row"]')
    expect(rows.map(row => row.find('strong').text())).toEqual(['SUMMER15', 'TAKE5', 'SPRING', 'XMAS'])
    expect(rows.map(row => row.find('small').text())).toEqual(['15% off', '£5.00 off', '15% off', '15% off'])
    const cells = rows.map(row => row.findAll('[data-stub="cell"]').map(cell => cell.text()))
    expect(cells[0]).toEqual(['£20.00', '01/06/2026 to 01/09/2026', 'Live'])
    expect(cells[1]).toEqual(['None', 'Always', 'Live'])
    expect(cells[2]).toEqual(['£20.00', 'Until 01/05/2026', 'Ended'])
    expect(cells[3]).toEqual(['£20.00', 'From 01/12/2026', 'Scheduled'])
    expect(rows.map(row => row.get('[data-stub="badge"]').attributes('data-tone'))).toEqual(['success', 'success', 'neutral', 'warning'])
    expect(rows[2]!.attributes('data-dim')).toBe('true')
  })
})

describe('the coupon dialog', () => {
  beforeEach(() => {
    resetNuxt()
    route.params = { iri: couponIri }
    cwa.fetch.mockImplementation(({ path }: { path: string }) => ({
      response: Promise.resolve({
        _data: path === '/_api/page_data/book_page_datas/p1'
          ? { '@id': path, 'title': 'The Beekeeping Handbook', 'variants': ['/_api/product_variants/v1', '/_api/product_variants/v2'] }
          : { member: [
              { '@id': '/_api/product_variants/v1', 'product': '/_api/page_data/book_page_datas/p1', 'sku': 'BEE-PDF', 'format': 'PDF' },
              { '@id': '/_api/product_variants/v2', 'product': '/_api/page_data/book_page_datas/p1', 'sku': 'BEE-EPUB', 'format': 'EPUB' },
            ] },
      }),
    }))
  })

  it('edits a coupon from /coupons, with each field bound to the API\'s property, so its 422s show on it', async () => {
    showItem(coupon())
    const wrapper = mount(Coupon, { global })
    await flushPromises()

    expect(adminItem.ops).toMatchObject({ createEndpoint: '/coupons', resourceType: 'Coupon' })
    expect(wrapper.get('h2').text()).toBe('SUMMER15')
    for (const name of ['code', 'type', 'value', 'minimumSubtotal', 'variants', 'usageLimit', 'usageLimitPerCustomer', 'startsAt', 'endsAt']) {
      expect(fieldOf(wrapper, name), name).toBeDefined()
    }
  })

  it('creates a percentage coupon by default', async () => {
    showItem({ '@type': 'Coupon' }, true)
    route.params = { iri: 'add' }
    const wrapper = mount(Coupon, { global })
    await flushPromises()

    expect(wrapper.get('h2').text()).toBe('New coupon')
    expect(adminItem.ops?.defaultResource).toEqual({ code: '', type: 'percentage', value: 0, minimumSubtotal: 0, variants: [], usageLimit: null, usageLimitPerCustomer: null, startsAt: null, endsAt: null })
    expect(wrapper.find('[data-tab="info"]').exists()).toBe(false)
  })

  it('takes a percentage as a whole number and a fixed amount in major units, saved in minor units', async () => {
    showItem(coupon())
    const wrapper = mount(Coupon, { global })
    await flushPromises()

    const percent = modelOf(wrapper, 'Percentage off')
    expect(percent.field).toBe('value')
    expect(percent.model.value).toBe('15')
    percent.model.value = '20'
    expect(adminItem.localResourceData.value?.value).toBe(20)

    adminItem.localResourceData.value!.type = 'fixed'
    adminItem.localResourceData.value!.value = 500
    await flushPromises()
    const amountInput = wrapper.findAllComponents({ name: 'CwaUiInput' }).find(input => input.props('label') === 'Amount off')!
    expect([amountInput.props('prefix'), amountInput.props('info')]).toEqual(['£', undefined])
    const amount = modelOf(wrapper, 'Amount off')
    expect(amount.field).toBe('value')
    expect(amount.model.value).toBe('5.00')
    amount.model.value = '7.5'
    expect(adminItem.localResourceData.value?.value).toBe(750)
    expect(amount.model.value).toBe('7.5')

    const minimumInput = wrapper.findAllComponents({ name: 'CwaUiInput' }).find(input => input.props('label') === 'Minimum subtotal')!
    expect([minimumInput.props('prefix'), minimumInput.props('info')]).toEqual(['£', 'Empty for no minimum.'])
    const minimum = modelOf(wrapper, 'Minimum subtotal')
    expect(minimum.field).toBe('minimumSubtotal')
    expect(minimum.model.value).toBe('20.00')
    minimum.model.value = ''
    expect(adminItem.localResourceData.value?.minimumSubtotal).toBe(0)
  })

  it('leaves a usage limit empty for no limit', async () => {
    showItem(coupon())
    const wrapper = mount(Coupon, { global })
    await flushPromises()

    const limit = modelOf(wrapper, 'Uses in total')
    expect(limit.field).toBe('usageLimit')
    expect(limit.model.value).toBe('100')
    limit.model.value = ''
    expect(adminItem.localResourceData.value?.usageLimit).toBeNull()
    const perCustomer = modelOf(wrapper, 'Uses per customer')
    perCustomer.model.value = '3'
    expect(adminItem.localResourceData.value?.usageLimitPerCustomer).toBe(3)
  })

  it('refuses to save an amount or limit it cannot read', async () => {
    showItem(coupon({ type: 'fixed', value: 500 }))
    mount(Coupon, { global })
    await flushPromises()

    const validate = adminItem.ops!.validate!
    expect(validate({ ...coupon({ type: 'fixed', value: 500 }) })).toBeUndefined()
    expect(validate({ ...coupon(), value: Number.NaN, minimumSubtotal: Number.NaN, usageLimit: Number.NaN, usageLimitPerCustomer: Number.NaN })).toEqual({
      value: 'Enter a whole number, such as 15.',
      minimumSubtotal: 'Enter an amount, such as 20.00.',
      usageLimit: 'Enter a whole number, or leave it empty for no limit.',
      usageLimitPerCustomer: 'Enter a whole number, or leave it empty for no limit.',
    })
    expect(validate({ ...coupon({ type: 'fixed' }), value: Number.NaN })).toEqual({ value: 'Enter an amount, such as 5.00.' })
  })

  it('limits the coupon to chosen variants, each named by its product, format and SKU', async () => {
    showItem(coupon())
    const wrapper = mount(Coupon, { global })
    await flushPromises()

    const variants = wrapper.findAllComponents({ name: 'CwaUiMultiSelect' }).find(select => select.props('field') === 'variants')!
    expect(variants.props('options')).toEqual([
      { label: 'The Beekeeping Handbook, EPUB (BEE-EPUB)', value: '/_api/product_variants/v2' },
      { label: 'The Beekeeping Handbook, PDF (BEE-PDF)', value: '/_api/product_variants/v1' },
    ])
    expect(cwa.fetch.mock.calls.filter(([request]) => request.path === '/_api/page_data/book_page_datas/p1')).toHaveLength(1)
  })

  it('lets the start and end be cleared', async () => {
    showItem(coupon())
    const wrapper = mount(Coupon, { global })
    await flushPromises()

    const dates = wrapper.findAllComponents({ name: 'CwaUiDatePicker' })
    expect(dates.map(date => [date.props('field'), date.props('clearable')])).toEqual([['startsAt', true], ['endsAt', true]])
    expect(wrapper.findAll('button').filter(node => node.text().startsWith('Clear'))).toEqual([])
  })

  it('saves from the dialog', async () => {
    showItem(coupon())
    const wrapper = mount(Coupon, { global })
    await flushPromises()

    await wrapper.get('[data-dialog-save]').trigger('click')

    expect(adminItem.saveResource).toHaveBeenCalled()
  })

  it('deletes a coupon after a confirm naming its code', async () => {
    showItem(coupon())
    const wrapper = mount(Coupon, { global })
    await flushPromises()

    await button(wrapper, 'Delete coupon')!.trigger('click')
    await flushPromises()

    expect(confirm).toHaveBeenCalledWith(expect.objectContaining({ title: 'Delete “SUMMER15”?', go: 'Delete coupon', tone: 'danger' }))
    expect(adminItem.deleteResource).toHaveBeenCalledWith(undefined, undefined, true)
  })

  it('keeps the coupon when the confirm is cancelled', async () => {
    confirm.mockResolvedValue(false)
    showItem(coupon())
    const wrapper = mount(Coupon, { global })
    await flushPromises()

    await button(wrapper, 'Delete coupon')!.trigger('click')
    await flushPromises()

    expect(adminItem.deleteResource).not.toHaveBeenCalled()
  })
})
