import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import AccountAddresses from '../src/runtime/components/AccountAddresses.vue'
import { cwa, resetNuxt } from './stubs/imports'
import { api, global, httpError, routeApi } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const list = `GET ${api}/_api/customer_addresses`

function address(id: string, address1: string, isDefault = false) {
  return { '@id': `/_api/customer_addresses/${id}`, 'firstName': 'Ada', 'lastName': 'Lovelace', address1, 'address2': null, 'city': 'London', 'postalCode': 'SW1Y 4JH', 'country': 'GB', 'state': null, 'default': isDefault }
}

async function mounted() {
  const wrapper = mount(AccountAddresses, { global, attachTo: document.body })
  await flushPromises()
  return wrapper
}

describe('AccountAddresses', () => {
  beforeEach(() => {
    resetNuxt()
    cwa.signInAs('ada@example.com')
    document.body.innerHTML = ''
  })

  it('says when there are no addresses and offers to add one', async () => {
    routeApi({ [list]: () => ({ member: [] }) })

    const wrapper = await mounted()

    expect(wrapper.text()).toContain('You have no addresses defined')
    expect(wrapper.get('button[data-action="add"]').text()).toBe('Add address')
  })

  it('shows the default address first under its own heading, and the others with Set default', async () => {
    routeApi({ [list]: () => ({ member: [address('a2', '2 Second Street', true), address('a1', '1 First Street')] }) })

    const wrapper = await mounted()

    const cards = wrapper.findAll('.ecommerce-account-addresses__card')
    expect(cards[0]!.text()).toContain('Your default address')
    expect(cards[0]!.text()).toContain('2 Second Street')
    expect(cards[0]!.find('button[data-action="default"]').exists()).toBe(false)
    expect(cards[1]!.text()).toContain('1 First Street')
    expect(cards[1]!.get('button[data-action="default"]').text()).toBe('Set default')
    expect(cards[1]!.get('button[data-action="edit"]').text()).toBe('Edit')
    expect(cards[1]!.get('button[data-action="delete"]').text()).toBe('Delete')
  })

  it('sets another address as the default', async () => {
    const calls = routeApi({
      [list]: [() => ({ member: [address('a2', '2 Second Street', true), address('a1', '1 First Street')] }), () => ({ member: [address('a1', '1 First Street', true), address('a2', '2 Second Street')] })],
      [`POST ${api}/_api/customer_addresses/a1/default`]: () => address('a1', '1 First Street', true),
    })
    const wrapper = await mounted()

    await wrapper.findAll('.ecommerce-account-addresses__card')[1]!.get('button[data-action="default"]').trigger('click')
    await flushPromises()

    expect(calls.map(call => call.key)).toContain(`POST ${api}/_api/customer_addresses/a1/default`)
    expect(wrapper.findAll('.ecommerce-account-addresses__card')[0]!.text()).toContain('1 First Street')
    expect(wrapper.get('[role="status"]').text()).toBe('Address has been set as default.')
  })

  it('deletes an address only once the customer confirms', async () => {
    const calls = routeApi({
      [list]: [() => ({ member: [address('a1', '1 First Street', true)] }), () => ({ member: [] })],
      [`DELETE ${api}/_api/customer_addresses/a1`]: () => undefined,
    })
    const wrapper = await mounted()

    await wrapper.get('button[data-action="delete"]').trigger('click')
    const dialog = document.querySelector('dialog')!
    expect(dialog.textContent).toContain('Confirm your action')
    expect(dialog.textContent).toContain('Are you sure you want to perform this action?')
    expect(calls.some(call => call.key.startsWith('DELETE'))).toBe(false)

    ;(dialog.querySelector('.ecommerce-confirm-dialog__confirm') as HTMLButtonElement).click()
    await flushPromises()

    expect(calls.map(call => call.key)).toContain(`DELETE ${api}/_api/customer_addresses/a1`)
    expect(wrapper.text()).toContain('You have no addresses defined')
  })

  it('adds an address through the billing fields and says so', async () => {
    const calls = routeApi({
      [list]: [() => ({ member: [] }), () => ({ member: [address('a1', '12 St James Square', true)] })],
      [`POST ${api}/_api/customer_addresses`]: () => address('a1', '12 St James Square', true),
    })
    const wrapper = await mounted()

    await wrapper.get('button[data-action="add"]').trigger('click')
    expect(wrapper.get('h2').text()).toBe('Add address')
    await wrapper.get('[name="firstName"]').setValue('Ada')
    await wrapper.get('[name="lastName"]').setValue('Lovelace')
    await wrapper.get('[name="address1"]').setValue('12 St James Square')
    await wrapper.get('[name="city"]').setValue('London')
    await wrapper.get('[name="postalCode"]').setValue('SW1Y 4JH')
    await wrapper.get('[name="country"]').setValue('GB')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls.find(call => call.key === `POST ${api}/_api/customer_addresses`)?.options.body).toEqual({
      firstName: 'Ada', lastName: 'Lovelace', address1: '12 St James Square', address2: null, city: 'London', postalCode: 'SW1Y 4JH', country: 'GB', state: null,
    })
    expect(wrapper.get('[role="status"]').text()).toBe('Address has been successfully added.')
    expect(wrapper.find('form').exists()).toBe(false)
  })

  it('checks the fields before sending and shows the API\'s reasons', async () => {
    const calls = routeApi({
      [list]: () => ({ member: [address('a1', '1 First Street', true)] }),
      [`PATCH ${api}/_api/customer_addresses/a1`]: () => {
        throw httpError(422, { violations: [{ propertyPath: 'city', message: 'This value is too long.' }] })
      },
    })
    const wrapper = await mounted()

    await wrapper.get('button[data-action="edit"]').trigger('click')
    expect(wrapper.get('h2').text()).toBe('Edit my address')
    await wrapper.get('[name="address1"]').setValue('')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(calls.some(call => call.key.startsWith('PATCH'))).toBe(false)
    expect(wrapper.text()).toContain('Enter the first line of your address.')

    await wrapper.get('[name="address1"]').setValue('1 First Street')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(wrapper.text()).toContain('This value is too long.')
  })
})
