<template>
  <p class="ecommerce-offline-payment text-sm">
    {{ notice }}
  </p>
</template>

<script setup lang="ts">
defineOptions({ inheritAttrs: false })

withDefaults(defineProps<{ notice?: string }>(), {
  notice: 'Once you have placed your order, we will show you how to pay.',
})

defineExpose({ payload: async () => ({}) })
</script>
