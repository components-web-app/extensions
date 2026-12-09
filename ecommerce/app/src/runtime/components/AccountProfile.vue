<template>
  <form
    class="ecommerce-account-profile grid max-w-2xl gap-3 sm:grid-cols-2"
    novalidate
    @submit.prevent="save"
  >
    <div
      v-for="field of textFields"
      :key="field.name"
      :class="['flex flex-col gap-1', field.wide ? 'sm:col-span-2' : '']"
    >
      <label :for="inputId(field.name)">
        {{ field.label }}<span
          v-if="field.optional"
          class="text-sm opacity-75"
        > (optional)</span>
      </label>
      <input
        :id="inputId(field.name)"
        v-model="values[field.name]"
        :name="field.name"
        :type="field.type"
        :autocomplete="field.autocomplete"
        :class="inputClass"
        :aria-invalid="errors[field.name] ? 'true' : undefined"
        :aria-describedby="errors[field.name] ? errorId(field.name) : undefined"
        :disabled="saving"
      >
      <p
        v-if="errors[field.name]"
        :id="errorId(field.name)"
        class="text-sm text-[var(--ecommerce-error,#b91c1c)]"
      >
        {{ errors[field.name] }}
      </p>
    </div>
    <p
      v-if="pendingEmail"
      class="ecommerce-account-profile__pending text-sm sm:col-span-2"
    >
      {{ pendingEmailText.replace('{email}', pendingEmail) }}
    </p>
    <div
      v-if="fields.includes('subscribedToNewsletter')"
      class="sm:col-span-2"
    >
      <label class="inline-flex items-center gap-2">
        <input
          v-model="subscribed"
          type="checkbox"
          name="subscribedToNewsletter"
          :disabled="saving"
        >
        {{ newsletterLabel }}
      </label>
    </div>
    <p
      v-if="failure"
      role="alert"
      class="ecommerce-account-profile__error text-sm text-[var(--ecommerce-error,#b91c1c)] sm:col-span-2"
    >
      {{ failure }}
    </p>
    <p
      v-if="saved"
      role="status"
      class="ecommerce-account-profile__saved text-sm sm:col-span-2"
    >
      {{ saved }}
    </p>
    <div class="sm:col-span-2">
      <button
        type="submit"
        :class="buttonClass"
        :disabled="saving"
        :aria-busy="saving"
      >
        {{ submitLabel }}
      </button>
    </div>
  </form>
</template>

<script setup lang="ts">
import { computed, reactive, ref, useId, watch } from 'vue'
import { useCwa } from '#imports'
import { createApiRequest } from '../basket/api'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { violationsByField } from '../utils/errors'

export type ProfileField = 'firstName' | 'lastName' | 'phoneNumber' | 'subscribedToNewsletter'
type TextField = 'firstName' | 'lastName' | 'email' | 'phoneNumber' | 'currentPassword'

const props = withDefaults(defineProps<{
  fields?: ProfileField[]
  firstNameLabel?: string
  lastNameLabel?: string
  emailLabel?: string
  phoneLabel?: string
  passwordLabel?: string
  newsletterLabel?: string
  submitLabel?: string
  savedText?: string
  emailSentText?: string
  pendingEmailText?: string
  failedText?: string
  inputClass?: string
  buttonClass?: string
}>(), {
  fields: () => ['firstName', 'lastName', 'phoneNumber', 'subscribedToNewsletter'],
  firstNameLabel: 'First name',
  lastNameLabel: 'Last name',
  emailLabel: 'Email',
  phoneLabel: 'Phone number',
  passwordLabel: 'Current password',
  newsletterLabel: 'Get exclusive deals and news by email',
  submitLabel: 'Save changes',
  savedText: 'Your profile has been updated.',
  emailSentText: 'We have sent a link to {email}. Your email address will change once you follow it.',
  pendingEmailText: '{email} is waiting to be confirmed. Follow the link we sent there to use it.',
  failedText: 'Your profile could not be saved. Please try again.',
  inputClass: 'w-full border border-[var(--ecommerce-border,rgb(0_0_0/0.3))] rounded-[var(--ecommerce-radius,0)] bg-white px-2 py-1.5 disabled:opacity-60',
  buttonClass: 'bg-[var(--ecommerce-primary,#000)] text-[var(--ecommerce-on-primary,#fff)] rounded-[var(--ecommerce-radius,0)] px-4 py-2 disabled:opacity-50',
})

interface ProfileUser {
  '@id'?: string
  'emailAddress'?: string
  'newEmailAddress'?: string | null
  'firstName'?: string | null
  'lastName'?: string | null
  'phoneNumber'?: string | null
  'subscribedToNewsletter'?: boolean
}

const $cwa = useCwa()
const config = useEcommerceConfig()
const request = createApiRequest(config.apiUrl)
const idPrefix = useId()
const user = computed(() => $cwa.auth.user as ProfileUser | undefined)

const values = reactive<Record<TextField, string>>({ firstName: '', lastName: '', email: '', phoneNumber: '', currentPassword: '' })
const subscribed = ref(false)
const errors = ref<Partial<Record<TextField, string>>>({})
const failure = ref<string | null>(null)
const saved = ref<string | null>(null)
const saving = ref(false)

function load(current: ProfileUser | undefined) {
  values.firstName = current?.firstName ?? ''
  values.lastName = current?.lastName ?? ''
  values.email = current?.emailAddress ?? ''
  values.phoneNumber = current?.phoneNumber ?? ''
  values.currentPassword = ''
  subscribed.value = current?.subscribedToNewsletter === true
}
watch(user, load, { immediate: true })

const emailChanged = computed(() => values.email.trim().toLowerCase() !== (user.value?.emailAddress ?? '').toLowerCase())
const pendingEmail = computed(() => user.value?.newEmailAddress || '')

const textFields = computed(() => {
  const all: { name: TextField, label: string, type: string, autocomplete: string, optional?: boolean, wide?: boolean, shown: boolean }[] = [
    { name: 'firstName', label: props.firstNameLabel, type: 'text', autocomplete: 'given-name', shown: props.fields.includes('firstName') },
    { name: 'lastName', label: props.lastNameLabel, type: 'text', autocomplete: 'family-name', shown: props.fields.includes('lastName') },
    { name: 'email', label: props.emailLabel, type: 'email', autocomplete: 'email', shown: true },
    { name: 'currentPassword', label: props.passwordLabel, type: 'password', autocomplete: 'current-password', shown: emailChanged.value },
    { name: 'phoneNumber', label: props.phoneLabel, type: 'tel', autocomplete: 'tel', optional: true, shown: props.fields.includes('phoneNumber') },
  ]
  return all.filter(field => field.shown)
})

function inputId(field: TextField) {
  return `${idPrefix}-${field}`
}

function errorId(field: TextField) {
  return `${idPrefix}-${field}-error`
}

function blank(value: string): string | null {
  return value.trim() === '' ? null : value.trim()
}

async function save() {
  if (saving.value || !user.value?.['@id']) {
    return
  }
  errors.value = {}
  failure.value = null
  saved.value = null
  const body: Record<string, unknown> = {}
  if (props.fields.includes('firstName')) body.firstName = blank(values.firstName)
  if (props.fields.includes('lastName')) body.lastName = blank(values.lastName)
  if (props.fields.includes('phoneNumber')) body.phoneNumber = blank(values.phoneNumber)
  if (props.fields.includes('subscribedToNewsletter')) body.subscribedToNewsletter = subscribed.value
  const newEmail = emailChanged.value ? values.email.trim() : null
  if (newEmail) {
    body.newEmailAddress = newEmail
    body.oldPassword = values.currentPassword
  }
  saving.value = true
  try {
    await request(user.value['@id'], { method: 'PATCH', body })
    await $cwa.auth.refreshUser()
    load(user.value)
    saved.value = newEmail ? props.emailSentText.replace('{email}', newEmail) : props.savedText
  }
  catch (thrown) {
    const fields = violationsByField(thrown)
    errors.value = {
      firstName: fields.firstName,
      lastName: fields.lastName,
      phoneNumber: fields.phoneNumber,
      email: fields.newEmailAddress ?? fields.emailAddress,
      currentPassword: fields.oldPassword,
    }
    if (!Object.values(errors.value).some(Boolean)) {
      failure.value = props.failedText
    }
  }
  finally {
    saving.value = false
  }
}
</script>
