import { defineComponent, h } from 'vue'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Basket from '../src/runtime/components/Basket.vue'
import BasketPage from '../src/runtime/pages/basket.vue'
import { useBasketNotice } from '../src/runtime/composables/useBasketNotice'
import { resetNuxt } from './stubs/imports'
import pageSlots from './stubs/ecommerce-slots'
import { api, basket, current, deferred, global, httpError, line, routeApi } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

describe('Basket', () => {
  beforeEach(() => resetNuxt())

  it('says it is loading until the basket arrives', async () => {
    const loaded = deferred()
    routeApi({
      [current]: async () => {
        await loaded.promise
        return basket([line])
      },
    })
    const wrapper = mount(Basket, { global })
    await flushPromises()

    const loading = wrapper.get('.ecommerce-basket__loading')
    expect([loading.attributes('role'), loading.text()]).toEqual(['status', 'Loading your basket…'])
    expect(wrapper.find('h1').exists()).toBe(false)

    loaded.resolve()
    await flushPromises()
    expect(wrapper.find('.ecommerce-basket__loading').exists()).toBe(false)
  })

  it('shows the heading, the lines under their column headings, the code field, the summary and the checkout link', async () => {
    routeApi({ [current]: () => basket([line]) })
    const wrapper = mount(Basket, { global })
    await flushPromises()

    expect(wrapper.get('h1').text()).toBe('Your basket')
    expect(wrapper.get('.ecommerce-basket__columns').attributes('aria-hidden')).toBe('true')
    expect(wrapper.get('.ecommerce-basket__columns').text()).toBe('ItemQtyTotal')
    expect(wrapper.get('.ecommerce-basket-lines').text()).toContain('The Beekeeping Handbook')
    const quantityLabel = wrapper.get('.ecommerce-basket-lines label')
    expect(quantityLabel.text()).toBe('Quantity')
    expect(quantityLabel.classes()).toContain('sr-only')
    expect(wrapper.find('.ecommerce-coupon-field').exists()).toBe(true)
    expect(wrapper.get('.ecommerce-basket__summary h2').text()).toBe('Summary')
    expect(wrapper.get('.ecommerce-basket-summary').text()).toContain('Total£12.99')
    const checkout = wrapper.get('a.ecommerce-basket__checkout')
    expect([checkout.text(), checkout.attributes('href')]).toEqual(['Checkout', '/checkout'])
  })

  it('takes the site\'s heading and checkout label through slots', async () => {
    routeApi({ [current]: () => basket([line]) })
    const wrapper = mount(Basket, {
      global,
      slots: {
        header: '<template #header="{ heading }"><header><h1>{{ heading }}!</h1></header></template>',
        checkout: '<svg aria-hidden="true" />Pay',
      },
    })
    await flushPromises()

    expect(wrapper.get('header h1').text()).toBe('Your basket!')
    expect(wrapper.get('a.ecommerce-basket__checkout').text()).toBe('Pay')
    expect(wrapper.find('a.ecommerce-basket__checkout svg').exists()).toBe(true)
  })

  it('takes the site\'s coupon field and remove button content through slots', async () => {
    routeApi({ [current]: () => basket([line]) })
    const wrapper = mount(Basket, {
      global,
      slots: {
        coupon: '<p class="site-coupon">Have a code?</p>',
        remove: '<template #remove="{ line }"><span class="site-remove">× {{ line.title }}</span></template>',
      },
    })
    await flushPromises()

    expect(wrapper.find('.ecommerce-coupon-field').exists()).toBe(false)
    expect(wrapper.get('.site-coupon').text()).toBe('Have a code?')
    expect(wrapper.get('.ecommerce-basket-lines button .site-remove').text()).toBe('× The Beekeeping Handbook')
  })

  it('takes the site\'s remove confirmation and what follows the basket through slots', async () => {
    routeApi({ [current]: () => basket([line]) })
    const wrapper = mount(Basket, {
      global,
      slots: {
        'confirm-remove': '<template #confirm-remove="{ line, cancel }"><p class="site-confirm">{{ line.title }}<button @click="cancel">No</button></p></template>',
        'after': '<aside class="site-after">You may also like</aside>',
      },
    })
    await flushPromises()

    expect(wrapper.get('.ecommerce-basket__layout + .site-after').text()).toBe('You may also like')
    await wrapper.get('.ecommerce-basket-lines li button').trigger('click')
    expect(wrapper.get('.site-confirm').text()).toContain('The Beekeeping Handbook')
    await wrapper.get('.site-confirm button').trigger('click')
    expect(wrapper.find('.site-confirm').exists()).toBe(false)
  })

  it('shows nothing after an empty basket', async () => {
    routeApi({})
    const wrapper = mount(Basket, { global, slots: { after: '<aside class="site-after">You may also like</aside>' } })
    await flushPromises()

    expect(wrapper.find('.site-after').exists()).toBe(false)
  })

  it('says what was just added, once, in a polite status the customer can dismiss', async () => {
    routeApi({ [current]: () => basket([line]) })
    useBasketNotice().added.value = 'The Beekeeping Handbook, PDF'
    const wrapper = mount(Basket, { global })
    const region = wrapper.get('.ecommerce-basket__notice')
    expect([region.attributes('role'), region.attributes('aria-live')]).toEqual(['status', 'polite'])
    await flushPromises()

    expect(region.text()).toContain('The Beekeeping Handbook, PDF has been added to your basket.')
    expect(useBasketNotice().added.value).toBeNull()

    await region.get('button').trigger('click')
    expect(region.text()).toBe('')
    expect(wrapper.get('h1').text()).toBe('Your basket')

    const again = mount(Basket, { global })
    await flushPromises()
    expect(again.get('.ecommerce-basket__notice').text()).toBe('')
  })

  it('takes the site\'s notice through a slot', async () => {
    routeApi({ [current]: () => basket([line]) })
    useBasketNotice().added.value = 'The Beekeeping Handbook, PDF'
    const wrapper = mount(Basket, {
      global,
      slots: { added: '<template #added="{ item, dismiss }"><p class="site-added">Success: {{ item }}</p><button class="site-dismiss" @click="dismiss">Close</button></template>' },
    })
    await flushPromises()

    expect(wrapper.get('.ecommerce-basket__notice .site-added').text()).toBe('Success: The Beekeeping Handbook, PDF')
    await wrapper.get('.site-dismiss').trigger('click')
    expect(wrapper.find('.site-added').exists()).toBe(false)
  })

  it('shows the API\'s error above the lines', async () => {
    routeApi({
      [current]: () => basket([line]),
      [`DELETE ${api}${line['@id']}`]: () => {
        throw httpError(422, { violations: [{ message: 'This line cannot be removed.' }] })
      },
    })
    const wrapper = mount(Basket, { global })
    await flushPromises()
    await wrapper.get('.ecommerce-basket-lines li button').trigger('click')
    await wrapper.get('dialog').findAll('button')[1]!.trigger('click')
    await flushPromises()

    expect(wrapper.get('.ecommerce-basket__error').attributes('role')).toBe('alert')
    expect(wrapper.get('.ecommerce-basket__error').text()).toBe('This line cannot be removed.')
  })

  it('says the basket is empty, with a link back to the shop', async () => {
    routeApi({})
    const wrapper = mount(Basket, { global, props: { shopPath: '/books' } })
    await flushPromises()

    expect(wrapper.get('h1').text()).toBe('Your basket')
    expect(wrapper.text()).toContain('Your basket is empty. Continue shopping')
    expect(wrapper.get('a').attributes('href')).toBe('/books')
    expect(wrapper.find('.ecommerce-basket__checkout').exists()).toBe(false)
  })

  it('takes the site\'s empty state through a slot', async () => {
    routeApi({})
    const wrapper = mount(Basket, { global, slots: { empty: '<template #empty="{ shopPath }"><p>Nothing yet: <a :href="shopPath">shop</a></p></template>' } })
    await flushPromises()

    expect(wrapper.text()).toBe('Nothing yet: shop')
    expect(wrapper.get('a').attributes('href')).toBe('/')
  })
})

describe('the basket page', () => {
  beforeEach(() => resetNuxt())
  afterEach(() => {
    delete pageSlots.basket
  })

  it('fills the basket\'s slots with the components the site configured', async () => {
    routeApi({})
    pageSlots.basket = {
      empty: defineComponent({
        props: { shopPath: { type: String, required: true } },
        setup: props => () => h('p', { class: 'site-empty' }, `Empty, shop at ${props.shopPath}`),
      }),
    }

    const wrapper = mount(BasketPage, { global })
    await flushPromises()

    expect(wrapper.classes()).toContain('ecommerce-basket-page')
    expect(wrapper.get('.site-empty').text()).toBe('Empty, shop at /')
  })

  it('uses the basket\'s own markup without configured slots', async () => {
    routeApi({})
    const wrapper = mount(BasketPage, { global })
    await flushPromises()

    expect(wrapper.text()).toContain('Your basket is empty.')
  })
})
