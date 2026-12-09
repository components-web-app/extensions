<template>
  <Teleport
    to="body"
    :disabled="!teleport"
  >
    <div class="ecommerce-three-ds fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
      <div
        ref="dialog"
        role="dialog"
        aria-modal="true"
        :aria-labelledby="titleId"
        tabindex="-1"
        class="flex max-h-full w-full max-w-[440px] flex-col gap-3 overflow-auto bg-white p-4 text-black shadow-lg"
      >
        <h2
          :id="titleId"
          class="text-lg font-bold"
        >
          {{ title }}
        </h2>
        <p class="text-sm">
          {{ description }}
        </p>
        <template v-if="secure">
          <form
            ref="form"
            :action="url"
            method="post"
            :target="frameName"
            class="hidden"
          >
            <input
              v-for="(value, name) of fields"
              :key="name"
              type="hidden"
              :name="name"
              :value="value"
            >
          </form>
          <iframe
            :name="frameName"
            :title="title"
            class="h-[400px] w-full border-0"
          />
        </template>
        <p
          v-else
          role="alert"
          class="text-sm text-[var(--ecommerce-error,#b91c1c)]"
        >
          Your bank’s check could not be opened. Close this and check your orders before trying again.
        </p>
        <button
          type="button"
          class="self-end text-sm text-[var(--ecommerce-link,inherit)] underline underline-offset-2"
          @click="emit('cancel')"
        >
          Close
        </button>
      </div>
    </div>
  </Teleport>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, useId, useTemplateRef } from 'vue'
import { isHttpsUrl } from '../checkout/api'

const props = withDefaults(defineProps<{
  url: string
  fields: Record<string, string>
  paymentId: string
  origin: string
  title?: string
  description?: string
  teleport?: boolean
}>(), {
  title: 'Confirm your payment with your bank',
  description: 'Your card issuer needs to check it’s you. Follow the steps below.',
  teleport: false,
})

const emit = defineEmits<{ complete: [status: string], cancel: [] }>()

const id = useId()
const titleId = `ecommerce-three-ds-title-${id}`
const frameName = `ecommerce-three-ds-${id}`
const form = useTemplateRef<HTMLFormElement>('form')
const dialog = useTemplateRef<HTMLElement>('dialog')
const secure = computed(() => isHttpsUrl(props.url))

function onMessage(event: MessageEvent) {
  if (event.origin !== props.origin) {
    return
  }
  const data = event.data as { paymentId?: unknown, status?: unknown } | null
  if (typeof data !== 'object' || data === null || data.paymentId !== props.paymentId || typeof data.status !== 'string') {
    return
  }
  emit('complete', data.status)
}

onMounted(() => {
  window.addEventListener('message', onMessage)
  dialog.value?.focus()
  if (secure.value) {
    form.value?.submit()
  }
})

onBeforeUnmount(() => {
  window.removeEventListener('message', onMessage)
})
</script>
