<template>
  <div class="ecommerce-account-order-page w-full">
    <ClientOnly>
      <EcommerceAccountLayout
        page="order"
        :title="title"
        :crumbs="[{ label: title }]"
      >
        <EcommerceOrderDetail
          :order-id="orderId"
          @loaded="number = $event.number"
        />
      </EcommerceAccountLayout>
      <template #fallback>
        <p role="status">
          Loading your order…
        </p>
      </template>
    </ClientOnly>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useHead, useRoute } from '#imports'
import EcommerceAccountLayout from '../components/AccountLayout.vue'
import EcommerceOrderDetail from '../components/OrderDetail.vue'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'

const route = useRoute()
const orderId = computed(() => String(route.params.orderId ?? ''))
const number = ref('')
const { accountHeadings } = useEcommerceConfig()
const title = computed(() => number.value ? `${accountHeadings.order.title} #${number.value}` : accountHeadings.order.title ?? '')

watch(orderId, () => {
  number.value = ''
})

useHead({ title, meta: [{ name: 'robots', content: 'noindex' }] })
</script>
