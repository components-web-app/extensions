<template>
  <dialog
    ref="dialog"
    class="ecommerce-confirm-dialog m-auto w-[calc(100%-2rem)] max-w-[500px] rounded-[var(--ecommerce-radius,0)] bg-[var(--ecommerce-card,#fff)] p-0 text-inherit shadow-lg backdrop:bg-black/50"
    :aria-labelledby="titleId"
    :aria-describedby="messageId"
    @cancel.prevent="emit('cancel')"
  >
    <div class="ecommerce-confirm-dialog__body p-4">
      <h2
        :id="titleId"
        class="ecommerce-confirm-dialog__title mb-2 text-xl font-bold"
      >
        {{ title }}
      </h2>
      <p
        :id="messageId"
        class="ecommerce-confirm-dialog__message"
      >
        {{ message }}
      </p>
    </div>
    <div class="ecommerce-confirm-dialog__actions flex justify-end gap-2 border-t border-[var(--ecommerce-divider,rgb(0_0_0/0.1))] p-4">
      <button
        type="button"
        class="ecommerce-confirm-dialog__cancel cursor-pointer rounded-[var(--ecommerce-radius,0)] border border-[var(--ecommerce-border,rgb(0_0_0/0.3))] px-3 py-1.5"
        @click="emit('cancel')"
      >
        {{ cancelLabel }}
      </button>
      <button
        type="button"
        class="ecommerce-confirm-dialog__confirm cursor-pointer rounded-[var(--ecommerce-radius,0)] border border-[var(--ecommerce-primary,#000)] bg-[var(--ecommerce-primary,#000)] px-3 py-1.5 text-[var(--ecommerce-on-primary,#fff)]"
        @click="emit('confirm')"
      >
        {{ confirmLabel }}
      </button>
    </div>
  </dialog>
</template>

<script setup lang="ts">
import { onBeforeUnmount, onMounted, useId, useTemplateRef } from 'vue'

withDefaults(defineProps<{
  title: string
  message: string
  confirmLabel?: string
  cancelLabel?: string
}>(), {
  confirmLabel: 'Ok',
  cancelLabel: 'Cancel',
})

const emit = defineEmits<{ confirm: [], cancel: [] }>()

const dialog = useTemplateRef<HTMLDialogElement>('dialog')
const id = `ecommerce-confirm-${useId()}`
const titleId = `${id}-title`
const messageId = `${id}-message`

onMounted(() => {
  if (!dialog.value?.open) {
    dialog.value?.showModal()
  }
})

onBeforeUnmount(() => {
  if (dialog.value?.open) {
    dialog.value.close()
  }
})
</script>
