<template>
  <CwaUiFormSection>
    <CwaUiAlert
      v-if="saveFailed"
      tone="danger"
      title="The change couldn't be saved."
    />
    <CwaUiToggle
      label="On sale"
      info="A product not on sale and its formats are hidden from customers."
      :model-value="active"
      :disabled="active === undefined || savingActive"
      @update:model-value="setActive"
    />
    <CwaUiItemList
      label="Formats"
      :items="items"
      :failed="variantsFailed ? 'The formats couldn\'t be loaded.' : undefined"
      empty="No formats yet"
      @open="editing = $event"
      @retry="loadVariants"
    >
      <template #action="{ item }">
        <CwaUiButton
          label="Delete"
          size="sm"
          tone="danger"
          @click="remove(item.key, skus[item.key] ?? item.title)"
        />
      </template>
    </CwaUiItemList>
    <div>
      <CwaUiButton
        label="Add format"
        @click="editing = 'add'"
      />
    </div>
    <ProductVariant
      v-if="editing"
      :key="editing"
      :iri="editing"
      :product="iri"
      :skus="skus"
      @close="closed"
      @reload="changed"
    />
  </CwaUiFormSection>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useCwa, useCwaConfirm } from '#imports'
import { createApiRequest } from '../basket/api'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { fetchAll } from './fetch-all'
import { money } from './format'
import ProductVariant, { type AdminVariant } from './ProductVariant.vue'

const props = defineProps<{
  iri: string
  data?: Record<string, unknown>
}>()

const emit = defineEmits<{ saved: [] }>()

const $cwa = useCwa()
const confirm = useCwaConfirm()
const config = useEcommerceConfig()
const { locale, currency } = config
const request = createApiRequest(config.apiUrl)

const active = ref<boolean>()
const savingActive = ref(false)
const saveFailed = ref(false)
const allVariants = ref<AdminVariant[]>()
const variantsFailed = ref(false)
const editing = ref<string>()

const skus = computed<Record<string, string>>(() => Object.fromEntries((allVariants.value ?? []).map(variant => [variant['@id'], variant.sku])))

const items = computed(() => variantsFailed.value
  ? undefined
  : allVariants.value
    ?.filter(variant => variant.product === props.iri)
    .map(variant => ({
      key: variant['@id'],
      title: variant.format || variant.sku,
      sub: [variant.sku, variant.filePath].filter(Boolean).join(' · '),
      end: money(variant.price, currency, locale),
      badge: variant.active ? undefined : 'Not on sale',
      dim: !variant.active,
    })))

async function loadProduct() {
  const { response } = $cwa.fetch({ path: props.iri, noQuery: true })
  const data = (await response)._data as { active?: boolean } | undefined
  active.value = data?.active ?? false
}

async function loadVariants() {
  try {
    allVariants.value = await fetchAll<AdminVariant>($cwa, '/product_variants')
    variantsFailed.value = false
  }
  catch {
    variantsFailed.value = true
  }
}

watch(() => props.iri, () => Promise.all([loadProduct(), loadVariants()]), { immediate: true })

async function setActive(value: boolean) {
  const previous = active.value
  active.value = value
  savingActive.value = true
  try {
    await request(props.iri, { method: 'PATCH', body: { active: value } })
    saveFailed.value = false
    emit('saved')
  }
  catch {
    active.value = previous
    saveFailed.value = true
  }
  finally {
    savingActive.value = false
  }
}

async function changed() {
  await loadVariants()
  emit('saved')
}

async function closed() {
  editing.value = undefined
  await loadVariants()
}

async function remove(iri: string, sku: string) {
  if (!await confirm({ title: `Delete “${sku}”?`, lines: [{ text: 'This can\'t be undone.' }], keep: 'Don\'t delete', go: 'Delete format', tone: 'danger' })) {
    return
  }
  try {
    await request(iri, { method: 'DELETE' })
    saveFailed.value = false
    emit('saved')
  }
  catch {
    saveFailed.value = true
  }
  await loadVariants()
}
</script>
