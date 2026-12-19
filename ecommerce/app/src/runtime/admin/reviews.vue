<template>
  <CwaAdminList
    title="Reviews"
    fetch-url="/product_reviews"
    noun="reviews"
    singular-noun="review"
    :columns="columns"
    :choices="choices"
    :default-order="{ createdAt: 'desc' }"
    search-label="Search by title, text or author"
  >
    <template #item="{ data, link }">
      <CwaAdminListRow
        :to="link"
        :title="data.title"
        :sub="data.authorName"
      >
        <template #phone>
          <CwaUiBadge
            :tone="reviewStatus(data.status).tone"
            dot
          >
            {{ reviewStatus(data.status).label }}
          </CwaUiBadge>
          <span class="cwa:shrink-0">{{ reviewRating(data.rating) }}</span>
          <ReviewProduct :iri="data.product" />
        </template>
        <CwaAdminListCell>
          <ReviewProduct :iri="data.product" />
        </CwaAdminListCell>
        <CwaAdminListCell>
          {{ reviewRating(data.rating) }}
        </CwaAdminListCell>
        <CwaAdminListCell>
          {{ shortDate(data.createdAt, locale) }}
        </CwaAdminListCell>
        <CwaAdminListCell>
          <CwaUiBadge
            :tone="reviewStatus(data.status).tone"
            dot
          >
            {{ reviewStatus(data.status).label }}
          </CwaUiBadge>
        </CwaAdminListCell>
      </CwaAdminListRow>
    </template>
  </CwaAdminList>
</template>

<script setup lang="ts">
import { useEcommerceConfig } from '../composables/useEcommerceConfig'
import { shortDate } from './format'
import { reviewRating, reviewStatus, reviewStatusOptions } from './review-format'
import ReviewProduct from './ReviewProduct.vue'

const { locale } = useEcommerceConfig()

const columns = [
  { label: 'Review' },
  { label: 'Product', width: 'minmax(0,1fr)' },
  { label: 'Rating', sort: 'rating' },
  { label: 'Date', sort: 'createdAt' },
  { label: 'Status' },
]

const choices = [{ key: 'status', label: 'Status', options: reviewStatusOptions }]
</script>
