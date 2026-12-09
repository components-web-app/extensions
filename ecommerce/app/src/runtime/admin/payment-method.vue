<template>
  <CwaUiDialog
    v-if="localResourceData || isLoading || loadFailed"
    placement="right"
    :title="title"
    :tabs="tabs"
    :form="form"
    :loading="isLoading"
    :load-failed="loadFailed"
    noun="payment method"
    :create-noun="isAdding ? 'payment method' : undefined"
    @close="$emit('close')"
    @retry="loadResource()"
    @save="saveResource()"
  >
    <template #details>
      <CwaUiFormSection>
        <CwaUiInput
          field="name"
          label="Name"
          info="What the customer sees at the checkout."
          autocomplete="off"
        />
        <CwaUiInput
          v-if="isAdding"
          field="code"
          label="Code"
          info="Lower-case letters and digits, joined by hyphens or underscores. It can't be changed later."
          autocomplete="off"
        />
        <CwaUiTextarea
          field="description"
          label="Description"
          info="Shown with the method at the checkout."
        />
        <CwaUiTextarea
          field="instructions"
          label="Instructions"
          info="Shown to the customer after they choose it, such as bank details for a transfer."
        />
        <CwaUiNumber
          field="position"
          label="Position"
          info="Lower numbers come first at the checkout."
        />
        <CwaUiToggle
          field="enabled"
          label="Enabled"
          info="A disabled method isn't offered at the checkout."
        />
      </CwaUiFormSection>
      <CwaUiFormSection title="Gateway">
        <template v-if="isAdding">
          <CwaUiSelect
            field="gatewayFactory"
            label="Gateway"
            :options="gatewayOptions"
          />
          <CwaUiSelect
            field="kind"
            label="Kind"
            :options="kindOptions"
          />
        </template>
        <CwaUiDetailList
          v-else
          :items="[{ label: 'Gateway', value: gateway?.label ?? method?.gatewayFactory }, { label: 'Kind', value: kindLabel(method?.kind) }]"
        />
        <CwaUiAlert
          v-if="gatewaysFailed"
          tone="danger"
          title="The gateway's settings couldn't be loaded."
        />
        <CwaUiDescriptorFields
          v-if="configFields.length"
          :fields="configFields"
          path="gatewayConfig"
        />
        <div v-if="!isAdding">
          <CwaUiButton
            label="Test connection"
            :loading="testing"
            :disabled="!!form.unsavedFields.length"
            :disabled-reason="form.unsavedFields.length ? 'Save your changes first: the test uses the saved settings.' : undefined"
            @click="testConnection"
          />
        </div>
        <CwaUiAlert
          v-if="connection"
          data-testid="connection-result"
          :tone="connection.ok ? 'success' : 'danger'"
          :title="connection.message"
        />
      </CwaUiFormSection>
    </template>
    <template #info>
      <CwaUiFormSection>
        <CwaAdminResourceId :iri="method?.['@id']" />
      </CwaUiFormSection>
      <CwaUiFormSection
        title="Delete this payment method"
        description="A method that has taken payments can't be deleted: disable it instead."
      >
        <div>
          <CwaUiButton
            label="Delete payment method"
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
import { createApiRequest } from '../basket/api'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { fetchAll } from './fetch-all'
import { kindLabel } from './payment-method-format'

interface AdminPaymentMethod {
  '@id'?: string
  'code'?: string
  'name'?: string
  'gatewayFactory'?: string
  'kind'?: string | null
}

interface AdminGateway {
  name: string
  label: string
  kinds: string[]
  configFields: { name: string, label: string, type: string, required: boolean, secret: boolean, kinds: string[] }[]
}

const emit = defineEmits<{ close: [], reload: [] }>()

const $cwa = useCwa()
const confirm = useCwaConfirm()
const request = createApiRequest(useEcommerceConfig().apiUrl)

const { localResourceData, resource, isAdding, isLoading, loadFailed, isUpdating, loadResource, saveResource, deleteResource, form } = useCwaAdminItem({
  createEndpoint: '/payment_methods',
  emit,
  resourceType: 'PaymentMethod',
  defaultResource: { code: '', name: '', description: null, instructions: null, position: 0, enabled: true, gatewayFactory: '', kind: null, gatewayConfig: {} },
})

const method = computed(() => localResourceData.value as AdminPaymentMethod | undefined)
const title = computed(() => isAdding.value ? 'New payment method' : ((resource.value as AdminPaymentMethod | undefined)?.name || 'Payment method'))
const tabs = computed(() => isAdding.value ? [{ key: 'details', label: 'Details' }] : [{ key: 'details', label: 'Details' }, { key: 'info', label: 'Info' }])

const gateways = ref<AdminGateway[]>([])
const gatewaysFailed = ref(false)

onMounted(async () => {
  try {
    gateways.value = await fetchAll<AdminGateway>($cwa, '/payment_gateways')
  }
  catch {
    gatewaysFailed.value = true
  }
})

const gateway = computed(() => gateways.value.find(candidate => candidate.name === method.value?.gatewayFactory))
const gatewayOptions = computed(() => gateways.value.map(candidate => ({ label: candidate.label, value: candidate.name })))
const kindOptions = computed(() => (gateway.value?.kinds ?? []).map(kind => ({ label: kindLabel(kind), value: kind })))
const configFields = computed(() => (gateway.value?.configFields ?? [])
  .filter(field => !field.kinds.length || (!!method.value?.kind && field.kinds.includes(method.value.kind))))

const testing = ref(false)
const connection = ref<{ ok: boolean, message: string }>()

async function testConnection() {
  const iri = method.value?.['@id']
  if (!iri) {
    return
  }
  testing.value = true
  try {
    connection.value = await request<{ ok: boolean, message: string }>(`${iri}/test-connection`, { method: 'POST', body: {} })
  }
  catch (error) {
    const detail = (error as { status?: number, data?: { detail?: unknown } }).status === 409 ? (error as { data?: { detail?: unknown } }).data?.detail : undefined
    connection.value = { ok: false, message: typeof detail === 'string' ? detail : 'The connection couldn\'t be tested.' }
  }
  finally {
    testing.value = false
  }
}

async function remove() {
  const name = (resource.value as AdminPaymentMethod | undefined)?.name || 'this payment method'
  const confirmed = await confirm({
    title: `Delete “${name}”?`,
    lines: [
      ...(form.unsavedFields.length ? [{ text: `Your ${form.unsavedFields.length} unsaved ${form.unsavedFields.length === 1 ? 'change is' : 'changes are'} discarded too.` }] : []),
      { text: 'This can\'t be undone.' },
    ],
    keep: 'Don\'t delete',
    go: 'Delete payment method',
    tone: 'danger',
  })
  if (confirmed) {
    await deleteResource(undefined, undefined, true)
  }
}
</script>
