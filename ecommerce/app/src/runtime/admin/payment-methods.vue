<template>
  <CwaAdminList
    title="Payment methods"
    fetch-url="/payment_methods"
    noun="payment methods"
    create-noun="payment method"
    :columns="columns"
    :order-options="orderOptions"
    search-label="Search names"
  >
    <template #item="{ data, link }">
      <CwaAdminListRow
        :to="link"
        :title="data.name"
        :sub="data.code"
        :dim="!data.enabled"
      >
        <CwaAdminListCell>
          {{ kindLabel(data.kind) }}
        </CwaAdminListCell>
        <CwaAdminListCell>
          {{ data.gatewayFactory }}
        </CwaAdminListCell>
        <CwaAdminListCell align="end">
          {{ data.position }}
        </CwaAdminListCell>
        <CwaAdminListCell>
          <CwaUiBadge
            :tone="data.enabled ? 'success' : 'neutral'"
            dot
          >
            {{ data.enabled ? 'Enabled' : 'Disabled' }}
          </CwaUiBadge>
        </CwaAdminListCell>
      </CwaAdminListRow>
    </template>
  </CwaAdminList>
</template>

<script setup lang="ts">
import { kindLabel } from './payment-method-format'

const columns = [
  { label: 'Payment method' },
  { label: 'Kind', width: '8rem' },
  { label: 'Gateway', width: '8rem' },
  { label: 'Position', width: '6rem', align: 'end' as const },
  { label: 'Status', width: '8rem' },
]

const orderOptions = [
  { label: 'Checkout order', value: { position: 'asc' } },
  { label: 'Name A to Z', value: { name: 'asc' } },
]
</script>
