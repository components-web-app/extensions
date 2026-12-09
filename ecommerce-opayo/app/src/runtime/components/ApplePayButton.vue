<template>
  <div class="ecommerce-apple-pay">
    <button
      type="button"
      class="ecommerce-apple-pay-button min-h-[44px] w-full rounded-[var(--ecommerce-apple-pay-radius,4px)] bg-black px-4 py-2 font-semibold text-white disabled:opacity-50"
      data-action="apple-pay"
      lang="en"
      :aria-label="label"
      :disabled="busy"
      :aria-busy="busy"
      @click="start"
    >
      <span
        class="ecommerce-apple-pay-button__text"
        aria-hidden="true"
      >{{ label }}</span>
    </button>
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
import { ref } from 'vue'
import { useEcommerceConfig, type OrderResource, type PaymentMethodResource, type PaymentOutcome } from '@cwa/nuxt-ecommerce/runtime'
import { APPLE_PAY_VERSION, applePayPayload, applePayRequest, applePaySession, merchantSession } from '../apple-pay'

defineOptions({ inheritAttrs: false })

const props = withDefaults(defineProps<{
  order: OrderResource
  method: PaymentMethodResource
  prepare: (extra?: Record<string, unknown>) => Promise<Record<string, unknown>>
  submit: (payload: Record<string, unknown>) => Promise<PaymentOutcome | null>
  requireAgreements: () => boolean
  busy?: boolean
  label?: string
}>(), {
  busy: false,
  label: 'Pay with Apple Pay',
})

const NOT_STARTED = 'Apple Pay could not be started. Please try again or choose another way to pay.'
const TAKEN = ['succeeded', 'challenge', 'pending']

const config = useEcommerceConfig()
const failure = ref<string | null>(null)

function start() {
  const Session = applePaySession()
  if (props.busy || !Session || !props.requireAgreements()) {
    return
  }
  failure.value = null
  let clientData: Record<string, unknown> | null = null
  const session = new Session(APPLE_PAY_VERSION, applePayRequest(props.order, props.method, config.paymentMerchantName))
  session.onvalidatemerchant = async (event) => {
    try {
      clientData = await props.prepare({ validationUrl: event.validationURL, domain: window.location.hostname })
      const validated = merchantSession(clientData)
      if (!validated) {
        throw new Error(NOT_STARTED)
      }
      session.completeMerchantValidation(validated)
    }
    catch {
      session.abort()
      failure.value = NOT_STARTED
    }
  }
  session.onpaymentauthorized = async (event) => {
    const result = clientData ? await props.submit(applePayPayload(event.payment.token, clientData)) : null
    session.completePayment(result && TAKEN.includes(result.status) ? Session.STATUS_SUCCESS : Session.STATUS_FAILURE)
  }
  session.oncancel = () => undefined
  session.begin()
}
</script>

<style>
@supports (-webkit-appearance: -apple-pay-button) {
  .ecommerce-apple-pay-button {
    -webkit-appearance: -apple-pay-button;
    -apple-pay-button-type: plain;
    -apple-pay-button-style: black;
    padding: 0;
    background: none;
  }
  .ecommerce-apple-pay-button__text {
    display: none;
  }
}
</style>
