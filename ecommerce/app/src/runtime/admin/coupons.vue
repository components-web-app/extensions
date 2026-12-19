<template>
  <CwaAdminList
    title="Coupons"
    fetch-url="/coupons"
    noun="coupons"
    create-noun="coupon"
    :columns="columns"
    :default-order="{ code: 'asc' }"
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
  { label: 'Coupon', sort: 'code' },
  { label: 'Minimum', align: 'end' as const },
  { label: 'Window', sort: 'endsAt' },
  { label: 'Status' },
]

const discount = (data: AdminCoupon) => couponDiscount(data, currency, locale)
const windowText = (data: AdminCoupon) => couponWindow(data, locale)
const status = (data: AdminCoupon) => couponStatus(data, new Date())
</script>
