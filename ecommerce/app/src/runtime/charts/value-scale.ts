import type { ChartPoint } from './types'

const TICKS = 4

function number(value: unknown) {
  return typeof value === 'number' && Number.isFinite(value) ? value : 0
}

function roundStep(raw: number) {
  if (raw <= 1) {
    return 1
  }
  const magnitude = 10 ** Math.floor(Math.log10(raw))
  const residual = raw / magnitude
  return (residual <= 1 ? 1 : residual <= 2 ? 2 : residual <= 5 ? 5 : 10) * magnitude
}

export function valueScale(data: ChartPoint[], { bars, lines }: { bars: string[], lines: string[] }): { ticks: number[], domain: [number, number] } {
  const values = data.flatMap((point) => {
    const stacked = bars.map(key => number(point[key]))
    return [
      stacked.filter(value => value > 0).reduce((sum, value) => sum + value, 0),
      stacked.filter(value => value < 0).reduce((sum, value) => sum + value, 0),
      ...lines.map(key => number(point[key])),
    ]
  })
  const min = Math.min(0, ...values)
  const max = Math.max(0, ...values)
  if (min === max) {
    return { ticks: [0], domain: [0, 1] }
  }
  const step = roundStep((max - min) / TICKS)
  const from = Math.floor(min / step)
  const to = Math.ceil(max / step)
  return { ticks: Array.from({ length: to - from + 1 }, (_, index) => (from + index) * step), domain: [from * step, to * step] }
}
