<template>
  <div class="ecommerce-order-list">
    <p
      v-if="loading"
      role="status"
    >
      Loading your orders…
    </p>
    <template v-else>
      <p
        v-if="!orders.length && !failure"
        class="ecommerce-order-list__empty"
      >
        {{ emptyText }}
      </p>
      <div
        v-if="orders.length"
        class="overflow-x-auto"
      >
        <table class="ecommerce-order-list__table w-full border-separate border-spacing-0 border border-[var(--ecommerce-divider,rgb(0_0_0/0.1))] rounded-[var(--ecommerce-radius,0)] text-left">
          <thead>
            <tr>
              <th
                v-for="label of columns"
                :key="label"
                scope="col"
                :class="headerClass"
              >
                {{ label }}
              </th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="order of orders"
              :key="order['@id']"
            >
              <td :class="cellClass">
                #{{ order.number }}
              </td>
              <td :class="cellClass">
                {{ formatShortDate(order.createdAt, locale) }}
              </td>
              <td :class="cellClass">
                {{ customerName(order) }}
              </td>
              <td :class="[cellClass, 'tabular-nums']">
                <EcommercePrice
                  :amount="order.total"
                  :currency="order.currency"
                />
              </td>
              <td :class="cellClass">
                <EcommerceOrderStateBadge :state="displayState(order)" />
              </td>
              <td :class="cellClass">
                <span class="flex flex-wrap gap-2">
                  <NuxtLink
                    :to="`${accountPath}/orders/${orderIdOf(order['@id'])}`"
                    :class="showClass"
                  >Show</NuxtLink>
                  <NuxtLink
                    v-if="order.state === 'awaiting_payment'"
                    :to="`${checkoutPath}?order=${orderIdOf(order['@id'])}`"
                    :class="payClass"
                  >Pay</NuxtLink>
                </span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <nav
        v-if="lastPage > 1"
        aria-label="Pages"
        class="ecommerce-order-list__pages mt-4"
      >
        <ul class="flex flex-wrap">
          <li v-if="page > 1">
            <NuxtLink
              :to="pagePath(page - 1)"
              :class="pageClass"
            >
              Previous
            </NuxtLink>
          </li>
          <li
            v-for="number of lastPage"
            :key="number"
          >
            <NuxtLink
              :to="pagePath(number)"
              :aria-current="number === page ? 'page' : undefined"
              :class="[pageClass, number === page ? currentPageClass : undefined]"
            >
              {{ number }}
            </NuxtLink>
          </li>
          <li v-if="page < lastPage">
            <NuxtLink
              :to="pagePath(page + 1)"
              :class="pageClass"
            >
              Next
            </NuxtLink>
          </li>
        </ul>
      </nav>
      <p
        v-if="failure"
        role="alert"
        class="mt-3 text-sm text-[var(--ecommerce-error,#b91c1c)]"
      >
        {{ failure }}
      </p>
    </template>
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { createAccountApi } from '../account/api'
import { createApiRequest } from '../basket/api'
import { orderIdOf } from '../checkout/api'
import type { OrderResource } from '../checkout/types'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { displayState, formatShortDate, pageNumber } from '../utils/order'
import EcommerceOrderStateBadge from './OrderStateBadge.vue'
import EcommercePrice from './Price.vue'

const props = withDefaults(defineProps<{
  page?: number
  emptyText?: string
  headerClass?: string
  cellClass?: string
  showClass?: string
  payClass?: string
  pageClass?: string
  currentPageClass?: string
}>(), {
  page: 1,
  emptyText: 'There are no results to display',
  headerClass: 'border-b border-[var(--ecommerce-divider,rgb(0_0_0/0.1))] bg-[var(--ecommerce-hover,rgb(0_0_0/0.03))] px-3 py-2 font-bold',
  cellClass: 'border-b border-[var(--ecommerce-divider,rgb(0_0_0/0.1))] px-3 py-2 align-middle',
  showClass: 'inline-block border border-[var(--ecommerce-border,rgb(0_0_0/0.3))] rounded-[var(--ecommerce-radius,0)] px-2 py-1 text-sm',
  payClass: 'inline-block border border-[var(--ecommerce-primary,#000)] text-[var(--ecommerce-primary,#000)] rounded-[var(--ecommerce-radius,0)] px-2 py-1 text-sm hover:bg-[var(--ecommerce-primary,#000)] hover:text-[var(--ecommerce-on-primary,#fff)]',
  pageClass: 'block border border-[var(--ecommerce-divider,rgb(0_0_0/0.1))] -ml-px px-3 py-2 text-[var(--ecommerce-link,inherit)]',
  currentPageClass: 'bg-[var(--ecommerce-link,#000)] text-[var(--ecommerce-on-primary,#fff)]',
})

const LOAD_FAILED = 'Your orders could not be loaded. Please try again.'

const config = useEcommerceConfig()
const { accountPath, checkoutPath, locale } = config
const columns = ['Number', 'Date', 'Name', 'Total', 'State', 'Actions']
const account = createAccountApi(createApiRequest(config.apiUrl))
const orders = ref<OrderResource[]>([])
const lastPage = ref(1)
const loading = ref(true)
const failure = ref<string | null>(null)

function customerName(order: OrderResource): string {
  return [order.billingAddress?.firstName, order.billingAddress?.lastName].filter(Boolean).join(' ')
}

function pagePath(number: number): string {
  return `${accountPath}/orders?page=${number}`
}

async function load() {
  loading.value = true
  failure.value = null
  try {
    const collection = await account.orders(props.page)
    orders.value = collection.member ?? []
    lastPage.value = Math.max(pageNumber(collection.view?.last) ?? 1, props.page)
  }
  catch {
    orders.value = []
    failure.value = LOAD_FAILED
  }
  finally {
    loading.value = false
  }
}

onMounted(load)
watch(() => props.page, load)
</script>
