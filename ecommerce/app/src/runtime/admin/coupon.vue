<template>
  <CwaUiDialog
    v-if="localResourceData || isLoading || loadFailed"
    placement="right"
    :title="title"
    :tabs="tabs"
    :form="form"
    :loading="isLoading"
    :load-failed="loadFailed"
    noun="coupon"
    :create-noun="isAdding ? 'coupon' : undefined"
    @close="$emit('close')"
    @retry="loadResource()"
    @save="saveResource()"
  >
    <template #details>
      <CwaUiFormSection>
        <CwaUiInput
          field="code"
          label="Code"
          info="What the customer types in the basket. It's saved in capitals."
          autocomplete="off"
        />
        <CwaUiSegmented
          field="type"
          label="Discount"
          :options="typeOptions"
        />
        <CwaUiInput
          v-if="coupon?.type === 'fixed'"
          :model="amountModel"
          label="Amount off"
          :prefix="sign"
          inputmode="decimal"
          autocomplete="off"
        />
        <CwaUiInput
          v-else
          :model="percentModel"
          label="Percentage off"
          info="From 1 to 100."
          inputmode="numeric"
          autocomplete="off"
        />
      </CwaUiFormSection>
      <CwaUiFormSection title="Conditions">
        <CwaUiInput
          :model="minimumModel"
          label="Minimum subtotal"
          :prefix="sign"
          info="Empty for no minimum."
          inputmode="decimal"
          autocomplete="off"
        />
        <CwaUiMultiSelect
          field="variants"
          label="Variants"
          info="The coupon only discounts these. None chosen means every variant."
          placeholder="Every variant"
          search-placeholder="Search variants"
          :options="variantOptions"
        />
      </CwaUiFormSection>
      <CwaUiFormSection
        title="Limits"
        :columns="2"
      >
        <CwaUiInput
          :model="usageLimitModel"
          label="Uses in total"
          info="Empty for no limit."
          inputmode="numeric"
          autocomplete="off"
        />
        <CwaUiInput
          :model="perCustomerModel"
          label="Uses per customer"
          info="Empty for no limit."
          inputmode="numeric"
          autocomplete="off"
        />
      </CwaUiFormSection>
      <CwaUiFormSection
        title="Window"
        description="Empty for no start or end."
        :columns="2"
      >
        <div class="cwa:flex cwa:items-end cwa:gap-2">
          <CwaUiDatePicker
            field="startsAt"
            label="Starts"
            :locale="locale"
          />
          <CwaUiButton
            v-if="coupon?.startsAt"
            label="Clear start"
            variant="ghost"
            @click="clear('startsAt')"
          />
        </div>
        <div class="cwa:flex cwa:items-end cwa:gap-2">
          <CwaUiDatePicker
            field="endsAt"
            label="Ends"
            :locale="locale"
          />
          <CwaUiButton
            v-if="coupon?.endsAt"
            label="Clear end"
            variant="ghost"
            @click="clear('endsAt')"
          />
        </div>
      </CwaUiFormSection>
    </template>
    <template #info>
      <CwaUiFormSection>
        <CwaAdminResourceId :iri="coupon?.['@id']" />
      </CwaUiFormSection>
      <CwaUiFormSection
        title="Delete this coupon"
        description="Customers can no longer use it. Orders that used it keep their discount."
      >
        <div>
          <CwaUiButton
            label="Delete coupon"
            tone="danger"
            :loading="isUpdating"
            @click="remove"
          />
        </div>
      </CwaUiFormSection>
    </template>
  </CwaUiDialog>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useCwa, useCwaAdminItem, useCwaConfirm } from '#imports'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import type { AdminCoupon } from './coupon-format'
import { fetchAll } from './fetch-all'
import { currencySymbol } from './format'
import { formatMinorUnits, formatWholeNumber, isUnreadable, minorUnitDigits, parseMinorUnits, parseWholeNumber, textModel } from './models'

interface AdminProduct {
  '@id'?: string
  'title'?: string
}

interface AdminVariant {
  '@id': string
  'product'?: string
  'sku': string
  'format': string
}

const emit = defineEmits<{ close: [], reload: [] }>()

const $cwa = useCwa()
const confirm = useCwaConfirm()
const { locale, currency } = useEcommerceConfig()
const digits = minorUnitDigits(currency, locale)
const sign = currencySymbol(currency, locale)
const NO_LIMIT = 'Enter a whole number, or leave it empty for no limit.'

const { localResourceData, resource, isAdding, isLoading, loadFailed, isUpdating, loadResource, saveResource, deleteResource, form } = useCwaAdminItem({
  createEndpoint: '/coupons',
  emit,
  resourceType: 'Coupon',
  defaultResource: { code: '', type: 'percentage', value: 0, minimumSubtotal: 0, variants: [], usageLimit: null, usageLimitPerCustomer: null, startsAt: null, endsAt: null },
  validate: (data: AdminCoupon) => {
    const errors: Record<string, string> = {}
    if (isUnreadable(data.value)) {
      errors.value = data.type === 'fixed' ? `Enter an amount, such as ${formatMinorUnits(5 * 10 ** digits, digits)}.` : 'Enter a whole number, such as 15.'
    }
    if (isUnreadable(data.minimumSubtotal)) {
      errors.minimumSubtotal = `Enter an amount, such as ${formatMinorUnits(20 * 10 ** digits, digits)}.`
    }
    if (isUnreadable(data.usageLimit)) {
      errors.usageLimit = NO_LIMIT
    }
    if (isUnreadable(data.usageLimitPerCustomer)) {
      errors.usageLimitPerCustomer = NO_LIMIT
    }
    return Object.keys(errors).length ? errors : undefined
  },
})

const coupon = computed(() => localResourceData.value as AdminCoupon | undefined)
const title = computed(() => isAdding.value ? 'New coupon' : ((resource.value as AdminCoupon | undefined)?.code || 'Coupon'))
const tabs = computed(() => isAdding.value ? [{ key: 'details', label: 'Details' }] : [{ key: 'details', label: 'Details' }, { key: 'info', label: 'Info' }])

const typeOptions = [
  { label: 'Percentage', value: 'percentage' },
  { label: 'Fixed amount', value: 'fixed' },
]

const money = (field: string, blank: number | null) => textModel(form.model<string>(field), text => parseMinorUnits(text, digits, blank), value => formatMinorUnits(value, digits))
const whole = (field: string, blank: number | null) => textModel(form.model<string>(field), text => parseWholeNumber(text, blank), formatWholeNumber)

const amountModel = money('value', 0)
const percentModel = whole('value', 0)
const minimumModel = money('minimumSubtotal', 0)
const usageLimitModel = whole('usageLimit', null)
const perCustomerModel = whole('usageLimitPerCustomer', null)

const variantOptions = ref<{ label: string, value: string }[]>([])

onMounted(async () => {
  const variants = await fetchAll<AdminVariant>($cwa, '/product_variants')
  const productIris = [...new Set(variants.map(variant => variant.product).filter((iri): iri is string => !!iri))]
  const products = await Promise.all(productIris.map(async (path) => {
    const { response } = $cwa.fetch({ path, noQuery: true })
    return ((await response.catch(() => undefined))?._data ?? {}) as AdminProduct
  }))
  const titles = new Map(productIris.map((iri, index) => [iri, products[index]!.title]))
  variantOptions.value = variants
    .map(variant => ({ label: [titles.get(variant.product ?? ''), `${variant.format} (${variant.sku})`].filter(Boolean).join(', '), value: variant['@id'] }))
    .sort((a, b) => a.label.localeCompare(b.label, locale))
})

function clear(field: 'startsAt' | 'endsAt') {
  if (localResourceData.value) {
    localResourceData.value[field] = null
  }
}

async function remove() {
  const code = (resource.value as AdminCoupon | undefined)?.code || 'this coupon'
  const confirmed = await confirm({
    title: `Delete “${code}”?`,
    lines: [
      ...(form.unsavedFields.length ? [{ text: `Your ${form.unsavedFields.length} unsaved ${form.unsavedFields.length === 1 ? 'change is' : 'changes are'} discarded too.` }] : []),
      { text: 'This can\'t be undone.' },
    ],
    keep: 'Don\'t delete',
    go: 'Delete coupon',
    tone: 'danger',
  })
  if (confirmed) {
    await deleteResource(undefined, undefined, true)
  }
}
</script>
