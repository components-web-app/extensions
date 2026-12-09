<template>
  <div
    class="ecommerce-stat"
    data-stat
  >
    <span
      class="ecommerce-stat__label"
      data-stat-label
    >{{ label }}</span>
    <span
      class="ecommerce-stat__value"
      data-stat-value
    >{{ value }}</span>
    <span
      v-if="changeText"
      class="ecommerce-stat__change"
      :aria-label="changeDescription"
      data-stat-change
    >{{ changeText }}</span>
    <svg
      v-if="sparklinePath"
      class="ecommerce-stat__sparkline"
      viewBox="0 0 100 24"
      preserveAspectRatio="none"
      aria-hidden="true"
    >
      <path :d="sparklinePath" />
    </svg>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'

defineOptions({ name: 'EcommerceStat' })

const props = withDefaults(defineProps<{
  label: string
  value: string
  change?: number | null
  comparedTo?: string
  sparkline?: number[]
  locale?: string
}>(), { change: null, comparedTo: 'the previous period', sparkline: undefined, locale: 'en-GB' })

const percent = computed(() => props.change === null || !Number.isFinite(props.change)
  ? undefined
  : new Intl.NumberFormat(props.locale, { style: 'percent', maximumFractionDigits: 0 }).format(Math.abs(props.change)))

const direction = computed(() => {
  if (percent.value === undefined || percent.value === new Intl.NumberFormat(props.locale, { style: 'percent' }).format(0)) {
    return 0
  }
  return Math.sign(props.change ?? 0)
})

const changeText = computed(() => {
  if (percent.value === undefined) {
    return ''
  }
  return `${direction.value > 0 ? '▲ ' : direction.value < 0 ? '▼ ' : ''}${percent.value}`
})

const changeDescription = computed(() => `${direction.value > 0 ? 'Up' : direction.value < 0 ? 'Down' : 'No change,'} ${percent.value} on ${props.comparedTo}`)

const sparklinePath = computed(() => {
  const values = props.sparkline ?? []
  if (values.length < 2) {
    return undefined
  }
  const min = Math.min(...values)
  const range = Math.max(...values) - min || 1
  return values.map((value, index) => `${index ? 'L' : 'M'}${(index / (values.length - 1) * 100).toFixed(2)},${(22 - (value - min) / range * 20).toFixed(2)}`).join(' ')
})
</script>

<style scoped>
.ecommerce-stat {
  display: flex;
  min-width: 0;
  flex-direction: column;
  gap: calc(var(--cwa-spacing) * 1);
  padding: calc(var(--cwa-spacing) * 4);
  background: var(--cwa-color-surface-raised);
  color: var(--cwa-color-fg);
}

.ecommerce-stat__label {
  font-size: var(--cwa-text-label);
  color: var(--cwa-color-fg-muted);
}

.ecommerce-stat__value {
  font-size: var(--cwa-text-title);
  font-weight: var(--cwa-text-title--font-weight);
  line-height: var(--cwa-text-title--line-height);
  font-variant-numeric: tabular-nums;
}

.ecommerce-stat__change {
  font-size: var(--cwa-text-helper);
  color: var(--cwa-color-fg-secondary);
  font-variant-numeric: tabular-nums;
}

.ecommerce-stat__sparkline {
  width: 100%;
  height: calc(var(--cwa-spacing) * 6);
  margin-top: calc(var(--cwa-spacing) * 1);
  overflow: visible;
}

.ecommerce-stat__sparkline path {
  fill: none;
  stroke: var(--cwa-color-accent);
  stroke-width: 1.5;
  vector-effect: non-scaling-stroke;
  stroke-linejoin: round;
  stroke-linecap: round;
}
</style>
