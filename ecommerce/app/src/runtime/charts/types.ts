export type ChartType = 'line' | 'bar' | 'hbar'

export type ChartPoint = { label: string } & Record<string, unknown>

export interface ChartSeries {
  key: string
  label: string
  muted?: boolean
  dotted?: boolean
}
