<template>
  <CwaAdminList
    title="Payment methods"
    fetch-url="/payment_methods"
    noun="payment methods"
    create-noun="payment method"
    :columns="columns"
    :default-order="{ position: 'asc' }"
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
  { label: 'Payment method', sort: 'name' },
  { label: 'Kind' },
  { label: 'Gateway' },
  { label: 'Position', sort: 'position', align: 'end' as const },
  { label: 'Status' },
]
</script>
