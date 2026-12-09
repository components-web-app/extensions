import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import AccountPassword from '../src/runtime/components/AccountPassword.vue'
import { cwa, resetNuxt, runtimeConfig } from './stubs/imports'
import { api, global, httpError, routeApi } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const ecommerce = runtimeConfig.public.ecommerce as Record<string, unknown>
const form = '/_api/component/forms/change-password'
const submit = `POST ${api}${form}/submit`

async function fill(wrapper: ReturnType<typeof mount>, current: string, first: string, second: string) {
  await wrapper.get('input[name="currentPassword"]').setValue(current)
  await wrapper.get('input[name="newPassword"]').setValue(first)
  await wrapper.get('input[name="confirmPassword"]').setValue(second)
  await wrapper.get('form').trigger('submit')
  await flushPromises()
}

describe('AccountPassword', () => {
  beforeEach(() => {
    resetNuxt()
    ecommerce.changePasswordForm = form
    cwa.signInAs('ada@example.com')
  })
  afterEach(() => {
    delete ecommerce.changePasswordForm
  })

  it('asks for the current, new and confirmed passwords with the right autocomplete hints', () => {
    const wrapper = mount(AccountPassword, { global })

    expect(wrapper.findAll('label').map(label => label.text())).toEqual(['Current password', 'New password', 'Confirm password'])
    expect(wrapper.findAll('input').map(input => [input.attributes('type'), input.attributes('autocomplete')])).toEqual([
      ['password', 'current-password'],
      ['password', 'new-password'],
      ['password', 'new-password'],
    ])
    expect(wrapper.get('button[type="submit"]').text()).toBe('Save changes')
  })

  it('changes the password through the CWA form and says so', async () => {
    const calls = routeApi({ [submit]: () => ({}) })
    const wrapper = mount(AccountPassword, { global })

    await fill(wrapper, 'old secret', 'new secret!', 'new secret!')

    expect(calls[0]?.options.body).toEqual({ change_password: { oldPassword: 'old secret', plainPassword: { first: 'new secret!', second: 'new secret!' } } })
    expect(wrapper.get('[role="status"]').text()).toBe('Your password has been changed successfully!')
    expect((wrapper.get('input[name="currentPassword"]').element as HTMLInputElement).value).toBe('')
  })

  it('shows the form\'s reasons when it refuses the change', async () => {
    routeApi({ [submit]: () => {
      throw httpError(422, { formView: { vars: { errors: [] }, children: [{ vars: { errors: ['You have not entered your current password correctly. Please try again.'] }, children: [] }] } })
    } })
    const wrapper = mount(AccountPassword, { global })

    await fill(wrapper, 'wrong', 'new secret!', 'new secret!')

    expect(wrapper.get('[role="alert"]').text()).toBe('You have not entered your current password correctly. Please try again.')
  })

  it('does not send passwords that do not match', async () => {
    const calls = routeApi({})
    const wrapper = mount(AccountPassword, { global })

    await fill(wrapper, 'old secret', 'new secret!', 'different')

    expect(calls).toEqual([])
    expect(wrapper.get('[role="alert"]').text()).toBe('The passwords you entered are not the same.')
  })

  it('shows a generic message for a server error', async () => {
    routeApi({ [submit]: () => {
      throw httpError(500, { detail: 'SQLSTATE' })
    } })
    const wrapper = mount(AccountPassword, { global })

    await fill(wrapper, 'old secret', 'new secret!', 'new secret!')

    expect(wrapper.get('[role="alert"]').text()).toBe('Your password could not be changed. Please try again.')
  })
})
