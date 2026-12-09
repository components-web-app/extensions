import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import AddToBasket from '../src/runtime/components/AddToBasket.vue'
import { resetNuxt } from './stubs/imports'
import { api, basket, basketIri, current, deferred, global, httpError, line, routeApi, variantIri } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

describe('AddToBasket', () => {
  beforeEach(() => resetNuxt())

  it('adds the variant, showing progress, then announces it to screen readers only', async () => {
    const posted = deferred()
    routeApi({
      [`POST ${api}/_api/baskets`]: () => basket(),
      [`POST ${api}${basketIri}/lines`]: async () => {
        await posted.promise
        return line
      },
      [`GET ${api}${basketIri}`]: () => basket([line]),
    })
    const wrapper = mount(AddToBasket, { props: { variant: variantIri, itemLabel: 'The Beekeeping Handbook, PDF' }, global, attachTo: document.body })
    await flushPromises()
    const button = wrapper.get('button')
    expect(button.attributes('aria-label')).toBe('Add to basket: The Beekeeping Handbook, PDF')
    const status = wrapper.get('[role="status"]')
    expect(status.attributes('aria-live')).toBe('polite')
    expect(status.attributes('style')).toContain('position: absolute')
    expect(status.text()).toBe('')

    button.element.focus()
    await button.trigger('click')
    expect(button.text()).toBe('Adding…')
    expect(button.attributes('disabled')).toBeDefined()
    expect(button.attributes('aria-busy')).toBe('true')

    posted.resolve()
    await flushPromises()

    expect(wrapper.get('button').text()).toBe('Add to basket')
    expect(document.activeElement).toBe(wrapper.get('button').element)
    expect(wrapper.get('[role="status"]').text()).toBe('Added The Beekeeping Handbook, PDF to your basket.')
    expect(wrapper.find('a').exists()).toBe(false)
    expect(wrapper.find('.ecommerce-add-to-basket__status').exists()).toBe(false)
    expect(wrapper.emitted('added')).toEqual([[variantIri]])
    wrapper.unmount()
  })

  it('adds another copy of a variant already in the basket', async () => {
    const twice = { ...line, quantity: 2, total: 2598 }
    const calls = routeApi({
      [current]: () => basket([line]),
      [`POST ${api}${basketIri}/lines`]: () => twice,
      [`GET ${api}${basketIri}`]: () => basket([twice]),
    })
    const wrapper = mount(AddToBasket, { props: { variant: variantIri }, global })
    await flushPromises()

    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect(calls.map(call => call.key)).toEqual([current, `POST ${api}${basketIri}/lines`, `GET ${api}${basketIri}`])
    expect(wrapper.get('[role="status"]').text()).toBe('Added the item to your basket.')
  })

  it('loads the basket itself, mounted alone, announcing nothing until something is added', async () => {
    const calls = routeApi({ [current]: () => basket([line]) })

    const wrapper = mount(AddToBasket, { props: { variant: variantIri }, global })
    await flushPromises()

    expect(calls.map(call => call.key)).toEqual([current])
    expect(wrapper.get('button').text()).toBe('Add to basket')
    expect(wrapper.get('[role="status"]').text()).toBe('')
  })

  it('takes the site\'s wording for the announcement, and clears it when the variant changes', async () => {
    routeApi({
      [current]: () => basket([line]),
      [`POST ${api}${basketIri}/lines`]: () => line,
      [`GET ${api}${basketIri}`]: () => basket([line]),
    })
    const wrapper = mount(AddToBasket, { props: { variant: variantIri, itemLabel: 'The Book', addedLabel: '{item} is in your basket' }, global })
    await flushPromises()

    await wrapper.get('button').trigger('click')
    await flushPromises()
    expect(wrapper.get('[role="status"]').text()).toBe('The Book is in your basket')

    await wrapper.setProps({ variant: '/_api/product_variants/v2' })
    expect(wrapper.get('[role="status"]').text()).toBe('')
  })

  it('adds the quantity given', async () => {
    const calls = routeApi({
      [current]: () => basket(),
      [`POST ${api}${basketIri}/lines`]: () => ({ ...line, quantity: 4, total: 5196 }),
      [`GET ${api}${basketIri}`]: () => basket([{ ...line, quantity: 4, total: 5196 }]),
    })
    const wrapper = mount(AddToBasket, { props: { variant: variantIri, quantity: 4 }, global })
    await flushPromises()

    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect(calls.find(call => call.key === `POST ${api}${basketIri}/lines`)?.options.body).toEqual({ variant: variantIri, quantity: 4 })
  })

  it('shows why the API refused and lets the customer try again', async () => {
    routeApi({
      [`POST ${api}/_api/baskets`]: () => basket(),
      [`POST ${api}${basketIri}/lines`]: () => {
        throw httpError(422, { violations: [{ message: 'This variant is not available.' }] })
      },
    })
    const wrapper = mount(AddToBasket, { props: { variant: variantIri }, global })
    await flushPromises()

    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toBe('This variant is not available.')
    expect(wrapper.get('button').attributes('disabled')).toBeUndefined()
    expect(wrapper.get('button').text()).toBe('Add to basket')
  })

  it('does nothing while disabled', async () => {
    const calls = routeApi({})
    const wrapper = mount(AddToBasket, { props: { variant: variantIri, disabled: true }, global })
    await flushPromises()

    await wrapper.get('button').trigger('click')

    expect(wrapper.get('button').attributes('disabled')).toBeDefined()
    expect(calls.map(call => call.key)).toEqual([current])
  })
})
