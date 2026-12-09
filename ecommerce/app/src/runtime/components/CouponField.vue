<template>
  <div class="ecommerce-coupon-field">
    <div
      v-if="basket.couponCode.value"
      class="flex flex-wrap items-center gap-x-3 gap-y-1"
    >
      <p role="status">
        <template v-if="basket.couponProblem.value">
          {{ basket.couponCode.value }}: {{ basket.couponProblem.value }}
        </template>
        <template v-else>
          {{ basket.couponCode.value }} applied: −<EcommercePrice
            :amount="basket.discount.value"
            :currency="basket.currency.value"
          />
        </template>
      </p>
      <button
        type="button"
        :class="linkClass"
        :disabled="pending"
        :aria-label="`Remove the code ${basket.couponCode.value}`"
        @click="remove"
      >
        Remove
      </button>
      <p
        v-if="failure"
        :id="errorId"
        role="alert"
        class="ecommerce-coupon-field__error w-full text-sm text-[var(--ecommerce-error,#b91c1c)]"
      >
        {{ failure }}
      </p>
    </div>
    <form
      v-else
      class="flex flex-wrap items-end gap-2"
      novalidate
      @submit.prevent="apply"
    >
      <label class="ecommerce-coupon-field__field flex grow flex-col gap-1">
        <span
          class="ecommerce-coupon-field__label"
          :class="labelClass"
        >{{ label }}</span>
        <input
          v-model="code"
          :class="inputClass"
          type="text"
          name="coupon"
          :placeholder="placeholder"
          autocomplete="off"
          autocapitalize="characters"
          spellcheck="false"
          :aria-invalid="failure ? 'true' : undefined"
          :aria-describedby="failure ? errorId : undefined"
          :disabled="pending"
        >
      </label>
      <button
        type="submit"
        :class="buttonClass"
        :disabled="pending"
        :aria-busy="pending"
      >
        {{ pending ? 'Applying…' : 'Apply' }}
      </button>
      <p
        v-if="failure"
        :id="errorId"
        role="alert"
        class="ecommerce-coupon-field__error w-full text-sm text-[var(--ecommerce-error,#b91c1c)]"
      >
        {{ failure }}
      </p>
    </form>
  </div>
</template>

<script setup lang="ts">
import { ref, useId } from 'vue'
import { useBasket } from '../composables/useBasket'
import EcommercePrice from './Price.vue'

withDefaults(defineProps<{
  label?: string
  placeholder?: string
  labelClass?: string
  inputClass?: string
  buttonClass?: string
  linkClass?: string
}>(), {
  label: 'Discount code',
  placeholder: undefined,
  labelClass: 'text-sm',
  inputClass: 'w-full border border-[var(--ecommerce-border,rgb(0_0_0/0.3))] rounded-[var(--ecommerce-radius,0)] bg-white px-2 py-1.5 uppercase',
  buttonClass: 'border border-[var(--ecommerce-border,rgb(0_0_0/0.3))] rounded-[var(--ecommerce-radius,0)] px-4 py-1.5 disabled:opacity-50',
  linkClass: 'text-sm text-[var(--ecommerce-link,inherit)] underline underline-offset-2 disabled:opacity-50',
})

const basket = useBasket()
const code = ref('')
const pending = ref(false)
const failure = ref<string | null>(null)
const errorId = `ecommerce-coupon-error-${useId()}`

async function attempt(action: () => Promise<void>) {
  pending.value = true
  failure.value = null
  try {
    await action()
  }
  catch (thrown) {
    failure.value = thrown instanceof Error ? thrown.message : 'This code could not be applied. Please try again.'
  }
  finally {
    pending.value = false
  }
}

function apply() {
  if (!code.value.trim() || pending.value) {
    return
  }
  return attempt(async () => {
    await basket.applyCoupon(code.value)
    code.value = ''
  })
}

function remove() {
  return attempt(() => basket.removeCoupon())
}
</script>
