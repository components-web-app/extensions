<template>
  <section
    v-if="variants.length"
    class="ecommerce-variant-picker"
    :aria-labelledby="headingId"
  >
    <h2
      :id="headingId"
      :style="visuallyHidden"
    >
      {{ heading }}
    </h2>
    <fieldset class="ecommerce-variant-picker__options mb-4 overflow-hidden rounded-[var(--ecommerce-radius,0)] border border-[var(--ecommerce-divider,rgb(0_0_0/0.1))]">
      <legend :style="visuallyHidden">
        {{ optionLabel }}
      </legend>
      <div
        class="ecommerce-variant-picker__header hidden grid-cols-[3rem_minmax(0,1fr)_9rem] bg-[var(--ecommerce-table-header,transparent)] py-2 text-[var(--ecommerce-on-table-header,inherit)] sm:grid"
        aria-hidden="true"
      >
        <span />
        <span>{{ optionLabel }}</span>
        <span>{{ priceLabel }}</span>
      </div>
      <label
        v-for="variant of variants"
        :key="variant['@id']"
        class="ecommerce-variant-picker__option grid cursor-pointer grid-cols-[3rem_minmax(0,1fr)] items-start gap-y-1 border-t border-[var(--ecommerce-divider,rgb(0_0_0/0.1))] py-2 transition-colors first-of-type:border-t-0 hover:bg-[var(--ecommerce-hover,rgb(0_0_0/0.04))] sm:grid-cols-[3rem_minmax(0,1fr)_9rem] sm:items-center"
        :class="{ 'ecommerce-variant-picker__option--selected': variant['@id'] === selected?.['@id'] }"
      >
        <span class="ecommerce-variant-picker__control flex justify-center pt-1 sm:pt-0">
          <input
            v-model="selectedIri"
            type="radio"
            :name="headingId"
            :value="variant['@id']"
            class="peer"
            :style="visuallyHidden"
          >
          <span
            class="ecommerce-variant-picker__radio relative block size-4 rounded-full bg-[var(--ecommerce-radio,#ddd)] peer-checked:bg-[var(--ecommerce-primary,#000)] peer-checked:after:absolute peer-checked:after:inset-1 peer-checked:after:rounded-full peer-checked:after:bg-[var(--ecommerce-on-primary,#fff)] peer-focus-visible:ring-2 peer-focus-visible:ring-[color:var(--ecommerce-focus-ring,currentColor)] peer-focus-visible:ring-offset-1"
            aria-hidden="true"
          />
        </span>
        <span class="ecommerce-variant-picker__name">{{ variant.format }}<slot
          name="variant"
          :variant="variant"
        /></span>
        <span class="ecommerce-variant-picker__price col-start-2 sm:col-start-auto">
          <EcommercePrice
            :amount="variant.price"
            :currency="variant.currency"
            split
            class="ecommerce-variant-picker__badge inline-block rounded-[var(--ecommerce-radius,0)] bg-[var(--ecommerce-badge,transparent)] px-[0.4em] py-[0.25em] leading-none text-[var(--ecommerce-on-badge,inherit)]"
          />
        </span>
      </label>
    </fieldset>
    <div
      v-if="quantityField"
      class="ecommerce-variant-picker__quantity mb-4 flex flex-col gap-1"
    >
      <label
        :for="`${headingId}-quantity`"
        :class="quantityLabelClass"
      >{{ quantityLabel }}</label>
      <input
        :id="`${headingId}-quantity`"
        type="number"
        inputmode="numeric"
        min="1"
        :max="maxQuantity"
        step="1"
        :value="quantity"
        :class="quantityClass"
        @change="changeQuantity"
      >
    </div>
    <EcommerceAddToBasket
      v-if="selected"
      :variant="selected['@id']"
      :quantity="quantityField ? quantity : undefined"
      :item-label="selectedLabel"
      :label="addLabel"
      :adding-label="addingLabel"
      :added-label="addedLabel"
      :button-class="buttonClass"
      @added="onAdded"
    />
  </section>
</template>

<script setup lang="ts">
import { computed, ref, useId } from 'vue'
import { navigateTo } from '#imports'
import { useBasketNotice } from '../composables/useBasketNotice'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { visuallyHidden } from '../utils/visually-hidden'
import EcommerceAddToBasket from './AddToBasket.vue'
import EcommercePrice from './Price.vue'

export interface EcommerceVariantOption {
  '@id': string
  format: string
  price: number
  currency?: string
}

const props = withDefaults(defineProps<{
  variants: EcommerceVariantOption[]
  itemLabel?: string
  heading?: string
  optionLabel?: string
  priceLabel?: string
  addLabel?: string
  addingLabel?: string
  addedLabel?: string
  goToBasket?: boolean
  quantityField?: boolean
  quantityLabel?: string
  quantityLabelClass?: string
  quantityClass?: string
  buttonClass?: string
}>(), {
  itemLabel: undefined,
  heading: 'Choose an option',
  optionLabel: 'Option',
  priceLabel: 'Price',
  addLabel: 'Add to basket',
  addingLabel: 'Adding…',
  addedLabel: undefined,
  goToBasket: false,
  quantityField: false,
  quantityLabel: 'Quantity',
  quantityLabelClass: undefined,
  quantityClass: 'w-24 rounded-[var(--ecommerce-radius,0)] border border-[var(--ecommerce-divider,rgb(0_0_0/0.1))] px-2 py-1 tabular-nums',
  buttonClass: 'block w-full rounded-[var(--ecommerce-radius,0)] border border-[var(--ecommerce-primary,#000)] bg-[var(--ecommerce-primary,#000)] px-4 py-2 text-[var(--ecommerce-on-primary,#fff)] transition-colors hover:border-[var(--ecommerce-primary-hover-border,var(--ecommerce-primary-hover,var(--ecommerce-primary,#000)))] hover:bg-[var(--ecommerce-primary-hover,var(--ecommerce-primary,#000))] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[color:var(--ecommerce-focus-ring,currentColor)] disabled:cursor-wait disabled:opacity-70',
})

const model = defineModel<string>()
const emit = defineEmits<{ added: [variant: string] }>()

const { basketPath } = useEcommerceConfig()
const notice = useBasketNotice()
const headingId = `ecommerce-variant-picker-${useId()}`
const maxQuantity = 99
const quantity = ref(1)

const selected = computed(() => props.variants.find(variant => variant['@id'] === model.value) ?? props.variants[0])
const selectedLabel = computed(() => [props.itemLabel, selected.value?.format].filter(Boolean).join(', '))
const selectedIri = computed({
  get: () => selected.value?.['@id'],
  set: (iri) => {
    model.value = iri
  },
})

function changeQuantity(event: Event) {
  const input = event.target as HTMLInputElement
  const value = Number(input.value)
  if (input.value === '' || !Number.isInteger(value) || value < 1 || value > maxQuantity) {
    input.value = String(quantity.value)
    return
  }
  quantity.value = value
}

async function onAdded(variant: string) {
  emit('added', variant)
  if (props.goToBasket) {
    notice.added.value = selectedLabel.value
    await navigateTo(basketPath)
  }
}
</script>
