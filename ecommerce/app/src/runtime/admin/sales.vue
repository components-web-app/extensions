<template>
  <div class="ecommerce-sales">
    <div class="ecommerce-sales__controls">
      <CwaUiPeriodPicker
        label="Period"
        :locale="locale"
        :model-value="period"
        @update:model-value="pick"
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
        :increase="stat.increase"
        :compared-to="comparedTo"
        :sparkline="stat.sparkline"
        :loading="loading"
        :locale="locale"
      />
    </div>
    <CwaUiSectionGrid :columns="2">
      <CwaUiFormSection
        v-if="period.from !== period.to"
        title="Net revenue"
        :col-span="2"
      >
        <EcommerceChart
          type="line"
          label="Net revenue"
          :data="revenueSeries"
          :series="revenueKeys"
          :format="currencyFormat"
          :empty="emptyText"
        />
      </CwaUiFormSection>
      <CwaUiFormSection :title="byProductLabel">
        <EcommerceChart
          type="hbar"
          :label="byProductLabel"
          :data="byProduct"
          :series="productKeys"
          :format="currencyFormat"
          :empty="emptyText"
        />
      </CwaUiFormSection>
      <CwaUiFormSection title="By format">
        <EcommerceChart
          type="hbar"
          label="By format"
          :data="byFormat"
          :series="formatKeys"
          :format="currencyFormat"
          :total-format="formatShare"
          :empty="emptyText"
        />
      </CwaUiFormSection>
      <CwaUiFormSection
        :title="byProductAndFormatLabel"
        :col-span="2"
      >
        <CwaUiDataTable
          align-top
          class="ecommerce-sales__table"
          :label="byProductAndFormatLabel"
          :columns="columns"
          :rows="tableRows"
          :summary="tableTotals"
          :empty="loading ? 'Loading…' : emptyText"
        >
          <template #cell="{ row, value }">
            {{ value ?? (row.key ? '—' : '') }}
          </template>
        </CwaUiDataTable>
        <div
          v-if="tableRows.length"
          class="ecommerce-sales__phone"
        >
          <ul
            class="ecommerce-sales__list"
            :aria-label="byProductAndFormatLabel"
            data-sales-list
          >
            <li
              v-for="row in tableRows"
              :key="row.key"
              class="ecommerce-sales__item"
            >
              <span class="ecommerce-sales__title">{{ row.title }}</span>
              <span class="ecommerce-sales__amount">{{ row.net }}</span>
              <span class="ecommerce-sales__sub">{{ row.format }} · {{ row.units }} {{ row.units === '1' ? 'unit' : 'units' }}</span>
            </li>
          </ul>
          <dl
            class="ecommerce-sales__totals"
            data-sales-totals
          >
            <div
              v-for="total in tableTotals"
              :key="total.title"
              class="ecommerce-sales__total"
            >
              <dt>{{ total.title }}</dt>
              <dd>{{ total.net }}</dd>
            </div>
          </dl>
        </div>
        <p
          v-else
          class="ecommerce-sales__phone ecommerce-sales__empty"
        >
          {{ loading ? 'Loading…' : emptyText }}
        </p>
      </CwaUiFormSection>
    </CwaUiSectionGrid>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useCwa, useCwaPeriods, useRoute, useRouter } from '#imports'
import type { CwaPeriod } from '#imports'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import EcommerceChart from '../components/Chart.vue'
import EcommerceStat from '../components/Stat.vue'
import type { ChartPoint, ChartSeries } from '../charts/types'
import { money } from './format'
import { PERIOD_KEYS, fileSuffix, periodFromQuery, periodQuery, pointLabel, reportQuery } from './sales-period'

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

interface SeriesPoint {
  period: string
  netRevenue: number
  refunds: number
}

interface Summary {
  currency: string
  totals: Totals
  previous: { from: string, to: string, totals: Totals, series?: SeriesPoint[] } | null
  series: SeriesPoint[]
}

const REPORT = '/reports/sales'
const SUMMARY = '/reports/sales/summary'

const $cwa = useCwa()
const route = useRoute()
const router = useRouter()
const { locale, currency: defaultCurrency, productLabel } = useEcommerceConfig()
const byProductLabel = `By ${productLabel.singular}`
const byProductAndFormatLabel = `Sales by ${productLabel.singular} and format`

const periods = useCwaPeriods(locale)
const period = computed(() => periodFromQuery(route.query, periods))
const compare = computed(() => route.query.compare !== 'off')
const periodText = computed(() => periods.name(period.value))
const emptyText = computed(() => `No sales in ${periodText.value}`)

function setQuery(query: Record<string, unknown>) {
  router.replace({ query: Object.fromEntries(Object.entries(query).filter(([, value]) => value !== undefined)) as Record<string, string> })
}

function pick(next: CwaPeriod | null | undefined) {
  if (next) {
    const kept = Object.fromEntries(Object.entries(route.query).filter(([key]) => !PERIOD_KEYS.includes(key)))
    setQuery({ ...kept, ...periodQuery(next) })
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
const shownUnit = ref<CwaPeriod['unit']>(period.value.unit)

const comparedTo = computed(() => {
  const previous = summary.value?.previous
  return previous ? periods.name({ unit: shownUnit.value, from: previous.from, to: previous.to }) : undefined
})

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

interface Figure {
  label: string
  value: string
  change: number | null
  increase?: 'good' | 'bad' | 'neutral'
  sparkline?: number[]
}

const stats = computed<Figure[]>(() => {
  const totals = summary.value?.totals
  const previous = summary.value?.previous?.totals
  const count = (value: number | undefined) => (value === undefined ? '—' : String(value))
  const amount = (value: number | null | undefined) => (typeof value === 'number' ? currencyFormat(value) : '—')
  return [
    { label: 'Net revenue', value: amount(totals?.netRevenue), change: change(totals?.netRevenue, previous?.netRevenue), sparkline: summary.value?.series.map(point => point.netRevenue) },
    { label: 'Orders', value: count(totals?.orders), change: change(totals?.orders, previous?.orders) },
    { label: 'Units sold', value: count(totals?.units), change: change(totals?.units, previous?.units) },
    { label: 'Refunds', value: amount(totals?.refunds), change: change(totals?.refunds, previous?.refunds), increase: 'bad' },
    ...(totals?.postage || previous?.postage ? [{ label: 'Postage', value: amount(totals?.postage ?? 0), change: change(totals?.postage ?? 0, previous?.postage), increase: 'neutral' }] : []),
    { label: 'Avg order', value: amount(totals?.averageOrderValue), change: change(totals?.averageOrderValue, previous?.averageOrderValue) },
  ]
})

const previousSeries = computed(() => (compare.value && summary.value?.previous?.series) || [])

const revenueKeys = computed<ChartSeries[]>(() => [
  { key: 'netRevenue', label: 'Net revenue' },
  ...(previousSeries.value.length ? [{ key: 'previous', label: comparedTo.value ?? '', dotted: true }] : []),
  { key: 'refunds', label: 'Refunds', muted: true },
])

const revenueSeries = computed<ChartPoint[]>(() => (summary.value?.series ?? []).map((point, index) => ({
  label: pointLabel(point.period, locale),
  netRevenue: point.netRevenue,
  refunds: point.refunds ? -point.refunds : 0,
  ...(previousSeries.value.length ? { previous: previousSeries.value[index]?.netRevenue } : {}),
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

const capitalised = (text: string) => text.charAt(0).toUpperCase() + text.slice(1)

const columns = [
  { key: 'title', label: capitalised(productLabel.singular) },
  { key: 'format', label: 'Format' },
  { key: 'units', label: 'Units', align: 'end' as const },
  { key: 'gross', label: 'Gross', align: 'end' as const },
  { key: 'discount', label: 'Discount', align: 'end' as const },
  { key: 'refunds', label: 'Refunds', align: 'end' as const },
  { key: 'net', label: 'Net', align: 'end' as const },
]

interface Sold {
  units: number
  gross: number
  discount: number
  refunds: number
  net: number
}

interface SoldFormat extends Sold {
  key: string
  title: string
  format: string
  currency: string
}

function add(sold: Sold, other: Sold) {
  sold.units += other.units
  sold.gross += other.gross
  sold.discount += other.discount
  sold.refunds += other.refunds
  sold.net += other.net
}

const soldFormats = computed(() => {
  const formats = new Map<string, SoldFormat>()
  for (const row of rows.value) {
    const key = `${row.sku}|${row.currency}`
    const sold = formats.get(key) ?? { key, title: row.title, format: row.format, currency: row.currency, units: 0, gross: 0, discount: 0, refunds: 0, net: 0 }
    add(sold, row.kind === 'refund'
      ? { units: row.units, gross: 0, discount: 0, refunds: -row.net, net: row.net }
      : { units: row.units, gross: row.gross, discount: row.discount, refunds: 0, net: row.net })
    formats.set(key, sold)
  }
  const foreign = (sold: SoldFormat) => Number(sold.currency !== shopCurrency.value)
  return [...formats.values()].sort((a, b) => foreign(a) - foreign(b) || b.net - a.net)
})

function figures(sold: Sold, currency: string) {
  return {
    units: String(sold.units),
    gross: money(sold.gross, currency, locale),
    discount: sold.discount ? money(sold.discount, currency, locale) : undefined,
    refunds: sold.refunds ? money(sold.refunds, currency, locale) : undefined,
    net: money(sold.net, currency, locale),
  }
}

const tableRows = computed(() => soldFormats.value.map(sold => ({
  key: sold.key,
  title: sold.title,
  format: sold.format,
  ...figures(sold, sold.currency),
})))

const tableTotals = computed<{ title: string, net?: string }[]>(() => {
  const totals = summary.value?.totals
  if (!totals || !soldFormats.value.length) {
    return []
  }
  const products: Sold = { units: 0, gross: 0, discount: 0, refunds: 0, net: 0 }
  soldFormats.value.filter(sold => sold.currency === shopCurrency.value).forEach(sold => add(products, sold))
  const net = currencyFormat(totals.netRevenue)
  if (!totals.postage) {
    return [{ ...figures(products, shopCurrency.value), title: 'Net revenue', net }]
  }
  return [
    { title: capitalised(productLabel.plural), ...figures(products, shopCurrency.value) },
    { title: 'Postage', net: currencyFormat(totals.postage) },
    { title: 'Net revenue', net },
  ]
})

let request = 0

async function fetchData<T>(path: string) {
  const { response } = $cwa.fetch({ path, noQuery: true })
  return (await response)._data as T | undefined
}

async function load() {
  const current = ++request
  const shown = period.value
  const query = reportQuery(shown)
  loading.value = true
  loadFailed.value = false
  try {
    const [nextSummary, report] = await Promise.all([
      fetchData<Summary>(`${SUMMARY}?${query}${compare.value ? '&compare=previous' : ''}`),
      fetchData<{ member?: SalesRow[] }>(`${REPORT}?${query}`),
    ])
    if (current === request) {
      summary.value = nextSummary
      shownUnit.value = shown.unit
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

.ecommerce-sales__spacer {
  flex: 1;
}

.ecommerce-sales__stats {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr));
  gap: 2px;
}

.ecommerce-sales__table {
  display: none;
}

.ecommerce-sales__list {
  margin: 0;
  padding: 0;
  list-style: none;
}

.ecommerce-sales__item {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: calc(var(--cwa-spacing) * 0.5) calc(var(--cwa-spacing) * 4);
  padding: calc(var(--cwa-spacing) * 2.5) 0;
  border-bottom: 1px solid var(--cwa-color-surface-raised);
  font-size: var(--cwa-text-control);
}

.ecommerce-sales__item:last-child {
  border-bottom: 0;
}

.ecommerce-sales__title {
  overflow-wrap: anywhere;
}

.ecommerce-sales__amount,
.ecommerce-sales__total dd {
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}

.ecommerce-sales__sub {
  grid-column: 1 / -1;
  font-size: var(--cwa-text-helper);
  color: var(--cwa-color-fg-muted);
}

.ecommerce-sales__totals {
  margin: 0;
  padding-top: calc(var(--cwa-spacing) * 2);
  border-top: 2px solid var(--cwa-color-fg-muted);
  font-size: var(--cwa-text-control);
  font-weight: 600;
}

.ecommerce-sales__total {
  display: flex;
  justify-content: space-between;
  gap: calc(var(--cwa-spacing) * 4);
  padding: calc(var(--cwa-spacing) * 1) 0;
}

.ecommerce-sales__total dd {
  margin: 0;
}

.ecommerce-sales__empty {
  margin: 0;
  font-size: var(--cwa-text-control);
  color: var(--cwa-color-fg-muted);
}

@media (min-width: 768px) {
  .ecommerce-sales__table {
    display: block;
  }

  .ecommerce-sales__phone {
    display: none;
  }
}

@media (min-width: 640px) {
  .ecommerce-sales {
    padding: 1rem 2rem;
  }
}
</style>
