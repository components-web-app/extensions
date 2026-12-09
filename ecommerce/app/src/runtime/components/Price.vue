<template>
  <span
    v-if="split"
    class="ecommerce-price ecommerce-price--split whitespace-nowrap"
  ><span :style="visuallyHidden">{{ formatted }}</span><span
    v-for="(part, index) of parts"
    :key="index"
    aria-hidden="true"
    :class="`ecommerce-price__${part.type}`"
  >{{ part.value }}</span></span>
  <span
    v-else
    class="ecommerce-price"
  >{{ formatted }}</span>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { formatMoney, formatMoneyToParts } from '../utils/money'
import { visuallyHidden } from '../utils/visually-hidden'

const props = defineProps<{
  amount: number
  currency?: string
  locale?: string
  split?: boolean
}>()

const config = useEcommerceConfig()
const currency = computed(() => props.currency || config.currency)
const locale = computed(() => props.locale || config.locale)
const formatted = computed(() => formatMoney(props.amount, currency.value, locale.value))
const parts = computed(() => props.split ? formatMoneyToParts(props.amount, currency.value, locale.value) : [])
</script>
