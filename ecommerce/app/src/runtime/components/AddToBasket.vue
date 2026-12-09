<template>
  <div class="ecommerce-add-to-basket">
    <button
      ref="button"
      type="button"
      class="ecommerce-add-to-basket__button"
      :class="buttonClass"
      :disabled="disabled || pending"
      :aria-busy="pending"
      :aria-label="itemLabel ? `${label}: ${itemLabel}` : undefined"
      @click="addToBasket"
    >
      {{ pending ? addingLabel : label }}
    </button>
    <p
      role="status"
      aria-live="polite"
      :style="visuallyHidden"
    >
      {{ announcement }}
    </p>
    <p
      v-if="failure"
      role="alert"
      class="ecommerce-add-to-basket__error"
    >
      {{ failure }}
    </p>
  </div>
</template>

<script setup lang="ts">
import { nextTick, onMounted, ref, useTemplateRef, watch } from 'vue'
import { useBasket } from '../composables/useBasket'
import { visuallyHidden } from '../utils/visually-hidden'

const props = withDefaults(defineProps<{
  variant: string
  quantity?: number
  itemLabel?: string
  label?: string
  addingLabel?: string
  addedLabel?: string
  disabled?: boolean
  buttonClass?: string
}>(), {
  quantity: undefined,
  itemLabel: undefined,
  label: 'Add to basket',
  addingLabel: 'Adding…',
  addedLabel: 'Added {item} to your basket.',
  disabled: false,
  buttonClass: undefined,
})

const emit = defineEmits<{ added: [variant: string] }>()

const basket = useBasket()
const pending = ref(false)
const failure = ref<string | null>(null)
const announcement = ref('')
const button = useTemplateRef<HTMLButtonElement>('button')

watch(() => props.variant, () => {
  announcement.value = ''
})

onMounted(() => {
  basket.load().catch(() => undefined)
})

async function addToBasket() {
  if (pending.value || props.disabled) {
    return
  }
  const hadFocus = typeof document !== 'undefined' && document.activeElement === button.value
  pending.value = true
  failure.value = null
  announcement.value = ''
  try {
    await basket.add(props.variant, props.quantity)
    announcement.value = props.addedLabel.replace('{item}', props.itemLabel || 'the item')
    emit('added', props.variant)
  }
  catch {
    failure.value = basket.error.value
  }
  finally {
    pending.value = false
  }
  if (hadFocus) {
    await nextTick()
    button.value?.focus()
  }
}
</script>
