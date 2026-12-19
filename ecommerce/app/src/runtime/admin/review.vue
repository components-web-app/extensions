<template>
  <CwaUiDialog
    v-if="localResourceData || isLoading || loadFailed"
    placement="right"
    :title="review?.title || 'Review'"
    :tabs="tabs"
    :loading="isLoading"
    :load-failed="loadFailed"
    noun="review"
    @close="$emit('close')"
    @retry="loadResource()"
  >
    <template #details>
      <CwaUiFormSection title="Details">
        <CwaUiDetailList :items="summary" />
      </CwaUiFormSection>
      <CwaUiFormSection title="Review">
        <p class="cwa:m-0 cwa:whitespace-pre-line cwa:break-words cwa:text-control cwa:text-fg-secondary">
          {{ review?.comment }}
        </p>
      </CwaUiFormSection>
      <CwaUiFormSection
        title="Moderation"
        description="Only accepted reviews show in the shop and count towards the product's rating."
      >
        <div class="cwa:flex cwa:flex-wrap cwa:gap-2">
          <CwaUiButton
            v-if="review && review.status !== 'accepted'"
            label="Accept"
            variant="solid"
            :loading="actionRunning"
            @click="moderate('accept', 'Review accepted')"
          />
          <CwaUiButton
            v-if="review && review.status !== 'rejected'"
            label="Reject"
            :loading="actionRunning"
            @click="moderate('reject', 'Review rejected')"
          />
        </div>
      </CwaUiFormSection>
    </template>
    <template #info>
      <CwaAdminResourceId :iri="review?.['@id']" />
    </template>
  </CwaUiDialog>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useCwaAdminItem } from '#imports'
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import type { ProductReviewResource } from '../reviews/types'
import { shortDate } from './format'
import { useProductTitle } from './product-title'
import { reviewRating, reviewStatus } from './review-format'
import { useReviewsWaiting } from './reviews-waiting'

const emit = defineEmits<{ close: [], reload: [] }>()

const { locale } = useEcommerceConfig()
const { refresh } = useReviewsWaiting()

const { localResourceData, isLoading, loadFailed, loadResource, runAction, actionRunning } = useCwaAdminItem({
  createEndpoint: '/product_reviews',
  emit,
  resourceType: 'ProductReview',
  defaultResource: () => ({}),
})

const review = computed(() => localResourceData.value as ProductReviewResource | undefined)
const product = useProductTitle(() => review.value?.product)

const tabs = [
  { key: 'details', label: 'Details' },
  { key: 'info', label: 'Info' },
]

const summary = computed(() => review.value
  ? [
      { label: 'Status', value: reviewStatus(review.value.status).label },
      { label: 'Product', value: product.value },
      { label: 'Rating', value: reviewRating(review.value.rating) },
      { label: 'Author', value: review.value.authorName },
      { label: 'Date', value: shortDate(review.value.createdAt, locale) },
    ]
  : [])

async function moderate(action: 'accept' | 'reject', success: string) {
  const iri = review.value?.['@id']
  if (iri && await runAction({ endpoint: `${iri}/${action}`, success })) {
    await refresh()
  }
}
</script>
