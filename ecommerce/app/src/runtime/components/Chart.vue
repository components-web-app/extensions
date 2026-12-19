<template>
  <figure
    class="ecommerce-chart"
    :data-chart="label"
  >
    <figcaption
      v-if="series.length > 1"
      class="ecommerce-chart__key"
      data-chart-key
    >
      <span
        v-for="(item, index) in series"
        :key="item.key"
        class="ecommerce-chart__key-item"
      >
        <span
          class="ecommerce-chart__swatch"
          :data-shade="shade(item, index)"
          aria-hidden="true"
        />{{ item.label }}
      </span>
    </figcaption>
    <p
      v-if="!data.length"
      class="ecommerce-chart__empty"
    >
      {{ empty }}
    </p>
    <ul
      v-else-if="type === 'hbar'"
      class="ecommerce-chart__bars"
      :aria-label="label"
    >
      <li
        v-for="bar in bars"
        :key="bar.label"
        class="ecommerce-chart__bar"
        data-bar
      >
        <span
          class="ecommerce-chart__bar-label"
          data-bar-label
        >{{ bar.label }}</span>
        <span
          class="ecommerce-chart__bar-value"
          data-bar-value
        >{{ bar.value }}</span>
        <span
          class="ecommerce-chart__track"
          aria-hidden="true"
        >
          <span
            v-for="segment in bar.segments"
            :key="segment.key"
            class="ecommerce-chart__segment"
            data-segment
            :data-series="segment.key"
            :data-shade="segment.shade"
            :style="{ width: segment.width }"
            :title="`${segment.label}: ${segment.value}`"
          />
        </span>
      </li>
    </ul>
    <ClientOnly v-else>
      <ChartCanvas
        :type="type"
        :label="label"
        :data="data"
        :series="series"
        :colors="colors"
        :format="format"
        :height="height"
      />
      <template #fallback>
        <div
          class="ecommerce-chart__placeholder"
          :style="{ height: `${height}px` }"
        />
      </template>
    </ClientOnly>
  </figure>
</template>

<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue'
import type { ChartPoint, ChartSeries, ChartType } from '../charts/types'

const ChartCanvas = defineAsyncComponent(() => import('../charts/ChartCanvas.vue'))

defineOptions({ name: 'EcommerceChart' })

const props = withDefaults(defineProps<{
  type: ChartType
  label: string
  data: ChartPoint[]
  series: ChartSeries[]
  format?: (value: number) => string
  totalFormat?: (total: number, point: ChartPoint) => string
  empty?: string
  height?: number
}>(), { format: (value: number) => String(value), totalFormat: undefined, empty: 'Nothing to show', height: 220 })

const SHADES = {
  full: 'var(--cwa-color-accent)',
  light: 'color-mix(in srgb, var(--cwa-color-accent) 40%, var(--cwa-color-surface))',
  muted: 'var(--cwa-color-fg-muted)',
  dotted: 'color-mix(in srgb, var(--cwa-color-fg-muted) 75%, var(--cwa-color-surface))',
}

function shade(item: ChartSeries, index: number): keyof typeof SHADES {
  if (item.dotted) {
    return 'dotted'
  }
  if (item.muted) {
    return 'muted'
  }
  return index ? 'light' : 'full'
}

const colors = computed(() => props.series.map((item, index) => SHADES[shade(item, index)]))

function value(point: ChartPoint, key: string) {
  const number = point[key]
  return typeof number === 'number' ? number : 0
}

const bars = computed(() => {
  const totals = props.data.map(point => props.series.reduce((sum, item) => sum + value(point, item.key), 0))
  const max = Math.max(0, ...props.data.map(point => props.series.reduce((sum, item) => sum + Math.max(0, value(point, item.key)), 0))) || 1
  return props.data.map((point, index) => ({
    label: String(point.label),
    value: props.totalFormat ? props.totalFormat(totals[index]!, point) : props.format(totals[index]!),
    segments: props.series
      .map((item, seriesIndex) => ({ key: item.key, label: item.label, shade: shade(item, seriesIndex), amount: value(point, item.key) }))
      .filter(segment => segment.amount > 0)
      .map(segment => ({ ...segment, value: props.format(segment.amount), width: `${(segment.amount / max * 100).toFixed(2)}%` })),
  }))
})
</script>

<style scoped>
.ecommerce-chart {
  margin: 0;
  min-width: 0;
  color: var(--cwa-color-fg);
  --vis-font-family: inherit;
  --vis-axis-tick-label-color: var(--cwa-color-fg-muted);
  --vis-axis-tick-label-font-size: var(--cwa-text-xs);
  --vis-axis-grid-color: var(--cwa-color-line);
  --vis-axis-domain-color: var(--cwa-color-line);
  --vis-axis-tick-color: var(--cwa-color-line);
  --vis-tooltip-background-color: var(--cwa-color-surface-menu);
  --vis-tooltip-border-color: var(--cwa-color-line);
  --vis-tooltip-text-color: var(--cwa-color-fg);
  --vis-tooltip-border-radius: 0;
  --vis-crosshair-line-stroke-color: var(--cwa-color-fg-muted);
  --vis-crosshair-circle-stroke-color: var(--cwa-color-surface);
}

.ecommerce-chart__key {
  display: flex;
  flex-wrap: wrap;
  gap: calc(var(--cwa-spacing) * 1) calc(var(--cwa-spacing) * 4);
  margin-bottom: calc(var(--cwa-spacing) * 3);
  font-size: var(--cwa-text-helper);
  color: var(--cwa-color-fg-muted);
}

.ecommerce-chart__key-item {
  display: inline-flex;
  align-items: center;
  gap: calc(var(--cwa-spacing) * 1.5);
}

.ecommerce-chart__swatch {
  width: calc(var(--cwa-spacing) * 2.5);
  height: calc(var(--cwa-spacing) * 2.5);
  border-radius: var(--cwa-radius-sm);
}

.ecommerce-chart__empty {
  margin: 0;
  padding: calc(var(--cwa-spacing) * 8) 0;
  font-size: var(--cwa-text-control);
  color: var(--cwa-color-fg-muted);
  text-align: center;
}

.ecommerce-chart__bars {
  display: flex;
  flex-direction: column;
  gap: calc(var(--cwa-spacing) * 3.5);
  margin: 0;
  padding: 0;
  list-style: none;
}

.ecommerce-chart__bar {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: calc(var(--cwa-spacing) * 1) calc(var(--cwa-spacing) * 3);
  font-size: var(--cwa-text-control);
}

.ecommerce-chart__bar-label {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.ecommerce-chart__bar-value {
  font-variant-numeric: tabular-nums;
  color: var(--cwa-color-fg-secondary);
}

.ecommerce-chart__track {
  display: flex;
  grid-column: 1 / -1;
  gap: calc(var(--cwa-spacing) * 0.5);
  height: calc(var(--cwa-spacing) * 2);
}

.ecommerce-chart__segment {
  height: 100%;
  min-width: calc(var(--cwa-spacing) * 0.5);
}

.ecommerce-chart__segment:last-child {
  border-radius: 0 var(--cwa-radius-sm) var(--cwa-radius-sm) 0;
}

[data-shade='full'] {
  background: var(--cwa-color-accent);
}

[data-shade='light'] {
  background: color-mix(in srgb, var(--cwa-color-accent) 40%, var(--cwa-color-surface));
}

[data-shade='muted'] {
  background: var(--cwa-color-fg-muted);
}

[data-shade='dotted'] {
  width: calc(var(--cwa-spacing) * 4);
  height: 0;
  border-top: 2px dotted color-mix(in srgb, var(--cwa-color-fg-muted) 75%, var(--cwa-color-surface));
  border-radius: 0;
}

.ecommerce-chart__placeholder {
  width: 100%;
}
</style>
