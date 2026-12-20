import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import AccountOrderPage from '../src/runtime/pages/account-order.vue'
import AccountReceiptPage from '../src/runtime/pages/account-receipt.vue'
import { cwa, resetNuxt, route } from './stubs/imports'
import { api, global, routeApi } from './support'
import { accountOrder, orderId, orderIri, receipt } from './account-fixtures'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const ClientOnly = defineComponent((_props, { slots }) => () => h('div', slots.default?.()))
const pageGlobal = { ...global, stubs: { ...global.stubs, ClientOnly } }

describe('Account order pages after sign-out', () => {
  beforeEach(() => {
    resetNuxt()
    route.params = { orderId }
    routeApi({
      [`GET ${api}${orderIri}`]: () => accountOrder(),
      [`GET ${api}/_api/downloads?order=${encodeURIComponent(orderIri)}`]: () => ({ member: [] }),
      [`GET ${api}${orderIri}/receipt`]: () => receipt(),
    })
  })

  it.each([['order', AccountOrderPage], ['receipt', AccountReceiptPage]])('shows the sign-in form instead of the %s once the customer signs out', async (_name, Page) => {
    cwa.signInAs('reader@example.com')
    const wrapper = mount(Page, { global: pageGlobal })
    await flushPromises()
    expect(wrapper.text()).toContain('SHOP-000042')

    cwa.signOutNow()
    await flushPromises()

    expect(wrapper.text()).not.toContain('SHOP-000042')
    expect(wrapper.text()).not.toContain('reader@example.com')
    expect(wrapper.find('form[aria-label="Sign in"] input[type="password"]').exists()).toBe(true)
  })
})
