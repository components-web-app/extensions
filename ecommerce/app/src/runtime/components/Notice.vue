<template>
  <div
    class="ecommerce-notice flex items-start rounded-[var(--ecommerce-radius,0)] border border-l-4"
    :class="[`ecommerce-notice--${tone}`, large ? 'gap-4 p-5 sm:p-6' : 'gap-3 p-3 text-sm']"
    :data-tone="tone"
    :role="tone === 'error' || tone === 'warning' ? 'alert' : 'status'"
    :style="{ borderColor: colour, backgroundColor: `color-mix(in oklab, ${colour} 10%, var(--ecommerce-card, #fff))` }"
  >
    <span
      class="ecommerce-notice__icon flex shrink-0 items-center justify-center rounded-full text-white"
      :class="large ? 'size-12' : 'size-5'"
      :style="{ backgroundColor: colour }"
      aria-hidden="true"
    >
      <svg
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="3"
        stroke-linecap="round"
        stroke-linejoin="round"
        :class="large ? 'size-7' : 'size-3.5'"
      ><path :d="ICONS[tone]" /></svg>
    </span>
    <div class="min-w-0 grow break-words">
      <h1
        v-if="title"
        class="ecommerce-notice__title mb-1 text-2xl font-bold sm:text-3xl"
        :style="{ color: colour }"
      >
        {{ title }}
      </h1>
      <slot />
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'

export type NoticeTone = 'success' | 'error' | 'warning' | 'info'

const props = withDefaults(defineProps<{
  tone: NoticeTone
  title?: string
  large?: boolean
}>(), {
  title: undefined,
  large: false,
})

const COLOURS: Record<NoticeTone, string> = { success: '#15803d', error: '#b91c1c', warning: '#b45309', info: '#1d4ed8' }
const ICONS: Record<NoticeTone, string> = {
  success: 'M5 12.5l4.5 4.5L19 7.5',
  error: 'M7 7l10 10M17 7L7 17',
  warning: 'M12 6v7M12 17.5v.01',
  info: 'M12 11v7M12 6.5v.01',
}

const colour = computed(() => `var(--ecommerce-notice-${props.tone}, ${COLOURS[props.tone]})`)
</script>
