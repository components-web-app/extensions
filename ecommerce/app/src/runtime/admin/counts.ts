import { computed } from 'vue'
import { useReviewsWaiting } from './reviews-waiting'

export default () => {
  const { waiting, refresh } = useReviewsWaiting()
  refresh()
  return computed(() => ({ reviews: waiting.value }))
}
