<template>
  <CwaUiDialog
    v-if="localResourceData || isLoading || loadFailed"
    :title="title"
    :form="form"
    :loading="isLoading"
    :load-failed="loadFailed"
    noun="variant"
    :create-noun="isAdding ? 'variant' : undefined"
    @close="$emit('close')"
    @retry="loadResource()"
    @save="save()"
  >
    <template #default>
      <CwaUiFormSection :columns="2">
        <CwaUiInput
          field="sku"
          label="SKU"
          info="Unique across the shop."
          autocomplete="off"
        />
        <CwaUiInput
          field="format"
          label="Format"
          info="What the customer chooses, such as PDF."
          autocomplete="off"
        />
        <CwaUiInput
          :model="priceModel"
          label="Price"
          :prefix="sign"
          inputmode="decimal"
          autocomplete="off"
        />
        <CwaUiToggle
          field="active"
          label="On sale"
          info="An inactive variant is hidden from customers."
        />
      </CwaUiFormSection>
      <CwaUiFormSection title="File">
        <CwaUiInput
          field="filePath"
          label="File path"
          info="Where the file is in private storage. Only admins see it. Empty for no download."
          width="full"
          autocomplete="off"
        />
      </CwaUiFormSection>
      <CwaUiFormSection
        v-if="components.length"
        title="Bundle"
        description="Buying this variant grants each of these."
      >
        <CwaUiDetailList :items="components" />
      </CwaUiFormSection>
    </template>
  </CwaUiDialog>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { useCwaAdminItem } from '#imports'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { currencySymbol } from './format'
import { formatMinorUnits, isUnreadable, minorUnitDigits, parseMinorUnits, textModel } from './models'

export interface AdminVariant {
  '@id': string
  'product'?: string
  'sku': string
  'format': string
  'price': number
  'active': boolean
  'filePath'?: string | null
  'components'?: string[]
}

const props = defineProps<{
  iri: string
  product: string
  skus: Record<string, string>
}>()

const emit = defineEmits<{ close: [], reload: [] }>()

const { locale, currency } = useEcommerceConfig()
const digits = minorUnitDigits(currency, locale)
const sign = currencySymbol(currency, locale)

const { localResourceData, resource, isAdding, isLoading, loadFailed, loadResource, saveResource, form } = useCwaAdminItem({
  endpoint: ref(props.iri),
  createEndpoint: '/product_variants',
  emit,
  resourceType: 'ProductVariant',
  openCreated: false,
  defaultResource: { product: props.product, sku: '', format: '', price: 0, active: true, filePath: null },
  validate: (data: Partial<AdminVariant>) => isUnreadable(data.price) ? { price: `Enter a price, such as ${formatMinorUnits(10 * 10 ** digits, digits)}.` } : undefined,
})

const variant = computed(() => localResourceData.value as Partial<AdminVariant> | undefined)
const title = computed(() => isAdding.value ? 'New variant' : ((resource.value as Partial<AdminVariant> | undefined)?.sku || 'Variant'))

const priceModel = textModel(form.model<string>('price'), text => parseMinorUnits(text, digits, 0), value => formatMinorUnits(value, digits))

const components = computed(() => (variant.value?.components ?? []).map((component, index) => ({
  label: `Component ${index + 1}`,
  value: props.skus[component] ?? component,
})))

async function save() {
  const local = localResourceData.value as Partial<AdminVariant> | undefined
  if (local && local.filePath === '') {
    local.filePath = null
  }
  const adding = isAdding.value
  const saved = await saveResource(adding)
  if (saved && !adding) {
    emit('reload')
  }
  return saved
}
</script>
