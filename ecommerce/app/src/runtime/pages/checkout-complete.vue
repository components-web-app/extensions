<template>
  <div class="ecommerce-checkout-complete-page mx-auto w-full max-w-3xl px-4 py-8">
    <ClientOnly>
      <EcommerceOrderConfirmation :order-id="orderId" />
    </ClientOnly>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useHead, useRoute } from '#imports'
import EcommerceOrderConfirmation from '../components/OrderConfirmation.vue'

const route = useRoute()
const orderId = computed(() => String(route.params.orderId ?? ''))

useHead({ title: 'Your order', meta: [{ name: 'robots', content: 'noindex' }] })
</script>
