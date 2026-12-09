<template>
  <div class="ecommerce-basket-lines">
    <ul
      v-if="basket.lines.value.length"
      :class="listClass"
    >
      <li
        v-for="(line, index) of basket.lines.value"
        :key="line.iri"
        :class="lineClass"
      >
        <span
          :id="`${id}-${index}`"
          class="ecommerce-basket-lines__name flex grow items-start gap-3"
        >
          <img
            v-if="line.imageUrl"
            :src="line.imageUrl"
            alt=""
            loading="lazy"
            :class="imageClass"
          >
          <span class="ecommerce-basket-lines__text flex flex-col">
            <NuxtLink
              v-if="line.pageUrl"
              :to="line.pageUrl"
              class="ecommerce-basket-lines__title"
            >{{ line.title || 'Item' }}</NuxtLink>
            <span
              v-else
              class="ecommerce-basket-lines__title"
            >{{ line.title || 'Item' }}</span>
            <span
              v-if="line.format"
              class="ecommerce-basket-lines__format text-sm opacity-75"
            >{{ line.format }}</span>
          </span>
        </span>
        <span
          v-if="readonly && line.quantity > 1"
          class="ecommerce-basket-lines__quantity tabular-nums"
        >× {{ line.quantity }}</span>
        <span
          v-else-if="!readonly"
          class="ecommerce-basket-lines__quantity flex items-center gap-2"
        >
          <label
            :for="`${id}-${index}-quantity`"
            :class="quantityLabelClass"
          >{{ quantityLabel }}</label>
          <input
            :id="`${id}-${index}-quantity`"
            type="number"
            inputmode="numeric"
            min="1"
            :max="maxQuantity"
            step="1"
            :value="line.quantity"
            :aria-describedby="`${id}-${index}`"
            :disabled="basket.loading.value"
            :class="quantityClass"
            @change="changeQuantity(line, $event)"
          >
        </span>
        <EcommercePrice
          class="ecommerce-basket-lines__total tabular-nums"
          :amount="line.total"
          :currency="basket.currency.value"
        />
        <button
          v-if="!readonly"
          type="button"
          :class="removeClass"
          :disabled="basket.loading.value"
          :aria-label="`Remove ${describe(line)}`"
          @click="askToRemove(line)"
        >
          <slot
            name="remove"
            :line="line"
          >
            Remove
          </slot>
        </button>
      </li>
    </ul>
    <slot
      v-else
      name="empty"
    >
      <p>Your basket is empty.</p>
    </slot>
    <slot
      v-if="confirming"
      name="confirm-remove"
      :line="confirming"
      :confirm="confirmRemove"
      :cancel="cancelRemove"
    >
      <EcommerceConfirmDialog
        :title="removeTitle"
        :message="removeMessage.replace('{item}', describe(confirming))"
        :confirm-label="removeConfirmLabel"
        :cancel-label="removeCancelLabel"
        @confirm="confirmRemove"
        @cancel="cancelRemove"
      />
    </slot>
  </div>
</template>

<script setup lang="ts">
import { ref, useId } from 'vue'
import { useBasket } from '../composables/useBasket'
import type { BasketLine } from '../basket/types'
import EcommerceConfirmDialog from './ConfirmDialog.vue'
import EcommercePrice from './Price.vue'

withDefaults(defineProps<{
  readonly?: boolean
  quantityLabel?: string
  quantityLabelClass?: string
  listClass?: string
  lineClass?: string
  removeClass?: string
  quantityClass?: string
  imageClass?: string
  removeTitle?: string
  removeMessage?: string
  removeConfirmLabel?: string
  removeCancelLabel?: string
}>(), {
  readonly: false,
  quantityLabel: 'Quantity',
  quantityLabelClass: 'text-sm',
  quantityClass: 'w-16 rounded-[var(--ecommerce-radius,0)] border border-[var(--ecommerce-divider,rgb(0_0_0/0.1))] px-2 py-1 tabular-nums disabled:opacity-50',
  listClass: 'divide-y divide-[var(--ecommerce-divider,rgb(0_0_0/0.1))]',
  lineClass: 'flex flex-wrap items-center gap-x-4 gap-y-1 py-3',
  imageClass: 'ecommerce-basket-lines__image w-16 shrink-0 object-contain',
  removeTitle: 'Are you sure?',
  removeMessage: 'Remove {item} from your basket?',
  removeConfirmLabel: 'Remove',
  removeCancelLabel: 'Cancel',
  removeClass: 'text-sm text-[var(--ecommerce-link,inherit)] underline underline-offset-2 disabled:opacity-50',
})

const maxQuantity = 99
const basket = useBasket()
const id = `ecommerce-basket-line-${useId()}`
const confirming = ref<BasketLine | null>(null)

function askToRemove(line: BasketLine) {
  confirming.value = line
}

function cancelRemove() {
  confirming.value = null
}

function confirmRemove() {
  const line = confirming.value
  confirming.value = null
  if (line) {
    basket.remove(line.iri).catch(() => undefined)
  }
}

function changeQuantity(line: BasketLine, event: Event) {
  const input = event.target as HTMLInputElement
  const quantity = Number(input.value)
  if (input.value === '' || !Number.isInteger(quantity) || quantity < 1 || quantity > maxQuantity) {
    input.value = String(line.quantity)
    return
  }
  if (quantity !== line.quantity) {
    basket.setQuantity(line.iri, quantity).catch(() => {
      input.value = String(line.quantity)
    })
  }
}

function describe(line: BasketLine) {
  return [line.title || 'item', line.format].filter(Boolean).join(', ')
}
</script>
