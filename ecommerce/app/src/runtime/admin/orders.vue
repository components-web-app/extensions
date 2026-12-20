<template>
  <div>
    <CwaUiAlert
      v-if="appOriginProblem"
      class="ecommerce-orders__warning"
      tone="danger"
      title="Order emails can't be sent: the shop doesn't know its web address"
    >
      {{ appOriginProblem }}
    </CwaUiAlert>
    <CwaAdminList
      title="Orders"
      fetch-url="/orders"
      noun="orders"
      :columns="columns"
      :default-order="{ createdAt: 'desc' }"
      search-label="Search by order number or email"
    >
      <template #filters>
        <CwaUiMultiSelect
          v-model="states"
          label="State"
          label-hidden
          placeholder="Any state"
          search-placeholder="Search states"
          :options="stateOptions"
        />
        <CwaUiDayRangePicker
          v-model="dates"
          label="Placed"
          label-hidden
          :locale="locale"
        />
      </template>
      <template #item="{ data, link }">
        <CwaAdminListRow
          :to="link"
          :title="data.number"
        >
          <CwaAdminListCell>
            {{ shortDate(data.createdAt, locale) }}
          </CwaAdminListCell>
          <CwaAdminListCell>
            <span
              v-if="fullName(data.billingAddress)"
              class="cwa:block cwa:truncate"
            >{{ fullName(data.billingAddress) }}</span>
            <span class="cwa:block cwa:truncate cwa:text-fg-muted">{{ data.email }}</span>
          </CwaAdminListCell>
          <CwaAdminListCell align="end">
            {{ money(data.total, data.currency, locale) }}
          </CwaAdminListCell>
          <CwaAdminListCell>
            <CwaUiBadge
              :tone="orderStateTone(displayState(data))"
              dot
            >
              {{ orderStateLabel(displayState(data)) }}
            </CwaUiBadge>
          </CwaAdminListCell>
        </CwaAdminListRow>
      </template>
    </CwaAdminList>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useCwa, useCwaQueryBoundModel, useRoute, useRouter } from '#imports'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { displayState, fullName, money, ORDER_STATES, orderStateLabel, orderStateTone, shortDate } from './format'

const AFTER = 'createdAt[after]'
const BEFORE = 'createdAt[before]'
const END_OF_DAY = 'T23:59:59'

const $cwa = useCwa()
const { locale } = useEcommerceConfig()
const route = useRoute()
const router = useRouter()

const appOriginProblem = ref<string | null>(null)

onMounted(async () => {
  try {
    const { response } = $cwa.fetch({ path: '/shop_status', noQuery: true })
    appOriginProblem.value = ((await response)._data as { appOriginProblem?: string | null } | undefined)?.appOriginProblem ?? null
  }
  catch {
    appOriginProblem.value = null
  }
})

const columns = [
  { label: 'Order' },
  { label: 'Date', sort: 'createdAt' },
  { label: 'Customer', width: 'minmax(0,1fr)' },
  { label: 'Total', sort: 'total', align: 'end' as const },
  { label: 'State' },
]

const stateOptions = ORDER_STATES.map(state => ({ label: orderStateLabel(state), value: state }))

const { model: stateModel } = useCwaQueryBoundModel('state[]', { defaultValue: [] })
const states = computed({
  get: () => (stateModel.value ?? []) as string[],
  set: (value: string[] | null | undefined) => {
    stateModel.value = value ?? []
  },
})

function day(value: unknown) {
  return typeof value === 'string' && value ? value.slice(0, 10) : undefined
}

const dates = computed({
  get: () => {
    const after = day(route.query[AFTER])
    const before = day(route.query[BEFORE])
    return after && before ? [after, before] as [string, string] : null
  },
  set: (range: [string, string] | null | undefined) => {
    const { [AFTER]: _after, [BEFORE]: _before, ...query } = route.query
    const [after, before] = range ?? []
    router.replace({ query: after && before ? { ...query, [AFTER]: after, [BEFORE]: `${before}${END_OF_DAY}` } : query })
  },
})
</script>

<style scoped>
.ecommerce-orders__warning {
  margin: 0 1rem 1.5rem;
}

@media (min-width: 640px) {
  .ecommerce-orders__warning {
    margin-inline: 2rem;
  }
}
</style>
