<template>
  <div class="ecommerce-product-reviews">
    <p
      v-if="loading"
      role="status"
      class="ecommerce-product-reviews__loading text-[var(--ecommerce-muted,inherit)]"
    >
      {{ loadingText }}
    </p>
    <p
      v-else-if="failure"
      role="alert"
      class="ecommerce-product-reviews__error text-[var(--ecommerce-error,#b91c1c)]"
    >
      {{ failure }}
    </p>
    <template v-else-if="reviews.length">
      <ol class="ecommerce-product-reviews__list divide-y divide-[var(--ecommerce-divider,rgb(0_0_0/0.1))]">
        <li
          v-for="review of reviews"
          :key="review['@id']"
          class="ecommerce-product-reviews__review py-3"
        >
          <slot
            name="review"
            :review="review"
          >
            <p class="ecommerce-product-reviews__meta flex flex-wrap items-center gap-x-2 gap-y-1">
              <span class="ecommerce-product-reviews__author font-bold text-[var(--ecommerce-review-author,inherit)]">{{ review.authorName }}</span>
              <time
                class="ecommerce-product-reviews__date text-sm text-[var(--ecommerce-muted,inherit)]"
                :datetime="review.createdAt"
              >{{ formatDate(review.createdAt) }}</time>
              <EcommerceStarRating
                class="ecommerce-product-reviews__rating"
                :rating="review.rating"
              />
            </p>
            <component
              :is="titleTag"
              class="ecommerce-product-reviews__title mt-1 font-bold"
            >
              {{ review.title }}
            </component>
            <p class="ecommerce-product-reviews__comment mt-1 whitespace-pre-line">{{ review.comment }}</p>
          </slot>
        </li>
      </ol>
      <p
        v-if="moreFailure"
        role="alert"
        class="ecommerce-product-reviews__error text-sm text-[var(--ecommerce-error,#b91c1c)]"
      >
        {{ moreFailure }}
      </p>
      <button
        v-if="next"
        type="button"
        class="ecommerce-product-reviews__more"
        :class="moreClass"
        :disabled="loadingMore"
        :aria-busy="loadingMore ? 'true' : undefined"
        @click="loadMore"
      >
        {{ loadingMore ? loadingText : moreLabel }}
      </button>
    </template>
    <slot
      v-else
      name="empty"
    >
      <p class="ecommerce-product-reviews__empty">
        {{ emptyText }}
      </p>
    </slot>
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { createApiRequest } from '../basket/api'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { createReviewsApi } from '../reviews/api'
import type { ProductReviewResource } from '../reviews/types'
import EcommerceStarRating from './StarRating.vue'

const props = withDefaults(defineProps<{
  product: string | null | undefined
  emptyText?: string
  moreLabel?: string
  loadingText?: string
  titleTag?: 'h3' | 'h4' | 'p'
  moreClass?: string
}>(), {
  emptyText: 'There are no reviews yet.',
  moreLabel: 'Show more reviews',
  loadingText: 'Loading reviews…',
  titleTag: 'h3',
  moreClass: 'mt-3 border border-[var(--ecommerce-border,rgb(0_0_0/0.3))] rounded-[var(--ecommerce-radius,0)] px-4 py-1.5 disabled:opacity-50',
})

const LOAD_FAILED = 'The reviews could not be loaded. Please try again later.'

const config = useEcommerceConfig()
const reviewsApi = createReviewsApi(createApiRequest(config.apiUrl))
const reviews = ref<ProductReviewResource[]>([])
const next = ref<string | undefined>()
const loading = ref(false)
const loadingMore = ref(false)
const failure = ref<string | null>(null)
const moreFailure = ref<string | null>(null)
const dates = new Intl.DateTimeFormat(config.locale, { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' })

function formatDate(value: string): string {
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? '' : dates.format(date)
}

async function load(product: string | null | undefined) {
  reviews.value = []
  next.value = undefined
  failure.value = null
  if (!product) {
    return
  }
  loading.value = true
  try {
    const page = await reviewsApi.accepted(product)
    if (product !== props.product) {
      return
    }
    reviews.value = page.member ?? []
    next.value = page.view?.next
  }
  catch {
    failure.value = LOAD_FAILED
  }
  finally {
    loading.value = false
  }
}

async function loadMore() {
  if (!next.value || loadingMore.value || !props.product) {
    return
  }
  loadingMore.value = true
  moreFailure.value = null
  try {
    const page = await reviewsApi.accepted(props.product, next.value)
    reviews.value = [...reviews.value, ...(page.member ?? [])]
    next.value = page.view?.next
  }
  catch {
    moreFailure.value = LOAD_FAILED
  }
  finally {
    loadingMore.value = false
  }
}

onMounted(() => load(props.product))
watch(() => props.product, product => load(product))
</script>
