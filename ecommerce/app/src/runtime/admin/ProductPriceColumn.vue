<template>
  <span>{{ text }}</span>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { useEcommerceProducts } from '../composables/useEcommerceProducts'
import { money } from './format'

const props = defineProps<{
  data: { '@id'?: string }
}>()

const { locale, currency } = useEcommerceConfig()
const { activeVariants, loaded } = useEcommerceProducts(() => [props.data['@id']])
const loading = ref(true)
loaded.finally(() => {
  loading.value = false
})

const text = computed(() => {
  if (loading.value) {
    return 'Loading…'
  }
  const prices = activeVariants(props.data['@id']).map(variant => variant.price)
  if (!prices.length) {
    return '—'
  }
  const lowest = money(Math.min(...prices), currency, locale)
  return new Set(prices).size > 1 ? `From ${lowest}` : lowest
})
</script>
