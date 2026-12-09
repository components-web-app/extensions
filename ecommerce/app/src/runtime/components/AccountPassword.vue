<template>
  <form
    class="ecommerce-account-password flex max-w-md flex-col gap-3"
    novalidate
    @submit.prevent="submit"
  >
    <label
      v-for="field of fields"
      :key="field.name"
      class="flex flex-col gap-1"
    >
      <span :class="labelClass">{{ field.label }}</span>
      <input
        v-model="values[field.name]"
        :class="inputClass"
        type="password"
        :name="field.name"
        :autocomplete="field.autocomplete"
        required
        :aria-invalid="failure ? 'true' : undefined"
        :aria-describedby="failure ? errorId : undefined"
      >
    </label>
    <p
      v-if="failure"
      :id="errorId"
      role="alert"
      class="ecommerce-account-password__error text-sm text-[var(--ecommerce-error,#b91c1c)]"
    >
      {{ failure }}
    </p>
    <p
      v-if="changed"
      role="status"
      class="ecommerce-account-password__changed text-sm"
    >
      {{ changedText }}
    </p>
    <div>
      <button
        type="submit"
        :class="buttonClass"
        :disabled="pending"
        :aria-busy="pending"
      >
        {{ submitLabel }}
      </button>
    </div>
  </form>
</template>

<script setup lang="ts">
import { reactive, ref, useId } from 'vue'
import { createApiRequest } from '../basket/api'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { describeFormError } from '../utils/errors'

type Field = 'currentPassword' | 'newPassword' | 'confirmPassword'

const props = withDefaults(defineProps<{
  currentLabel?: string
  newLabel?: string
  confirmLabel?: string
  submitLabel?: string
  changedText?: string
  mismatchText?: string
  failedText?: string
  labelClass?: string
  inputClass?: string
  buttonClass?: string
}>(), {
  currentLabel: 'Current password',
  newLabel: 'New password',
  confirmLabel: 'Confirm password',
  submitLabel: 'Save changes',
  changedText: 'Your password has been changed successfully!',
  mismatchText: 'The passwords you entered are not the same.',
  failedText: 'Your password could not be changed. Please try again.',
  labelClass: '',
  inputClass: 'w-full border border-[var(--ecommerce-border,rgb(0_0_0/0.3))] rounded-[var(--ecommerce-radius,0)] bg-white px-2 py-1.5',
  buttonClass: 'bg-[var(--ecommerce-primary,#000)] text-[var(--ecommerce-on-primary,#fff)] rounded-[var(--ecommerce-radius,0)] px-4 py-2 disabled:opacity-50',
})

const fields: { name: Field, label: string, autocomplete: string }[] = [
  { name: 'currentPassword', label: props.currentLabel, autocomplete: 'current-password' },
  { name: 'newPassword', label: props.newLabel, autocomplete: 'new-password' },
  { name: 'confirmPassword', label: props.confirmLabel, autocomplete: 'new-password' },
]

const config = useEcommerceConfig()
const request = createApiRequest(config.apiUrl)
const errorId = useId()
const values = reactive<Record<Field, string>>({ currentPassword: '', newPassword: '', confirmPassword: '' })
const pending = ref(false)
const changed = ref(false)
const failure = ref<string | null>(null)

async function submit() {
  if (pending.value) {
    return
  }
  changed.value = false
  failure.value = null
  if (values.newPassword !== values.confirmPassword) {
    failure.value = props.mismatchText
    return
  }
  pending.value = true
  try {
    await request(`${config.changePasswordForm}/submit`, {
      method: 'POST',
      body: { change_password: { oldPassword: values.currentPassword, plainPassword: { first: values.newPassword, second: values.confirmPassword } } },
    })
    values.currentPassword = ''
    values.newPassword = ''
    values.confirmPassword = ''
    changed.value = true
  }
  catch (thrown) {
    failure.value = describeFormError(thrown, props.failedText)
  }
  finally {
    pending.value = false
  }
}
</script>
