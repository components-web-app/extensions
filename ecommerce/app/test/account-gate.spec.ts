import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'
import AccountGate from '../src/runtime/components/AccountGate.vue'
import AccountPage from '../src/runtime/pages/account.vue'
import { cwa, resetNuxt, route, runtimeConfig } from './stubs/imports'
import { global } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const ecommerce = runtimeConfig.public.ecommerce as Record<string, string>

function mountGate() {
  return mount(AccountGate, { global, slots: { default: () => h('p', { 'data-test': 'private' }, 'Your orders') } })
}

describe('AccountGate', () => {
  beforeEach(() => resetNuxt())
  afterEach(() => {
    ecommerce.registerForm = ''
  })

  it('asks a signed-out visitor to sign in instead of showing the page', () => {
    const wrapper = mountGate()

    expect(wrapper.find('[data-test="private"]').exists()).toBe(false)
    expect(wrapper.find('form[aria-label="Sign in"] input[type="password"]').exists()).toBe(true)
  })

  it('waits while the session is checked', () => {
    cwa.loadSession()

    const wrapper = mountGate()

    expect(wrapper.get('[role="status"]').text()).toBe('Loading your account…')
    expect(wrapper.find('form').exists()).toBe(false)
    expect(wrapper.find('[data-test="private"]').exists()).toBe(false)
  })

  it('shows the page once the visitor signs in', async () => {
    const wrapper = mountGate()

    await wrapper.get('input[type="email"]').setValue('reader@example.com')
    await wrapper.get('input[type="password"]').setValue('secret')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('[data-test="private"]').exists()).toBe(true)
    expect(wrapper.find('form').exists()).toBe(false)
  })

  it('lets a new customer create an account when a registration form is configured', () => {
    ecommerce.registerForm = '/_api/component/forms/register'

    const wrapper = mountGate()

    expect(wrapper.get('button[data-mode="register"]').text()).toBe('Create an account')
  })

  it('opens on account creation when asked to', () => {
    ecommerce.registerForm = '/_api/component/forms/register'

    const wrapper = mount(AccountGate, { global, props: { initialMode: 'register' } })

    expect(wrapper.get('form').attributes('aria-label')).toBe('Create an account')
  })

  it('hides the page again on sign-out', async () => {
    cwa.signInAs('reader@example.com')
    const wrapper = mountGate()
    expect(wrapper.find('[data-test="private"]').exists()).toBe(true)

    cwa.signOutNow()
    await flushPromises()

    expect(wrapper.find('[data-test="private"]').exists()).toBe(false)
  })
})

describe('the account page', () => {
  beforeEach(() => resetNuxt())
  afterEach(() => {
    ecommerce.registerForm = ''
  })

  it('opens on account creation for a link with ?register', () => {
    ecommerce.registerForm = '/_api/component/forms/register'
    route.query = { register: '' }

    const wrapper = mount(AccountPage, { global: { stubs: { ...global.stubs, ClientOnly: { template: '<div><slot /></div>' } } } })

    expect(wrapper.get('form').attributes('aria-label')).toBe('Create an account')
  })

  it('opens on sign-in otherwise', () => {
    ecommerce.registerForm = '/_api/component/forms/register'

    const wrapper = mount(AccountPage, { global: { stubs: { ...global.stubs, ClientOnly: { template: '<div><slot /></div>' } } } })

    expect(wrapper.get('form').attributes('aria-label')).toBe('Sign in')
  })
})
