<template>
  <component :is="page" />
</template>

<script setup lang="ts">
import { computed, type Component } from 'vue'
import { defineCwaConfig, useCwaComponent } from '#imports'
import DashboardPage from '../../../pages/account.vue'
import ProfilePage from '../../../pages/account-profile.vue'
import PasswordPage from '../../../pages/account-password.vue'
import AddressesPage from '../../../pages/account-addresses.vue'
import OrdersPage from '../../../pages/account-orders.vue'

defineCwaConfig({
  name: 'Account',
  description: 'One section of the customer\'s account, with the account menu: the dashboard, profile, password, address book or order history. Put one on each account page.',
  icon: 'person',
  group: 'Shop',
  allowMultiple: false,
})

const props = defineProps<{ iri: string }>()
const { resource, exposeMeta } = useCwaComponent(props)
defineExpose(exposeMeta)

const pages: Record<string, Component> = {
  dashboard: DashboardPage,
  profile: ProfilePage,
  password: PasswordPage,
  addresses: AddressesPage,
  orders: OrdersPage,
}

const page = computed(() => pages[String(resource.value?.data?.section ?? '')] ?? DashboardPage)
</script>
