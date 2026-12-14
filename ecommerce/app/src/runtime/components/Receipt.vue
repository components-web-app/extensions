<template>
  <div class="ecommerce-receipt-view">
    <p
      v-if="loading"
      role="status"
    >
      Loading your receipt…
    </p>
    <p
      v-else-if="failure"
      role="alert"
    >
      {{ failure }}
    </p>
    <article
      v-else-if="receipt"
      class="ecommerce-receipt flex flex-col gap-6"
    >
      <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
          <component
            :is="titleTag"
            :class="titleClass"
          >
            Receipt {{ receipt.number }}
          </component>
          <p v-if="receipt.paidAt">
            Paid on {{ formatDate(receipt.paidAt, locale) }}
          </p>
        </div>
        <div class="ecommerce-receipt__print flex flex-wrap gap-2 print:hidden">
          <EcommerceReceiptButton
            :order-id="orderId"
            :button-class="buttonClass"
          />
          <button
            type="button"
            data-action="print"
            :class="buttonClass"
            @click="print"
          >
            Print this receipt
          </button>
        </div>
      </div>
      <ul
        v-if="receipt.refunds?.length"
        data-part="refunds"
        class="ecommerce-receipt__print flex flex-col gap-2 print:hidden"
      >
        <li
          v-for="(refund, index) of receipt.refunds"
          :key="refund.number"
          class="flex flex-wrap items-center gap-4"
        >
          <span><strong><EcommercePrice
            :amount="refund.amount"
            :currency="receipt.currency"
          /> refunded on {{ formatDate(refund.refundedAt, locale) }}</strong><template v-if="refund.reason">: {{ refund.reason }}</template></span>
          <EcommerceReceiptButton
            :order-id="orderId"
            :refund="index + 1"
            :button-class="buttonClass"
          />
        </li>
      </ul>

      <div class="grid gap-6 sm:grid-cols-2">
        <section data-part="seller">
          <h2 :class="headingClass">
            From
          </h2>
          <p v-if="receipt.seller.name">
            {{ receipt.seller.name }}
          </p>
          <p
            v-for="(part, index) of receipt.seller.address"
            :key="index"
          >
            {{ part }}
          </p>
          <p v-if="receipt.seller.vatNumber">
            VAT number: {{ receipt.seller.vatNumber }}
          </p>
        </section>
        <section data-part="buyer">
          <h2 :class="headingClass">
            To
          </h2>
          <address class="not-italic">
            <template
              v-for="(part, index) of buyer"
              :key="index"
            >
              {{ part }}<br>
            </template>
          </address>
          <p v-if="receipt.email">
            {{ receipt.email }}
          </p>
        </section>
      </div>

      <table class="w-full border-collapse text-left">
        <thead>
          <tr class="border-b border-[var(--ecommerce-divider-strong,rgb(0_0_0/0.2))]">
            <th
              scope="col"
              class="py-2 pr-4"
            >
              Item
            </th>
            <th
              scope="col"
              class="py-2 pr-4 text-right"
            >
              Qty
            </th>
            <th
              scope="col"
              class="py-2 pr-4 text-right"
            >
              Unit price
            </th>
            <th
              scope="col"
              class="py-2 text-right"
            >
              Total
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="(line, index) of receipt.lines"
            :key="index"
            class="border-b border-[var(--ecommerce-divider,rgb(0_0_0/0.1))] align-top"
          >
            <td class="py-2 pr-4">
              <span class="block">{{ line.title }}</span><span class="block text-sm opacity-75">{{ line.format }}</span>
            </td>
            <td class="py-2 pr-4 text-right tabular-nums">
              {{ line.quantity }}
            </td>
            <td class="py-2 pr-4 text-right tabular-nums">
              <EcommercePrice
                :amount="line.unitPrice"
                :currency="receipt.currency"
              />
            </td>
            <td class="py-2 text-right tabular-nums">
              <EcommercePrice
                :amount="line.total"
                :currency="receipt.currency"
              />
            </td>
          </tr>
        </tbody>
      </table>

      <dl class="ml-auto w-full max-w-xs">
        <div class="flex justify-between gap-4 py-1">
          <dt>Subtotal</dt>
          <dd>
            <EcommercePrice
              :amount="receipt.subtotal"
              :currency="receipt.currency"
            />
          </dd>
        </div>
        <div
          v-if="receipt.discount > 0"
          class="flex justify-between gap-4 py-1"
        >
          <dt>Discount<template v-if="receipt.couponCode"> ({{ receipt.couponCode }})</template></dt>
          <dd>
            −<EcommercePrice
              :amount="receipt.discount"
              :currency="receipt.currency"
            />
          </dd>
        </div>
        <div
          v-if="receipt.postage"
          class="flex justify-between gap-4 py-1"
        >
          <dt>Postage</dt>
          <dd>
            <EcommercePrice
              :amount="receipt.postage"
              :currency="receipt.currency"
            />
          </dd>
        </div>
        <div class="flex justify-between gap-4 border-t border-[var(--ecommerce-divider-strong,rgb(0_0_0/0.2))] py-1 font-bold">
          <dt>Total</dt>
          <dd>
            <EcommercePrice
              :amount="receipt.total"
              :currency="receipt.currency"
            />
          </dd>
        </div>
      </dl>

      <div class="text-sm">
        <p v-if="receipt.vatWording">
          {{ receipt.vatWording }}
        </p>
        <p v-if="card">
          Paid by {{ card }}
        </p>
      </div>
    </article>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { createAccountApi } from '../account/api'
import type { ReceiptResource } from '../account/types'
import { createApiRequest } from '../basket/api'
import { isOrderId } from '../checkout/api'
import { addressLines } from '../checkout/billing'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { errorStatus } from '../utils/errors'
import { cardDescription, formatDate } from '../utils/order'
import EcommercePrice from './Price.vue'
import EcommerceReceiptButton from './ReceiptButton.vue'

const props = withDefaults(defineProps<{
  orderId: string
  titleTag?: 'h1' | 'h2'
  titleClass?: string
  headingClass?: string
  buttonClass?: string
}>(), {
  titleTag: 'h1',
  titleClass: 'text-3xl font-bold',
  headingClass: 'mb-1 text-sm font-bold uppercase tracking-wide opacity-75',
  buttonClass: 'border border-[var(--ecommerce-border,rgb(0_0_0/0.3))] rounded-[var(--ecommerce-radius,0)] px-4 py-1.5',
})

const NO_RECEIPT = 'There is no receipt for this order. An order has a receipt once it is paid.'
const LOAD_FAILED = 'Your receipt could not be loaded. Please try again.'

const config = useEcommerceConfig()
const { locale } = config
const account = createAccountApi(createApiRequest(config.apiUrl))
const receipt = ref<ReceiptResource | null>(null)
const loading = ref(true)
const failure = ref<string | null>(null)

const buyer = computed(() => addressLines(receipt.value?.billingAddress, locale))
const card = computed(() => cardDescription(receipt.value?.payment))

function print() {
  window.print()
}

async function load() {
  loading.value = true
  failure.value = null
  receipt.value = null
  try {
    if (!isOrderId(props.orderId)) {
      failure.value = NO_RECEIPT
      return
    }
    receipt.value = await account.receipt(props.orderId)
  }
  catch (thrown) {
    const status = errorStatus(thrown)
    failure.value = status === 404 || status === 403 || status === 401 ? NO_RECEIPT : LOAD_FAILED
  }
  finally {
    loading.value = false
  }
}

onMounted(load)
watch(() => props.orderId, load)
</script>

<style>
@media print {
  body:has(.ecommerce-receipt) * {
    visibility: hidden;
  }

  body:has(.ecommerce-receipt) .ecommerce-receipt,
  body:has(.ecommerce-receipt) .ecommerce-receipt * {
    visibility: visible;
  }

  body:has(.ecommerce-receipt) .ecommerce-receipt .ecommerce-receipt__print {
    display: none;
  }

  body:has(.ecommerce-receipt) .ecommerce-receipt {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    color: #000;
    background: #fff;
  }
}
</style>
