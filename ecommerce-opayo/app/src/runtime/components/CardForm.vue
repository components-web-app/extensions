<template>
  <div class="ecommerce-opayo-card-form">
    <div
      ref="container"
      class="ecommerce-opayo-card-form__container min-h-[120px]"
    />
    <p
      v-if="status === 'loading'"
      role="status"
      class="text-sm"
    >
      Loading the card form…
    </p>
    <p
      v-else-if="status === 'failed'"
      role="alert"
      class="text-sm text-[var(--ecommerce-error,#b91c1c)]"
    >
      {{ failure }}
      <button
        type="button"
        class="text-[var(--ecommerce-link,inherit)] underline underline-offset-2"
        @click="renew"
      >
        Try again
      </button>
    </p>
  </div>
</template>

<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue'
import { describeError, type OrderResource, type PaymentMethodResource } from '@cwa/nuxt-ecommerce/runtime'
import { OPAYO_SCRIPT_URLS, useOpayoConfig, type OpayoCardToken } from '../config'
import { loadScript, mountDropIn, type DropInForm } from '../drop-in'

const MAX_TOKENISATIONS = 3
const EXPIRY_MARGIN_MS = 15_000

const props = defineProps<{
  order: OrderResource
  method: PaymentMethodResource
  prepare: (extra?: Record<string, unknown>) => Promise<Record<string, unknown>>
}>()
defineOptions({ inheritAttrs: false })

const emit = defineEmits<{ ready: [] }>()

const config = useOpayoConfig()
const container = useTemplateRef<HTMLElement>('container')
const status = ref<'loading' | 'ready' | 'failed'>('loading')
const failure = ref('')

let form: DropInForm | undefined
let merchantSessionKey = ''
let expiresAt = 0
let tokenisations = 0
let generation = 0

function scriptUrl() {
  const sandbox = props.method.publicConfig?.sandbox
  if (config.scriptOverride) {
    return config.scriptOverride
  }
  return typeof sandbox === 'boolean' ? OPAYO_SCRIPT_URLS[sandbox ? 'sandbox' : 'live'] : config.scriptUrl
}

function teardown() {
  form?.destroy()
  form = undefined
  merchantSessionKey = ''
}

async function renew() {
  const current = ++generation
  teardown()
  status.value = 'loading'
  try {
    const session = await props.prepare()
    if (current !== generation || !container.value) {
      return
    }
    if (typeof session.merchantSessionKey !== 'string' || !session.merchantSessionKey) {
      throw new Error('The card form could not be loaded. Please try again.')
    }
    const mounted = await mountDropIn({
      merchantSessionKey: session.merchantSessionKey,
      container: container.value,
      load: () => loadScript(scriptUrl()),
    })
    if (current !== generation) {
      mounted.destroy()
      return
    }
    form = mounted
    merchantSessionKey = session.merchantSessionKey
    expiresAt = (typeof session.expiry === 'string' && Date.parse(session.expiry)) || Date.now() + 400_000
    tokenisations = 0
    status.value = 'ready'
    emit('ready')
  }
  catch (thrown) {
    if (current === generation) {
      failure.value = thrown instanceof Error && !('status' in thrown)
        ? thrown.message
        : describeError(thrown, 'The card form could not be loaded.')
      status.value = 'failed'
    }
  }
}

async function tokenise(): Promise<OpayoCardToken> {
  if (!form || status.value !== 'ready') {
    throw new Error('The card form is not ready yet. Please wait a moment and try again.')
  }
  if (Date.now() >= expiresAt - EXPIRY_MARGIN_MS || tokenisations >= MAX_TOKENISATIONS) {
    await renew()
    throw new Error('The card form timed out. Enter your card details again.')
  }
  tokenisations++
  const key = merchantSessionKey
  const cardIdentifier = await form.tokenise()
  return { merchantSessionKey: key, cardIdentifier }
}

defineExpose({ tokenise, renew, payload: tokenise, reset: renew })

onMounted(renew)
watch(() => [props.order['@id'], props.method.code], renew)
onBeforeUnmount(() => {
  generation++
  teardown()
})
</script>
