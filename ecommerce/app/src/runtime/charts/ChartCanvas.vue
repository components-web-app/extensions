<template>
  <VisXYContainer
    :data="data"
    :height="height"
    :y-domain="scale.domain"
    :margin="{ top: 8, right: 8, bottom: 0, left: 0 }"
    :aria-label="label"
  >
    <VisStackedBar
      v-if="bars.length"
      :x="x"
      :y="bars.map(item => item.y)"
      :color="(_point: ChartPoint, index: number) => bars[index]?.color"
      :rounded-corners="2"
      :bar-padding="0.3"
    />
    <VisLine
      v-if="lines.length"
      :x="x"
      :y="lines.map(item => item.y)"
      :color="(_points: ChartPoint[], index: number) => lines[index]?.color"
      :line-dash-array="(_points: ChartPoint[], index: number) => lines[index]?.dotted ? DOTS : undefined"
      :line-width="2"
    />
    <VisAxis
      type="x"
      :tick-values="ticks"
      :tick-format="(index: number) => data[index]?.label ?? ''"
      :grid-line="false"
      :tick-line="false"
      :domain-line="false"
    />
    <VisAxis
      type="y"
      :tick-values="scale.ticks"
      :tick-format="(value: number) => format(value)"
      :tick-line="false"
      :domain-line="false"
    />
    <VisCrosshair
      :template="tooltip"
      :color="(_point: ChartPoint, index: number) => [...bars, ...lines][index]?.color"
    />
    <VisTooltip />
  </VisXYContainer>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { VisAxis, VisCrosshair, VisLine, VisStackedBar, VisTooltip, VisXYContainer } from '@unovis/vue'
import type { ChartPoint, ChartSeries, ChartType } from './types'
import { valueScale } from './value-scale'

const props = defineProps<{
  type: Exclude<ChartType, 'hbar'>
  label: string
  data: ChartPoint[]
  series: ChartSeries[]
  colors: string[]
  format: (value: number) => string
  height: number
}>()

const MAX_TICKS = 6
const DOTS = [2, 4]

function x(_point: ChartPoint, index: number) {
  return index
}

function accessor(item: ChartSeries) {
  return (point: ChartPoint) => {
    const value = point[item.key]
    return typeof value === 'number' ? value : item.dotted ? undefined : 0
  }
}

const marks = computed(() => props.series.map((item, index) => ({ ...item, y: accessor(item), color: props.colors[index] })))

const bars = computed(() => marks.value.filter(item => props.type === 'bar' || item.muted))

const lines = computed(() => props.type === 'line' ? marks.value.filter(item => !item.muted).sort((a, b) => Number(!!b.dotted) - Number(!!a.dotted)) : [])

const scale = computed(() => valueScale(props.data, { bars: bars.value.map(item => item.key), lines: lines.value.map(item => item.key) }))

const ticks = computed(() => {
  const count = props.data.length
  const step = Math.max(1, Math.ceil(count / MAX_TICKS))
  return Array.from({ length: Math.ceil(count / step) }, (_, index) => index * step)
})

function escape(text: string) {
  return text.replace(/[&<>"']/g, character => `&#${character.charCodeAt(0)};`)
}

function tooltip(point: ChartPoint) {
  const rows = props.series.map((item) => {
    const value = accessor(item)(point)
    return `<div>${escape(item.label)}: <strong>${value === undefined ? '—' : escape(props.format(value))}</strong></div>`
  })
  return `<div><div>${escape(point.label)}</div>${rows.join('')}</div>`
}
</script>
