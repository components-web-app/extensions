<template>
  <div class="ecommerce-account-addresses-page w-full">
    <ClientOnly>
      <EcommerceAccount section="addresses" />
      <template #fallback>
        <p role="status">
          Loading your account…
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

useHead({ title: accountHeadings.addresses.title, meta: [{ name: 'robots', content: 'noindex' }] })
</script>
