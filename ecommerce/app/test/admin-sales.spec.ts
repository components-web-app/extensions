import { flushPromises, mount } from '@vue/test-utils'
import { defineComponent, h, nextTick } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Sales from '../src/runtime/admin/sales.vue'
import { cwa, resetNuxt, route, runtimeConfig } from './stubs/imports'
import { adminStubs } from './stubs/cwa-admin'

const ClientOnly = defineComponent({
  name: 'ClientOnly',
  setup() {
    return () => h('div', { 'data-stub': 'client-only' })
  },
})

const global = { stubs: { ...adminStubs, ClientOnly } }

function row(extra: Record<string, unknown> = {}) {
  return {
    kind: 'sale',
    sku: 'BEE-PDF',
    title: 'The Beekeeping Handbook',
    format: 'PDF',
    bundleSku: null,
    bundleTitle: null,
    currency: 'GBP',
    units: 1,
    gross: 1299,
    discount: 130,
    net: 1169,
    ...extra,
  }
}

const totals = { netRevenue: 5097, orders: 3, units: 3, refunds: 799, refundCount: 1, averageOrderValue: 1965 }

function summary(extra: Record<string, unknown> = {}) {
  return {
    from: '2026-06-01',
    to: '2026-06-30',
    interval: 'day',
    currency: 'GBP',
    totals,
    previous: { from: '2026-05-01', to: '2026-05-31', totals: { netRevenue: 4550, orders: 4, units: 3, refunds: 0, refundCount: 0, averageOrderValue: 1138 } },
    series: [
      { period: '2026-06-01', netRevenue: 1299, refunds: 0 },
      { period: '2026-06-02', netRevenue: -799, refunds: 799 },
    ],
    ...extra,
  }
}

function serve(rows: Record<string, unknown>[], data: Record<string, unknown> = summary()) {
  cwa.fetch.mockImplementation(({ path }: { path: string }) => ({
    response: Promise.resolve({ _data: path.startsWith('/reports/sales/summary') ? data : { member: rows } }),
  }))
}

function paths() {
  return cwa.fetch.mock.calls.map(([request]) => request.path)
}

function lastPaths() {
  return paths().slice(-2).sort()
}

function button(wrapper: ReturnType<typeof mount>, label: string) {
  return wrapper.findAll('button').find(node => node.text() === label || node.attributes('aria-label') === label)
}

function field(wrapper: ReturnType<typeof mount>, name: string, label: string) {
  return wrapper.findAllComponents({ name }).find(node => node.props('label') === label)!
}

function cells(wrapper: ReturnType<typeof mount>) {
  return wrapper.findAll('tbody tr').map(tr => tr.findAll('td').map(td => td.text()))
}

function stats(wrapper: ReturnType<typeof mount>) {
  return tiles(wrapper).map(tile => [tile.props('label'), tile.props('value'), tile.props('change') ? `${tile.props('change').direction} ${tile.props('change').text}` : ''])
}

function tiles(wrapper: ReturnType<typeof mount>) {
  return wrapper.findAllComponents({ name: 'CwaUiStat' })
}

function picker(wrapper: ReturnType<typeof mount>) {
  return field(wrapper, 'CwaUiPeriodPicker', 'Period')
}

async function pick(wrapper: ReturnType<typeof mount>, unit: string, from: string, to: string) {
  picker(wrapper).vm.$emit('update:modelValue', { unit, from, to })
  await flushPromises()
}

function bars(wrapper: ReturnType<typeof mount>, chart: string) {
  return wrapper.get(`[data-chart="${chart}"]`).findAll('[data-bar]').map(bar => ({
    label: bar.get('[data-bar-label]').text(),
    value: bar.get('[data-bar-value]').text(),
    segments: bar.findAll('[data-segment]').map(segment => [segment.attributes('data-series'), segment.attributes('data-shade'), (segment.element as HTMLElement).style.width]),
  }))
}

function revenueChart(wrapper: ReturnType<typeof mount>) {
  return wrapper.findAllComponents({ name: 'EcommerceChart' }).find(node => node.props('label') === 'Net revenue')!
}

function salesTable(wrapper: ReturnType<typeof mount>) {
  return wrapper.getComponent({ name: 'CwaUiDataTable' })
}

function summaryRows(wrapper: ReturnType<typeof mount>) {
  return wrapper.findAll('tfoot tr').map(tr => tr.findAll('td').map(td => td.text()))
}

describe('the sales admin page', () => {
  beforeEach(() => {
    resetNuxt()
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date('2026-07-15T12:00:00Z'))
  })

  afterEach(() => vi.useRealTimers())

  it('shows last month, compared to the month before, by default', async () => {
    serve([])
    const wrapper = mount(Sales, { global })
    await flushPromises()

    expect(picker(wrapper).props('modelValue')).toEqual({ unit: 'month', from: '2026-06-01', to: '2026-06-30' })
    expect(field(wrapper, 'CwaUiToggle', 'Compare to previous period').props('modelValue')).toBe(true)
    expect(lastPaths()).toEqual(['/reports/sales/summary?month=2026-06&compare=previous', '/reports/sales?month=2026-06'])
    expect(cwa.fetch).toHaveBeenCalledWith({ path: '/reports/sales?month=2026-06', noQuery: true })
  })

  it.each([
    ['a day', { period: 'day', from: '2026-06-03' }, { unit: 'day', from: '2026-06-03', to: '2026-06-03' }, 'from=2026-06-03&to=2026-06-03'],
    ['a week', { period: 'week', from: '2026-06-01' }, { unit: 'week', from: '2026-06-01', to: '2026-06-07' }, 'from=2026-06-01&to=2026-06-07'],
    ['a month', { month: '2026-03' }, { unit: 'month', from: '2026-03-01', to: '2026-03-31' }, 'month=2026-03'],
    ['a quarter', { period: 'quarter', quarter: '2026-Q1' }, { unit: 'quarter', from: '2026-01-01', to: '2026-03-31' }, 'from=2026-01-01&to=2026-03-31'],
    ['a year', { period: 'year', year: '2025' }, { unit: 'year', from: '2025-01-01', to: '2025-12-31' }, 'from=2025-01-01&to=2025-12-31'],
    ['any days', { period: 'custom', from: '2026-03-01', to: '2026-03-16' }, { unit: 'custom', from: '2026-03-01', to: '2026-03-16' }, 'from=2026-03-01&to=2026-03-16'],
  ])('keeps %s in the address bar', async (_name, query, period, report) => {
    route.query = query as Record<string, string>
    serve([])
    const opened = mount(Sales, { global })
    await flushPromises()

    expect(picker(opened).props('modelValue')).toEqual(period)
    expect(lastPaths()).toEqual([`/reports/sales/summary?${report}&compare=previous`, `/reports/sales?${report}`])
    opened.unmount()

    route.query = { compare: 'off' }
    const picked = mount(Sales, { global })
    await pick(picked, period.unit, period.from, period.to)
    expect(route.query).toEqual({ compare: 'off', ...query })
  })

  it.each([
    [{ month: '2026-13' }],
    [{ period: 'day', from: '2026-02-31' }],
    [{ period: 'quarter', quarter: '2026-Q5' }],
    [{ period: 'year', year: '0000' }],
    [{ period: 'custom', from: '2026-03-16', to: '2026-03-01' }],
  ])('shows last month for an address it cannot read: %o', async (query) => {
    route.query = query as Record<string, string>
    serve([])
    const wrapper = mount(Sales, { global })
    await flushPromises()

    expect(picker(wrapper).props('modelValue')).toEqual({ unit: 'month', from: '2026-06-01', to: '2026-06-30' })
  })

  it('shows each total with its change on the previous period', async () => {
    serve([])
    const wrapper = mount(Sales, { global })
    await flushPromises()

    expect(stats(wrapper)).toEqual([
      ['Net revenue', '£50.97', 'up 12%'],
      ['Orders', '3', 'down 25%'],
      ['Units sold', '3', 'flat 0%'],
      ['Refunds', '£7.99', ''],
      ['Avg order', '£19.65', 'up 73%'],
    ])
    expect(tiles(wrapper).map(tile => tile.props('caption'))).toEqual(['on May 2026', 'on May 2026', 'on May 2026', undefined, 'on May 2026'])
    expect(tiles(wrapper).map(tile => tile.props('change')?.tone)).toEqual(['good', 'bad', 'neutral', undefined, 'good'])
  })

  it('counts more refunds as bad and fewer as good', async () => {
    const before = (refunds: number) => summary({ previous: { from: '2026-05-01', to: '2026-05-31', totals: { ...totals, refunds } } })
    serve([], before(400))
    const more = mount(Sales, { global })
    await flushPromises()
    serve([], before(1600))
    const fewer = mount(Sales, { global })
    await flushPromises()

    expect(tiles(more)[3]!.props('change')).toEqual({ text: '100%', direction: 'up', tone: 'bad' })
    expect(tiles(fewer)[3]!.props('change')).toEqual({ text: '50%', direction: 'down', tone: 'good' })
  })

  it('draws the revenue trend in its tile', async () => {
    serve([])
    const wrapper = mount(Sales, { global })
    await flushPromises()

    expect(tiles(wrapper).map(tile => tile.find('svg path').exists())).toEqual([true, false, false, false, false])
  })

  it('shows the figures as loading until they arrive', async () => {
    serve([])
    const wrapper = mount(Sales, { global })

    expect(tiles(wrapper).every(tile => tile.props('loading'))).toBe(true)
    await flushPromises()
    expect(tiles(wrapper).some(tile => tile.props('loading'))).toBe(false)

    picker(wrapper).vm.$emit('update:modelValue', { unit: 'year', from: '2026-01-01', to: '2026-12-31' })
    await nextTick()
    expect(tiles(wrapper).map(tile => [tile.props('loading'), tile.props('caption')])).toEqual(Array(5).fill([true, undefined]))
  })

  it('shows the postage taken, less postage refunded, when the shop charged any', async () => {
    serve([], summary({ totals: { ...totals, postage: 700 }, previous: { from: '2026-05-01', to: '2026-05-31', totals: { netRevenue: 4550, orders: 4, units: 3, refunds: 0, refundCount: 0, averageOrderValue: 1138, postage: 350 } } }))
    const wrapper = mount(Sales, { global })
    await flushPromises()

    expect(stats(wrapper).map(stat => stat[0])).toEqual(['Net revenue', 'Orders', 'Units sold', 'Refunds', 'Postage', 'Avg order'])
    expect(stats(wrapper)[4]).toEqual(['Postage', '£7.00', 'up 100%'])
  })

  it('leaves out the changes when not comparing', async () => {
    serve([], summary({ previous: null }))
    const wrapper = mount(Sales, { global })
    await flushPromises()

    field(wrapper, 'CwaUiToggle', 'Compare to previous period').vm.$emit('update:modelValue', false)
    await flushPromises()

    expect(route.query).toEqual({ compare: 'off' })
    expect(lastPaths()).toEqual(['/reports/sales/summary?month=2026-06', '/reports/sales?month=2026-06'])
    expect(stats(wrapper).map(stat => stat[2])).toEqual(['', '', '', '', ''])
  })

  it('charts net revenue over the period with refunds below it', async () => {
    serve([])
    const wrapper = mount(Sales, { global })
    await flushPromises()

    const chart = wrapper.findAllComponents({ name: 'EcommerceChart' }).find(node => node.props('label') === 'Net revenue')!
    expect(chart.props('type')).toBe('line')
    expect(chart.props('data')).toEqual([
      { label: '1 Jun', netRevenue: 1299, refunds: 0 },
      { label: '2 Jun', netRevenue: -799, refunds: -799 },
    ])
    expect(chart.props('series')).toEqual([
      { key: 'netRevenue', label: 'Net revenue' },
      { key: 'refunds', label: 'Refunds', muted: true },
    ])
    expect((chart.props('format') as (value: number) => string)(-799)).toBe('-£7.99')
  })

  it('draws the previous period as a dotted line, its first day on this period\'s first, named after the period', async () => {
    serve([], summary({
      previous: { from: '2026-05-01', to: '2026-05-31', totals, series: [{ period: '2026-05-01', netRevenue: 500, refunds: 0 }, { period: '2026-05-02', netRevenue: 700, refunds: 100 }, { period: '2026-05-03', netRevenue: 900, refunds: 0 }] },
    }))
    const wrapper = mount(Sales, { global })
    await flushPromises()

    expect(revenueChart(wrapper).props('series')).toEqual([
      { key: 'netRevenue', label: 'Net revenue' },
      { key: 'previous', label: 'May 2026', dotted: true },
      { key: 'refunds', label: 'Refunds', muted: true },
    ])
    expect(revenueChart(wrapper).props('data')).toEqual([
      { label: '1 Jun', netRevenue: 1299, refunds: 0, previous: 500 },
      { label: '2 Jun', netRevenue: -799, refunds: -799, previous: 700 },
    ])
  })

  it('ends the dotted line early when the previous period was shorter', async () => {
    serve([], summary({ previous: { from: '2026-05-01', to: '2026-05-31', totals, series: [{ period: '2026-05-01', netRevenue: 500, refunds: 0 }] } }))
    const wrapper = mount(Sales, { global })
    await flushPromises()

    expect((revenueChart(wrapper).props('data') as Record<string, unknown>[]).map(point => point.previous)).toEqual([500, undefined])
  })

  it('removes the dotted line and its name as soon as comparing is turned off', async () => {
    serve([], summary({ previous: { from: '2026-05-01', to: '2026-05-31', totals, series: [{ period: '2026-05-01', netRevenue: 500, refunds: 0 }] } }))
    const wrapper = mount(Sales, { global })
    await flushPromises()

    field(wrapper, 'CwaUiToggle', 'Compare to previous period').vm.$emit('update:modelValue', false)
    await nextTick()

    expect((revenueChart(wrapper).props('series') as { key: string }[]).map(item => item.key)).toEqual(['netRevenue', 'refunds'])
    expect((revenueChart(wrapper).props('data') as Record<string, unknown>[])[0]).not.toHaveProperty('previous')
  })

  it('keeps the dotted line\'s name while another period loads', async () => {
    serve([], summary({ previous: { from: '2026-05-01', to: '2026-05-31', totals, series: [{ period: '2026-05-01', netRevenue: 500, refunds: 0 }] } }))
    const wrapper = mount(Sales, { global })
    await flushPromises()

    picker(wrapper).vm.$emit('update:modelValue', { unit: 'year', from: '2026-01-01', to: '2026-12-31' })
    await nextTick()

    expect((revenueChart(wrapper).props('series') as { label: string }[])[1]!.label).toBe('May 2026')
  })

  it('leaves out the revenue chart for a single day, which has no line to draw', async () => {
    route.query = { period: 'day', from: '2026-06-01' }
    serve([], summary({ series: [{ period: '2026-06-01', netRevenue: 1299, refunds: 0 }] }))
    const wrapper = mount(Sales, { global })
    await flushPromises()

    expect(wrapper.findAll('[data-section]').map(section => section.attributes('data-section'))).toEqual(['By product', 'By format', 'Sales by product and format'])
    expect(stats(wrapper)[0]![1]).toBe('£50.97')
  })

  it('labels a monthly series by month', async () => {
    route.query = { period: 'year', year: '2026' }
    serve([], summary({ interval: 'month', series: [{ period: '2026-01', netRevenue: 100, refunds: 0 }] }))
    const wrapper = mount(Sales, { global })
    await flushPromises()

    const chart = wrapper.findAllComponents({ name: 'EcommerceChart' }).find(node => node.props('label') === 'Net revenue')!
    expect(chart.props('data')).toEqual([{ label: 'Jan 2026', netRevenue: 100, refunds: 0 }])
  })

  it('ranks the products by net, with their bundle sales as a lighter part of each bar, and shows each format\'s share', async () => {
    serve([
      row(),
      row({ bundleSku: 'BUNDLE-PDF', bundleTitle: 'The Ultimate Beekeeping Bundle', discount: 101, net: 1198 }),
      row({ sku: 'ABC-EPUB', title: 'ABC', format: 'EPUB', gross: 2499, discount: 0, net: 2499 }),
      row({ sku: 'ABC-PDF', title: 'ABC', bundleSku: 'BUNDLE-PDF', bundleTitle: 'The Ultimate Beekeeping Bundle', gross: 2499, discount: 195, net: 2304 }),
      row({ sku: 'CBC-PDF', title: 'CBC', bundleSku: 'BUNDLE-PDF', bundleTitle: 'The Ultimate Beekeeping Bundle', gross: 499, discount: 39, net: 460 }),
    ])
    const wrapper = mount(Sales, { global })
    await flushPromises()

    expect(bars(wrapper, 'By product')).toEqual([
      { label: 'ABC', value: '£48.03', segments: [['own', 'full', '52.03%'], ['bundle', 'light', '47.97%']] },
      { label: 'The Beekeeping Handbook', value: '£23.67', segments: [['own', 'full', '24.34%'], ['bundle', 'light', '24.94%']] },
      { label: 'CBC', value: '£4.60', segments: [['bundle', 'light', '9.58%']] },
    ])
    expect(wrapper.get('[data-chart="By product"] [data-chart-key]').text()).toContain('In a bundle')
    expect(bars(wrapper, 'By format')).toEqual([
      { label: 'PDF', value: '£51.31 · 67%', segments: [['net', 'full', '100.00%']] },
      { label: 'EPUB', value: '£24.99 · 33%', segments: [['net', 'full', '48.70%']] },
    ])
  })

  it('counts refunds against their product and format', async () => {
    serve([row({ net: 1299, discount: 0 }), row({ kind: 'refund', units: -1, gross: -1299, discount: 0, net: -1299 }), row({ sku: 'ABC-PDF', title: 'ABC', net: 500 })])
    const wrapper = mount(Sales, { global })
    await flushPromises()

    expect(bars(wrapper, 'By product').map(bar => [bar.label, bar.value])).toEqual([['ABC', '£5.00'], ['The Beekeeping Handbook', '£0.00']])
  })

  it('shows a row per product and format, its bundle sales and refunds included, by net', async () => {
    serve([
      row({ sku: 'ABC-PDF', title: 'ABC', units: 2, gross: 1000, discount: 0, net: 1000 }),
      row(),
      row({ bundleSku: 'BUNDLE-PDF', bundleTitle: 'The Ultimate Beekeeping Bundle', gross: 1299, discount: 101, net: 1198 }),
      row({ kind: 'refund', units: -1, gross: -1299, discount: -130, net: -1169 }),
      row({ sku: 'BEE-EPUB', format: 'EPUB', units: 3, gross: 3897, discount: 0, net: 3897 }),
    ])
    const wrapper = mount(Sales, { global })
    await flushPromises()

    expect(button(wrapper, 'Show details')).toBeUndefined()
    expect(salesTable(wrapper).props('label')).toBe('Sales by product and format')
    expect(wrapper.findAll('thead th').map(th => th.text())).toEqual(['Product', 'Format', 'Units', 'Gross', 'Discount', 'Refunds', 'Net'])
    expect(cells(wrapper)).toEqual([
      ['The Beekeeping Handbook', 'EPUB', '3', '£38.97', '—', '—', '£38.97'],
      ['The Beekeeping Handbook', 'PDF', '1', '£25.98', '£2.31', '£11.69', '£11.98'],
      ['ABC', 'PDF', '2', '£10.00', '—', '—', '£10.00'],
    ])
  })

  it('adds the rows up to the net revenue, with postage when there is any', async () => {
    const sold = [row(), row({ kind: 'refund', units: -1, gross: -1299, discount: -130, net: -1169 }), row({ sku: 'ABC-PDF', title: 'ABC', units: 2, gross: 1000, discount: 0, net: 1000 })]
    serve(sold, summary({ totals: { ...totals, netRevenue: 1350, postage: 350 } }))
    const posted = mount(Sales, { global })
    await flushPromises()

    expect(summaryRows(posted)).toEqual([
      ['Products', '', '2', '£22.99', '£1.30', '£11.69', '£10.00'],
      ['Postage', '', '', '', '', '', '£3.50'],
      ['Net revenue', '', '', '', '', '', '£13.50'],
    ])
    expect(stats(posted)[0]![1]).toBe('£13.50')

    serve(sold, summary({ totals: { ...totals, netRevenue: 1000, postage: 0 } }))
    const downloads = mount(Sales, { global })
    await flushPromises()
    expect(summaryRows(downloads)).toEqual([['Net revenue', '', '2', '£22.99', '£1.30', '£11.69', '£10.00']])
  })

  it('keeps sales in another currency on their own rows, out of the totals', async () => {
    serve([row({ net: 1000, gross: 1000, discount: 0 }), row({ net: 2000, gross: 2000, discount: 0, currency: 'EUR' })], summary({ totals: { ...totals, netRevenue: 1000 } }))
    const wrapper = mount(Sales, { global })
    await flushPromises()

    expect(cells(wrapper).map(cell => cell.at(-1))).toEqual(['£10.00', '€20.00'])
    expect(summaryRows(wrapper).map(cell => cell.at(-1))).toEqual(['£10.00'])
  })

  it('shows two lines a row on a phone: the product and its net, then the format and units', async () => {
    serve([row({ units: 3 }), row({ sku: 'ABC-PDF', title: 'ABC', units: 1, net: 500 })], summary({ totals: { ...totals, netRevenue: 2019, postage: 350 } }))
    const wrapper = mount(Sales, { global })
    await flushPromises()

    const list = wrapper.get('[data-sales-list]')
    expect(list.findAll('li').map(item => item.findAll('span').map(node => node.text()))).toEqual([
      ['The Beekeeping Handbook', '£11.69', 'PDF · 3 units'],
      ['ABC', '£5.00', 'PDF · 1 unit'],
    ])
    expect(wrapper.get('[data-sales-totals]').findAll('dt, dd').map(node => node.text())).toEqual(['Products', '£16.69', 'Postage', '£3.50', 'Net revenue', '£20.19'])
  })

  it('names the products as the site does', async () => {
    const ecommerce = runtimeConfig.public.ecommerce as Record<string, unknown>
    ecommerce.productLabel = { singular: 'cheese', plural: 'cheeses' }
    try {
      serve([row()])
      const wrapper = mount(Sales, { global })
      await flushPromises()

      expect(wrapper.findAll('[data-section]').map(section => section.attributes('data-section'))).toEqual(['Net revenue', 'By cheese', 'By format', 'Sales by cheese and format'])
      expect(bars(wrapper, 'By cheese').map(bar => bar.label)).toEqual(['The Beekeeping Handbook'])
      expect(wrapper.findAll('thead th').map(th => th.text())[0]).toBe('Cheese')
    }
    finally {
      delete ecommerce.productLabel
    }
  })

  it('says when a period has no sales', async () => {
    serve([], summary({ totals: { netRevenue: 0, orders: 0, units: 0, refunds: 0, refundCount: 0, averageOrderValue: null }, previous: null, series: [] }))
    const wrapper = mount(Sales, { global })
    await flushPromises()

    expect(wrapper.get('[data-chart="By product"]').text()).toContain('No sales in June 2026')
    expect(stats(wrapper)[4]).toEqual(['Avg order', '—', ''])
    expect(cells(wrapper)).toEqual([['No sales in June 2026']])
  })

  it('offers a retry when the sales fail to load', async () => {
    cwa.fetch.mockImplementation(() => ({ response: Promise.reject(new Error('HTTP 500')) }))
    const wrapper = mount(Sales, { global })
    await flushPromises()

    expect(wrapper.get('[data-stub="alert"]').text()).toContain('The sales couldn\'t be loaded.')
    serve([row()])
    await button(wrapper, 'Retry')!.trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-stub="alert"]').exists()).toBe(false)
    expect(stats(wrapper)[0]).toEqual(['Net revenue', '£50.97', 'up 12%'])
    expect(cells(wrapper)).toHaveLength(1)
  })

  it('downloads the period as CSV', async () => {
    serve([row()])
    cwa.cwaFetch.fetch.mockResolvedValue('kind,sku\nsale,BEE-PDF\n')
    const createObjectURL = vi.fn((_blob: Blob) => 'blob:sales')
    const revokeObjectURL = vi.fn()
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL, revokeObjectURL }))
    const downloads: string[][] = []
    const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
      downloads.push([this.href, this.download])
    })
    const wrapper = mount(Sales, { global })
    await flushPromises()

    await button(wrapper, 'Download CSV')!.trigger('click')
    await flushPromises()

    expect(cwa.cwaFetch.fetch).toHaveBeenCalledWith('/reports/sales?month=2026-06', { headers: { accept: 'text/csv' }, responseType: 'text' })
    expect(downloads).toEqual([['blob:sales', 'sales-2026-06.csv']])
    const blob = createObjectURL.mock.calls[0]![0]
    expect(blob.type).toBe('text/csv')
    expect(await blob.text()).toBe('kind,sku\nsale,BEE-PDF\n')
    expect(revokeObjectURL).toHaveBeenCalledWith('blob:sales')

    await pick(wrapper, 'quarter', '2026-04-01', '2026-06-30')
    await button(wrapper, 'Download CSV')!.trigger('click')
    await flushPromises()

    expect(cwa.cwaFetch.fetch).toHaveBeenLastCalledWith('/reports/sales?from=2026-04-01&to=2026-06-30', { headers: { accept: 'text/csv' }, responseType: 'text' })
    expect(downloads[1]).toEqual(['blob:sales', 'sales-2026-Q2.csv'])

    await pick(wrapper, 'day', '2026-06-03', '2026-06-03')
    await button(wrapper, 'Download CSV')!.trigger('click')
    await pick(wrapper, 'week', '2026-06-01', '2026-06-07')
    await button(wrapper, 'Download CSV')!.trigger('click')
    await flushPromises()
    expect(downloads.slice(2).map(([, name]) => name)).toEqual(['sales-2026-06-03.csv', 'sales-2026-06-01-to-2026-06-07.csv'])
    click.mockRestore()
    vi.unstubAllGlobals()
  })

  it('says when the CSV could not be downloaded', async () => {
    serve([row()])
    cwa.cwaFetch.fetch.mockRejectedValue(new Error('HTTP 500'))
    const wrapper = mount(Sales, { global })
    await flushPromises()

    await button(wrapper, 'Download CSV')!.trigger('click')
    await flushPromises()

    expect(wrapper.get('[data-stub="alert"]').text()).toContain('The CSV couldn\'t be downloaded.')
  })
})
