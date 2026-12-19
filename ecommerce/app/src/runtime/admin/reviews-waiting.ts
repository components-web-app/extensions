import { useCwa, useState } from '#imports'

export function useReviewsWaiting() {
  const $cwa = useCwa()
  const waiting = useState<number | undefined>('ecommerce-reviews-waiting', () => undefined)
  const latest = useState<number>('ecommerce-reviews-waiting-request', () => 0)

  async function refresh() {
    const request = ++latest.value
    let total: number | undefined
    try {
      const { response } = $cwa.fetch({ path: '/product_reviews?status=new&perPage=1', noQuery: true })
      total = ((await response)._data as { totalItems?: number } | undefined)?.totalItems
    }
    catch {
      total = undefined
    }
    if (request === latest.value) {
      waiting.value = total
    }
  }

  return { waiting, refresh }
}
