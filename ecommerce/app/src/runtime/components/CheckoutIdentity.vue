<template>
  <div class="ecommerce-checkout-identity">
    <template v-if="signedIn">
      <p
        v-if="created"
        role="status"
        class="mb-3"
      >
        {{ CREATED }}
      </p>
      <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
        <p>Signed in as <strong>{{ email }}</strong></p>
        <button
          type="button"
          :class="linkClass"
          @click="signOut"
        >
          Not you? Sign out
        </button>
      </div>
    </template>
    <template v-else>
      <div
        v-if="registerForm"
        class="mb-4 flex gap-4"
        role="group"
        aria-label="Do you have an account?"
      >
        <button
          type="button"
          data-mode="signIn"
          :class="[linkClass, mode === 'signIn' ? 'font-bold no-underline' : '']"
          :aria-pressed="mode === 'signIn'"
          @click="switchMode('signIn')"
        >
          I have an account
        </button>
        <button
          type="button"
          data-mode="register"
          :class="[linkClass, mode === 'register' ? 'font-bold no-underline' : '']"
          :aria-pressed="mode === 'register'"
          @click="switchMode('register')"
        >
          Create an account
        </button>
      </div>
      <p
        v-if="notice"
        role="status"
        class="mb-3"
      >
        {{ notice }}
      </p>
      <form
        class="flex flex-col gap-3"
        novalidate
        :aria-label="mode === 'signIn' ? 'Sign in' : 'Create an account'"
        @submit.prevent="submit"
      >
        <label class="flex flex-col gap-1">
          <span>Email</span>
          <input
            v-model="emailInput"
            :class="inputClass"
            type="email"
            name="email"
            autocomplete="email"
            required
            :aria-invalid="failure ? 'true' : undefined"
            :aria-describedby="failure ? errorId : undefined"
          >
        </label>
        <label class="flex flex-col gap-1">
          <span>{{ mode === 'signIn' ? 'Password' : 'Create a password' }}</span>
          <input
            v-model="password"
            :class="inputClass"
            type="password"
            name="password"
            :autocomplete="mode === 'signIn' ? 'current-password' : 'new-password'"
            required
          >
        </label>
        <label
          v-if="mode === 'register'"
          class="flex flex-col gap-1"
        >
          <span>Repeat the password</span>
          <input
            v-model="repeat"
            :class="inputClass"
            type="password"
            name="password-repeat"
            autocomplete="new-password"
            required
          >
        </label>
        <p
          v-if="failure"
          :id="errorId"
          role="alert"
          class="text-sm text-[var(--ecommerce-error,#b91c1c)]"
        >
          {{ failure }}
        </p>
        <div class="flex flex-wrap items-center gap-4">
          <button
            type="submit"
            :class="buttonClass"
            :disabled="pending"
            :aria-busy="pending"
          >
            {{ submitLabel }}
          </button>
          <NuxtLink
            v-if="mode === 'signIn'"
            :to="forgotPasswordPath"
            :class="linkClass"
          >
            Forgotten your password?
          </NuxtLink>
        </div>
      </form>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, useId } from 'vue'
import { useCwa } from '#imports'
import { createApiRequest } from '../basket/api'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { describeFormError } from '../utils/errors'

const props = withDefaults(defineProps<{
  initialMode?: 'signIn' | 'register'
  forgotPasswordPath?: string
  verifyNotice?: string
  inputClass?: string
  buttonClass?: string
  linkClass?: string
}>(), {
  initialMode: 'signIn',
  forgotPasswordPath: '/forgot-password',
  verifyNotice: 'Your account has been created. We’ve emailed you a link to verify your email address: follow it, then sign in here to finish your order.',
  inputClass: 'w-full border border-[var(--ecommerce-border,rgb(0_0_0/0.3))] rounded-[var(--ecommerce-radius,0)] bg-white px-2 py-1.5',
  buttonClass: 'bg-[var(--ecommerce-primary,#000)] text-[var(--ecommerce-on-primary,#fff)] rounded-[var(--ecommerce-radius,0)] px-4 py-2 disabled:opacity-50',
  linkClass: 'text-[var(--ecommerce-link,inherit)] underline underline-offset-2',
})

const SIGN_IN_FAILED = 'We couldn’t sign you in with that email and password. If you have just created your account, verify your email address first.'
const REGISTER_FAILED = 'Your account could not be created. Please try again.'
const CREATED = 'Your account has been created. We’ve emailed you a link to verify your email address.'

const $cwa = useCwa()
const config = useEcommerceConfig()
const registerForm = config.registerForm
const request = createApiRequest(config.apiUrl)
const signedIn = $cwa.auth.signedIn
const email = computed(() => $cwa.auth.user?.emailAddress ?? $cwa.auth.user?.username ?? '')

const mode = ref<'signIn' | 'register'>(props.initialMode === 'register' && registerForm ? 'register' : 'signIn')
const emailInput = ref('')
const password = ref('')
const repeat = ref('')
const pending = ref(false)
const failure = ref<string | null>(null)
const notice = ref<string | null>(null)
const created = ref(false)
const errorId = `ecommerce-identity-error-${useId()}`

const submitLabel = computed(() => {
  if (pending.value) {
    return mode.value === 'signIn' ? 'Signing in…' : 'Creating your account…'
  }
  return mode.value === 'signIn' ? 'Sign in' : 'Create account'
})

function switchMode(next: 'signIn' | 'register') {
  mode.value = next
  failure.value = null
  notice.value = null
}

function isFailure(result: unknown): boolean {
  return result instanceof Error || result === undefined
}

async function signIn(username: string, secret: string): Promise<boolean> {
  return !isFailure(await $cwa.auth.signIn({ username, password: secret }))
}

async function register(username: string) {
  try {
    await request(`${registerForm}/submit`, {
      method: 'POST',
      body: { user_register: { username, emailAddress: username, plainPassword: { first: password.value, second: repeat.value } } },
    })
  }
  catch (thrown) {
    failure.value = describeFormError(thrown, REGISTER_FAILED)
    return
  }
  if (await signIn(username, password.value)) {
    created.value = true
    return
  }
  mode.value = 'signIn'
  password.value = ''
  repeat.value = ''
  notice.value = props.verifyNotice
}

async function submit() {
  if (pending.value) {
    return
  }
  failure.value = null
  const username = emailInput.value.trim()
  if (!username || !password.value) {
    failure.value = 'Enter your email and password.'
    return
  }
  if (mode.value === 'register' && password.value !== repeat.value) {
    failure.value = 'The passwords do not match.'
    return
  }
  pending.value = true
  try {
    if (mode.value === 'register') {
      await register(username)
    }
    else if (!await signIn(username, password.value)) {
      failure.value = SIGN_IN_FAILED
    }
    else {
      notice.value = null
    }
  }
  finally {
    pending.value = false
  }
}

async function signOut() {
  created.value = false
  await $cwa.auth.signOut()
}
</script>
