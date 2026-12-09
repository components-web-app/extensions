<template>
  <EcommerceAccountGate
    :initial-mode="initialMode"
    heading-tag="h1"
  >
    <EcommerceAccountShell
      :page="page"
      :crumbs="crumbs"
      :title="title"
      :subtitle="subtitle"
    >
      <template
        v-if="$slots.actions"
        #actions
      >
        <slot name="actions" />
      </template>
      <slot />
    </EcommerceAccountShell>
  </EcommerceAccountGate>
</template>

<script setup lang="ts">
import type { AccountPage } from '../account/sections'
import EcommerceAccountGate from './AccountGate.vue'
import EcommerceAccountShell, { type AccountCrumb } from './AccountShell.vue'

withDefaults(defineProps<{
  page: AccountPage
  crumbs?: AccountCrumb[]
  title?: string
  subtitle?: string
  initialMode?: 'signIn' | 'register'
}>(), {
  crumbs: () => [],
  title: undefined,
  subtitle: undefined,
  initialMode: 'signIn',
})
</script>
