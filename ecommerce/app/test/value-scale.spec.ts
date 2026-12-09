import { describe, expect, it } from 'vitest'
import { valueScale } from '../src/runtime/charts/value-scale'

describe('the value axis of a chart', () => {
  it('shows a single zero line when every value is zero', () => {
    expect(valueScale([{ label: '1 Jun', net: 0 }, { label: '2 Jun', net: 0 }], { bars: [], lines: ['net'] })).toEqual({ ticks: [0], domain: [0, 1] })
  })

  it('shows a single zero line with no points', () => {
    expect(valueScale([], { bars: [], lines: ['net'] })).toEqual({ ticks: [0], domain: [0, 1] })
  })

  it('steps by whole minor units, never fractions of one', () => {
    expect(valueScale([{ label: '1 Jun', net: 0 }, { label: '2 Jun', net: 3 }], { bars: [], lines: ['net'] })).toEqual({ ticks: [0, 1, 2, 3], domain: [0, 3] })
    expect(valueScale([{ label: '1 Jun', net: 1 }], { bars: [], lines: ['net'] })).toEqual({ ticks: [0, 1], domain: [0, 1] })
  })

  it('steps by a round amount that spans the values, zero included', () => {
    expect(valueScale([{ label: '1 Jun', net: 1299, refunds: 0 }, { label: '2 Jun', net: -799, refunds: -799 }], { bars: ['refunds'], lines: ['net'] })).toEqual({ ticks: [-1000, 0, 1000, 2000], domain: [-1000, 2000] })
    expect(valueScale([{ label: '1 Jun', net: 4999 }, { label: '2 Jun', net: 12001 }], { bars: [], lines: ['net'] })).toEqual({ ticks: [0, 5000, 10000, 15000], domain: [0, 15000] })
  })

  it('spans stacked bars by their totals', () => {
    expect(valueScale([{ label: 'Jan', own: 600, bundle: 500 }, { label: 'Feb', own: -200, bundle: -150 }], { bars: ['own', 'bundle'], lines: [] })).toEqual({ ticks: [-500, 0, 500, 1000, 1500], domain: [-500, 1500] })
  })

  it('reads anything but a number as zero', () => {
    expect(valueScale([{ label: '1 Jun', net: null }, { label: '2 Jun', net: 'a lot' }], { bars: [], lines: ['net'] })).toEqual({ ticks: [0], domain: [0, 1] })
  })
})
