<template>
  <CwaUiStat
    :label="label"
    :value="value"
    :change="kitChange"
    :caption="!loading && kitChange ? `on ${comparedTo}` : undefined"
    :loading="loading"
    data-stat
  >
    <template
      v-if="sparklinePath"
      #trend
    >
      <svg
        class="ecommerce-stat__sparkline"
        viewBox="0 0 100 24"
        preserveAspectRatio="none"
      >
        <path :d="sparklinePath" />
      </svg>
    </template>
  </CwaUiStat>
</template>

<script setup lang="ts">
import { computed } from 'vue'

defineOptions({ name: 'EcommerceStat' })

const props = withDefaults(defineProps<{
  label: string
  value: string
  change?: number | null
  increase?: 'good' | 'bad' | 'neutral'
  comparedTo?: string
  sparkline?: number[]
  loading?: boolean
  locale?: string
}>(), { change: null, increase: 'good', comparedTo: 'the previous period', sparkline: undefined, locale: 'en-GB' })

const DECREASE = { good: 'bad', bad: 'good', neutral: 'neutral' } as const

const kitChange = computed(() => {
  if (props.change === null || !Number.isFinite(props.change)) {
    return undefined
  }
  const percent = new Intl.NumberFormat(props.locale, { style: 'percent', maximumFractionDigits: 0 })
  const text = percent.format(Math.abs(props.change))
  if (text === percent.format(0)) {
    return { text, direction: 'flat' as const, tone: 'neutral' as const }
  }
  return props.change > 0
    ? { text, direction: 'up' as const, tone: props.increase }
    : { text, direction: 'down' as const, tone: DECREASE[props.increase] }
})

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
.ecommerce-stat__sparkline {
  display: block;
  width: 100%;
  height: 100%;
}

.ecommerce-stat__sparkline path {
  fill: none;
  stroke: currentColor;
  stroke-width: 1.5;
  vector-effect: non-scaling-stroke;
  stroke-linejoin: round;
  stroke-linecap: round;
}
</style>
