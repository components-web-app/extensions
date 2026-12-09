<template>
  <div class="ecommerce-review-form">
    <template v-if="checking" />
    <p
      v-else-if="sent"
      role="status"
      class="ecommerce-review-form__sent"
    >
      {{ sentText }}
    </p>
    <form
      v-else-if="signedIn"
      class="flex flex-col gap-4"
      :aria-label="formLabel"
      novalidate
      @submit.prevent="send"
    >
      <fieldset
        class="ecommerce-review-form__rating"
        :aria-invalid="errors.rating ? 'true' : undefined"
        :aria-describedby="errors.rating ? `${id}-rating-error` : undefined"
      >
        <legend class="mb-1 text-sm">
          {{ ratingLabel }}
        </legend>
        <div
          class="flex text-[length:var(--ecommerce-star-input-size,1.5rem)]"
          @mouseleave="hovered = 0"
        >
          <label
            v-for="value of ratings"
            :key="value"
            class="ecommerce-review-form__star cursor-pointer rounded-[var(--ecommerce-radius,0)] p-0.5 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-[var(--ecommerce-focus-ring,currentColor)]"
            :class="value <= (hovered || rating) ? 'ecommerce-review-form__star--on' : 'ecommerce-review-form__star--off'"
            @mouseenter="hovered = value"
          >
            <input
              v-model="rating"
              type="radio"
              :name="`${id}-rating`"
              :value="value"
              :disabled="pending"
              :style="visuallyHidden"
            >
            <svg
              aria-hidden="true"
              viewBox="0 0 20 20"
              class="block size-[1em]"
              :class="value <= (hovered || rating) ? 'fill-[var(--ecommerce-star,#e7a614)]' : 'fill-[var(--ecommerce-star-empty,rgb(0_0_0/0.15))]'"
            ><path :d="STAR_PATH" /></svg>
            <span :style="visuallyHidden">{{ value }} {{ value === 1 ? 'star' : 'stars' }}</span>
          </label>
        </div>
        <p
          v-if="errors.rating"
          :id="`${id}-rating-error`"
          class="ecommerce-review-form__error mt-1 text-sm text-[var(--ecommerce-error,#b91c1c)]"
        >
          {{ errors.rating }}
        </p>
      </fieldset>

      <div
        v-for="field of fields"
        :key="field.name"
        class="flex flex-col gap-1"
      >
        <label
          :for="`${id}-${field.name}`"
          class="text-sm"
        >{{ field.label }}</label>
        <textarea
          v-if="field.multiline"
          :id="`${id}-${field.name}`"
          v-model="values[field.name]"
          :name="field.name"
          rows="5"
          :maxlength="field.maxlength"
          :class="inputClass"
          :disabled="pending"
          :aria-invalid="errors[field.name] ? 'true' : undefined"
          :aria-describedby="describedBy(field)"
        />
        <input
          v-else
          :id="`${id}-${field.name}`"
          v-model="values[field.name]"
          type="text"
          :name="field.name"
          :maxlength="field.maxlength"
          :autocomplete="field.autocomplete"
          :class="inputClass"
          :disabled="pending"
          :aria-invalid="errors[field.name] ? 'true' : undefined"
          :aria-describedby="describedBy(field)"
        >
        <p
          v-if="field.hint"
          :id="`${id}-${field.name}-hint`"
          class="ecommerce-review-form__hint text-sm text-[var(--ecommerce-muted,inherit)]"
        >
          {{ field.hint }}
        </p>
        <p
          v-if="errors[field.name]"
          :id="`${id}-${field.name}-error`"
          class="ecommerce-review-form__error text-sm text-[var(--ecommerce-error,#b91c1c)]"
        >
          {{ errors[field.name] }}
        </p>
      </div>

      <p
        v-if="failure"
        role="alert"
        class="ecommerce-review-form__failure text-[var(--ecommerce-error,#b91c1c)]"
      >
        {{ failure }}
      </p>
      <div>
        <button
          type="submit"
          class="ecommerce-review-form__submit"
          :class="buttonClass"
          :disabled="pending"
          :aria-busy="pending ? 'true' : undefined"
        >
          {{ pending ? sendingLabel : sendLabel }}
        </button>
      </div>
    </form>
    <p
      v-else
      class="ecommerce-review-form__sign-in"
    >
      <NuxtLink
        :to="signInPath || config.accountPath"
        :class="linkClass"
      >
        {{ signInLabel }}
      </NuxtLink>
    </p>
  </div>
</template>

<script setup lang="ts">
import { computed, reactive, ref, useId } from 'vue'
import { useCwa } from '#imports'
import { createApiRequest } from '../basket/api'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { createReviewsApi } from '../reviews/api'
import type { ProductReviewResource } from '../reviews/types'
import { errorStatus, violationsByField } from '../utils/errors'
import { MAX_RATING, STAR_PATH } from '../utils/star'
import { visuallyHidden } from '../utils/visually-hidden'

type TextField = 'title' | 'comment' | 'authorName'
type FieldName = 'rating' | TextField

interface Field {
  name: TextField
  label: string
  maxlength: number
  multiline?: boolean
  autocomplete?: string
  hint?: string
}

const props = withDefaults(defineProps<{
  product: string
  formLabel?: string
  ratingLabel?: string
  titleLabel?: string
  commentLabel?: string
  nameLabel?: string
  nameHint?: string
  sendLabel?: string
  sendingLabel?: string
  sentText?: string
  signInPath?: string
  signInLabel?: string
  inputClass?: string
  buttonClass?: string
  linkClass?: string
}>(), {
  formLabel: 'Write a review',
  ratingLabel: 'Your rating',
  titleLabel: 'Title',
  commentLabel: 'Your review',
  nameLabel: 'Your name',
  nameHint: 'Shown with your review.',
  sendLabel: 'Send review',
  sendingLabel: 'Sending…',
  sentText: 'Thank you for your review. It will appear here once it has been approved.',
  signInPath: '',
  signInLabel: 'Sign in to write a review',
  inputClass: 'w-full border border-[var(--ecommerce-border,rgb(0_0_0/0.3))] rounded-[var(--ecommerce-radius,0)] bg-white px-2 py-1.5',
  buttonClass: 'bg-[var(--ecommerce-primary,#000)] text-[var(--ecommerce-on-primary,#fff)] rounded-[var(--ecommerce-radius,0)] px-4 py-2 hover:bg-[var(--ecommerce-primary-hover,var(--ecommerce-primary,#000))] disabled:opacity-50',
  linkClass: 'text-[var(--ecommerce-link,inherit)] underline underline-offset-2 hover:text-[var(--ecommerce-link-hover,var(--ecommerce-link,inherit))]',
})

const emit = defineEmits<{
  submitted: [review: ProductReviewResource]
}>()

const NO_RATING = 'Choose a rating from 1 to 5 stars.'
const SEND_FAILED = 'Your review could not be sent. Please try again.'
const SESSION_LOADING = 1
const FIELD_NAMES: FieldName[] = ['rating', 'title', 'comment', 'authorName']

const config = useEcommerceConfig()
const $cwa = useCwa()
const signedIn = $cwa.auth.signedIn
const checking = computed(() => !signedIn.value && $cwa.auth.status?.value === SESSION_LOADING)
const reviewsApi = createReviewsApi(createApiRequest(config.apiUrl))
const id = `ecommerce-review-${useId()}`
const ratings = Array.from({ length: MAX_RATING }, (_, index) => index + 1)

const fields = computed<Field[]>(() => [
  { name: 'title', label: props.titleLabel, maxlength: 255 },
  { name: 'comment', label: props.commentLabel, maxlength: 5000, multiline: true },
  { name: 'authorName', label: props.nameLabel, maxlength: 64, autocomplete: 'given-name', hint: props.nameHint },
])

const rating = ref(0)
const hovered = ref(0)
const values = reactive<Record<TextField, string>>({ title: '', comment: '', authorName: '' })
const errors = reactive<Partial<Record<FieldName, string>>>({})
const failure = ref<string | null>(null)
const pending = ref(false)
const sent = ref(false)

function describedBy(field: Field): string | undefined {
  const ids = [field.hint ? `${id}-${field.name}-hint` : '', errors[field.name] ? `${id}-${field.name}-error` : ''].filter(Boolean)
  return ids.length ? ids.join(' ') : undefined
}

function clearErrors() {
  for (const name of FIELD_NAMES) {
    delete errors[name]
  }
  failure.value = null
}

function refusal(thrown: unknown) {
  const byField = violationsByField(thrown)
  const general: string[] = []
  for (const [path, message] of Object.entries(byField)) {
    if ((FIELD_NAMES as string[]).includes(path)) {
      errors[path as FieldName] = message
    }
    else {
      general.push(message)
    }
  }
  if (general.length) {
    failure.value = general.join(' ')
    return
  }
  if (Object.keys(byField).length) {
    return
  }
  const detail = (thrown as { data?: { detail?: unknown } } | null)?.data?.detail
  failure.value = errorStatus(thrown) === 429 && typeof detail === 'string' && detail.trim() ? detail.trim() : SEND_FAILED
}

async function send() {
  if (pending.value) {
    return
  }
  clearErrors()
  if (!rating.value) {
    errors.rating = NO_RATING
    return
  }
  pending.value = true
  try {
    const review = await reviewsApi.write({
      product: props.product,
      rating: rating.value,
      title: values.title,
      comment: values.comment,
      authorName: values.authorName,
    })
    sent.value = true
    emit('submitted', review)
  }
  catch (thrown) {
    refusal(thrown)
  }
  finally {
    pending.value = false
  }
}
</script>
