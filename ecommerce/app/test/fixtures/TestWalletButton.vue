<template>
  <button
    type="button"
    class="ecommerce-test-wallet-button"
    data-action="apple-pay"
    :disabled="busy"
    @click="start"
  >
    Pay with the wallet
  </button>
</template>

<script setup lang="ts">
import { testProvider } from './test-provider'

defineOptions({ inheritAttrs: false })

const props = withDefaults(defineProps<{
  requireAgreements: () => boolean
  busy?: boolean
}>(), { busy: false })

function start() {
  if (props.busy || !props.requireAgreements()) {
    return
  }
  testProvider.walletSessions++
}
</script>
