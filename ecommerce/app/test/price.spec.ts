import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import Price from '../src/runtime/components/Price.vue'
import { runtimeConfig } from './stubs/imports'

const ecommerce = runtimeConfig.public.ecommerce as Record<string, string>

describe('Price', () => {
  afterEach(() => {
    ecommerce.locale = 'en-GB'
    ecommerce.currency = 'GBP'
  })

  it('formats minor units in the configured locale and currency', () => {
    expect(mount(Price, { props: { amount: 1299 } }).text()).toBe('£12.99')
  })

  it('uses the currency given', () => {
    expect(mount(Price, { props: { amount: 1299, currency: 'USD' } }).text()).toBe('US$12.99')
  })

  it('knows currencies without minor units', () => {
    expect(mount(Price, { props: { amount: 1299, currency: 'JPY' } }).text()).toBe('JP¥1,299')
  })

  it('takes a locale from the prop or the module options', () => {
    expect(mount(Price, { props: { amount: 123456, currency: 'EUR', locale: 'de-DE' } }).text()).toBe('1.234,56 €')
    ecommerce.locale = 'fr-FR'
    expect(mount(Price, { props: { amount: 1299 } }).text()).toBe('12,99 £GB')
  })

  describe('split', () => {
    function parts(wrapper: ReturnType<typeof mount>) {
      return wrapper.findAll('[aria-hidden="true"]').map(part => [part.classes().find(name => name.startsWith('ecommerce-price__')), part.element.textContent])
    }

    it('wraps each part in a classed span for the site to size, with the whole price for screen readers', () => {
      const wrapper = mount(Price, { props: { amount: 1299, split: true } })

      expect(wrapper.classes()).toEqual(expect.arrayContaining(['ecommerce-price', 'ecommerce-price--split']))
      expect(parts(wrapper)).toEqual([
        ['ecommerce-price__currency', '£'],
        ['ecommerce-price__integer', '12'],
        ['ecommerce-price__decimal', '.'],
        ['ecommerce-price__fraction', '99'],
      ])
      const spoken = wrapper.element.firstElementChild as HTMLElement
      expect(spoken.hasAttribute('aria-hidden')).toBe(false)
      expect(spoken.textContent).toBe('£12.99')
      expect(spoken.style.position).toBe('absolute')
    })

    it('keeps the locale\'s grouping and spacing', () => {
      const wrapper = mount(Price, { props: { amount: 123456, currency: 'EUR', locale: 'de-DE', split: true } })

      expect(parts(wrapper).map(([name]) => name)).toEqual([
        'ecommerce-price__integer',
        'ecommerce-price__group',
        'ecommerce-price__integer',
        'ecommerce-price__decimal',
        'ecommerce-price__fraction',
        'ecommerce-price__literal',
        'ecommerce-price__currency',
      ])
      expect(parts(wrapper).map(([, text]) => text).join('')).toBe('1.234,56\u00a0€')
    })
  })
})
