export type ReviewStatus = 'new' | 'accepted' | 'rejected'

export interface ProductReviewResource {
  '@id': string
  product: string
  rating: number
  title: string
  comment: string
  authorName: string
  status: ReviewStatus
  createdAt: string
}

export interface NewProductReview {
  product: string
  rating: number
  title: string
  comment: string
  authorName: string
}
