<template>
  <BasketPage />
</template>

<script setup lang="ts">
import { defineCwaConfig, useCwaComponent } from '#imports'
import BasketPage from '../../../pages/basket.vue'

defineCwaConfig({
  name: 'Basket',
  description: 'The customer\'s basket, with its lines, coupon code and the way to the checkout. Put it on the basket page.',
  icon: 'table',
  group: 'Shop',
  allowMultiple: false,
})

const props = defineProps<{ iri: string }>()
const { exposeMeta } = useCwaComponent(props)
defineExpose(exposeMeta)
</script>
