<template>
  <div class="ecommerce-checkout-page mx-auto w-full max-w-5xl px-4 py-8">
    <h1 class="ecommerce-page__heading mb-6 text-3xl font-bold text-primary">
      Checkout
    </h1>
    <ClientOnly>
      <EcommerceCheckout :order-id="typeof route.query.order === 'string' ? route.query.order : undefined">
        <template
          v-for="(component, name) of slots"
          :key="name"
          #[name]="slotProps"
        >
          <component
            :is="component"
            v-bind="slotProps"
          />
        </template>
      </EcommerceCheckout>
      <template #fallback>
        <p role="status">
          Loading the checkout…
        </p>
      </template>
    </ClientOnly>
  </div>
</template>

<script setup lang="ts">
import { useHead, useRoute } from '#imports'
import pageSlots from '#ecommerce-slots'
import EcommerceCheckout from '../components/Checkout.vue'

const slots = pageSlots.checkout ?? {}
const route = useRoute()

useHead({ title: 'Checkout', meta: [{ name: 'robots', content: 'noindex' }] })
</script>
