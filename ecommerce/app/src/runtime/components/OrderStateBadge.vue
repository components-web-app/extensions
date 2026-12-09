<template>
  <span
    class="ecommerce-order-state inline-flex items-center gap-1 rounded-[var(--ecommerce-radius,0)] px-1.5 py-0.5 text-sm font-bold"
    :data-state="state"
    :style="{ backgroundColor: `var(--ecommerce-state-${state},var(--ecommerce-badge,#6b7280))`, color: `var(--ecommerce-on-state-${state},var(--ecommerce-on-badge,#fff))` }"
  >
    <component
      :is="icon"
      v-if="icon"
      :state="state"
    />
    {{ orderStateLabel(state) }}
  </span>
</template>

<script setup lang="ts">
import pageSlots from '#ecommerce-slots'
import { orderStateLabel } from '../utils/order'

defineProps<{ state: string }>()

const icon = pageSlots.account?.['state-icon']
</script>
