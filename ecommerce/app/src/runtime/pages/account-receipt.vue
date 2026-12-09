<template>
  <div class="ecommerce-account-receipt-page w-full">
    <ClientOnly>
      <EcommerceAccountLayout
        page="receipt"
        :crumbs="[{ label: accountHeadings.order.title ?? '', to: `${accountPath}/orders/${orderId}` }, { label: accountHeadings.receipt.title ?? '' }]"
      >
        <EcommerceReceipt
          :order-id="orderId"
          title-tag="h2"
        />
      </EcommerceAccountLayout>
      <template #fallback>
        <p role="status">
          Loading your receipt…
        </p>
      </template>
    </ClientOnly>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useHead, useRoute } from '#imports'
import EcommerceAccountLayout from '../components/AccountLayout.vue'
import EcommerceReceipt from '../components/Receipt.vue'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'

const route = useRoute()
const orderId = computed(() => String(route.params.orderId ?? ''))
const { accountPath, accountHeadings } = useEcommerceConfig()

useHead({ title: accountHeadings.receipt.title, meta: [{ name: 'robots', content: 'noindex' }] })
</script>
