<template>
  <button
    type="button"
    class="ecommerce-test-redirect-button"
    data-action="paypal"
    aria-label="Pay with PayPal"
    :disabled="busy"
    @click="pay"
  >
    Pay with PayPal
  </button>
</template>

<script setup lang="ts">
import type { PaymentOutcome } from '../../src/runtime/checkout/types'

defineOptions({ inheritAttrs: false })

const props = withDefaults(defineProps<{
  submit: (payload: Record<string, unknown>) => Promise<PaymentOutcome | null>
  busy?: boolean
}>(), { busy: false })

async function pay() {
  if (!props.busy) {
    await props.submit({})
  }
}
</script>
