<template>
  <div class="ecommerce-basket">
    <div
      role="status"
      aria-live="polite"
      class="ecommerce-basket__notice"
    >
      <slot
        v-if="added !== null"
        name="added"
        :item="added"
        :dismiss="dismiss"
      >
        <div class="ecommerce-basket__added mb-4 flex items-start justify-between gap-4 rounded-[var(--ecommerce-radius,0)] border border-[var(--ecommerce-success-border,currentColor)] bg-[var(--ecommerce-success,transparent)] px-4 py-3 text-[var(--ecommerce-on-success,inherit)]">
          <p>{{ addedLabel.replace('{item}', added || 'The item') }}</p>
          <button
            type="button"
            class="ecommerce-basket__dismiss cursor-pointer px-1 text-xl leading-none"
            :aria-label="dismissLabel"
            @click="dismiss"
          >
            ×
          </button>
        </div>
      </slot>
    </div>
    <p
      v-if="!ready"
      role="status"
      class="ecommerce-basket__loading py-8 text-center text-[var(--ecommerce-muted,inherit)]"
    >
      {{ loadingText }}
    </p>
    <slot
      v-else-if="!basket.lines.value.length"
      name="empty"
      :heading="heading"
      :shop-path="shopPath"
    >
      <h1 class="ecommerce-page__heading mb-6 text-3xl font-bold">
        {{ heading }}
      </h1>
      <p class="ecommerce-basket__empty">
        Your basket is empty. <NuxtLink
          :to="shopPath"
          class="text-[var(--ecommerce-link,inherit)] underline underline-offset-2 transition-colors hover:text-[var(--ecommerce-link-hover,var(--ecommerce-link,inherit))]"
        >Continue shopping</NuxtLink>
      </p>
    </slot>
    <template v-else>
      <slot
        name="header"
        :heading="heading"
      >
        <h1 class="ecommerce-page__heading mb-6 text-3xl font-bold">
          {{ heading }}
        </h1>
      </slot>
      <p
        v-if="basket.error.value"
        role="alert"
        class="ecommerce-basket__error mb-4 text-[var(--ecommerce-error,#b91c1c)]"
      >
        {{ basket.error.value }}
      </p>
      <div class="ecommerce-basket__layout mt-2 grid items-start gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] lg:gap-[30px]">
        <div class="ecommerce-basket__card ecommerce-basket__items rounded-[var(--ecommerce-radius,0)] border border-[var(--ecommerce-card-border,rgb(0_0_0/0.125))] bg-[var(--ecommerce-card,#fff)] p-4">
          <div
            class="ecommerce-basket__columns hidden grid-cols-[minmax(0,7fr)_minmax(0,2fr)_minmax(0,2fr)_minmax(0,1fr)] bg-[var(--ecommerce-table-header,transparent)] py-2 text-[var(--ecommerce-on-table-header,inherit)] md:grid [&>*]:px-[15px]"
            aria-hidden="true"
          >
            <span>{{ itemLabel }}</span>
            <span>{{ quantityLabel }}</span>
            <span>{{ totalLabel }}</span>
            <span />
          </div>
          <EcommerceBasketLines
            list-class="ecommerce-basket__lines"
            line-class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-y-1 border-b border-[var(--ecommerce-divider,rgb(0_0_0/0.1))] py-2 md:grid-cols-[minmax(0,7fr)_minmax(0,2fr)_minmax(0,2fr)_minmax(0,1fr)] md:items-start [&>*]:px-[15px] max-md:[&>:nth-child(-n+2)]:col-span-2"
            quantity-label-class="sr-only"
            remove-class="cursor-pointer justify-self-end rounded-[var(--ecommerce-radius,0)] border border-[var(--ecommerce-error,#b91c1c)] px-2 py-0.5 text-sm text-[var(--ecommerce-error,#b91c1c)] transition-colors hover:bg-[var(--ecommerce-error,#b91c1c)] hover:text-[var(--ecommerce-on-error,#fff)] disabled:cursor-wait disabled:opacity-50"
          >
            <template #remove="{ line }">
              <slot
                name="remove"
                :line="line"
              >
                Remove
              </slot>
            </template>
            <template
              v-if="$slots['confirm-remove']"
              #confirm-remove="confirmation"
            >
              <slot
                name="confirm-remove"
                v-bind="confirmation"
              />
            </template>
          </EcommerceBasketLines>
          <div class="ecommerce-basket__coupon mt-4">
            <slot name="coupon">
              <EcommerceCouponField
                class="ml-auto max-w-[600px]"
                input-class="w-full rounded-[var(--ecommerce-radius,0)] border border-[var(--ecommerce-border,rgb(0_0_0/0.3))] bg-white px-3 py-1.5 uppercase focus:border-[var(--ecommerce-field-focus,currentColor)] focus:outline-none focus:ring-4 focus:ring-[color:var(--ecommerce-field-focus-ring,transparent)]"
                button-class="cursor-pointer rounded-[var(--ecommerce-radius,0)] border border-[var(--ecommerce-accent,currentColor)] px-3 py-1.5 text-[var(--ecommerce-accent,inherit)] transition-colors hover:bg-[var(--ecommerce-accent,transparent)] hover:text-[var(--ecommerce-on-accent,inherit)] disabled:cursor-wait disabled:opacity-50"
                link-class="cursor-pointer text-sm text-[var(--ecommerce-link,inherit)] underline underline-offset-2 hover:text-[var(--ecommerce-link-hover,var(--ecommerce-link,inherit))] disabled:opacity-50"
              />
            </slot>
          </div>
        </div>
        <div class="ecommerce-basket__aside">
          <div class="ecommerce-basket__card ecommerce-basket__summary mb-4 rounded-[var(--ecommerce-radius,0)] border border-[var(--ecommerce-card-border,rgb(0_0_0/0.125))] bg-[var(--ecommerce-card,#fff)] p-5">
            <h2 class="ecommerce-basket__summary-heading mb-3 text-2xl font-bold">
              {{ summaryLabel }}
            </h2>
            <EcommerceBasketSummary />
          </div>
          <NuxtLink
            :to="checkoutPath"
            class="ecommerce-basket__checkout flex w-full items-center justify-center gap-2 rounded-[var(--ecommerce-radius,0)] border border-[var(--ecommerce-primary,#000)] bg-[var(--ecommerce-primary,#000)] px-4 py-2 text-lg text-[var(--ecommerce-on-primary,#fff)] transition-colors hover:border-[var(--ecommerce-primary-hover-border,var(--ecommerce-primary-hover,var(--ecommerce-primary,#000)))] hover:bg-[var(--ecommerce-primary-hover,var(--ecommerce-primary,#000))] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[color:var(--ecommerce-focus-ring,currentColor)]"
          >
            <slot name="checkout">
              {{ checkoutLabel }}
            </slot>
          </NuxtLink>
        </div>
      </div>
      <slot name="after" />
    </template>
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useBasket } from '../composables/useBasket'
import { useBasketNotice } from '../composables/useBasketNotice'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import EcommerceBasketLines from './BasketLines.vue'
import EcommerceBasketSummary from './BasketSummary.vue'
import EcommerceCouponField from './CouponField.vue'

withDefaults(defineProps<{
  heading?: string
  loadingText?: string
  itemLabel?: string
  quantityLabel?: string
  totalLabel?: string
  summaryLabel?: string
  checkoutLabel?: string
  shopPath?: string
  addedLabel?: string
  dismissLabel?: string
}>(), {
  heading: 'Your basket',
  loadingText: 'Loading your basket…',
  itemLabel: 'Item',
  quantityLabel: 'Qty',
  totalLabel: 'Total',
  summaryLabel: 'Summary',
  checkoutLabel: 'Checkout',
  shopPath: '/',
  addedLabel: '{item} has been added to your basket.',
  dismissLabel: 'Dismiss',
})

const basket = useBasket()
const { checkoutPath } = useEcommerceConfig()
const ready = ref(false)
const notice = useBasketNotice()
const added = ref<string | null>(null)

function dismiss() {
  added.value = null
}

onMounted(async () => {
  added.value = notice.take()
  await basket.load().catch(() => undefined)
  ready.value = true
})
</script>
