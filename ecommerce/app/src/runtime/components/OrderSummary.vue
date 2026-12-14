<template>
  <div class="ecommerce-order-summary">
    <ul class="divide-y divide-[var(--ecommerce-divider,rgb(0_0_0/0.1))]">
      <li
        v-for="(line, index) of order.lines"
        :key="`${index}-${line.sku}`"
        class="flex flex-wrap items-center gap-x-4 gap-y-1 py-3"
      >
        <span class="flex grow flex-col">
          <span>{{ line.title }}</span>
          <span class="text-sm opacity-75">{{ line.format }}</span>
        </span>
        <span
          v-if="line.quantity > 1"
          class="tabular-nums"
        >× {{ line.quantity }}</span>
        <EcommercePrice
          class="tabular-nums"
          :amount="line.total"
          :currency="order.currency"
        />
      </li>
    </ul>
    <dl class="mt-4 border-t border-[var(--ecommerce-divider,rgb(0_0_0/0.1))] pt-2">
      <div
        v-if="order.discount > 0"
        class="flex justify-between gap-4 py-1"
      >
        <dt>Discount<template v-if="order.couponCode"> ({{ order.couponCode }})</template></dt>
        <dd>
          −<EcommercePrice
            :amount="order.discount"
            :currency="order.currency"
          />
        </dd>
      </div>
      <div
        v-if="order.postage"
        class="flex justify-between gap-4 py-1"
      >
        <dt>Postage</dt>
        <dd>
          <EcommercePrice
            :amount="order.postage"
            :currency="order.currency"
          />
        </dd>
      </div>
      <div class="flex justify-between gap-4 py-1 font-bold">
        <dt>Total</dt>
        <dd>
          <EcommercePrice
            :amount="order.total"
            :currency="order.currency"
          />
        </dd>
      </div>
    </dl>
    <p
      v-if="vatLabel"
      class="text-sm opacity-75"
    >
      {{ vatLabel }}
    </p>
    <p
      v-if="card"
      class="mt-2 text-sm"
    >
      Paid by {{ card }}
    </p>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import type { OrderResource } from '../checkout/types'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { cardDescription } from '../utils/order'
import EcommercePrice from './Price.vue'

const props = defineProps<{ order: OrderResource }>()

const { vatLabel } = useEcommerceConfig()
const card = computed(() => cardDescription(props.order.payments.find(payment => payment.status === 'succeeded')))
</script>
