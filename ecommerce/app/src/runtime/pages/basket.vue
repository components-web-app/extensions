<template>
  <div class="ecommerce-basket-page mx-auto w-full max-w-5xl px-4 py-8">
    <EcommerceBasket>
      <template
        v-for="(component, name) of slots"
        :key="name"
        #[name]="slotProps"
      >
        <component
          :is="component"
          v-bind="slotProps"
        />
      </template>
    </EcommerceBasket>
  </div>
</template>

<script setup lang="ts">
import { useHead } from '#imports'
import pageSlots from '#ecommerce-slots'
import EcommerceBasket from '../components/Basket.vue'

const slots = pageSlots.basket ?? {}

useHead({ title: 'Your basket' })
</script>
