import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import AccountProfile from '../src/runtime/components/AccountProfile.vue'
import { cwa, resetNuxt } from './stubs/imports'
import { api, global, httpError, routeApi } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const userIri = '/_api/users/u1'
const patch = `PATCH ${api}${userIri}`

function signIn(extra: Record<string, unknown> = {}) {
  cwa.signInAs('ada@example.com', ['ROLE_USER'], { '@id': userIri, 'firstName': 'Ada', 'lastName': 'Lovelace', 'phoneNumber': null, 'subscribedToNewsletter': false, 'emailAddressVerified': true, ...extra })
}

function input(wrapper: ReturnType<typeof mount>, name: string) {
  return wrapper.get(`[name="${name}"]`)
}

describe('AccountProfile', () => {
  beforeEach(() => resetNuxt())

  it('shows the customer\'s details in the old site\'s fields', () => {
    signIn()

    const wrapper = mount(AccountProfile, { global })

    expect(wrapper.findAll('label').map(label => label.text())).toEqual(['First name', 'Last name', 'Email', 'Phone number (optional)', 'Get exclusive deals and news by email'])
    expect((input(wrapper, 'firstName').element as HTMLInputElement).value).toBe('Ada')
    expect((input(wrapper, 'email').element as HTMLInputElement).value).toBe('ada@example.com')
    expect(input(wrapper, 'email').attributes('autocomplete')).toBe('email')
    expect((input(wrapper, 'subscribedToNewsletter').element as HTMLInputElement).checked).toBe(false)
    expect(wrapper.find('[name="currentPassword"]').exists()).toBe(false)
    expect(wrapper.get('button[type="submit"]').text()).toBe('Save changes')
  })

  it('saves the name, phone and newsletter choice and refreshes the signed-in user', async () => {
    signIn()
    const calls = routeApi({ [patch]: () => ({}) })
    const wrapper = mount(AccountProfile, { global })

    await input(wrapper, 'lastName').setValue('King')
    await input(wrapper, 'phoneNumber').setValue('020 7946 0000')
    await input(wrapper, 'subscribedToNewsletter').setValue(true)
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls[0]?.options.body).toEqual({ firstName: 'Ada', lastName: 'King', phoneNumber: '020 7946 0000', subscribedToNewsletter: true })
    expect(calls[0]?.options.headers?.['content-type']).toBe('application/merge-patch+json')
    expect(cwa.auth.refreshUser).toHaveBeenCalled()
    expect(wrapper.get('[role="status"]').text()).toBe('Your profile has been updated.')
  })

  it('asks for the password to change the email address, which changes once confirmed', async () => {
    signIn()
    const calls = routeApi({ [patch]: () => ({}) })
    const wrapper = mount(AccountProfile, { global })

    await input(wrapper, 'email').setValue('augusta@example.com')
    expect(wrapper.get('label[for$="currentPassword"]').text()).toBe('Current password')
    expect(input(wrapper, 'currentPassword').attributes('autocomplete')).toBe('current-password')
    await input(wrapper, 'currentPassword').setValue('secret')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls[0]?.options.body).toMatchObject({ newEmailAddress: 'augusta@example.com', oldPassword: 'secret' })
    expect(wrapper.get('[role="status"]').text()).toBe('We have sent a link to augusta@example.com. Your email address will change once you follow it.')
  })

  it('says which new email address is waiting to be confirmed', () => {
    signIn({ newEmailAddress: 'augusta@example.com' })

    const wrapper = mount(AccountProfile, { global })

    expect(wrapper.get('.ecommerce-account-profile__pending').text()).toBe('augusta@example.com is waiting to be confirmed. Follow the link we sent there to use it.')
  })

  it('shows the API\'s reasons beside the fields', async () => {
    signIn()
    routeApi({ [patch]: () => {
      throw httpError(422, { violations: [{ propertyPath: 'oldPassword', message: 'That is not your current password.' }, { propertyPath: 'phoneNumber', message: 'This value is too long.' }] })
    } })
    const wrapper = mount(AccountProfile, { global })

    await input(wrapper, 'email').setValue('augusta@example.com')
    await input(wrapper, 'currentPassword').setValue('wrong')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(input(wrapper, 'currentPassword').attributes('aria-invalid')).toBe('true')
    expect(wrapper.text()).toContain('That is not your current password.')
    expect(wrapper.text()).toContain('This value is too long.')
  })

  it('leaves out the fields the site does not use', () => {
    signIn()

    const wrapper = mount(AccountProfile, { props: { fields: ['firstName', 'lastName'] }, global })

    expect(wrapper.find('[name="phoneNumber"]').exists()).toBe(false)
    expect(wrapper.find('[name="subscribedToNewsletter"]').exists()).toBe(false)
    expect(wrapper.find('[name="email"]').exists()).toBe(true)
  })
})
