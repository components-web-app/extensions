import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import VariantPicker from '../src/runtime/components/VariantPicker.vue'
import { useBasketNotice } from '../src/runtime/composables/useBasketNotice'
import { navigateTo, resetNuxt } from './stubs/imports'
import { api, basket, basketIri, current, global, line, routeApi, variantIri } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const pdf = { '@id': variantIri, format: 'PDF', price: 1299 }
const epub = { '@id': '/_api/product_variants/v2', format: 'EPUB', price: 1099 }

function mountPicker({ props = {}, slots }: { props?: Record<string, unknown>, slots?: Record<string, string> } = {}) {
  return mount(VariantPicker, { global, attachTo: document.body, slots, props: { variants: [pdf, epub], ...props } as { variants: typeof pdf[] } })
}

function options(wrapper: ReturnType<typeof mountPicker>) {
  return wrapper.findAll('.ecommerce-variant-picker__option')
}

describe('VariantPicker', () => {
  beforeEach(() => resetNuxt())

  it('lists the variants as a labelled group of choices with their prices, the first chosen', async () => {
    routeApi({})
    const wrapper = mountPicker()
    await flushPromises()

    const section = wrapper.get('section')
    const heading = wrapper.get('h2')
    expect(section.attributes('aria-labelledby')).toBe(heading.attributes('id'))
    expect(heading.text()).toBe('Choose an option')
    expect(wrapper.get('legend').text()).toBe('Option')
    expect(wrapper.get('.ecommerce-variant-picker__header').text()).toBe('OptionPrice')
    expect(options(wrapper).map(option => [option.get('.ecommerce-variant-picker__name').text(), option.get('.ecommerce-price--split').element.firstElementChild?.textContent])).toEqual([
      ['PDF', '£12.99'],
      ['EPUB', '£10.99'],
    ])
    const radios = wrapper.findAll<HTMLInputElement>('input[type="radio"]')
    expect(radios.map(radio => radio.element.checked)).toEqual([true, false])
    expect(radios[0]!.attributes('name')).toBe(radios[1]!.attributes('name'))
    expect(options(wrapper)[0]!.classes()).toContain('ecommerce-variant-picker__option--selected')
    expect(wrapper.get('button').text()).toBe('Add to basket')
    wrapper.unmount()
  })

  it('takes the site\'s wording', async () => {
    routeApi({})
    const wrapper = mountPicker({ props: { heading: 'Choose a format', optionLabel: 'Format', priceLabel: 'Cost', addLabel: 'Buy' } })
    await flushPromises()

    expect(wrapper.get('h2').text()).toBe('Choose a format')
    expect(wrapper.get('legend').text()).toBe('Format')
    expect(wrapper.get('.ecommerce-variant-picker__header').text()).toBe('FormatCost')
    expect(wrapper.get('button').text()).toBe('Buy')
    wrapper.unmount()
  })

  it('follows v-model, and reports the customer\'s choice', async () => {
    routeApi({})
    const wrapper = mountPicker({ props: { modelValue: epub['@id'] } })
    await flushPromises()
    const radios = wrapper.findAll<HTMLInputElement>('input[type="radio"]')
    expect(radios.map(radio => radio.element.checked)).toEqual([false, true])

    await radios[0]!.setValue(true)

    expect(wrapper.emitted('update:modelValue')).toEqual([[pdf['@id']]])
    wrapper.unmount()
  })

  it('falls back to the first variant when the chosen one is not listed', async () => {
    routeApi({})
    const wrapper = mountPicker({ props: { modelValue: '/_api/product_variants/gone' } })
    await flushPromises()

    expect(wrapper.findAll<HTMLInputElement>('input[type="radio"]').map(radio => radio.element.checked)).toEqual([true, false])
    wrapper.unmount()
  })

  it('adds the chosen variant to the basket, naming the item for screen readers', async () => {
    const epubLine = { ...line, '@id': '/_api/basket_lines/l2', variant: epub['@id'], format: 'EPUB' }
    const calls = routeApi({
      [`POST ${api}/_api/baskets`]: () => basket(),
      [`POST ${api}${basketIri}/lines`]: () => epubLine,
      [`GET ${api}${basketIri}`]: () => basket([epubLine]),
    })
    const wrapper = mountPicker({ props: { modelValue: epub['@id'], itemLabel: 'The Beekeeping Handbook' } })
    await flushPromises()

    const button = wrapper.get('button')
    expect(button.attributes('aria-label')).toBe('Add to basket: The Beekeeping Handbook, EPUB')
    await button.trigger('click')
    await flushPromises()

    expect(calls.find(call => call.key === `POST ${api}${basketIri}/lines`)?.options.body).toMatchObject({ variant: epub['@id'] })
    expect(wrapper.emitted('added')).toEqual([[epub['@id']]])
    expect(navigateTo).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('goes to the basket after adding when asked, leaving the basket a notice of what was added', async () => {
    routeApi({
      [`POST ${api}/_api/baskets`]: () => basket(),
      [`POST ${api}${basketIri}/lines`]: () => line,
      [`GET ${api}${basketIri}`]: () => basket([line]),
    })
    const wrapper = mountPicker({ props: { goToBasket: true, itemLabel: 'The Beekeeping Handbook' } })
    await flushPromises()
    expect(useBasketNotice().added.value).toBeNull()

    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect(useBasketNotice().added.value).toBe('The Beekeeping Handbook, PDF')
    expect(navigateTo).toHaveBeenCalledWith('/basket')
    wrapper.unmount()
  })

  it('leaves no notice for the basket when it stays on the page', async () => {
    routeApi({
      [`POST ${api}/_api/baskets`]: () => basket(),
      [`POST ${api}${basketIri}/lines`]: () => line,
      [`GET ${api}${basketIri}`]: () => basket([line]),
    })
    const wrapper = mountPicker()
    await flushPromises()

    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect(useBasketNotice().added.value).toBeNull()
    wrapper.unmount()
  })

  it('shows nothing under the button about the basket, announcing an addition to screen readers only', async () => {
    routeApi({
      [current]: () => basket([line]),
      [`POST ${api}${basketIri}/lines`]: () => line,
      [`GET ${api}${basketIri}`]: () => basket([line]),
    })
    const wrapper = mountPicker({ props: { addedLabel: '{item} added' } })
    await flushPromises()

    expect(wrapper.find('.ecommerce-add-to-basket__status').exists()).toBe(false)
    expect(wrapper.find('a').exists()).toBe(false)
    expect(wrapper.get('[role="status"]').text()).toBe('')

    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(wrapper.get('[role="status"]').text()).toBe('PDF added')
    expect(wrapper.get('[role="status"]').attributes('style')).toContain('position: absolute')
    wrapper.unmount()
  })

  it('has no quantity field unless asked', async () => {
    routeApi({})
    const wrapper = mountPicker()
    await flushPromises()

    expect(wrapper.find('input[type="number"]').exists()).toBe(false)
    wrapper.unmount()
  })

  it('adds the quantity chosen in a labelled field between the choices and the button', async () => {
    const calls = routeApi({
      [`POST ${api}/_api/baskets`]: () => basket(),
      [`POST ${api}${basketIri}/lines`]: () => ({ ...line, quantity: 3, total: 3897 }),
      [`GET ${api}${basketIri}`]: () => basket([{ ...line, quantity: 3, total: 3897 }]),
    })
    const wrapper = mountPicker({ props: { quantityField: true, quantityLabel: 'How many' } })
    await flushPromises()

    const input = wrapper.get<HTMLInputElement>('.ecommerce-variant-picker__quantity input[type="number"]')
    expect([input.element.value, input.attributes('min'), input.attributes('max'), input.attributes('inputmode')]).toEqual(['1', '1', '99', 'numeric'])
    expect(wrapper.get(`label[for="${input.attributes('id')}"]`).text()).toBe('How many')
    const order = [...wrapper.get('section').element.querySelectorAll('fieldset, .ecommerce-variant-picker__quantity, .ecommerce-add-to-basket__button')].map(element => element.className.split(' ')[0])
    expect(order).toEqual(['ecommerce-variant-picker__options', 'ecommerce-variant-picker__quantity', 'ecommerce-add-to-basket__button'])

    await input.setValue('3')
    await input.trigger('change')
    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect(calls.find(call => call.key === `POST ${api}${basketIri}/lines`)?.options.body).toEqual({ variant: variantIri, quantity: 3 })
    wrapper.unmount()
  })

  it('puts back a quantity outside one to ninety-nine', async () => {
    routeApi({})
    const wrapper = mountPicker({ props: { quantityField: true } })
    await flushPromises()
    const input = wrapper.get<HTMLInputElement>('.ecommerce-variant-picker__quantity input')
    expect(wrapper.get('.ecommerce-variant-picker__quantity label').text()).toBe('Quantity')

    await input.setValue('5')
    await input.trigger('change')
    for (const value of ['0', '100', '', '2.5']) {
      await input.setValue(value)
      await input.trigger('change')
      expect(input.element.value).toBe('5')
    }
    wrapper.unmount()
  })

  it('adds the site\'s markup to each variant through a slot', async () => {
    routeApi({})
    const wrapper = mountPicker({ slots: { variant: '<template #variant="{ variant }"><a v-if="variant.format === \'EPUB\'" href="/help">help</a></template>' } })
    await flushPromises()

    expect(options(wrapper).map(option => option.get('.ecommerce-variant-picker__name').text())).toEqual(['PDF', 'EPUBhelp'])
    wrapper.unmount()
  })

  it('renders nothing without variants', async () => {
    routeApi({})
    const wrapper = mountPicker({ props: { variants: [] } })
    await flushPromises()

    expect(wrapper.find('section').exists()).toBe(false)
    wrapper.unmount()
  })
})
