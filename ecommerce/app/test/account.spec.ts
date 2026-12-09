import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import Account from '../src/runtime/components/Account.vue'
import { cwa, resetNuxt, route, runtimeConfig } from './stubs/imports'
import { api, global, routeApi } from './support'
import { accountOrder } from './account-fixtures'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

describe('Account', () => {
  beforeEach(() => resetNuxt())

  it('asks a signed-out visitor to sign in', () => {
    const wrapper = mount(Account, { props: { section: 'orders' }, global })

    expect(wrapper.find('nav[aria-label="Your account"]').exists()).toBe(false)
    expect(wrapper.get('form').attributes('aria-label')).toBe('Sign in')
  })

  it('shows the section asked for inside the account shell, wherever it is placed', async () => {
    cwa.signInAs('reader@example.com')
    route.query = { page: '2' }
    const calls = routeApi({ [`GET ${api}/_api/orders?mine=true&page=2`]: () => ({ member: [accountOrder()] }) })

    const wrapper = mount(Account, { props: { section: 'orders' }, global })
    await flushPromises()

    expect(wrapper.get('h1').text()).toBe('Order history')
    expect(wrapper.get('nav[aria-label="Your account"] a[aria-current="page"]').text()).toBe('Order history')
    expect(wrapper.findAll('tbody tr')).toHaveLength(1)
    expect(calls.map(call => call.key)).toEqual([`GET ${api}/_api/orders?mine=true&page=2`])
  })

  it('shows the dashboard by default', () => {
    cwa.signInAs('reader@example.com')

    const wrapper = mount(Account, { global })

    expect(wrapper.get('h1').text()).toBe('My account')
    expect(wrapper.text()).toContain('reader@example.com')
  })
  it('shows the dashboard\'s details and the change password form as their sections', () => {
    const ecommerce = runtimeConfig.public.ecommerce as Record<string, unknown>
    ecommerce.changePasswordForm = '/_api/component/forms/change-password'
    cwa.signInAs('reader@example.com', ['ROLE_USER'], { emailAddressVerified: true })

    expect(mount(Account, { global }).find('.ecommerce-account-dashboard').exists()).toBe(true)
    const password = mount(Account, { props: { section: 'password' }, global })
    expect(password.get('h1').text()).toBe('Change password')
    expect(password.find('input[name="currentPassword"]').exists()).toBe(true)
    delete ecommerce.changePasswordForm
  })

  it('shows the profile and the address book as their sections', async () => {
    cwa.signInAs('reader@example.com', ['ROLE_USER'], { '@id': '/_api/users/u1' })
    routeApi({ [`GET ${api}/_api/customer_addresses`]: () => ({ member: [] }) })

    const profile = mount(Account, { props: { section: 'profile' }, global })
    expect(profile.get('h1').text()).toBe('Your profile')
    expect(profile.find('.ecommerce-account-profile').exists()).toBe(true)

    const addresses = mount(Account, { props: { section: 'addresses' }, global })
    await flushPromises()
    expect(addresses.get('h1').text()).toBe('Address book')
    expect(addresses.text()).toContain('You have no addresses defined')
  })
})
