import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import CwaBasket from '../src/runtime/cwa/components/EcommerceBasket/EcommerceBasket.vue'
import CwaCheckout from '../src/runtime/cwa/components/EcommerceCheckout/EcommerceCheckout.vue'
import CwaAccount from '../src/runtime/cwa/components/EcommerceAccount/EcommerceAccount.vue'
import { cwa, cwaConfigs, resetNuxt, route, runtimeConfig } from './stubs/imports'
import { global, routeApi } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const ClientOnly = defineComponent({
  setup(_, { slots }) {
    return () => h('div', { 'data-client-only': '' }, slots.default?.())
  },
})

const ecommerce = runtimeConfig.public.ecommerce as Record<string, string>
const stubs = { global: { stubs: { ...global.stubs, ClientOnly } } }
const iri = '/_api/component/ecommerce_accounts/a1'

describe('the CWA components that put the shop on a CWA page', () => {
  beforeEach(() => resetNuxt())

  it('name themselves for the component picker', () => {
    routeApi({})
    for (const component of [CwaBasket, CwaCheckout, CwaAccount]) {
      mount(component, { props: { iri }, ...stubs })
    }

    expect(cwaConfigs).toEqual(expect.arrayContaining([
      expect.objectContaining({ name: 'Basket', group: 'Shop', allowMultiple: false }),
      expect.objectContaining({ name: 'Checkout', group: 'Shop', allowMultiple: false }),
      expect.objectContaining({ name: 'Account', group: 'Shop', allowMultiple: false }),
    ]))
    for (const config of cwaConfigs as { description?: string }[]) {
      expect(config.description).toBeTruthy()
    }
  })

  it('shows the basket', async () => {
    routeApi({})
    const wrapper = mount(CwaBasket, { props: { iri: '/_api/component/ecommerce_baskets/b1' }, ...stubs })
    await flushPromises()

    expect(wrapper.find('.ecommerce-basket-page').exists()).toBe(true)
  })

  it('shows the checkout', async () => {
    routeApi({})
    const wrapper = mount(CwaCheckout, { props: { iri: '/_api/component/ecommerce_checkouts/c1' }, ...stubs })
    await flushPromises()

    expect(wrapper.find('.ecommerce-checkout-page').exists()).toBe(true)
  })

  it.each([
    ['dashboard', 'ecommerce-account-page'],
    ['profile', 'ecommerce-account-profile-page'],
    ['password', 'ecommerce-account-password-page'],
    ['addresses', 'ecommerce-account-addresses-page'],
    ['orders', 'ecommerce-account-orders-page'],
  ])('shows the account\'s %s section, as the component\'s section says', async (section, page) => {
    routeApi({})
    cwa.store(iri, { '@id': iri, '@type': 'EcommerceAccount', section })
    const wrapper = mount(CwaAccount, { props: { iri }, ...stubs })
    await flushPromises()

    expect(wrapper.find(`.${page}`).exists()).toBe(true)
  })

  it('shows the dashboard for a section it does not know', async () => {
    routeApi({})
    cwa.store(iri, { '@id': iri, '@type': 'EcommerceAccount', section: 'wishlist' })
    const wrapper = mount(CwaAccount, { props: { iri }, ...stubs })
    await flushPromises()

    expect(wrapper.find('.ecommerce-account-page').exists()).toBe(true)
  })

  it('opens the dashboard\'s sign-up form from ?register', async () => {
    routeApi({})
    ecommerce.registerForm = '/_api/component/forms/register'
    route.query = { register: '' }
    cwa.store(iri, { '@id': iri, '@type': 'EcommerceAccount', section: 'dashboard' })
    const wrapper = mount(CwaAccount, { props: { iri }, ...stubs })
    await flushPromises()

    expect(wrapper.get('form').attributes('aria-label')).toBe('Create an account')
  })
})
