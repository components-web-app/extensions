import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import AccountDashboard from '../src/runtime/components/AccountDashboard.vue'
import { cwa, FakeFetchError, resetNuxt, runtimeConfig } from './stubs/imports'
import { global } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const ecommerce = runtimeConfig.public.ecommerce as Record<string, unknown>

describe('AccountDashboard', () => {
  beforeEach(() => {
    resetNuxt()
    ecommerce.accountMenu = [
      { section: 'dashboard', label: 'My account', path: '/account' },
      { section: 'profile', label: 'Personal information', path: '/account/profile' },
      { section: 'password', label: 'Change password', path: '/account/password' },
      { section: 'orders', label: 'Order history', path: '/account/orders' },
    ]
  })

  it('shows the customer\'s name and email with a Verified badge, and links to edit them and change the password', () => {
    cwa.signInAs('ada@example.com', ['ROLE_USER'], { firstName: 'Ada', lastName: 'Lovelace', emailAddressVerified: true })

    const wrapper = mount(AccountDashboard, { global })

    const items = wrapper.findAll('.ecommerce-account-dashboard__details > li')
    expect(items[0]!.text()).toBe('Ada Lovelace')
    expect(items[1]!.text()).toContain('ada@example.com')
    expect(wrapper.get('.ecommerce-account-dashboard__badge').text()).toBe('Verified')
    expect(wrapper.get('.ecommerce-account-dashboard__badge').attributes('data-verified')).toBe('true')
    expect(wrapper.find('button[data-action="verify"]').exists()).toBe(false)
    expect(wrapper.findAll('.ecommerce-account-dashboard__links a').map(link => [link.text(), link.attributes('href')])).toEqual([
      ['Edit', '/account/profile'],
      ['Change password', '/account/password'],
    ])
    expect(wrapper.text()).not.toContain('Sign out')
  })

  it('offers to resend the verification email to a customer who has not verified it', async () => {
    cwa.signInAs('ada@example.com', ['ROLE_USER'], { emailAddressVerified: false })

    const wrapper = mount(AccountDashboard, { global })
    expect(wrapper.get('.ecommerce-account-dashboard__badge').text()).toBe('Not verified')
    expect(wrapper.findAll('.ecommerce-account-dashboard__details > li')).toHaveLength(1)

    await wrapper.get('button[data-action="verify"]').trigger('click')
    await flushPromises()

    expect(cwa.auth.resendVerifyEmail).toHaveBeenCalledWith('ada@example.com')
    expect(wrapper.get('[role="status"]').text()).toBe('An email with the verification link has been sent to your email address.')
  })

  it('says when another verification email cannot be sent yet', async () => {
    cwa.signInAs('ada@example.com', ['ROLE_USER'], { emailAddressVerified: false })
    vi.mocked(cwa.auth.resendVerifyEmail).mockResolvedValueOnce(new FakeFetchError(429, '/_api/resend-verify-email/ada@example.com'))

    const wrapper = mount(AccountDashboard, { global })
    await wrapper.get('button[data-action="verify"]').trigger('click')
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toBe('The verification email could not be sent. Please try again later.')
  })

  it('leaves out the links to sections the site switched off', () => {
    ecommerce.accountMenu = [{ section: 'dashboard', label: 'My account', path: '/account' }]
    cwa.signInAs('ada@example.com', ['ROLE_USER'], { emailAddressVerified: true })

    const wrapper = mount(AccountDashboard, { global })

    expect(wrapper.find('.ecommerce-account-dashboard__links').exists()).toBe(false)
  })
})
