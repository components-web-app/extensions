<template>
  <section
    class="ecommerce-basket-summary"
    :aria-label="label"
  >
    <dl>
      <div class="ecommerce-basket-summary__row flex justify-between gap-4 py-1">
        <dt>Subtotal</dt>
        <dd>
          <EcommercePrice
            :amount="basket.subtotal.value"
            :currency="basket.currency.value"
          />
        </dd>
      </div>
      <div
        v-if="basket.discount.value > 0"
        class="ecommerce-basket-summary__row flex justify-between gap-4 py-1"
      >
        <dt>Discount<template v-if="basket.couponCode.value"> ({{ basket.couponCode.value }})</template></dt>
        <dd>
          −<EcommercePrice
            :amount="basket.discount.value"
            :currency="basket.currency.value"
          />
        </dd>
      </div>
      <div class="ecommerce-basket-summary__row ecommerce-basket-summary__total flex justify-between gap-4 border-t border-[var(--ecommerce-divider,rgb(0_0_0/0.1))] pt-2 font-bold">
        <dt>Total</dt>
        <dd>
          <EcommercePrice
            :amount="basket.total.value"
            :currency="basket.currency.value"
          />
        </dd>
      </div>
    </dl>
    <p
      v-if="vatLabel"
      class="ecommerce-basket-summary__vat mt-1 text-sm opacity-75"
    >
      {{ vatLabel }}
    </p>
    <slot />
  </section>
</template>

<script setup lang="ts">
import { useBasket } from '../composables/useBasket'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import EcommercePrice from './Price.vue'

withDefaults(defineProps<{ label?: string }>(), { label: 'Basket summary' })

const basket = useBasket()
const { vatLabel } = useEcommerceConfig()
</script>
