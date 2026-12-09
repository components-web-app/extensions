<template>
  <span class="ecommerce-receipt-button inline-flex flex-col gap-1">
    <button
      type="button"
      :data-action="refund ? 'download-refund-receipt' : 'download-receipt'"
      :class="buttonClass"
      :disabled="busy"
      :aria-busy="busy ? 'true' : undefined"
      @click="start"
    >
      {{ busy ? 'Preparing…' : text }}
    </button>
    <span
      v-if="problem"
      role="alert"
      class="text-sm text-[var(--ecommerce-error,#b91c1c)]"
    >
      {{ problem }}
    </span>
  </span>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { navigateTo } from '#imports'
import { createAccountApi } from '../account/api'
import { createApiRequest, isApiUrl } from '../basket/api'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'

const props = withDefaults(defineProps<{
  orderId: string
  refund?: number
  label?: string
  buttonClass?: string
}>(), {
  refund: undefined,
  label: '',
  buttonClass: 'border border-[var(--ecommerce-border,rgb(0_0_0/0.3))] rounded-[var(--ecommerce-radius,0)] px-4 py-1.5 disabled:opacity-50',
})

const FAILED = 'This receipt could not be downloaded. Please try again.'

const config = useEcommerceConfig()
const account = createAccountApi(createApiRequest(config.apiUrl))
const busy = ref(false)
const problem = ref<string | null>(null)
const text = computed(() => props.label || (props.refund ? 'Download refund receipt' : config.receiptLabel))

async function start() {
  if (busy.value) {
    return
  }
  busy.value = true
  problem.value = null
  try {
    const receipt = await account.receipt(props.orderId)
    const url = props.refund ? receipt.refunds?.[props.refund - 1]?.pdfUrl : receipt.pdfUrl
    if (!url || !isApiUrl(config.apiUrl, url, window.location.origin)) {
      problem.value = FAILED
      return
    }
    await navigateTo(url, { external: true })
  }
  catch {
    problem.value = FAILED
  }
  finally {
    busy.value = false
  }
}
</script>
