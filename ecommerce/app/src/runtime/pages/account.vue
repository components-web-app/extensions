<template>
  <div class="ecommerce-account-page w-full">
    <ClientOnly>
      <EcommerceAccount
        section="dashboard"
        :initial-mode="'register' in route.query ? 'register' : 'signIn'"
      />
      <template #fallback>
        <p role="status">
          Loading your account…
        </p>
      </template>
    </ClientOnly>
  </div>
</template>

<script setup lang="ts">
import { useHead, useRoute } from '#imports'
import EcommerceAccount from '../components/Account.vue'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'

const route = useRoute()
const { accountHeadings } = useEcommerceConfig()

useHead({ title: accountHeadings.dashboard.title, meta: [{ name: 'robots', content: 'noindex' }] })
</script>
