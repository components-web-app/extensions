import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import StarRating from '../src/runtime/components/StarRating.vue'

function stars(wrapper: ReturnType<typeof mount>) {
  return wrapper.findAll('.ecommerce-star-rating__star').map(star => ['full', 'half', 'empty'].find(kind => star.classes().includes(`ecommerce-star-rating__star--${kind}`)))
}

describe('StarRating', () => {
  it('says the rating out of five as one image', () => {
    const wrapper = mount(StarRating, { props: { rating: 4.5 } })

    expect(wrapper.attributes('role')).toBe('img')
    expect(wrapper.attributes('aria-label')).toBe('4.5 out of 5')
    expect(wrapper.findAll('svg').every(svg => svg.attributes('aria-hidden') === 'true')).toBe(true)
    expect(stars(wrapper)).toEqual(['full', 'full', 'full', 'full', 'half'])
  })

  it('shows the rating to the nearest half star and says it to one decimal place', () => {
    expect(mount(StarRating, { props: { rating: 4.83 } }).attributes('aria-label')).toBe('4.8 out of 5')
    expect(stars(mount(StarRating, { props: { rating: 4.83 } }))).toEqual(['full', 'full', 'full', 'full', 'full'])
    expect(stars(mount(StarRating, { props: { rating: 3.2 } }))).toEqual(['full', 'full', 'full', 'empty', 'empty'])
    expect(stars(mount(StarRating, { props: { rating: 3.3 } }))).toEqual(['full', 'full', 'full', 'half', 'empty'])
    expect(mount(StarRating, { props: { rating: 4 } }).attributes('aria-label')).toBe('4 out of 5')
  })

  it('keeps the rating between none and five stars', () => {
    expect(stars(mount(StarRating, { props: { rating: 0 } }))).toEqual(['empty', 'empty', 'empty', 'empty', 'empty'])
    expect(stars(mount(StarRating, { props: { rating: 7 } }))).toEqual(['full', 'full', 'full', 'full', 'full'])
    expect(mount(StarRating, { props: { rating: -1 } }).attributes('aria-label')).toBe('0 out of 5')
  })

  it('takes the site\'s own wording', () => {
    expect(mount(StarRating, { props: { rating: 4.5, label: 'Rated 4.5 by readers' } }).attributes('aria-label')).toBe('Rated 4.5 by readers')
  })

  it('is themable through classes and variables', () => {
    const wrapper = mount(StarRating, { props: { rating: 2.5 } })

    expect(wrapper.classes()).toContain('ecommerce-star-rating')
    expect(wrapper.html()).toContain('var(--ecommerce-star,')
    expect(wrapper.html()).toContain('var(--ecommerce-star-empty,')
  })
})
