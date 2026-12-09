import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import ReviewForm from '../src/runtime/components/ReviewForm.vue'
import { cwa, resetNuxt } from './stubs/imports'
import { api, global, httpError, routeApi } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const product = '/_api/products/p1'
const postReview = `POST ${api}/_api/product_reviews`

async function fill(wrapper: ReturnType<typeof mount>, rating = '4') {
  await wrapper.get(`input[type="radio"][value="${rating}"]`).setValue(true)
  await wrapper.get('input[name="title"]').setValue('A clear guide')
  await wrapper.get('textarea[name="comment"]').setValue('Practical and well organised.')
  await wrapper.get('input[name="authorName"]').setValue('Ada')
}

describe('ReviewForm', () => {
  beforeEach(() => resetNuxt())

  it('asks a signed-out visitor to sign in instead', () => {
    const wrapper = mount(ReviewForm, { global, props: { product } })

    expect(wrapper.find('form').exists()).toBe(false)
    const link = wrapper.get('a')
    expect(link.text()).toBe('Sign in to write a review')
    expect(link.attributes('href')).toBe('/account')
  })

  it('links to the sign-in page the site gives', () => {
    const wrapper = mount(ReviewForm, { global, props: { product, signInPath: '/login', signInLabel: 'Sign in to review this book' } })

    expect(wrapper.get('a').attributes('href')).toBe('/login')
    expect(wrapper.get('a').text()).toBe('Sign in to review this book')
  })

  it('waits while the session is checked', () => {
    cwa.loadSession()

    const wrapper = mount(ReviewForm, { global, props: { product } })

    expect(wrapper.find('form').exists()).toBe(false)
    expect(wrapper.find('a').exists()).toBe(false)
  })

  it('offers the rating as five labelled radios in a group', () => {
    cwa.signInAs('reader@example.com')

    const wrapper = mount(ReviewForm, { global, props: { product } })

    const group = wrapper.get('fieldset')
    expect(group.get('legend').text()).toBe('Your rating')
    const radios = group.findAll('input[type="radio"]')
    expect(radios.map(radio => radio.attributes('value'))).toEqual(['1', '2', '3', '4', '5'])
    expect(radios.every(radio => radio.attributes('name') === radios[0]!.attributes('name'))).toBe(true)
    expect(group.findAll('label').map(label => label.text())).toEqual(['1 star', '2 stars', '3 stars', '4 stars', '5 stars'])
    expect(wrapper.get('input[name="title"]').attributes('id')).toBe(wrapper.get('label[for]:not(.ecommerce-review-form__star)').attributes('for'))
  })

  it('sends the review and says it will appear once approved', async () => {
    cwa.signInAs('reader@example.com')
    const calls = routeApi({ [postReview]: body => ({ '@id': '/_api/product_reviews/r1', ...body, status: 'new' }) })
    const wrapper = mount(ReviewForm, { global, props: { product } })

    await fill(wrapper)
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls.find(call => call.key === postReview)?.options.body).toEqual({ product, rating: 4, title: 'A clear guide', comment: 'Practical and well organised.', authorName: 'Ada' })
    expect(wrapper.find('form').exists()).toBe(false)
    expect(wrapper.get('[role="status"]').text()).toBe('Thank you for your review. It will appear here once it has been approved.')
    expect(wrapper.emitted('submitted')?.[0]?.[0]).toMatchObject({ '@id': '/_api/product_reviews/r1' })
  })

  it('needs a rating before sending', async () => {
    cwa.signInAs('reader@example.com')
    const calls = routeApi({})
    const wrapper = mount(ReviewForm, { global, props: { product } })

    await wrapper.get('input[name="title"]').setValue('A clear guide')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls).toEqual([])
    expect(wrapper.get('fieldset').attributes('aria-describedby')).toBeTruthy()
    expect(wrapper.get(`#${wrapper.get('fieldset').attributes('aria-describedby')}`).text()).toBe('Choose a rating from 1 to 5 stars.')
  })

  it('shows the API\'s reasons beside each field', async () => {
    cwa.signInAs('reader@example.com')
    routeApi({ [postReview]: () => { throw httpError(422, { violations: [{ propertyPath: 'title', message: 'Give your review a title.' }, { propertyPath: 'authorName', message: 'The name can have up to 64 characters.' }] }) } })
    const wrapper = mount(ReviewForm, { global, props: { product } })

    await fill(wrapper)
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    const title = wrapper.get('input[name="title"]')
    expect(title.attributes('aria-invalid')).toBe('true')
    expect(wrapper.get(`#${title.attributes('aria-describedby')}`).text()).toBe('Give your review a title.')
    const name = wrapper.get('input[name="authorName"]')
    const described = name.attributes('aria-describedby')!.split(' ').map(target => wrapper.get(`#${target}`).text())
    expect(described).toEqual(['Shown with your review.', 'The name can have up to 64 characters.'])
    expect(wrapper.get('textarea[name="comment"]').attributes('aria-invalid')).toBeUndefined()
  })

  it('shows a refusal that is not about one field', async () => {
    cwa.signInAs('reader@example.com')
    routeApi({ [postReview]: [
      () => { throw httpError(422, { violations: [{ propertyPath: 'product', message: 'You have already reviewed this product.' }] }) },
      () => { throw httpError(429, { detail: 'You have sent too many reviews. Please wait a while before sending another.' }) },
      () => { throw httpError(500) },
    ] })
    const wrapper = mount(ReviewForm, { global, props: { product } })
    await fill(wrapper)

    for (const message of ['You have already reviewed this product.', 'You have sent too many reviews. Please wait a while before sending another.', 'Your review could not be sent. Please try again.']) {
      await wrapper.get('form').trigger('submit')
      await flushPromises()
      expect(wrapper.get('[role="alert"]').text()).toBe(message)
    }
  })
})
