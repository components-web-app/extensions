import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import ProductReviews from '../src/runtime/components/ProductReviews.vue'
import { resetNuxt } from './stubs/imports'
import { api, global, httpError, routeApi } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const product = '/_api/products/p1'
const firstPage = `GET ${api}/_api/product_reviews?product=${encodeURIComponent(product)}&status=accepted`
const secondPage = `GET ${api}/_api/product_reviews?product=${encodeURIComponent(product)}&status=accepted&page=2`

function review(id: string, extra: Record<string, unknown> = {}) {
  return {
    '@id': `/_api/product_reviews/${id}`,
    'product': product,
    'rating': 5,
    'title': 'A clear guide',
    'comment': 'Practical.\nWell organised.',
    'authorName': 'Ada',
    'status': 'accepted',
    'createdAt': '2017-06-21T14:24:44+00:00',
    ...extra,
  }
}

describe('ProductReviews', () => {
  beforeEach(() => resetNuxt())

  it('lists the product\'s accepted reviews with their author, date, stars, title and comment', async () => {
    routeApi({ [firstPage]: () => ({ member: [review('r1'), review('r2', { rating: 4, authorName: 'Grace', title: 'Useful' })], totalItems: 2 }) })

    const wrapper = mount(ProductReviews, { global, props: { product } })
    await flushPromises()

    const items = wrapper.findAll('.ecommerce-product-reviews__review')
    expect(items).toHaveLength(2)
    expect(items[0]!.get('.ecommerce-product-reviews__author').text()).toBe('Ada')
    expect(items[0]!.get('time').attributes('datetime')).toBe('2017-06-21T14:24:44+00:00')
    expect(items[0]!.get('time').text()).toBe('21 June 2017')
    expect(items[0]!.get('[role="img"]').attributes('aria-label')).toBe('5 out of 5')
    expect(items[0]!.get('.ecommerce-product-reviews__title').text()).toBe('A clear guide')
    expect(items[0]!.get('.ecommerce-product-reviews__comment').text()).toBe('Practical.\nWell organised.')
    expect(items[1]!.get('[role="img"]').attributes('aria-label')).toBe('4 out of 5')
    expect(wrapper.find('button').exists()).toBe(false)
  })

  it('says when there are no reviews yet', async () => {
    routeApi({ [firstPage]: () => ({ member: [], totalItems: 0 }) })

    const wrapper = mount(ProductReviews, { global, props: { product, emptyText: 'Be the first to review this book.' } })
    await flushPromises()

    expect(wrapper.get('.ecommerce-product-reviews__empty').text()).toBe('Be the first to review this book.')
  })

  it('loads more reviews on request', async () => {
    routeApi({
      [firstPage]: () => ({ member: [review('r1')], totalItems: 2, view: { next: `/_api/product_reviews?product=${encodeURIComponent(product)}&status=accepted&page=2` } }),
      [secondPage]: () => ({ member: [review('r2', { authorName: 'Grace' })], totalItems: 2, view: {} }),
    })
    const wrapper = mount(ProductReviews, { global, props: { product } })
    await flushPromises()

    await wrapper.get('button.ecommerce-product-reviews__more').trigger('click')
    await flushPromises()

    expect(wrapper.findAll('.ecommerce-product-reviews__author').map(author => author.text())).toEqual(['Ada', 'Grace'])
    expect(wrapper.find('button.ecommerce-product-reviews__more').exists()).toBe(false)
  })

  it('says when the reviews could not be loaded', async () => {
    routeApi({ [firstPage]: () => { throw httpError(500) } })

    const wrapper = mount(ProductReviews, { global, props: { product } })
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toBe('The reviews could not be loaded. Please try again later.')
  })

  it('lets the site render each review', async () => {
    routeApi({ [firstPage]: () => ({ member: [review('r1')], totalItems: 1 }) })

    const wrapper = mount(ProductReviews, { global, props: { product }, slots: { review: '<template #review="{ review }"><p data-test="own">{{ review.authorName }} said {{ review.title }}</p></template>' } })
    await flushPromises()

    expect(wrapper.get('[data-test="own"]').text()).toBe('Ada said A clear guide')
  })

  it('loads nothing without a product', async () => {
    const calls = routeApi({})

    mount(ProductReviews, { global, props: { product: null } })
    await flushPromises()

    expect(calls).toEqual([])
  })
})
