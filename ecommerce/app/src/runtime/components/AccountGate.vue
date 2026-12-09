<template>
  <div class="ecommerce-account-gate">
    <p
      v-if="checking"
      role="status"
    >
      Loading your account…
    </p>
    <slot v-else-if="signedIn" />
    <section
      v-else
      :aria-labelledby="headingId"
      class="max-w-md"
    >
      <component
        :is="headingTag"
        :id="headingId"
        :class="headingClass"
      >
        {{ heading }}
      </component>
      <EcommerceCheckoutIdentity
        :initial-mode="initialMode"
        :forgot-password-path="forgotPasswordPath"
        :verify-notice="verifyNotice"
      />
    </section>
  </div>
</template>

<script setup lang="ts">
import { computed, useId } from 'vue'
import { useCwa } from '#imports'
import EcommerceCheckoutIdentity from './CheckoutIdentity.vue'

withDefaults(defineProps<{
  initialMode?: 'signIn' | 'register'
  heading?: string
  headingTag?: 'h1' | 'h2'
  headingClass?: string
  forgotPasswordPath?: string
  verifyNotice?: string
}>(), {
  initialMode: 'signIn',
  heading: 'Sign in to your account',
  headingTag: 'h2',
  headingClass: 'mb-3 text-xl font-bold',
  forgotPasswordPath: '/forgot-password',
  verifyNotice: 'Your account has been created. We’ve emailed you a link to verify your email address: follow it, then sign in here.',
})

const SESSION_LOADING = 1

const $cwa = useCwa()
const signedIn = $cwa.auth.signedIn
const checking = computed(() => !signedIn.value && $cwa.auth.status?.value === SESSION_LOADING)
const headingId = `ecommerce-account-gate-${useId()}`
</script>
