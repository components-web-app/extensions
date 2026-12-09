import type { Collection } from '../account/types'
import type { ApiRequest } from '../basket/types'
import type { NewProductReview, ProductReviewResource } from './types'

export function createReviewsApi(request: ApiRequest) {
  return {
    accepted(product: string, page?: string) {
      return request<Collection<ProductReviewResource>>(page ?? `/product_reviews?product=${encodeURIComponent(product)}&status=accepted`)
    },
    write(review: NewProductReview) {
      return request<ProductReviewResource>('/product_reviews', { method: 'POST', body: { ...review } })
    },
  }
}

export type ReviewsApi = ReturnType<typeof createReviewsApi>
