import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import CheckoutIdentity from '../src/runtime/components/CheckoutIdentity.vue'
import { cwa, FakeFetchError, resetNuxt, runtimeConfig } from './stubs/imports'
import { api, global, httpError, routeApi } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const ecommerce = runtimeConfig.public.ecommerce as Record<string, string>

describe('CheckoutIdentity', () => {
  beforeEach(() => resetNuxt())
  afterEach(() => {
    ecommerce.registerForm = ''
  })

  it('shows who is signed in and lets them sign out', async () => {
    cwa.signInAs('reader@example.com')

    const wrapper = mount(CheckoutIdentity, { global })

    expect(wrapper.text()).toContain('Signed in as reader@example.com')
    await wrapper.get('button').trigger('click')
    expect(cwa.auth.signOut).toHaveBeenCalledOnce()
  })

  it('signs in with CWA', async () => {
    const wrapper = mount(CheckoutIdentity, { global })

    await wrapper.get('input[type="email"]').setValue(' reader@example.com ')
    await wrapper.get('input[type="password"]').setValue('secret')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(cwa.auth.signIn).toHaveBeenCalledWith({ username: 'reader@example.com', password: 'secret' })
    expect(wrapper.text()).toContain('Signed in as reader@example.com')
  })

  it('says when the email and password do not match', async () => {
    cwa.auth.signIn.mockResolvedValueOnce(new FakeFetchError(401) as never)
    const wrapper = mount(CheckoutIdentity, { global })

    await wrapper.get('input[type="email"]').setValue('reader@example.com')
    await wrapper.get('input[type="password"]').setValue('wrong')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toBe('We couldn’t sign you in with that email and password. If you have just created your account, verify your email address first.')
    expect(wrapper.find('a[href="/forgot-password"]').exists()).toBe(true)
  })

  it('offers no account creation unless a registration form is configured', () => {
    const wrapper = mount(CheckoutIdentity, { global })

    expect(wrapper.text()).not.toContain('Create an account')
  })

  it('opens on account creation when asked to', () => {
    ecommerce.registerForm = '/_api/component/forms/register'

    const wrapper = mount(CheckoutIdentity, { global, props: { initialMode: 'register' } })

    expect(wrapper.get('button[data-mode="register"]').attributes('aria-pressed')).toBe('true')
    expect(wrapper.get('form').attributes('aria-label')).toBe('Create an account')
  })

  it('opens on sign-in when asked for account creation without a registration form', () => {
    const wrapper = mount(CheckoutIdentity, { global, props: { initialMode: 'register' } })

    expect(wrapper.get('form').attributes('aria-label')).toBe('Sign in')
  })

  it('creates an account through the CWA registration form, then signs in', async () => {
    ecommerce.registerForm = '/_api/component/forms/register'
    const calls = routeApi({ [`POST ${api}/_api/component/forms/register/submit`]: () => ({}) })
    const wrapper = mount(CheckoutIdentity, { global })

    await wrapper.get('button[data-mode="register"]').trigger('click')
    await wrapper.get('input[type="email"]').setValue('new@example.com')
    const [password, repeat] = wrapper.findAll('input[type="password"]')
    await password!.setValue('a long password')
    await repeat!.setValue('a long password')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls[0]?.options.body).toEqual({ user_register: { username: 'new@example.com', emailAddress: 'new@example.com', plainPassword: { first: 'a long password', second: 'a long password' } } })
    expect(cwa.auth.signIn).toHaveBeenCalledWith({ username: 'new@example.com', password: 'a long password' })
    expect(wrapper.text()).toContain('Signed in as new@example.com')
    expect(wrapper.get('[role="status"]').text()).toBe('Your account has been created. We’ve emailed you a link to verify your email address.')
  })

  it('says nothing about a new account to a customer who signed in', async () => {
    const wrapper = mount(CheckoutIdentity, { global })

    await wrapper.get('input[type="email"]').setValue('reader@example.com')
    await wrapper.get('input[type="password"]').setValue('secret')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('[role="status"]').exists()).toBe(false)
  })

  it('takes the wording for a new customer who must verify their email first', async () => {
    ecommerce.registerForm = '/_api/component/forms/register'
    routeApi({ [`POST ${api}/_api/component/forms/register/submit`]: () => ({}) })
    cwa.auth.signIn.mockResolvedValueOnce(new FakeFetchError(401) as never)
    const wrapper = mount(CheckoutIdentity, { global, props: { verifyNotice: 'Verify your email address, then sign in.' } })

    await wrapper.get('button[data-mode="register"]').trigger('click')
    await wrapper.get('input[type="email"]').setValue('new@example.com')
    for (const input of wrapper.findAll('input[type="password"]')) {
      await input.setValue('a long password')
    }
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.get('[role="status"]').text()).toBe('Verify your email address, then sign in.')
  })

  it('asks a new customer to verify their email when they cannot sign in yet', async () => {
    ecommerce.registerForm = '/_api/component/forms/register'
    routeApi({ [`POST ${api}/_api/component/forms/register/submit`]: () => ({}) })
    cwa.auth.signIn.mockResolvedValueOnce(new FakeFetchError(401) as never)
    const wrapper = mount(CheckoutIdentity, { global })

    await wrapper.get('button[data-mode="register"]').trigger('click')
    await wrapper.get('input[type="email"]').setValue('new@example.com')
    for (const input of wrapper.findAll('input[type="password"]')) {
      await input.setValue('a long password')
    }
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.get('[role="status"]').text()).toBe('Your account has been created. We’ve emailed you a link to verify your email address: follow it, then sign in here to finish your order.')
    expect(wrapper.findAll('input[type="password"]')).toHaveLength(1)
  })

  it('checks the passwords match before sending them', async () => {
    ecommerce.registerForm = '/_api/component/forms/register'
    const calls = routeApi({})
    const wrapper = mount(CheckoutIdentity, { global })

    await wrapper.get('button[data-mode="register"]').trigger('click')
    await wrapper.get('input[type="email"]').setValue('new@example.com')
    const [password, repeat] = wrapper.findAll('input[type="password"]')
    await password!.setValue('one password')
    await repeat!.setValue('another password')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toBe('The passwords do not match.')
    expect(calls).toEqual([])
  })

  it('shows the registration form\'s errors', async () => {
    ecommerce.registerForm = '/_api/component/forms/register'
    routeApi({
      [`POST ${api}/_api/component/forms/register/submit`]: () => {
        throw httpError(422, { formView: { vars: { errors: [] }, children: [
          { vars: { full_name: 'user_register[username]', errors: ['This username is already taken.'] }, children: [] },
          { vars: { full_name: 'user_register[plainPassword]', errors: [] }, children: [{ vars: { errors: ['This password is too common.'] }, children: [] }] },
        ] } })
      },
    })
    const wrapper = mount(CheckoutIdentity, { global })

    await wrapper.get('button[data-mode="register"]').trigger('click')
    await wrapper.get('input[type="email"]').setValue('taken@example.com')
    const [password, repeat] = wrapper.findAll('input[type="password"]')
    await password!.setValue('a long password')
    await repeat!.setValue('a long password')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toBe('This username is already taken. This password is too common.')
    expect(cwa.auth.signIn).not.toHaveBeenCalled()
  })
})
