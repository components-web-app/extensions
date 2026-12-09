<template>
  <fieldset
    v-if="methods.length > 1"
    class="ecommerce-payment-method-picker mb-3 flex flex-col gap-2"
    :disabled="disabled"
  >
    <legend class="ecommerce-payment-method-picker__legend mb-2 font-semibold">
      {{ legend }}
    </legend>
    <div
      v-for="method of methods"
      :key="method.code"
      class="ecommerce-payment-method-picker__option flex items-start gap-2"
      :class="{ 'ecommerce-payment-method-picker__option--selected': method.code === modelValue }"
      :data-method="method.code"
    >
      <input
        :id="optionId(method.code)"
        type="radio"
        :name="name"
        :value="method.code"
        :checked="method.code === modelValue"
        :aria-describedby="method.description ? descriptionId(method.code) : undefined"
        class="ecommerce-payment-method-picker__radio mt-1"
        @change="emit('update:modelValue', method.code)"
      >
      <div class="flex flex-col">
        <label
          :for="optionId(method.code)"
          class="ecommerce-payment-method-picker__name"
        >{{ method.name }}</label>
        <p
          v-if="method.description"
          :id="descriptionId(method.code)"
          class="ecommerce-payment-method-picker__description text-sm text-[var(--ecommerce-muted,inherit)]"
        >
          {{ method.description }}
        </p>
      </div>
    </div>
  </fieldset>
  <div
    v-else-if="methods.length === 1"
    class="ecommerce-payment-method-picker ecommerce-payment-method-picker--single mb-3"
    :data-method="methods[0]!.code"
  >
    <p class="ecommerce-payment-method-picker__name font-semibold">
      {{ methods[0]!.name }}
    </p>
    <p
      v-if="methods[0]!.description"
      class="ecommerce-payment-method-picker__description text-sm text-[var(--ecommerce-muted,inherit)]"
    >
      {{ methods[0]!.description }}
    </p>
  </div>
</template>

<script setup lang="ts">
import { useId } from 'vue'
import type { PaymentMethodResource } from '../checkout/types'

withDefaults(defineProps<{
  methods: PaymentMethodResource[]
  modelValue: string | null
  disabled?: boolean
  legend?: string
}>(), {
  disabled: false,
  legend: 'How would you like to pay?',
})

const emit = defineEmits<{ 'update:modelValue': [code: string] }>()

const id = useId()
const name = `ecommerce-payment-method-${id}`

function optionId(code: string) {
  return `${name}-${code}`
}

function descriptionId(code: string) {
  return `${optionId(code)}-description`
}
</script>
