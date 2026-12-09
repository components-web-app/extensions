<template>
  <div class="ecommerce-account-orders-page w-full">
    <ClientOnly>
      <EcommerceAccount section="orders" />
      <template #fallback>
        <p role="status">
          Loading your orders…
        </p>
      </template>
    </ClientOnly>
  </div>
</template>

<script setup lang="ts">
import { useHead } from '#imports'
import EcommerceAccount from '../components/Account.vue'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'

const { accountHeadings } = useEcommerceConfig()

useHead({ title: accountHeadings.orders.title, meta: [{ name: 'robots', content: 'noindex' }] })
</script>
