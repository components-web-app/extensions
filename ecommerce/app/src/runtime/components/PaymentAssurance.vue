<template>
  <div class="ecommerce-payment-assurance mb-3 flex flex-col gap-2">
    <div class="ecommerce-payment-assurance__header flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
      <p class="ecommerce-payment-assurance__heading flex items-center gap-2 font-semibold">
        <svg
          class="ecommerce-payment-assurance__lock h-4 w-4 shrink-0 text-[var(--ecommerce-secure,currentColor)]"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
          stroke-linejoin="round"
          aria-hidden="true"
        >
          <rect
            x="4"
            y="11"
            width="16"
            height="10"
            rx="2"
          />
          <path d="M8 11V7a4 4 0 0 1 8 0v4" />
        </svg>
        Secure payment
      </p>
      <ul
        v-if="marks.length"
        class="ecommerce-payment-assurance__cards flex flex-wrap items-center gap-1.5"
        aria-label="Cards accepted"
      >
        <li
          v-for="mark of marks"
          :key="mark.brand"
          class="ecommerce-payment-assurance__card flex h-6 w-9 items-center justify-center overflow-hidden rounded-[3px] border border-[var(--ecommerce-card-border,rgb(0_0_0/0.125))] bg-white"
          :class="mark.brand === 'amex' ? 'p-0' : 'px-1 py-0.5'"
          :data-card-brand="mark.brand"
          role="img"
          :aria-label="mark.label"
        >
          <svg
            class="h-full w-full"
            :viewBox="mark.viewBox"
            preserveAspectRatio="xMidYMid meet"
            aria-hidden="true"
          >
            <path
              v-for="(path, index) of mark.paths"
              :key="index"
              :d="path.d"
              :fill="path.fill"
              :transform="'transform' in path ? path.transform : undefined"
            />
          </svg>
        </li>
      </ul>
    </div>
    <p
      v-if="processorName"
      class="ecommerce-payment-assurance__processor text-sm"
    >
      Payments are processed by {{ processorName }}.
    </p>
    <ul class="ecommerce-payment-assurance__notes flex flex-col gap-1 text-sm text-[var(--ecommerce-muted,inherit)]">
      <li
        v-if="gatewayName"
        class="ecommerce-payment-assurance__note"
      >
        Your card details go straight to {{ gatewayName }}'s secure form. We never see or store your full card number.
      </li>
      <li class="ecommerce-payment-assurance__note">
        Your bank may ask you to confirm the payment (3-D Secure).
      </li>
    </ul>
    <div
      v-if="$slots.info || infoTarget"
      class="ecommerce-payment-assurance__info text-sm"
    >
      <slot name="info">
        <NuxtLink
          :to="infoTarget"
          :class="['ecommerce-payment-assurance__link', linkClass]"
        >
          {{ infoText }}
        </NuxtLink>
      </slot>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { CARD_MARKS, isCardBrand, type CardBrand } from '../payment/card-brands'

const props = withDefaults(defineProps<{
  processor?: string
  gateway?: string
  cardBrands?: CardBrand[]
  infoPath?: string
  infoLabel?: string
  linkClass?: string
}>(), {
  processor: undefined,
  gateway: undefined,
  cardBrands: undefined,
  infoPath: undefined,
  infoLabel: undefined,
  linkClass: 'text-[var(--ecommerce-link,inherit)] underline underline-offset-2',
})

defineSlots<{ info?: () => unknown }>()

const config = useEcommerceConfig()

const processorName = computed(() => props.processor ?? config.paymentProcessor)
const gatewayName = computed(() => props.gateway ?? config.paymentGateway)
const infoTarget = computed(() => props.infoPath ?? config.paymentInfoPath)
const infoText = computed(() => props.infoLabel || config.paymentInfoLabel || 'How we handle your payment')
const marks = computed(() => (props.cardBrands ?? config.cardBrands)
  .filter(isCardBrand)
  .map(brand => ({ brand, ...CARD_MARKS[brand] })))
</script>
