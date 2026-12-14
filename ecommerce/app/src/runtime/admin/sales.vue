<template>
  <div class="ecommerce-sales">
    <div class="ecommerce-sales__controls">
      <CwaUiSegmented
        label="Period"
        label-hidden
        :options="kindOptions"
        :model-value="period.kind"
        @update:model-value="chooseKind"
      />
      <div class="ecommerce-sales__stepper">
        <CwaUiButton
          label="Previous period"
          :icon="PreviousIcon"
          icon-only
          variant="ghost"
          @click="step(-1)"
        />
        <span
          class="ecommerce-sales__period"
          data-period-label
        >{{ periodText }}</span>
        <CwaUiButton
          label="Next period"
          :icon="NextIcon"
          icon-only
          variant="ghost"
          :disabled="nextIsFuture"
          @click="step(1)"
        />
      </div>
      <CwaUiDayRangePicker
        v-if="period.kind === 'custom'"
        label="Days"
        label-hidden
        :locale="locale"
        :model-value="[period.from, period.to]"
        @update:model-value="pickDays"
      />
      <CwaUiToggle
        label="Compare to previous period"
        :model-value="compare"
        @update:model-value="setCompare"
      />
      <span class="ecommerce-sales__spacer" />
      <CwaUiButton
        label="Download CSV"
        :loading="downloading"
        @click="downloadCsv"
      />
    </div>
    <CwaUiAlert
      v-if="loadFailed"
      tone="danger"
      title="The sales couldn't be loaded."
    >
      <template #actions>
        <CwaUiButton
          label="Retry"
          @click="load"
        />
      </template>
    </CwaUiAlert>
    <CwaUiAlert
      v-if="downloadFailed"
      tone="danger"
      title="The CSV couldn't be downloaded."
    />
    <div class="ecommerce-sales__stats">
      <EcommerceStat
        v-for="stat in stats"
        :key="stat.label"
        :label="stat.label"
        :value="stat.value"
        :change="stat.change"
        :compared-to="comparedTo"
        :sparkline="stat.sparkline"
        :locale="locale"
      />
    </div>
    <section class="ecommerce-sales__panel">
      <h2 class="ecommerce-sales__heading">
        Net revenue
      </h2>
      <EcommerceChart
        type="line"
        label="Net revenue"
        :data="revenueSeries"
        :series="revenueKeys"
        :format="currencyFormat"
        :empty="emptyText"
      />
    </section>
    <div class="ecommerce-sales__panels">
      <section class="ecommerce-sales__panel">
        <h2 class="ecommerce-sales__heading">
          {{ byProductLabel }}
        </h2>
        <EcommerceChart
          type="hbar"
          :label="byProductLabel"
          :data="byProduct"
          :series="productKeys"
          :format="currencyFormat"
          :empty="emptyText"
        />
      </section>
      <section class="ecommerce-sales__panel">
        <h2 class="ecommerce-sales__heading">
          By format
        </h2>
        <EcommerceChart
          type="hbar"
          label="By format"
          :data="byFormat"
          :series="formatKeys"
          :format="currencyFormat"
          :total-format="formatShare"
          :empty="emptyText"
        />
      </section>
    </div>
    <section class="ecommerce-sales__details">
      <CwaUiButton
        :label="detailsOpen ? 'Hide details' : 'Show details'"
        variant="ghost"
        :aria-expanded="detailsOpen ? 'true' : 'false'"
        @click="detailsOpen = !detailsOpen"
      />
      <CwaUiDataTable
        v-if="detailsOpen"
        label="Sales"
        :columns="columns"
        :rows="tableRows"
        :empty="loading ? 'Loading…' : emptyText"
      />
    </section>
  </div>
</template>

<script setup lang="ts">
import { computed, h, ref, watch } from 'vue'
import { useCwa, useRoute, useRouter } from '#imports'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import EcommerceChart from '../components/Chart.vue'
import EcommerceStat from '../components/Stat.vue'
import type { ChartPoint } from '../charts/types'
import { money } from './format'
import {
  PERIOD_KEYS,
  fileSuffix,
  isFuture,
  periodAround,
  periodFromQuery,
  periodLabel,
  periodQuery,
  pointLabel,
  reportQuery,
  shiftPeriod,
  type Period,
  type PeriodKind,
} from './sales-period'

interface SalesRow {
  kind: 'sale' | 'refund'
  sku: string
  title: string
  format: string
  bundleSku: string | null
  bundleTitle: string | null
  currency: string
  units: number
  gross: number
  discount: number
  net: number
}

interface Totals {
  netRevenue: number
  orders: number
  units: number
  refunds: number
  refundCount: number
  averageOrderValue: number | null
  postage?: number
}

interface Summary {
  currency: string
  totals: Totals
  previous: { from: string, to: string, totals: Totals } | null
  series: { period: string, netRevenue: number, refunds: number }[]
}

const REPORT = '/reports/sales'
const SUMMARY = '/reports/sales/summary'

function chevron(path: string) {
  return () => h('svg', { 'viewBox': '0 0 20 20', 'fill': 'none', 'stroke': 'currentColor', 'stroke-width': 1.75, 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true' }, [h('path', { d: path })])
}
const PreviousIcon = chevron('M12.5 4.5 7 10l5.5 5.5')
const NextIcon = chevron('M7.5 4.5 13 10l-5.5 5.5')

const $cwa = useCwa()
const route = useRoute()
const router = useRouter()
const { locale, currency: defaultCurrency, productLabel } = useEcommerceConfig()
const byProductLabel = `By ${productLabel.singular}`

const kindOptions = [
  { label: 'Month', value: 'month' },
  { label: 'Quarter', value: 'quarter' },
  { label: 'Year', value: 'year' },
  { label: 'Custom', value: 'custom' },
]

const period = computed(() => periodFromQuery(route.query, new Date()))
const compare = computed(() => route.query.compare !== 'off')
const periodText = computed(() => periodLabel(period.value, locale))
const comparedTo = computed(() => periodLabel(shiftPeriod(period.value, -1), locale))
const nextIsFuture = computed(() => isFuture(shiftPeriod(period.value, 1), new Date()))
const emptyText = computed(() => `No sales in ${periodText.value}`)

function setQuery(query: Record<string, unknown>) {
  router.replace({ query: Object.fromEntries(Object.entries(query).filter(([, value]) => value !== undefined)) as Record<string, string> })
}

function goTo(next: Period) {
  const kept = Object.fromEntries(Object.entries(route.query).filter(([key]) => !PERIOD_KEYS.includes(key)))
  setQuery({ ...kept, ...periodQuery(next) })
}

function chooseKind(kind: string | null | undefined) {
  if (kind && kind !== period.value.kind) {
    goTo(periodAround(kind as PeriodKind, period.value.from, period.value.to))
  }
}

function step(direction: -1 | 1) {
  goTo(shiftPeriod(period.value, direction))
}

function pickDays(days: string[] | null | undefined) {
  const [from, to] = days ?? []
  if (from && to) {
    goTo({ kind: 'custom', from, to })
  }
}

function setCompare(value: boolean | null | undefined) {
  setQuery({ ...route.query, compare: value ? undefined : 'off' })
}

const rows = ref<SalesRow[]>([])
const summary = ref<Summary>()
const loading = ref(false)
const loadFailed = ref(false)
const downloading = ref(false)
const downloadFailed = ref(false)
const detailsOpen = ref(false)

const shopCurrency = computed(() => summary.value?.currency ?? defaultCurrency)

function currencyFormat(minor: number) {
  return money(minor, shopCurrency.value, locale) ?? ''
}

function change(current: number | null | undefined, previous: number | null | undefined) {
  if (!compare.value || typeof current !== 'number' || typeof previous !== 'number' || previous === 0) {
    return null
  }
  return (current - previous) / Math.abs(previous)
}

const stats = computed(() => {
  const totals = summary.value?.totals
  const previous = summary.value?.previous?.totals
  const count = (value: number | undefined) => (value === undefined ? '—' : String(value))
  const amount = (value: number | null | undefined) => (typeof value === 'number' ? currencyFormat(value) : '—')
  return [
    { label: 'Net revenue', value: amount(totals?.netRevenue), change: change(totals?.netRevenue, previous?.netRevenue), sparkline: summary.value?.series.map(point => point.netRevenue) },
    { label: 'Orders', value: count(totals?.orders), change: change(totals?.orders, previous?.orders) },
    { label: 'Units sold', value: count(totals?.units), change: change(totals?.units, previous?.units) },
    { label: 'Refunds', value: amount(totals?.refunds), change: change(totals?.refunds, previous?.refunds) },
    ...(totals?.postage || previous?.postage ? [{ label: 'Postage', value: amount(totals?.postage ?? 0), change: change(totals?.postage ?? 0, previous?.postage) }] : []),
    { label: 'Avg order', value: amount(totals?.averageOrderValue), change: change(totals?.averageOrderValue, previous?.averageOrderValue) },
  ]
})

const revenueKeys = [
  { key: 'netRevenue', label: 'Net revenue' },
  { key: 'refunds', label: 'Refunds', muted: true },
]

const revenueSeries = computed<ChartPoint[]>(() => (summary.value?.series ?? []).map(point => ({
  label: pointLabel(point.period, locale),
  netRevenue: point.netRevenue,
  refunds: point.refunds ? -point.refunds : 0,
})))

const productKeys = [
  { key: 'own', label: 'On its own' },
  { key: 'bundle', label: 'In a bundle' },
]

const formatKeys = [{ key: 'net', label: 'Net' }]

function ranked(groups: Map<string, ChartPoint>, total: (point: ChartPoint) => number) {
  return [...groups.values()].sort((a, b) => total(b) - total(a))
}

const byProduct = computed(() => {
  const products = new Map<string, ChartPoint & { own: number, bundle: number }>()
  for (const row of rows.value) {
    const product = products.get(row.title) ?? { label: row.title, own: 0, bundle: 0 }
    product[row.bundleSku ? 'bundle' : 'own'] += row.net
    products.set(row.title, product)
  }
  return ranked(products, point => Number(point.own) + Number(point.bundle))
})

const byFormat = computed(() => {
  const formats = new Map<string, ChartPoint & { net: number }>()
  for (const row of rows.value) {
    const format = formats.get(row.format) ?? { label: row.format, net: 0 }
    format.net += row.net
    formats.set(row.format, format)
  }
  return ranked(formats, point => Number(point.net))
})

const formatTotal = computed(() => byFormat.value.reduce((sum, point) => sum + Math.max(0, Number(point.net)), 0))

function formatShare(total: number) {
  const share = formatTotal.value ? Math.max(0, total) / formatTotal.value : 0
  return `${currencyFormat(total)} · ${new Intl.NumberFormat(locale, { style: 'percent', maximumFractionDigits: 0 }).format(share)}`
}

const columns = [
  { key: 'title', label: productLabel.singular.charAt(0).toUpperCase() + productLabel.singular.slice(1) },
  { key: 'format', label: 'Format' },
  { key: 'sku', label: 'SKU' },
  { key: 'sold', label: 'Sold' },
  { key: 'kind', label: 'Type' },
  { key: 'units', label: 'Units', align: 'end' as const },
  { key: 'gross', label: 'Gross', align: 'end' as const },
  { key: 'discount', label: 'Discount', align: 'end' as const },
  { key: 'net', label: 'Net', align: 'end' as const },
]

const tableRows = computed(() => rows.value.map(row => ({
  title: row.title,
  format: row.format,
  sku: row.sku,
  sold: row.bundleTitle ? `In ${row.bundleTitle}` : 'On its own',
  kind: row.kind === 'refund' ? 'Refund' : 'Sale',
  units: String(row.units),
  gross: money(row.gross, row.currency, locale),
  discount: money(row.discount, row.currency, locale),
  net: money(row.net, row.currency, locale),
})))

let request = 0

async function fetchData<T>(path: string) {
  const { response } = $cwa.fetch({ path, noQuery: true })
  return (await response)._data as T | undefined
}

async function load() {
  const current = ++request
  const query = reportQuery(period.value)
  loading.value = true
  loadFailed.value = false
  try {
    const [nextSummary, report] = await Promise.all([
      fetchData<Summary>(`${SUMMARY}?${query}${compare.value ? '&compare=previous' : ''}`),
      fetchData<{ member?: SalesRow[] }>(`${REPORT}?${query}`),
    ])
    if (current === request) {
      summary.value = nextSummary
      rows.value = report?.member ?? []
    }
  }
  catch {
    if (current === request) {
      summary.value = undefined
      rows.value = []
      loadFailed.value = true
    }
  }
  finally {
    if (current === request) {
      loading.value = false
    }
  }
}

async function downloadCsv() {
  const shown = period.value
  downloading.value = true
  downloadFailed.value = false
  try {
    const csv = await $cwa.cwaFetch.fetch(`${REPORT}?${reportQuery(shown)}`, { headers: { accept: 'text/csv' }, responseType: 'text' })
    const url = URL.createObjectURL(new Blob([String(csv)], { type: 'text/csv' }))
    const link = document.createElement('a')
    link.href = url
    link.download = `sales-${fileSuffix(shown)}.csv`
    link.click()
    URL.revokeObjectURL(url)
  }
  catch {
    downloadFailed.value = true
  }
  finally {
    downloading.value = false
  }
}

watch(() => `${reportQuery(period.value)}|${compare.value}`, load, { immediate: true })
</script>

<style scoped>
.ecommerce-sales {
  display: flex;
  width: 100%;
  max-width: 72rem;
  flex-direction: column;
  gap: 1.5rem;
  margin: 0 auto;
  padding: 1rem;
  color: var(--cwa-color-fg);
}

.ecommerce-sales__controls {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.75rem 1rem;
}

.ecommerce-sales__stepper {
  display: flex;
  align-items: center;
  gap: 0.25rem;
}

.ecommerce-sales__period {
  min-width: 8rem;
  text-align: center;
  font-size: var(--cwa-text-label);
  font-weight: 500;
  font-variant-numeric: tabular-nums;
}

.ecommerce-sales__spacer {
  flex: 1;
}

.ecommerce-sales__stats {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr));
  gap: 2px;
}

.ecommerce-sales__panels {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr));
  gap: 1.5rem;
}

.ecommerce-sales__panel {
  min-width: 0;
  padding: 1rem;
  background: var(--cwa-color-surface-raised);
}

.ecommerce-sales__heading {
  margin: 0 0 1rem;
  font-size: var(--cwa-text-section);
  font-weight: 650;
  line-height: var(--cwa-text-section--line-height);
}

.ecommerce-sales__details {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 0.75rem;
}

@media (min-width: 640px) {
  .ecommerce-sales {
    padding: 1rem 2rem;
  }
}
</style>
