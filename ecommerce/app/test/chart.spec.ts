import { mount } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { describe, expect, it, vi } from 'vitest'
import Chart from '../src/runtime/components/Chart.vue'
import ChartCanvas from '../src/runtime/charts/ChartCanvas.vue'

vi.mock('@unovis/vue', () => {
  const part = (name: string) => defineComponent({
    name,
    inheritAttrs: false,
    setup(_props, { slots, attrs }) {
      return () => h('div', { 'data-part': name, ...Object.fromEntries(Object.entries(attrs).filter(([, value]) => typeof value === 'string')) }, slots.default?.())
    },
  })
  return Object.fromEntries(['VisAxis', 'VisCrosshair', 'VisLine', 'VisStackedBar', 'VisTooltip', 'VisXYContainer'].map(name => [name, part(name)]))
})

const series = [
  { key: 'net', label: 'Net revenue' },
  { key: 'previous', label: 'May 2026', dotted: true },
  { key: 'refunds', label: 'Refunds', muted: true },
]
const data = [{ label: '1 Jun', net: 1299, previous: 500, refunds: 0 }, { label: '2 Jun', net: 799, refunds: -100 }]

function attrs(wrapper: ReturnType<typeof mount>, name: string) {
  return wrapper.getComponent({ name }).vm.$attrs as Record<string, unknown>
}

type Accessor = (point: unknown, index: number) => unknown

describe('a chart with a dotted series', () => {
  const canvas = () => mount(ChartCanvas, { props: { type: 'line', label: 'Net revenue', data, series, colors: ['accent', 'faded', 'muted'], format: (value: number) => `£${value}`, height: 220 } })

  it('draws it dotted, under the solid line, and stops where it has no value', () => {
    const line = attrs(canvas(), 'VisLine')
    const dashes = (line['line-dash-array'] ?? line.lineDashArray) as Accessor

    expect((line.y as Accessor[]).map(y => data.map((point, index) => y(point, index)))).toEqual([[500, undefined], [1299, 799]])
    expect([0, 1].map(index => (line.color as Accessor)(data, index))).toEqual(['faded', 'accent'])
    expect(dashes(data, 0)).toEqual([expect.any(Number), expect.any(Number)])
    expect(dashes(data, 1)).toBeUndefined()
  })

  it('shows both periods\' figures for the day pointed at', () => {
    const tooltip = attrs(canvas(), 'VisCrosshair').template as (point: unknown) => string
    const text = (point: unknown) => tooltip(point).replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim()

    expect(text(data[0])).toBe('1 Jun Net revenue: £1299 May 2026: £500 Refunds: £0')
    expect(text(data[1])).toBe('2 Jun Net revenue: £799 May 2026: — Refunds: £-100')
  })

  it('marks it dotted in the key, and keeps the other shades', () => {
    const wrapper = mount(Chart, { props: { type: 'line', label: 'Net revenue', data, series }, global: { stubs: { ClientOnly: true } } })

    expect(wrapper.findAll('[data-chart-key] [data-shade]').map(node => node.attributes('data-shade'))).toEqual(['full', 'dotted', 'muted'])
  })
})
