<template>
  <div class="ecommerce-test-card-form">
    <p
      v-if="failure"
      role="alert"
    >
      {{ failure }}
    </p>
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import type { OrderResource, PaymentMethodResource } from '../../src/runtime/checkout/types'
import { testProvider, type TokenAnswer } from './test-provider'

const props = defineProps<{
  order: OrderResource
  method: PaymentMethodResource
  prepare: (extra?: Record<string, unknown>) => Promise<Record<string, unknown>>
}>()
defineOptions({ inheritAttrs: false })

const failure = ref('')
let session = ''

async function renew() {
  session = ''
  try {
    const data = await props.prepare()
    session = typeof data.session === 'string' ? data.session : ''
    testProvider.mounted.push({ session })
  }
  catch (thrown) {
    failure.value = thrown instanceof Error ? thrown.message : 'The card form could not be loaded.'
  }
}

async function payload(): Promise<Record<string, unknown>> {
  if (!session) {
    throw new Error('The card form is not ready yet.')
  }
  testProvider.tokenised++
  const answer = await new Promise<TokenAnswer>((resolve) => {
    testProvider.pending = resolve
  })
  if (!answer.success) {
    throw new Error('Check your card details.')
  }
  return { session, token: answer.token }
}

defineExpose({ payload, reset: renew })

onMounted(renew)
watch(() => [props.order['@id'], props.method.code], renew)
</script>
