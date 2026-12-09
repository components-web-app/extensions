<template>
  <div class="ecommerce-account-dashboard">
    <ul class="ecommerce-account-dashboard__details flex flex-col gap-1">
      <li
        v-if="name"
        class="font-bold"
      >
        {{ name }}
      </li>
      <li class="flex flex-wrap items-center gap-2">
        <span>{{ email }}</span>
        <span
          class="ecommerce-account-dashboard__badge rounded-[var(--ecommerce-radius,0)] px-1.5 py-0.5 text-xs font-bold"
          :data-verified="verified ? 'true' : 'false'"
          :style="{
            backgroundColor: verified ? 'var(--ecommerce-verified,#15803d)' : 'var(--ecommerce-unverified,#b91c1c)',
            color: verified ? 'var(--ecommerce-on-verified,#fff)' : 'var(--ecommerce-on-unverified,#fff)',
          }"
        >{{ verified ? verifiedLabel : notVerifiedLabel }}</span>
        <button
          v-if="!verified"
          type="button"
          data-action="verify"
          :class="buttonClass"
          :disabled="sending"
          :aria-busy="sending"
          @click="verify"
        >
          {{ verifyLabel }}
        </button>
      </li>
    </ul>
    <p
      v-if="sent"
      role="status"
      class="ecommerce-account-dashboard__sent mt-2 text-sm"
    >
      {{ sentText }}
    </p>
    <p
      v-if="failure"
      role="alert"
      class="ecommerce-account-dashboard__error mt-2 text-sm text-[var(--ecommerce-error,#b91c1c)]"
    >
      {{ failure }}
    </p>
    <div
      v-if="links.length"
      class="ecommerce-account-dashboard__links mt-4 flex flex-wrap gap-2"
    >
      <NuxtLink
        v-for="link of links"
        :key="link.section"
        :to="link.path"
        :class="linkClass"
      >
        {{ link.label }}
      </NuxtLink>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { useCwa } from '#imports'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'

const props = withDefaults(defineProps<{
  verifiedLabel?: string
  notVerifiedLabel?: string
  verifyLabel?: string
  sentText?: string
  failedText?: string
  editLabel?: string
  passwordLabel?: string
  buttonClass?: string
  linkClass?: string
}>(), {
  verifiedLabel: 'Verified',
  notVerifiedLabel: 'Not verified',
  verifyLabel: 'Verify',
  sentText: 'An email with the verification link has been sent to your email address.',
  failedText: 'The verification email could not be sent. Please try again later.',
  editLabel: 'Edit',
  passwordLabel: 'Change password',
  buttonClass: 'border border-current rounded-[var(--ecommerce-radius,0)] px-2 py-0.5 text-xs disabled:opacity-50',
  linkClass: 'border border-[var(--ecommerce-border,rgb(0_0_0/0.3))] rounded-[var(--ecommerce-radius,0)] px-3 py-1.5 text-sm',
})

const $cwa = useCwa()
const config = useEcommerceConfig()
const user = computed(() => $cwa.auth.user as { emailAddress?: string, username?: string, firstName?: string | null, lastName?: string | null, emailAddressVerified?: boolean } | undefined)
const email = computed(() => user.value?.emailAddress ?? user.value?.username ?? '')
const name = computed(() => [user.value?.firstName, user.value?.lastName].filter(part => !!part?.trim()).join(' '))
const verified = computed(() => user.value?.emailAddressVerified === true)

const links = computed(() => {
  const labels: Record<string, string> = { profile: props.editLabel, password: props.passwordLabel }
  return config.accountMenu
    .filter(entry => entry.section in labels)
    .map(entry => ({ section: entry.section, path: entry.path, label: labels[entry.section] }))
})

const sending = ref(false)
const sent = ref(false)
const failure = ref<string | null>(null)

async function verify() {
  if (sending.value) {
    return
  }
  sending.value = true
  sent.value = false
  failure.value = null
  try {
    const result = await $cwa.auth.resendVerifyEmail(user.value?.username ?? email.value)
    if (result instanceof Error) {
      failure.value = props.failedText
      return
    }
    sent.value = true
  }
  catch {
    failure.value = props.failedText
  }
  finally {
    sending.value = false
  }
}
</script>
