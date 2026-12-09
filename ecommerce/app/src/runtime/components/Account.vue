<template>
  <EcommerceAccountLayout
    :page="section"
    :initial-mode="initialMode"
  >
    <EcommerceOrderList
      v-if="section === 'orders'"
      :page="ordersPage"
    />
    <EcommerceAccountProfile v-else-if="section === 'profile'" />
    <EcommerceAccountPassword v-else-if="section === 'password'" />
    <EcommerceAccountAddresses v-else-if="section === 'addresses'" />
    <EcommerceAccountDashboard v-else />
  </EcommerceAccountLayout>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from '#imports'
import type { AccountSection } from '../account/sections'
import EcommerceAccountAddresses from './AccountAddresses.vue'
import EcommerceAccountDashboard from './AccountDashboard.vue'
import EcommerceAccountLayout from './AccountLayout.vue'
import EcommerceAccountPassword from './AccountPassword.vue'
import EcommerceAccountProfile from './AccountProfile.vue'
import EcommerceOrderList from './OrderList.vue'

withDefaults(defineProps<{
  section?: AccountSection
  initialMode?: 'signIn' | 'register'
}>(), {
  section: 'dashboard',
  initialMode: 'signIn',
})

const route = useRoute()
const ordersPage = computed(() => Math.max(1, Number.parseInt(String(route.query.page ?? '1'), 10) || 1))
</script>
