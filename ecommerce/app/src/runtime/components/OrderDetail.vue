<template>
  <div class="ecommerce-order-detail">
    <p
      v-if="loading"
      role="status"
    >
      Loading your order…
    </p>
    <p
      v-else-if="failure"
      role="alert"
    >
      {{ failure }}
    </p>
    <template v-else-if="order">
      <ul class="ecommerce-order-detail__meta mb-4 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
        <li v-if="order.createdAt">
          {{ formatShortDate(order.createdAt, locale) }}
        </li>
        <li>
          <EcommerceOrderStateBadge :state="displayState(order)" />
        </li>
        <li>{{ order.currency }}</li>
      </ul>
      <NuxtLink
        v-if="order.state === 'awaiting_payment'"
        data-action="pay"
        :to="`${checkoutPath}?order=${orderIdOf(order['@id'])}`"
        :class="[payClass, 'mb-4']"
      >
        Pay
      </NuxtLink>
      <div :class="cardClass">
        <section
          v-if="billing.length"
          :aria-labelledby="headingId('billing')"
          class="ecommerce-order-detail__billing mb-4"
        >
          <h2
            :id="headingId('billing')"
            :class="headingClass"
          >
            Billing address
          </h2>
          <address class="not-italic">
            <template
              v-for="(part, index) of billing"
              :key="index"
            >
              {{ part }}<br>
            </template>
          </address>
        </section>
        <div class="overflow-x-auto">
          <table class="ecommerce-order-detail__items w-full border-separate border-spacing-0 border border-[var(--ecommerce-divider,rgb(0_0_0/0.1))] rounded-[var(--ecommerce-radius,0)] text-left">
            <thead>
              <tr>
                <th
                  scope="col"
                  :class="headerClass"
                >
                  Item
                </th>
                <th
                  scope="col"
                  :class="headerClass"
                >
                  Price
                </th>
                <th
                  scope="col"
                  :class="[headerClass, 'text-center']"
                >
                  Qty
                </th>
                <th
                  scope="col"
                  :class="[headerClass, 'text-right']"
                >
                  Subtotal
                </th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(line, index) of order.lines"
                :key="`${index}-${line.sku}`"
              >
                <td :class="cellClass">
                  <span class="block font-bold">{{ line.title }}</span>
                  <span class="block text-sm opacity-75">{{ line.format }}</span>
                  <span
                    v-if="lineDownloads(line).length"
                    class="mt-2 flex flex-wrap gap-2"
                  >
                    <EcommerceDownloadButton
                      v-for="item of lineDownloads(line)"
                      :key="item['@id']"
                      :download="item"
                      label="Download file"
                      :button-class="downloadClass"
                    />
                  </span>
                  <span
                    v-if="config.downloadNotice && lineDownloads(line).length"
                    class="ecommerce-order-detail__download-notice mt-2 block text-sm"
                  >{{ config.downloadNotice }}</span>
                </td>
                <td :class="[cellClass, 'tabular-nums']">
                  <EcommercePrice
                    :amount="line.unitPrice"
                    :currency="order.currency"
                  />
                </td>
                <td :class="[cellClass, 'text-center tabular-nums']">
                  {{ line.quantity }}
                </td>
                <td :class="[cellClass, 'text-right tabular-nums']">
                  <EcommercePrice
                    :amount="line.subtotal"
                    :currency="order.currency"
                  />
                </td>
              </tr>
            </tbody>
            <tfoot class="font-bold">
              <tr>
                <td
                  colspan="3"
                  :class="[cellClass, 'text-right']"
                >
                  Subtotal:
                </td>
                <td :class="[cellClass, 'text-right tabular-nums']">
                  <EcommercePrice
                    :amount="order.subtotal"
                    :currency="order.currency"
                  />
                </td>
              </tr>
              <tr v-if="order.discount > 0">
                <td
                  colspan="3"
                  :class="[cellClass, 'text-right']"
                >
                  Discount<template v-if="order.couponCode">
                    ({{ order.couponCode }})
                  </template>:
                </td>
                <td :class="[cellClass, 'text-right tabular-nums']">
                  −<EcommercePrice
                    :amount="order.discount"
                    :currency="order.currency"
                  />
                </td>
              </tr>
              <tr v-if="order.postage">
                <td
                  colspan="3"
                  :class="[cellClass, 'text-right']"
                >
                  Postage:
                </td>
                <td :class="[cellClass, 'text-right tabular-nums']">
                  <EcommercePrice
                    :amount="order.postage"
                    :currency="order.currency"
                  />
                </td>
              </tr>
              <tr>
                <td
                  colspan="3"
                  :class="[cellClass, 'text-right']"
                >
                  Total:
                </td>
                <td :class="[cellClass, 'text-right tabular-nums']">
                  <EcommercePrice
                    :amount="order.total"
                    :currency="order.currency"
                  />
                </td>
              </tr>
            </tfoot>
          </table>
        </div>
        <p
          v-if="vatLabel"
          class="mt-2 text-right text-sm opacity-75"
        >
          {{ vatLabel }}
        </p>
        <section
          v-if="order.payments.length"
          :aria-labelledby="headingId('payments')"
          class="ecommerce-order-detail__payments mt-4"
        >
          <h2
            :id="headingId('payments')"
            :class="headingClass"
          >
            Payments
          </h2>
          <ul class="flex flex-col gap-2">
            <li
              v-for="(payment, index) of order.payments"
              :key="index"
              class="flex flex-wrap items-center gap-x-3 gap-y-1"
            >
              <span v-if="paymentDescription(payment)">{{ paymentDescription(payment) }}</span>
              <EcommercePrice
                class="tabular-nums"
                :amount="payment.amount"
                :currency="payment.currency"
              />
              <span class="text-sm opacity-75">{{ paymentStatusLabel(payment.status) }}</span>
              <time
                v-if="formatDateTime(payment.requestedAt, locale)"
                class="text-sm opacity-75"
                :datetime="payment.requestedAt ?? undefined"
              >{{ formatDateTime(payment.requestedAt, locale) }}</time>
              <span
                v-if="formatDateTime(payment.refundedAt, locale)"
                class="text-sm opacity-75"
              >Refunded {{ formatDateTime(payment.refundedAt, locale) }}</span>
            </li>
          </ul>
        </section>
        <EcommerceOrderNotes
          v-if="order.notes"
          :notes="order.notes"
          :heading-class="headingClass"
          class="mt-4"
        />
      </div>
      <div
        v-if="hasReceipt"
        class="mt-4 flex flex-wrap items-center gap-4"
      >
        <NuxtLink
          :to="`${accountPath}/orders/${orderIdOf(order['@id'])}/receipt`"
          :class="linkClass"
        >
          View your receipt
        </NuxtLink>
        <EcommerceReceiptButton :order-id="orderIdOf(order['@id'])" />
      </div>
      <ul
        v-if="order.refunds?.length"
        data-part="refunds"
        class="mt-4 flex flex-col gap-2"
      >
        <li
          v-for="refund of order.refunds"
          :key="refund.number"
          class="flex flex-wrap items-center gap-4"
        >
          <span><EcommercePrice
            :amount="refund.amount"
            :currency="order.currency"
          /> refunded {{ formatDateTime(refund.refundedAt, locale) }}<template v-if="refund.reason">: {{ refund.reason }}</template></span>
          <EcommerceReceiptButton
            :order-id="orderIdOf(order['@id'])"
            :refund="refund.number"
          />
        </li>
      </ul>
      <p
        v-if="downloadsFailed"
        role="alert"
        class="mt-3 text-sm text-[var(--ecommerce-error,#b91c1c)]"
      >
        Your downloads could not be loaded. Please try again.
      </p>
      <slot :order="order" />
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, useId, watch } from 'vue'
import { navigateTo } from '#imports'
import { createAccountApi } from '../account/api'
import type { DownloadResource } from '../account/types'
import { createApiRequest } from '../basket/api'
import { isUuid, orderIdOf } from '../checkout/api'
import { addressLines } from '../checkout/billing'
import type { OrderLine, OrderResource } from '../checkout/types'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { errorStatus } from '../utils/errors'
import { displayState, formatDateTime, formatShortDate, orderStateLabel, paymentDescription } from '../utils/order'
import EcommerceDownloadButton from './DownloadButton.vue'
import EcommerceOrderNotes from './OrderNotes.vue'
import EcommerceOrderStateBadge from './OrderStateBadge.vue'
import EcommercePrice from './Price.vue'
import EcommerceReceiptButton from './ReceiptButton.vue'

const props = withDefaults(defineProps<{
  orderId: string
  headingClass?: string
  linkClass?: string
  cardClass?: string
  headerClass?: string
  cellClass?: string
  payClass?: string
  downloadClass?: string
}>(), {
  headingClass: 'mb-2 text-lg font-bold',
  linkClass: 'text-[var(--ecommerce-link,inherit)] underline underline-offset-2',
  cardClass: 'border border-[var(--ecommerce-card-border,rgb(0_0_0/0.1))] rounded-[var(--ecommerce-radius,0)] p-4',
  headerClass: 'border-b border-[var(--ecommerce-divider,rgb(0_0_0/0.1))] bg-[var(--ecommerce-hover,rgb(0_0_0/0.03))] px-3 py-2 font-bold',
  cellClass: 'border-b border-[var(--ecommerce-divider,rgb(0_0_0/0.1))] px-3 py-2 align-top',
  payClass: 'inline-block bg-[var(--ecommerce-primary,#000)] text-[var(--ecommerce-on-primary,#fff)] rounded-[var(--ecommerce-radius,0)] px-4 py-2',
  downloadClass: undefined,
})

const emit = defineEmits<{ loaded: [order: OrderResource] }>()

const NOT_FOUND = 'We could not find this order in your account.'
const LOAD_FAILED = 'Your order could not be loaded. Please try again.'
const PAYMENT_STATUSES: Record<string, string> = {
  succeeded: 'Completed',
  failed: 'Failed',
  refunded: 'Refunded',
  abandoned: 'Cancelled',
  pending: 'Processing',
  challenge: 'Processing',
  new: 'New',
}

const config = useEcommerceConfig()
const { accountPath, checkoutPath, locale, vatLabel } = config
const account = createAccountApi(createApiRequest(config.apiUrl))
const order = ref<OrderResource | null>(null)
const downloads = ref<DownloadResource[]>([])
const downloadsFailed = ref(false)
const loading = ref(true)
const failure = ref<string | null>(null)
const id = useId()

const billing = computed(() => addressLines(order.value?.billingAddress, locale))
const hasReceipt = computed(() => ['paid', 'refunded'].includes(order.value?.state ?? ''))

function headingId(part: string) {
  return `ecommerce-order-${part}-${id}`
}

function paymentStatusLabel(status: string) {
  return PAYMENT_STATUSES[status] ?? orderStateLabel(status)
}

function lineDownloads(line: OrderLine): DownloadResource[] {
  const skus = [line.sku, ...(line.componentSkus ?? [])]
  return downloads.value.filter(item => skus.includes(item.sku)).sort((a, b) => skus.indexOf(a.sku) - skus.indexOf(b.sku) || a.title.localeCompare(b.title))
}

async function findByNumber(number: string): Promise<OrderResource | null> {
  if (!/^[A-Za-z0-9-]{1,32}$/.test(number)) {
    return null
  }
  return (await account.orderByNumber(number)).member?.[0] ?? null
}

async function loadDownloads(current: OrderResource) {
  downloads.value = []
  downloadsFailed.value = false
  if (current.state !== 'paid') {
    return
  }
  try {
    downloads.value = (await account.downloads(current['@id'])).member ?? []
  }
  catch {
    downloadsFailed.value = true
  }
}

async function load() {
  loading.value = true
  failure.value = null
  order.value = null
  try {
    if (!isUuid(props.orderId)) {
      const found = await findByNumber(props.orderId)
      if (!found) {
        failure.value = NOT_FOUND
        return
      }
      await navigateTo(`${accountPath}/orders/${orderIdOf(found['@id'])}`, { replace: true })
      return
    }
    const loaded = await account.order(props.orderId)
    order.value = loaded
    emit('loaded', loaded)
    await loadDownloads(loaded)
  }
  catch (thrown) {
    const status = errorStatus(thrown)
    failure.value = status === 404 || status === 403 || status === 401 ? NOT_FOUND : LOAD_FAILED
  }
  finally {
    loading.value = false
  }
}

onMounted(load)
watch(() => props.orderId, load)
</script>
