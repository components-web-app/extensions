<template>
  <div
    v-if="dropdown"
    ref="root"
    class="ecommerce-mini-basket ecommerce-mini-basket--dropdown relative flex"
    @keydown.esc="close(true)"
  >
    <button
      :id="toggleId"
      ref="toggle"
      type="button"
      class="ecommerce-mini-basket__toggle flex cursor-pointer items-center gap-2 whitespace-nowrap px-4 py-2 text-[var(--ecommerce-mini-basket-color,inherit)] transition-colors"
      :class="open
        ? 'ecommerce-mini-basket__toggle--open bg-[var(--ecommerce-mini-basket-active,rgb(0_0_0/0.05))]'
        : 'bg-[var(--ecommerce-mini-basket-background,transparent)] hover:bg-[var(--ecommerce-mini-basket-active,rgb(0_0_0/0.05))]'"
      :aria-expanded="open"
      :aria-controls="panelId"
      @click="open ? close() : (open = true)"
    >
      <slot name="icon" />
      <span :style="visuallyHidden">{{ label }}, {{ countLabel || emptyLabel }}, total</span>
      <EcommercePrice
        :amount="basket.total.value"
        :currency="basket.currency.value"
        split
      />
      <span
        v-if="countLabel"
        class="ecommerce-mini-basket__count"
        aria-hidden="true"
      >{{ countLabel }}</span>
    </button>
    <div
      v-show="open"
      :id="panelId"
      role="region"
      :aria-labelledby="toggleId"
      class="ecommerce-mini-basket__panel absolute top-full right-0 z-40 w-[300px] max-w-[100vw] bg-[var(--ecommerce-mini-basket-panel,#fff)] p-4 text-[var(--ecommerce-mini-basket-on-panel,inherit)] shadow-lg"
    >
      <slot
        v-if="!basket.lines.value.length"
        name="empty"
      >
        <p class="ecommerce-mini-basket__empty">
          {{ emptyText }}
        </p>
      </slot>
      <template v-else>
        <ul class="ecommerce-mini-basket__lines">
          <li
            v-for="line of basket.lines.value"
            :key="line.iri"
            class="ecommerce-mini-basket__line border-b border-[var(--ecommerce-mini-basket-divider,var(--ecommerce-divider,rgb(0_0_0/0.1)))] px-[0.2rem] py-[0.3rem]"
          >
            {{ line.quantity }} × <strong class="font-bold">{{ line.title || 'Item' }}</strong><template v-if="line.format">, {{ line.format }}</template>
            <EcommercePrice
              :amount="line.unitPrice"
              :currency="basket.currency.value"
              split
              class="ml-1"
            />
          </li>
          <li class="ecommerce-mini-basket__line ecommerce-mini-basket__subtotal border-b border-[var(--ecommerce-mini-basket-divider,var(--ecommerce-divider,rgb(0_0_0/0.1)))] px-[0.2rem] py-[0.3rem]">
            <strong class="font-bold">{{ subtotalLabel }}</strong>: <EcommercePrice
              :amount="basket.subtotal.value"
              :currency="basket.currency.value"
              split
            />
          </li>
        </ul>
        <NuxtLink
          :to="basketPath"
          class="ecommerce-mini-basket__action ecommerce-mini-basket__action--basket mt-2 block rounded-[var(--ecommerce-radius,0)] border border-[var(--ecommerce-secondary,currentColor)] bg-[var(--ecommerce-secondary,transparent)] px-3 py-1.5 text-center text-[var(--ecommerce-on-secondary,inherit)] transition-colors hover:bg-[var(--ecommerce-secondary-hover,var(--ecommerce-secondary,transparent))]"
          @click="close()"
        >
          {{ basketLabel }}
        </NuxtLink>
        <NuxtLink
          :to="checkoutPath"
          class="ecommerce-mini-basket__action ecommerce-mini-basket__action--checkout mt-2 block rounded-[var(--ecommerce-radius,0)] border border-[var(--ecommerce-primary,#000)] bg-[var(--ecommerce-primary,#000)] px-3 py-1.5 text-center text-[var(--ecommerce-on-primary,#fff)] transition-colors hover:bg-[var(--ecommerce-primary-hover,var(--ecommerce-primary,#000))]"
          @click="close()"
        >
          {{ checkoutLabel }}
        </NuxtLink>
      </template>
    </div>
  </div>
  <NuxtLink
    v-else
    :to="basketPath"
    class="ecommerce-mini-basket"
  >
    <slot name="icon" />
    <span :style="visuallyHidden">{{ label }}, {{ itemCount }} {{ itemCount === 1 ? 'item' : 'items' }}, total</span>
    <EcommercePrice
      :amount="basket.total.value"
      :currency="basket.currency.value"
    />
  </NuxtLink>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, useId, useTemplateRef, watch } from 'vue'
import { useRoute } from '#imports'
import { useBasket } from '../composables/useBasket'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { visuallyHidden } from '../utils/visually-hidden'
import EcommercePrice from './Price.vue'

const props = withDefaults(defineProps<{
  label?: string
  dropdown?: boolean
  emptyLabel?: string
  emptyText?: string
  subtotalLabel?: string
  basketLabel?: string
  checkoutLabel?: string
}>(), {
  label: 'Basket',
  dropdown: false,
  emptyLabel: 'empty',
  emptyText: 'Your basket is empty.',
  subtotalLabel: 'Subtotal',
  basketLabel: 'View and edit basket',
  checkoutLabel: 'Checkout',
})

const basket = useBasket()
const { basketPath, checkoutPath } = useEcommerceConfig()
const route = useRoute()
const itemCount = basket.itemCount
const open = ref(false)
const id = useId()
const toggleId = `ecommerce-mini-basket-toggle-${id}`
const panelId = `ecommerce-mini-basket-panel-${id}`
const root = useTemplateRef<HTMLElement>('root')
const toggle = useTemplateRef<HTMLButtonElement>('toggle')

const countLabel = computed(() => {
  const count = itemCount.value
  if (!count) {
    return ''
  }
  return count === 1 ? '1 item' : `${count} items`
})

function close(returnFocus = false) {
  open.value = false
  if (returnFocus) {
    toggle.value?.focus()
  }
}

function onDocumentClick(event: MouseEvent) {
  if (open.value && root.value && !root.value.contains(event.target as Node)) {
    close()
  }
}

watch(() => route.fullPath, () => close())

onMounted(() => {
  basket.load().catch(() => undefined)
  if (props.dropdown) {
    document.addEventListener('click', onDocumentClick)
  }
})

onBeforeUnmount(() => {
  document.removeEventListener('click', onDocumentClick)
})
</script>
