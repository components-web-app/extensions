<template>
  <button
    type="button"
    class="ecommerce-paypal-button flex min-h-[44px] w-full items-center justify-center gap-1 rounded-[var(--ecommerce-paypal-radius,4px)] bg-[var(--ecommerce-paypal,#ffc439)] px-4 py-2 font-semibold text-[#111] hover:brightness-95 disabled:opacity-50"
    data-action="paypal"
    :disabled="busy"
    :aria-busy="busy"
    :aria-label="label"
    @click="pay"
  >
    <span aria-hidden="true">{{ busy ? busyLabel : 'Pay with' }}</span>
    <span
      v-if="!busy"
      class="ecommerce-paypal-button__mark italic font-bold"
      aria-hidden="true"
    ><span class="text-[#003087]">Pay</span><span class="text-[#009cde]">Pal</span></span>
  </button>
</template>

<script setup lang="ts">
import type { PaymentOutcome } from '@cwa/nuxt-ecommerce/runtime'

defineOptions({ inheritAttrs: false })

const props = withDefaults(defineProps<{
  submit: (payload: Record<string, unknown>) => Promise<PaymentOutcome | null>
  busy?: boolean
  label?: string
  busyLabel?: string
}>(), {
  busy: false,
  label: 'Pay with PayPal',
  busyLabel: 'Taking you to PayPal…',
})

async function pay() {
  if (!props.busy) {
    await props.submit({})
  }
}
</script>
