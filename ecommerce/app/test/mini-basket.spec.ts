import { nextTick } from 'vue'
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import MiniBasket from '../src/runtime/components/MiniBasket.vue'
import { resetNuxt, route } from './stubs/imports'
import { basket, current, global, line, routeApi } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

describe('MiniBasket', () => {
  beforeEach(() => resetNuxt())

  it('links to the basket with an empty total when there is no basket', async () => {
    routeApi({})
    const wrapper = mount(MiniBasket, { global })
    await flushPromises()

    const link = wrapper.get('a')
    expect(link.attributes('href')).toBe('/basket')
    expect(link.text()).toBe('Basket, 0 items, total£0.00')
  })

  it('loads the current basket and shows its count and total', async () => {
    routeApi({ [current]: () => basket([line, { ...line, '@id': '/_api/basket_lines/l2', variant: '/_api/product_variants/v2' }]) })

    const wrapper = mount(MiniBasket, { global, slots: { icon: '<svg aria-hidden="true" />' } })
    await flushPromises()

    expect(wrapper.text()).toBe('Basket, 2 items, total£25.98')
    expect(wrapper.find('svg').exists()).toBe(true)
  })

  it('counts every copy in the basket', async () => {
    routeApi({ [current]: () => basket([{ ...line, quantity: 3, total: 3897 }]) })

    const wrapper = mount(MiniBasket, { global })
    await flushPromises()

    expect(wrapper.text()).toBe('Basket, 3 items, total£38.97')
  })

  describe('as a dropdown', () => {
    const second = { ...line, '@id': '/_api/basket_lines/l2', variant: '/_api/product_variants/v2', format: 'EPUB', unitPrice: 1099, total: 1099 }

    async function mountDropdown(lines: unknown[], options: Parameters<typeof mount>[1] = {}) {
      routeApi({ [current]: () => basket(lines) })
      const wrapper = mount(MiniBasket, { global, attachTo: document.body, ...options, props: { dropdown: true, ...(options.props ?? {}) } })
      await flushPromises()
      return wrapper
    }

    function isOpen(wrapper: Awaited<ReturnType<typeof mountDropdown>>) {
      return (wrapper.get('.ecommerce-mini-basket__panel').element as HTMLElement).style.display !== 'none'
    }

    it('sums up the basket in a button that controls a closed panel', async () => {
      const wrapper = await mountDropdown([line, second], { slots: { icon: '<svg aria-hidden="true" />' } })

      const toggle = wrapper.get('button')
      const panel = wrapper.get('.ecommerce-mini-basket__panel')
      expect(toggle.text()).toBe('Basket, 2 items, total£23.98£23.982 items')
      expect(toggle.find('svg').exists()).toBe(true)
      expect(toggle.find('.ecommerce-price--split').exists()).toBe(true)
      expect(toggle.attributes('aria-expanded')).toBe('false')
      expect(toggle.attributes('aria-controls')).toBe(panel.attributes('id'))
      expect(panel.attributes('role')).toBe('region')
      expect(panel.attributes('aria-labelledby')).toBe(toggle.attributes('id'))
      expect(isOpen(wrapper)).toBe(false)
      wrapper.unmount()
    })

    it('opens on the lines, the subtotal and links to the basket and the checkout', async () => {
      const wrapper = await mountDropdown([line, second])

      await wrapper.get('button').trigger('click')

      expect(wrapper.get('button').attributes('aria-expanded')).toBe('true')
      expect(isOpen(wrapper)).toBe(true)
      expect(wrapper.findAll('.ecommerce-mini-basket__line').map(item => item.text())).toEqual([
        '1 × The Beekeeping Handbook, PDF£12.99£12.99',
        '1 × The Beekeeping Handbook, EPUB£10.99£10.99',
        'Subtotal: £23.98£23.98',
      ])
      expect(wrapper.findAll('.ecommerce-mini-basket__panel a').map(link => [link.text(), link.attributes('href')])).toEqual([
        ['View and edit basket', '/basket'],
        ['Checkout', '/checkout'],
      ])
      wrapper.unmount()
    })

    it('shows how many copies each line holds', async () => {
      const wrapper = await mountDropdown([line, { ...second, quantity: 2, total: 2198 }])

      await wrapper.get('button').trigger('click')

      expect(wrapper.findAll('.ecommerce-mini-basket__line').map(item => item.text())).toEqual([
        '1 × The Beekeeping Handbook, PDF£12.99£12.99',
        '2 × The Beekeeping Handbook, EPUB£10.99£10.99',
        'Subtotal: £34.97£34.97',
      ])
      wrapper.unmount()
    })

    it('says when the basket is empty', async () => {
      const wrapper = await mountDropdown([])

      expect(wrapper.get('button').text()).toBe('Basket, empty, total£0.00£0.00')
      await wrapper.get('button').trigger('click')

      expect(wrapper.get('.ecommerce-mini-basket__panel').text()).toBe('Your basket is empty.')
      expect(wrapper.find('.ecommerce-mini-basket__panel a').exists()).toBe(false)
      wrapper.unmount()
    })

    it('takes the site\'s wording through props and slots', async () => {
      const wrapper = await mountDropdown([line], {
        props: { label: 'Cart', basketLabel: 'Edit cart', checkoutLabel: 'Pay now', subtotalLabel: 'Sum' },
        slots: { empty: '<p>Nothing here</p>' },
      })
      await wrapper.get('button').trigger('click')

      expect(wrapper.get('button').text()).toContain('Cart, 1 item, total')
      expect(wrapper.text()).toContain('Sum: £12.99')
      expect(wrapper.findAll('.ecommerce-mini-basket__panel a').map(link => link.text())).toEqual(['Edit cart', 'Pay now'])
      wrapper.unmount()

      const empty = await mountDropdown([], { slots: { empty: '<p>Nothing here</p>' } })
      await empty.get('button').trigger('click')
      expect(empty.get('.ecommerce-mini-basket__panel').text()).toBe('Nothing here')
      empty.unmount()
    })

    it('closes on a click outside, a link, or a change of page', async () => {
      const wrapper = await mountDropdown([line])
      const toggle = wrapper.get('button')

      await toggle.trigger('click')
      wrapper.get('.ecommerce-mini-basket__panel').element.dispatchEvent(new MouseEvent('click', { bubbles: true }))
      await nextTick()
      expect(isOpen(wrapper)).toBe(true)
      document.body.dispatchEvent(new MouseEvent('click', { bubbles: true }))
      await nextTick()
      expect(isOpen(wrapper)).toBe(false)

      await toggle.trigger('click')
      await wrapper.get('.ecommerce-mini-basket__panel a').trigger('click')
      expect(isOpen(wrapper)).toBe(false)

      await toggle.trigger('click')
      route.fullPath = '/elsewhere'
      await nextTick()
      expect(isOpen(wrapper)).toBe(false)

      await toggle.trigger('click')
      await toggle.trigger('click')
      expect(isOpen(wrapper)).toBe(false)
      wrapper.unmount()
    })

    it('closes on Escape and returns focus to its button', async () => {
      const wrapper = await mountDropdown([line])
      const toggle = wrapper.get('button')
      await toggle.trigger('click')
      const link = wrapper.get('.ecommerce-mini-basket__panel a')
      ;(link.element as HTMLElement).focus()

      await link.trigger('keydown', { key: 'Escape' })

      expect(isOpen(wrapper)).toBe(false)
      expect(toggle.attributes('aria-expanded')).toBe('false')
      expect(document.activeElement).toBe(toggle.element)
      wrapper.unmount()
    })
  })
})
