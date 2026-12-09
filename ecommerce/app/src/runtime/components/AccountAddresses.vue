<template>
  <div class="ecommerce-account-addresses">
    <p
      v-if="notice"
      role="status"
      class="ecommerce-account-addresses__notice mb-4 text-sm"
    >
      {{ notice }}
    </p>
    <p
      v-if="failure"
      role="alert"
      class="ecommerce-account-addresses__error mb-4 text-sm text-[var(--ecommerce-error,#b91c1c)]"
    >
      {{ failure }}
    </p>
    <section
      v-if="editing"
      class="ecommerce-account-addresses__editor"
    >
      <h2 :class="headingClass">
        {{ editing === 'new' ? addLabel : editHeading }}
      </h2>
      <EcommerceCheckoutBilling
        v-model="draft"
        :errors="draftErrors"
        :disabled="busy"
        @submit="saveDraft"
      >
        <div class="flex flex-wrap gap-2">
          <button
            type="submit"
            :class="buttonClass"
            :disabled="busy"
            :aria-busy="busy"
          >
            {{ editing === 'new' ? addSubmitLabel : saveLabel }}
          </button>
          <button
            type="button"
            :class="secondaryButtonClass"
            :disabled="busy"
            @click="closeEditor"
          >
            {{ cancelLabel }}
          </button>
        </div>
      </EcommerceCheckoutBilling>
    </section>
    <template v-else>
      <p
        v-if="loading"
        role="status"
      >
        {{ loadingText }}
      </p>
      <p
        v-else-if="!addresses.length"
        class="ecommerce-account-addresses__empty mb-4"
      >
        {{ emptyText }}
      </p>
      <ul
        v-else
        class="ecommerce-account-addresses__list mb-4 grid gap-4 sm:grid-cols-2"
      >
        <li
          v-for="address of addresses"
          :key="address['@id']"
          :class="['ecommerce-account-addresses__card flex flex-col gap-2 border border-[var(--ecommerce-divider,rgb(0_0_0/0.1))] bg-[var(--ecommerce-card,#fff)] p-4', address.default ? 'ecommerce-account-addresses__card--default sm:col-span-2' : '']"
        >
          <h2
            v-if="address.default"
            :class="headingClass"
          >
            {{ defaultHeading }}
          </h2>
          <address class="not-italic">
            <span
              v-for="(line, index) of addressLines(address, locale)"
              :key="index"
              class="block"
            >{{ line }}</span>
          </address>
          <div class="mt-auto flex flex-wrap gap-2">
            <button
              type="button"
              data-action="edit"
              :class="secondaryButtonClass"
              :disabled="busy"
              @click="openEditor(address)"
            >
              {{ editLabel }}
            </button>
            <button
              v-if="!address.default"
              type="button"
              data-action="default"
              :class="secondaryButtonClass"
              :disabled="busy"
              @click="makeDefault(address)"
            >
              {{ setDefaultLabel }}
            </button>
            <button
              type="button"
              data-action="delete"
              :class="secondaryButtonClass"
              :disabled="busy"
              @click="deleting = address"
            >
              {{ deleteLabel }}
            </button>
          </div>
        </li>
      </ul>
      <button
        v-if="!loading"
        type="button"
        data-action="add"
        :class="buttonClass"
        :disabled="busy"
        @click="openEditor(null)"
      >
        {{ addLabel }}
      </button>
    </template>
    <EcommerceConfirmDialog
      v-if="deleting"
      :title="confirmTitle"
      :message="confirmMessage"
      :confirm-label="deleteLabel"
      :cancel-label="cancelLabel"
      @confirm="remove"
      @cancel="deleting = null"
    />
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { createAccountApi } from '../account/api'
import type { CustomerAddressResource } from '../account/types'
import { createApiRequest } from '../basket/api'
import { addressLines, billingFields, billingPayload, emptyBillingAddress, validateBillingAddress } from '../checkout/billing'
import type { BillingField } from '../checkout/types'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { violationsByField } from '../utils/errors'
import EcommerceCheckoutBilling from './CheckoutBilling.vue'
import EcommerceConfirmDialog from './ConfirmDialog.vue'

const props = withDefaults(defineProps<{
  emptyText?: string
  loadingText?: string
  defaultHeading?: string
  addLabel?: string
  addSubmitLabel?: string
  editHeading?: string
  editLabel?: string
  saveLabel?: string
  setDefaultLabel?: string
  deleteLabel?: string
  cancelLabel?: string
  confirmTitle?: string
  confirmMessage?: string
  addedText?: string
  savedText?: string
  defaultText?: string
  deletedText?: string
  failedText?: string
  headingClass?: string
  buttonClass?: string
  secondaryButtonClass?: string
}>(), {
  emptyText: 'You have no addresses defined',
  loadingText: 'Loading your addresses…',
  defaultHeading: 'Your default address',
  addLabel: 'Add address',
  addSubmitLabel: 'Add',
  editHeading: 'Edit my address',
  editLabel: 'Edit',
  saveLabel: 'Save changes',
  setDefaultLabel: 'Set default',
  deleteLabel: 'Delete',
  cancelLabel: 'Cancel',
  confirmTitle: 'Confirm your action',
  confirmMessage: 'Are you sure you want to perform this action?',
  addedText: 'Address has been successfully added.',
  savedText: 'Address has been successfully updated.',
  defaultText: 'Address has been set as default.',
  deletedText: 'Address has been successfully deleted.',
  failedText: 'Your address book could not be changed. Please try again.',
  headingClass: 'mb-2 text-lg font-bold',
  buttonClass: 'bg-[var(--ecommerce-primary,#000)] text-[var(--ecommerce-on-primary,#fff)] rounded-[var(--ecommerce-radius,0)] px-4 py-2 disabled:opacity-50',
  secondaryButtonClass: 'border border-[var(--ecommerce-border,rgb(0_0_0/0.3))] rounded-[var(--ecommerce-radius,0)] px-3 py-1 text-sm disabled:opacity-50',
})

const { apiUrl, commonCountries, locale } = useEcommerceConfig()
const api = createAccountApi(createApiRequest(apiUrl))

const addresses = ref<CustomerAddressResource[]>([])
const loading = ref(true)
const busy = ref(false)
const notice = ref<string | null>(null)
const failure = ref<string | null>(null)
const editing = ref<CustomerAddressResource | 'new' | null>(null)
const draft = ref(emptyBillingAddress(commonCountries[0]))
const draftErrors = ref<Partial<Record<BillingField, string>>>({})
const deleting = ref<CustomerAddressResource | null>(null)

async function load() {
  try {
    addresses.value = (await api.addresses()).member ?? []
  }
  catch {
    failure.value = props.failedText
  }
  finally {
    loading.value = false
  }
}

onMounted(load)

async function act(action: () => Promise<unknown>, done: string): Promise<boolean> {
  busy.value = true
  notice.value = null
  failure.value = null
  try {
    await action()
    await load()
    notice.value = done
    return true
  }
  catch (thrown) {
    const fields = violationsByField(thrown)
    if (editing.value && Object.keys(fields).length) {
      draftErrors.value = fields as Partial<Record<BillingField, string>>
    }
    else {
      failure.value = props.failedText
    }
    return false
  }
  finally {
    busy.value = false
  }
}

function openEditor(address: CustomerAddressResource | null) {
  notice.value = null
  failure.value = null
  draftErrors.value = {}
  draft.value = address ? billingFields(address) : emptyBillingAddress(commonCountries[0])
  editing.value = address ?? 'new'
}

function closeEditor() {
  editing.value = null
  draftErrors.value = {}
}

async function saveDraft() {
  draftErrors.value = validateBillingAddress(draft.value)
  if (Object.keys(draftErrors.value).length || !editing.value) {
    return
  }
  const target = editing.value
  const payload = billingPayload(draft.value)
  const saved = await act(
    () => target === 'new' ? api.addAddress(payload) : api.updateAddress(target['@id'], payload),
    target === 'new' ? props.addedText : props.savedText,
  )
  if (saved) {
    editing.value = null
  }
}

function makeDefault(address: CustomerAddressResource) {
  return act(() => api.makeDefaultAddress(address['@id']), props.defaultText)
}

async function remove() {
  const address = deleting.value
  deleting.value = null
  if (address) {
    await act(() => api.deleteAddress(address['@id']), props.deletedText)
  }
}
</script>
