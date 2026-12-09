import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import AccountAddresses from '../src/runtime/components/AccountAddresses.vue'
import CheckoutBilling from '../src/runtime/components/CheckoutBilling.vue'
import { emptyBillingAddress } from '../src/runtime/checkout/billing'
import { resetNuxt, useRuntimeConfig } from './stubs/imports'
import { api, global, routeApi } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const { ecommerce } = useRuntimeConfig().public as unknown as { ecommerce: Record<string, unknown> }

function countries(wrapper: ReturnType<typeof mount>) {
  return wrapper.get('select[name="country"]').findAll('option')
}

describe('common countries', () => {
  beforeEach(() => {
    resetNuxt()
    ecommerce.commonCountries = ['GB', 'US', 'IE']
  })

  afterEach(() => {
    delete ecommerce.commonCountries
  })

  it('come first in the site\'s order, then a divider and every country A to Z', () => {
    const wrapper = mount(CheckoutBilling, { props: { modelValue: emptyBillingAddress() }, global })

    const options = countries(wrapper)
    expect(options.slice(0, 4).map(option => option.text())).toEqual(['Choose…', 'United Kingdom', 'United States', 'Ireland'])
    expect(options[4]!.attributes('disabled')).toBeDefined()
    expect(options[5]!.text()).toBe('Afghanistan')
    expect(options.slice(5).map(option => option.text())).toContain('United Kingdom')
  })

  it('are left out, with no divider, when the site names none', () => {
    delete ecommerce.commonCountries
    const wrapper = mount(CheckoutBilling, { props: { modelValue: emptyBillingAddress() }, global })

    expect(countries(wrapper).slice(0, 2).map(option => option.text())).toEqual(['Choose…', 'Afghanistan'])
    expect(countries(wrapper).some(option => option.attributes('disabled') !== undefined)).toBe(false)
  })

  it('start a new address on the first one, and leave a saved address its own country', async () => {
    routeApi({ [`GET ${api}/_api/customer_addresses`]: () => ({ member: [{ '@id': '/_api/customer_addresses/a1', 'firstName': 'Ada', 'lastName': 'L', 'address1': '1 Rue', 'address2': null, 'city': 'Paris', 'postalCode': '75001', 'country': 'FR', 'state': null, 'default': true }] }) })
    const wrapper = mount(AccountAddresses, { global })
    await flushPromises()

    await wrapper.get('button[data-action="add"]').trigger('click')
    expect((wrapper.get('select[name="country"]').element as HTMLSelectElement).value).toBe('GB')

    const editing = mount(AccountAddresses, { global })
    await flushPromises()
    await editing.get('button[data-action="edit"]').trigger('click')
    expect((editing.get('select[name="country"]').element as HTMLSelectElement).value).toBe('FR')
  })
})
