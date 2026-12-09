<template>
  <span
    class="ecommerce-star-rating inline-flex items-center gap-[var(--ecommerce-star-gap,0.1em)] align-middle"
    role="img"
    :aria-label="spoken"
  >
    <span
      v-for="(kind, index) of stars"
      :key="index"
      class="ecommerce-star-rating__star relative inline-block size-[var(--ecommerce-star-size,1em)]"
      :class="`ecommerce-star-rating__star--${kind}`"
    >
      <svg
        aria-hidden="true"
        viewBox="0 0 20 20"
        class="absolute inset-0 size-full fill-[var(--ecommerce-star-empty,rgb(0_0_0/0.15))]"
      ><path :d="STAR_PATH" /></svg>
      <span
        v-if="kind !== 'empty'"
        class="absolute inset-y-0 left-0 overflow-hidden"
        :class="kind === 'half' ? 'w-1/2' : 'w-full'"
      >
        <svg
          aria-hidden="true"
          viewBox="0 0 20 20"
          class="block size-[var(--ecommerce-star-size,1em)] max-w-none fill-[var(--ecommerce-star,#e7a614)]"
        ><path :d="STAR_PATH" /></svg>
      </span>
    </span>
  </span>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { MAX_RATING, STAR_PATH } from '../utils/star'

const props = defineProps<{
  rating: number
  label?: string
  locale?: string
}>()

type StarKind = 'full' | 'half' | 'empty'

const config = useEcommerceConfig()
const clamped = computed(() => Math.min(MAX_RATING, Math.max(0, Number.isFinite(props.rating) ? props.rating : 0)))
const spoken = computed(() => props.label || `${new Intl.NumberFormat(props.locale || config.locale, { maximumFractionDigits: 1 }).format(clamped.value)} out of ${MAX_RATING}`)
const stars = computed<StarKind[]>(() => {
  const halves = Math.round(clamped.value * 2)
  return Array.from({ length: MAX_RATING }, (_, index) => {
    const remaining = halves - index * 2
    return remaining >= 2 ? 'full' : remaining === 1 ? 'half' : 'empty'
  })
})
</script>
