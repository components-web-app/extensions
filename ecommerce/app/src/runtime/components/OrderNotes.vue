<template>
  <section
    class="ecommerce-order-notes"
    :aria-labelledby="headingId"
  >
    <component
      :is="headingTag"
      :id="headingId"
      :class="headingClass"
    >
      {{ label }}
    </component>
    <p class="whitespace-pre-line break-words">{{ notes }}</p>
  </section>
</template>

<script setup lang="ts">
import { useId } from 'vue'

withDefaults(defineProps<{
  notes: string
  label?: string
  headingTag?: 'h2' | 'h3' | 'h4'
  headingClass?: string
}>(), {
  label: 'Extra notes',
  headingTag: 'h2',
  headingClass: 'mb-2 text-lg font-bold',
})

const headingId = `ecommerce-order-notes-${useId()}`
</script>
