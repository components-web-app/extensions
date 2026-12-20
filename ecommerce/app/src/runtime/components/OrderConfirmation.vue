<template>
  <div class="ecommerce-order-confirmation">
    <p
      v-if="loading"
      role="status"
    >
      Loading your order…
    </p>
    <EcommerceNotice
      v-else-if="failure"
      tone="error"
      :title="failure === NOT_FOUND ? 'Order not found' : 'Something went wrong'"
      large
    >
      <p>{{ failure }}</p>
      <div class="mt-4">
        <button
          v-if="failure !== NOT_FOUND"
          type="button"
          data-action="retry"
          :class="buttonClass"
          @click="load"
        >
          Try again
        </button>
        <NuxtLink
          v-else
          :to="config.accountPath"
          :class="buttonClass"
        >
          Go to your account
        </NuxtLink>
      </div>
    </EcommerceNotice>
    <template v-else-if="order && result">
      <EcommerceNotice
        class="mb-8"
        :tone="result.tone"
        :title="result.title"
        large
      >
        <p>{{ result.message }}</p>
        <div
          v-if="payOffline?.instructions"
          class="ecommerce-order-confirmation__instructions mt-3 whitespace-pre-line font-bold"
        >
          {{ payOffline.instructions }}
        </div>
        <p class="mt-2">
          Order number: <strong>{{ order.number }}</strong>
        </p>
        <div
          v-if="result.payable"
          class="mt-4"
        >
          <NuxtLink
            data-action="retry-payment"
            :to="checkoutPath"
            :class="buttonClass"
          >
            {{ lastPayment ? 'Try paying again' : 'Go to the checkout' }}
          </NuxtLink>
        </div>
      </EcommerceNotice>
      <section
        v-if="paid"
        class="ecommerce-order-confirmation__downloads mb-8"
      >
        <template v-if="downloads.length">
          <h2 class="mb-2 text-xl font-bold">
            Your downloads
          </h2>
          <ul class="mb-2 flex flex-col gap-3">
            <li
              v-for="item of downloads"
              :key="item['@id']"
              class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2"
            >
              <span>{{ item.title }} <span class="text-sm opacity-75">{{ item.format }}</span></span>
              <EcommerceDownloadButton
                :download="item"
                label="Download file"
                :button-class="`${buttonClass} disabled:opacity-50`"
              />
            </li>
          </ul>
          <p
            v-if="config.downloadNotice"
            class="mb-2 text-sm"
          >
            {{ config.downloadNotice }}
          </p>
          <p class="mb-4">
            You can also download your files at any time from the order in your account.
          </p>
        </template>
        <p
          v-else-if="downloadsFailed"
          role="alert"
          class="mb-4"
        >
          Your downloads could not be loaded here. Open your order to download them.
        </p>
        <div class="flex flex-wrap items-start gap-3">
          <NuxtLink
            data-action="view-order"
            :to="`${config.accountPath}/orders/${orderIdOf(order['@id'])}`"
            :class="SECONDARY"
          >
            View your order
          </NuxtLink>
          <EcommerceReceiptButton
            :order-id="orderIdOf(order['@id'])"
            :button-class="SECONDARY"
          />
        </div>
      </section>
      <h2 class="text-xl font-bold">
        {{ paid ? 'What you bought' : 'Your order' }}
      </h2>
      <EcommerceOrderSummary :order="order" />
      <EcommerceOrderNotes
        v-if="order.notes"
        :notes="order.notes"
        class="mt-6"
      />
      <slot :order="order" />
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { createAccountApi } from '../account/api'
import type { DownloadResource } from '../account/types'
import { useCwa } from '#imports'
import { createApiRequest } from '../basket/api'
import { createCheckoutApi, isOrderId, orderIdOf } from '../checkout/api'
import type { OrderResource } from '../checkout/types'
import { useBasket } from '../composables/useBasket'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { errorStatus } from '../utils/errors'
import EcommerceDownloadButton from './DownloadButton.vue'
import EcommerceNotice, { type NoticeTone } from './Notice.vue'
import EcommerceOrderNotes from './OrderNotes.vue'
import EcommerceOrderSummary from './OrderSummary.vue'
import EcommerceReceiptButton from './ReceiptButton.vue'

const props = withDefaults(defineProps<{
  orderId: string
  buttonClass?: string
}>(), {
  buttonClass: 'inline-block bg-[var(--ecommerce-primary,#000)] text-[var(--ecommerce-on-primary,#fff)] rounded-[var(--ecommerce-radius,0)] px-4 py-2',
})

const SECONDARY = 'border border-[var(--ecommerce-border,rgb(0_0_0/0.3))] rounded-[var(--ecommerce-radius,0)] px-4 py-2 disabled:opacity-50'
const NOT_FOUND = 'We could not find this order. Sign in with the account you ordered with to see it.'

const config = useEcommerceConfig()
const { checkoutPath } = config
const request = createApiRequest(config.apiUrl)
const checkout = createCheckoutApi(request)
const account = createAccountApi(request)
const basket = useBasket()
const order = ref<OrderResource | null>(null)
const downloads = ref<DownloadResource[]>([])
const downloadsFailed = ref(false)
const loading = ref(true)
const failure = ref<string | null>(null)

const IN_PROGRESS = ['new', 'pending', 'challenge']
const CHECK_EVERY = 10_000
const CHECK_FOR = 15 * 60_000

const paid = computed(() => order.value?.state === 'paid')
const lastPayment = computed(() => order.value?.payments.at(-1) ?? null)
const payOffline = computed(() => {
  const payment = lastPayment.value
  return order.value?.state === 'awaiting_payment' && payment?.kind === 'offline' && payment.status === 'pending' ? payment : null
})

const confirming = computed(() => order.value?.state === 'awaiting_payment' && !payOffline.value && IN_PROGRESS.includes(lastPayment.value?.status ?? ''))

interface Result {
  tone: NoticeTone
  title: string
  message: string
  payable?: boolean
}

const result = computed<Result | null>(() => {
  const current = order.value
  if (!current) {
    return null
  }
  if (paid.value) {
    return { tone: 'success', title: current.total > 0 ? 'Payment successful' : 'Order complete', message: `Thank you for your order. We’ve sent a confirmation to ${current.email}.` }
  }
  if (payOffline.value) {
    return { tone: 'info', title: 'Order placed', message: `Thank you for your order. To complete it, pay by ${payOffline.value.methodName || payOffline.value.label}:` }
  }
  if (confirming.value) {
    return { tone: 'warning', title: 'Confirming your payment', message: 'Please don’t pay again. This can take a few minutes, and this page updates by itself.' }
  }
  if (current.state === 'refunded') {
    return { tone: 'info', title: 'Order refunded', message: 'This order has been refunded.' }
  }
  if (current.state === 'cancelled') {
    return { tone: 'error', title: 'Order cancelled', message: 'This order was cancelled.' }
  }
  if (lastPayment.value?.status === 'failed') {
    return { tone: 'error', title: 'Payment unsuccessful', message: 'Your payment did not go through, so your order is not complete. You can try again or choose another way to pay.', payable: true }
  }
  if (lastPayment.value) {
    return { tone: 'error', title: 'Payment not completed', message: 'We did not receive your payment, so your order is not complete. You can try again or choose another way to pay.', payable: true }
  }
  return { tone: 'warning', title: 'Payment needed', message: 'We have not received payment for this order yet.', payable: true }
})

async function loadDownloads(orderIri: string) {
  try {
    const found = (await account.downloads(orderIri)).member ?? []
    if (order.value?.['@id'] === orderIri) {
      downloads.value = found
    }
  }
  catch {
    downloadsFailed.value = order.value?.['@id'] === orderIri
  }
}

let timer: ReturnType<typeof setTimeout> | undefined
let checkUntil = 0
let loads = 0

function settled() {
  if (paid.value && order.value) {
    basket.load().catch(() => undefined)
    void loadDownloads(order.value['@id'])
  }
  else if (confirming.value && Date.now() < checkUntil) {
    timer = setTimeout(check, CHECK_EVERY)
  }
}

async function check() {
  const id = props.orderId
  const latest = await checkout.orderById(id).catch(() => null)
  if (id !== props.orderId || !checkUntil) {
    return
  }
  order.value = latest ?? order.value
  settled()
}

function stopChecking() {
  clearTimeout(timer)
  checkUntil = 0
}

async function load() {
  const run = ++loads
  stopChecking()
  checkUntil = Date.now() + CHECK_FOR
  downloads.value = []
  downloadsFailed.value = false
  loading.value = true
  failure.value = null
  order.value = null
  if (!isOrderId(props.orderId)) {
    failure.value = NOT_FOUND
    loading.value = false
    return
  }
  try {
    const found = await checkout.orderById(props.orderId)
    if (run !== loads) {
      return
    }
    order.value = found
    settled()
  }
  catch (thrown) {
    if (run !== loads) {
      return
    }
    const status = errorStatus(thrown)
    failure.value = status === 404 || status === 401 || status === 403 ? NOT_FOUND : 'Your order could not be loaded. Please try again.'
  }
  finally {
    if (run === loads) {
      loading.value = false
    }
  }
}

function signedOut() {
  loads++
  stopChecking()
  order.value = null
  downloads.value = []
  downloadsFailed.value = false
  failure.value = NOT_FOUND
  loading.value = false
}

onMounted(load)
onBeforeUnmount(stopChecking)
watch(() => props.orderId, load)
watch(useCwa().auth.signedIn, (now, before) => {
  if (before && !now) {
    signedOut()
  }
})
</script>
