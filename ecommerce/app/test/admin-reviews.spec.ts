import { flushPromises, mount } from '@vue/test-utils'
import { toValue } from 'vue'
import { beforeEach, describe, expect, it } from 'vitest'
import Reviews from '../src/runtime/admin/reviews.vue'
import Review from '../src/runtime/admin/review.vue'
import counts from '../src/runtime/admin/counts'
import { cwa, resetNuxt, route } from './stubs/imports'
import { adminItem, adminStubs, CwaAdminList, listRows, showItem } from './stubs/cwa-admin'

const global = { stubs: adminStubs }
const reviewIri = '/_api/product_reviews/r1'
const product = '/_api/page_data/book_page_datas/p1'
const waitingPath = '/product_reviews?status=new&perPage=1'

function review(extra: Record<string, unknown> = {}) {
  return {
    '@id': reviewIri,
    '@type': 'ProductReview',
    product,
    'rating': 4,
    'title': 'A clear guide',
    'comment': 'Practical and well organised.\nWould buy again.',
    'authorName': 'Ada',
    'status': 'new',
    'createdAt': '2026-11-20T10:00:00+00:00',
    ...extra,
  }
}

function serveProduct() {
  cwa.fetchResource.mockImplementation(async ({ path }: { path: string }) => {
    if (path !== product) {
      throw new Error('HTTP 404')
    }
    const data = { '@id': product, 'title': 'The Beekeeping Handbook' }
    cwa.store(path, data)
    return { data }
  })
}

function serveWaiting(...totals: (number | Error)[]) {
  cwa.fetch.mockImplementation(() => {
    const total = totals.length > 1 ? totals.shift()! : totals[0]!
    return { response: total instanceof Error ? Promise.reject(total) : Promise.resolve({ _data: { totalItems: total } as unknown }) }
  })
}

function texts(wrapper: ReturnType<typeof mount>, selector: string) {
  return wrapper.findAll(selector).map(node => node.text())
}

function button(wrapper: ReturnType<typeof mount>, label: string) {
  return wrapper.findAll('button').find(node => node.text() === label)
}

describe('the reviews admin list', () => {
  beforeEach(() => {
    resetNuxt()
    serveProduct()
  })

  it('lists /product_reviews newest first, sorted by date or rating from their headings, with search', () => {
    const list = mount(Reviews, { global }).findComponent(CwaAdminList)

    expect(list.props()).toMatchObject({ title: 'Reviews', fetchUrl: '/product_reviews', noun: 'reviews', defaultOrder: { createdAt: 'desc' }, searchLabel: 'Search by title, text or author' })
    expect(list.props('createNoun')).toBeUndefined()
    expect((list.props('columns') as { label: string, sort?: string }[]).map(column => [column.label, column.sort])).toEqual([['Review', undefined], ['Product', undefined], ['Rating', 'rating'], ['Date', 'createdAt'], ['Status', undefined]])
  })

  it('filters by status', () => {
    const list = mount(Reviews, { global }).findComponent(CwaAdminList)

    expect(list.props('choices')).toEqual([{
      key: 'status',
      label: 'Status',
      options: [{ label: 'Waiting', value: 'new' }, { label: 'Accepted', value: 'accepted' }, { label: 'Rejected', value: 'rejected' }],
    }])
  })

  it('shows each review\'s title, author, product, rating, date and status', async () => {
    listRows.value = [review(), review({ '@id': '/_api/product_reviews/r2', 'status': 'accepted' }), review({ '@id': '/_api/product_reviews/r3', 'status': 'rejected' })]
    const wrapper = mount(Reviews, { global })
    await flushPromises()

    const rows = wrapper.findAll('[data-stub="row"]')
    expect(rows[0]!.get('strong').text()).toBe('A clear guide')
    expect(rows[0]!.get('small').text()).toBe('Ada')
    expect(texts(rows[0]!, '[data-stub="cell"]')).toEqual(['The Beekeeping Handbook', '4 out of 5', '20/11/2026', 'Waiting'])
    expect(rows.map(row => row.get('[data-stub="badge"]').attributes('data-tone'))).toEqual(['warning', 'success', 'neutral'])
    expect(rows.map(row => row.get('[data-stub="badge"]').text())).toEqual(['Waiting', 'Accepted', 'Rejected'])
  })

  it('shows the product, rating and status under the title on a phone', async () => {
    listRows.value = [review()]
    const wrapper = mount(Reviews, { global })
    await flushPromises()

    const phone = wrapper.get('[data-slot="phone"]')
    expect(phone.text()).toContain('The Beekeeping Handbook')
    expect(phone.text()).toContain('4 out of 5')
    expect(phone.get('[data-stub="badge"]').text()).toBe('Waiting')
  })

  it('shows a dash for a product that can\'t be read', async () => {
    listRows.value = [review({ product: '/_api/page_data/book_page_datas/gone' })]
    const wrapper = mount(Reviews, { global })
    expect(texts(wrapper, '[data-stub="cell"]')[0]).toBe('Loading…')
    await flushPromises()

    expect(texts(wrapper, '[data-stub="cell"]')[0]).toBe('—')
  })
})

describe('the review dialog', () => {
  beforeEach(() => {
    resetNuxt()
    serveProduct()
    serveWaiting(0)
    route.params = { iri: reviewIri }
  })

  it('shows the whole review', async () => {
    showItem(review())
    const wrapper = mount(Review, { global })
    await flushPromises()

    expect(wrapper.get('h2').text()).toBe('A clear guide')
    expect(texts(wrapper, 'dt').map((label, index) => [label, texts(wrapper, 'dd')[index]])).toEqual([
      ['Status', 'Waiting'],
      ['Product', 'The Beekeeping Handbook'],
      ['Rating', '4 out of 5'],
      ['Author', 'Ada'],
      ['Date', '20/11/2026'],
    ])
    expect(wrapper.get('[data-section="Review"] p').element.textContent?.trim()).toBe('Practical and well organised.\nWould buy again.')
    expect(wrapper.get('[data-stub="resource-id"]').text()).toBe(reviewIri)
  })

  it.each([
    ['new', ['Accept', 'Reject']],
    ['accepted', ['Reject']],
    ['rejected', ['Accept']],
  ])('offers a review that is %s only %j', async (status, offered) => {
    showItem(review({ status }))
    const wrapper = mount(Review, { global })
    await flushPromises()

    expect(['Accept', 'Reject'].filter(label => button(wrapper, label))).toEqual(offered)
  })

  it.each([
    ['Accept', 'accept', 'Review accepted'],
    ['Reject', 'reject', 'Review rejected'],
  ])('%s sends the review to /%s, and the count of waiting reviews follows', async (label, action, success) => {
    serveWaiting(2, 1)
    const waiting = counts()
    await flushPromises()
    expect(toValue(waiting)).toEqual({ reviews: 2 })
    showItem(review())
    const wrapper = mount(Review, { global })

    await button(wrapper, label)!.trigger('click')
    await flushPromises()

    expect(adminItem.runAction).toHaveBeenCalledExactlyOnceWith({ endpoint: `${reviewIri}/${action}`, success })
    expect(toValue(waiting)).toEqual({ reviews: 1 })
  })

  it('leaves the review and the count alone when the API refuses, which CWA reports', async () => {
    serveWaiting(2, 1)
    const waiting = counts()
    await flushPromises()
    showItem(review())
    adminItem.runAction.mockResolvedValue(false)
    const wrapper = mount(Review, { global })

    await button(wrapper, 'Accept')!.trigger('click')
    await flushPromises()

    expect(texts(wrapper, 'dd')[0]).toBe('Waiting')
    expect(toValue(waiting)).toEqual({ reviews: 2 })
  })
})

describe('the admin area\'s counts', () => {
  beforeEach(() => resetNuxt())

  it('counts the reviews waiting for moderation', async () => {
    serveWaiting(3)
    const waiting = counts()
    expect(toValue(waiting)).toEqual({ reviews: undefined })
    await flushPromises()

    expect(cwa.fetch).toHaveBeenCalledExactlyOnceWith({ path: waitingPath, noQuery: true })
    expect(toValue(waiting)).toEqual({ reviews: 3 })
  })

  it('counts nothing when the reviews can\'t be loaded', async () => {
    serveWaiting(new Error('HTTP 500'))
    const waiting = counts()
    await flushPromises()

    expect(toValue(waiting)).toEqual({ reviews: undefined })
  })
})
