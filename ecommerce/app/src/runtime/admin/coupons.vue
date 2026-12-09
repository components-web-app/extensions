<template>
  <CwaAdminList
    title="Coupons"
    fetch-url="/coupons"
    noun="coupons"
    create-noun="coupon"
    :columns="columns"
    :order-options="orderOptions"
    search-label="Search codes"
  >
    <template #item="{ data, link }">
      <CwaAdminListRow
        :to="link"
        :title="data.code"
        :sub="discount(data)"
        :dim="status(data).ended"
      >
        <CwaAdminListCell align="end">
          {{ data.minimumSubtotal ? money(data.minimumSubtotal, currency, locale) : 'None' }}
        </CwaAdminListCell>
        <CwaAdminListCell>
          {{ windowText(data) }}
        </CwaAdminListCell>
        <CwaAdminListCell>
          <CwaUiBadge
            :tone="status(data).tone"
            dot
          >
            {{ status(data).label }}
          </CwaUiBadge>
        </CwaAdminListCell>
      </CwaAdminListRow>
    </template>
  </CwaAdminList>
</template>

<script setup lang="ts">
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { couponDiscount, couponStatus, couponWindow, type AdminCoupon } from './coupon-format'
import { money } from './format'

const { locale, currency } = useEcommerceConfig()

const columns = [
  { label: 'Coupon' },
  { label: 'Minimum', width: '7rem', align: 'end' as const },
  { label: 'Window', width: '14rem' },
  { label: 'Status', width: '8rem' },
]

const orderOptions = [
  { label: 'Code A to Z', value: { code: 'asc' } },
  { label: 'Code Z to A', value: { code: 'desc' } },
  { label: 'Ending soonest', value: { endsAt: 'asc' } },
  { label: 'Ending latest', value: { endsAt: 'desc' } },
]

const discount = (data: AdminCoupon) => couponDiscount(data, currency, locale)
const windowText = (data: AdminCoupon) => couponWindow(data, locale)
const status = (data: AdminCoupon) => couponStatus(data, new Date())
</script>
