<template>
  <form
    ref="form"
    class="ecommerce-checkout-billing grid gap-3 sm:grid-cols-2"
    aria-label="Billing details"
    novalidate
    @submit.prevent="emit('submit')"
  >
    <div
      v-if="savedAddresses.length"
      class="flex flex-col gap-1 sm:col-span-2"
    >
      <label :for="inputId('savedAddress')">{{ savedAddressesLabel }}</label>
      <select
        :id="inputId('savedAddress')"
        v-model="chosenAddress"
        name="savedAddress"
        :class="inputClass"
        :disabled="disabled"
        @change="useSavedAddress"
      >
        <option value="">
          Choose…
        </option>
        <option
          v-for="saved of savedAddresses"
          :key="saved['@id']"
          :value="saved['@id']"
        >
          {{ addressSummary(saved) }}
        </option>
      </select>
    </div>
    <div
      v-for="field of fields"
      :key="field.name"
      :class="['flex flex-col gap-1', field.wide ? 'sm:col-span-2' : '']"
    >
      <label :for="inputId(field.name)">
        {{ field.label }}<span
          v-if="!field.required"
          class="text-sm opacity-75"
        > (optional)</span>
      </label>
      <select
        v-if="field.options"
        :id="inputId(field.name)"
        v-model="address[field.name]"
        :name="field.name"
        :class="inputClass"
        :autocomplete="field.autocomplete"
        :aria-invalid="errors[field.name] ? 'true' : undefined"
        :aria-describedby="errors[field.name] ? errorId(field.name) : undefined"
        :disabled="disabled"
      >
        <option value="">
          Choose…
        </option>
        <template v-if="field.common?.length">
          <option
            v-for="option of field.common"
            :key="`common-${option.value}`"
            :value="option.value"
          >
            {{ option.label }}
          </option>
          <option
            value="-"
            disabled
          >
            ──────────
          </option>
        </template>
        <option
          v-for="option of field.options"
          :key="option.value"
          :value="option.value"
        >
          {{ option.label }}
        </option>
      </select>
      <input
        v-else
        :id="inputId(field.name)"
        v-model="address[field.name]"
        :name="field.name"
        :class="inputClass"
        type="text"
        :autocomplete="field.autocomplete"
        :aria-invalid="errors[field.name] ? 'true' : undefined"
        :aria-describedby="errors[field.name] ? errorId(field.name) : undefined"
        :disabled="disabled"
      >
      <p
        v-if="errors[field.name]"
        :id="errorId(field.name)"
        class="text-sm text-[var(--ecommerce-error,#b91c1c)]"
      >
        {{ errors[field.name] }}
      </p>
    </div>
    <div class="sm:col-span-2">
      <slot />
    </div>
  </form>
</template>

<script setup lang="ts">
import { computed, nextTick, ref, useTemplateRef } from 'vue'
import type { CustomerAddressResource } from '../account/types'
import { addressSummary, billingFields, countryOptions, US_STATES, type emptyBillingAddress } from '../checkout/billing'
import type { BillingField } from '../checkout/types'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'

type Address = ReturnType<typeof emptyBillingAddress>

const props = withDefaults(defineProps<{
  errors?: Partial<Record<BillingField, string>>
  disabled?: boolean
  inputClass?: string
  savedAddresses?: CustomerAddressResource[]
  savedAddressesLabel?: string
}>(), {
  errors: () => ({}),
  disabled: false,
  savedAddresses: () => [],
  savedAddressesLabel: 'Saved addresses',
  inputClass: 'w-full border border-[var(--ecommerce-border,rgb(0_0_0/0.3))] rounded-[var(--ecommerce-radius,0)] bg-white px-2 py-1.5 disabled:opacity-60',
})

const address = defineModel<Address>({ required: true })
const emit = defineEmits<{ submit: [] }>()

const { commonCountries, locale } = useEcommerceConfig()
const countries = countryOptions(locale)
const common = commonCountries.flatMap(code => countries.find(country => country.value === code) ?? [])
const states = US_STATES.map(code => ({ value: code, label: code }))
const form = useTemplateRef<HTMLFormElement>('form')

interface Field {
  name: BillingField
  label: string
  autocomplete: string
  required: boolean
  wide?: boolean
  options?: { value: string, label: string }[]
  common?: { value: string, label: string }[]
}

const fields = computed<Field[]>(() => {
  const country = address.value.country
  return [
    { name: 'firstName', label: 'First name', autocomplete: 'billing given-name', required: true },
    { name: 'lastName', label: 'Last name', autocomplete: 'billing family-name', required: true },
    { name: 'address1', label: 'Address line 1', autocomplete: 'billing address-line1', required: true, wide: true },
    { name: 'address2', label: 'Address line 2', autocomplete: 'billing address-line2', required: false, wide: true },
    { name: 'city', label: 'Town or city', autocomplete: 'billing address-level2', required: true },
    { name: 'postalCode', label: 'Postcode', autocomplete: 'billing postal-code', required: country !== 'IE' },
    { name: 'country', label: 'Country', autocomplete: 'billing country', required: true, options: countries, common },
    ...(country === 'US' ? [{ name: 'state' as const, label: 'State', autocomplete: 'billing address-level1', required: true, options: states }] : []),
  ]
})

const chosenAddress = ref('')

function useSavedAddress() {
  const saved = props.savedAddresses.find(candidate => candidate['@id'] === chosenAddress.value)
  if (saved) {
    address.value = billingFields(saved)
  }
}

function inputId(field: BillingField | 'savedAddress') {
  return `ecommerce-billing-${field}`
}

function errorId(field: BillingField) {
  return `ecommerce-billing-${field}-error`
}

async function focusFirstError() {
  await nextTick()
  form.value?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus()
}

defineExpose({ focusFirstError })
</script>
