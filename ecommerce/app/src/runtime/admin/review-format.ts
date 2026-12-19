import type { ReviewStatus } from '../reviews/types'
import { MAX_RATING } from '../utils/star'
import type { BadgeTone } from './format'

const STATUSES: Record<ReviewStatus, { label: string, tone: BadgeTone }> = {
  new: { label: 'Waiting', tone: 'warning' },
  accepted: { label: 'Accepted', tone: 'success' },
  rejected: { label: 'Rejected', tone: 'neutral' },
}

export const reviewStatusOptions = Object.entries(STATUSES).map(([value, { label }]) => ({ label, value }))

export function reviewStatus(status: ReviewStatus) {
  return STATUSES[status]
}

export function reviewRating(rating: number): string {
  return `${rating} out of ${MAX_RATING}`
}
