interface CollectionFetcher {
  fetch: (request: { path: string, noQuery?: boolean }) => { response: Promise<{ _data?: unknown }> }
}

interface Page<T> {
  member?: T[]
  view?: { next?: string }
}

const MAX_PAGES = 50

export async function fetchAll<T>($cwa: CollectionFetcher, path: string): Promise<T[]> {
  const items: T[] = []
  let next: string | undefined = path
  for (let page = 0; next && page < MAX_PAGES; page++) {
    const { response } = $cwa.fetch({ path: next, noQuery: true })
    const data = (await response)._data as Page<T> | undefined
    items.push(...(data?.member ?? []))
    next = data?.view?.next
  }
  return items
}
