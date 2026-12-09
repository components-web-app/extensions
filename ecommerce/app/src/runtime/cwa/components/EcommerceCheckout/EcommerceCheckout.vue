<template>
  <CheckoutPage />
</template>

<script setup lang="ts">
import { defineCwaConfig, useCwaComponent } from '#imports'
import CheckoutPage from '../../../pages/checkout.vue'

defineCwaConfig({
  name: 'Checkout',
  description: 'The one-page checkout: sign in or create an account, billing details and payment. Put it on the checkout page.',
  icon: 'form',
  group: 'Shop',
  allowMultiple: false,
})

const props = defineProps<{ iri: string }>()
const { exposeMeta } = useCwaComponent(props)
defineExpose(exposeMeta)
</script>
