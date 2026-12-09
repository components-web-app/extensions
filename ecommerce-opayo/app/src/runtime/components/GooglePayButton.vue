<template>
  <div class="ecommerce-google-pay">
    <div
      ref="container"
      class="ecommerce-google-pay__button min-h-[44px]"
      :aria-busy="busy"
    />
    <p
      v-if="failure"
      role="alert"
      class="mt-2 text-sm text-[var(--ecommerce-error,#b91c1c)]"
    >
      {{ failure }}
    </p>
  </div>
</template>

<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue'
import { useEcommerceConfig, type OrderResource, type PaymentMethodResource, type PaymentOutcome } from '@cwa/nuxt-ecommerce/runtime'
import { googlePayClient, googlePayEnvironment, googlePaymentDataRequest, googlePayPayload, type GooglePaymentsClient } from '../google-pay'

defineOptions({ inheritAttrs: false })

const props = withDefaults(defineProps<{
  order: OrderResource
  method: PaymentMethodResource
  prepare: (extra?: Record<string, unknown>) => Promise<Record<string, unknown>>
  submit: (payload: Record<string, unknown>) => Promise<PaymentOutcome | null>
  requireAgreements: () => boolean
  busy?: boolean
  buttonColor?: 'default' | 'black' | 'white'
  buttonType?: string
}>(), {
  busy: false,
  buttonColor: 'default',
  buttonType: 'pay',
})

const NOT_STARTED = 'Google Pay could not be started. Please try again or choose another way to pay.'

const config = useEcommerceConfig()
const container = useTemplateRef<HTMLElement>('container')
const failure = ref<string | null>(null)
let client: GooglePaymentsClient | undefined
let unmounted = false

async function pay(data: Promise<unknown>) {
  try {
    const paymentData = await data
    const clientData = await props.prepare()
    const payload = googlePayPayload(paymentData as Parameters<typeof googlePayPayload>[0], clientData)
    if (!payload) {
      throw new Error(NOT_STARTED)
    }
    await props.submit(payload)
  }
  catch (thrown) {
    if ((thrown as { statusCode?: unknown } | null)?.statusCode !== 'CANCELED') {
      failure.value = NOT_STARTED
    }
  }
}

function onClick() {
  if (!client || props.busy || !props.requireAgreements()) {
    return
  }
  failure.value = null
  void pay(client.loadPaymentData(googlePaymentDataRequest(props.order, props.method, config.paymentMerchantName)))
}

onMounted(async () => {
  try {
    const loaded = await googlePayClient(googlePayEnvironment(props.method))
    if (unmounted || !container.value) {
      return
    }
    client = loaded
    container.value.replaceChildren(loaded.createButton({ onClick, buttonType: props.buttonType, buttonColor: props.buttonColor, buttonSizeMode: 'fill' }))
  }
  catch {
    failure.value = NOT_STARTED
  }
})

onBeforeUnmount(() => {
  unmounted = true
})
</script>
