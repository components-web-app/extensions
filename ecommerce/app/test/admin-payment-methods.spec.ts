import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import PaymentMethods from '../src/runtime/admin/payment-methods.vue'
import PaymentMethod from '../src/runtime/admin/payment-method.vue'
import { cwa, resetNuxt, route } from './stubs/imports'
import { adminItem, adminStubs, confirm, CwaAdminList, listRows, listRoute, showItem } from './stubs/cwa-admin'
import { api, httpError, routeApi } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const global = { stubs: adminStubs }
const methodIri = '/_api/payment_methods/m1'

const acme = {
  '@id': '/_api/payment_gateways/acme',
  'name': 'acme',
  'label': 'Acme',
  'kinds': ['card', 'paypal'],
  'configFields': [
    { name: 'vendorName', label: 'Vendor name', type: 'string', required: true, secret: false, public: false, kinds: [] },
    { name: 'integrationKey', label: 'Integration key', type: 'string', required: true, secret: true, public: false, kinds: [] },
    { name: 'sandbox', label: 'Sandbox', type: 'bool', required: false, secret: false, public: true, kinds: [] },
    { name: 'paypalCallback', label: 'PayPal callback', type: 'string', required: false, secret: false, public: false, kinds: ['paypal'] },
  ],
}
const offline = { '@id': '/_api/payment_gateways/offline', 'name': 'offline', 'label': 'Offline', 'kinds': ['offline'], 'configFields': [] }

function method(extra: Record<string, unknown> = {}) {
  return {
    '@id': methodIri,
    '@type': 'PaymentMethod',
    'code': 'card',
    'name': 'Card',
    'description': null,
    'instructions': null,
    'position': 0,
    'enabled': true,
    'gatewayFactory': 'acme',
    'kind': 'card',
    'gatewayConfig': { vendorName: 'myshop', integrationKey: { set: true }, sandbox: true },
    ...extra,
  }
}

function fields(wrapper: ReturnType<typeof mount>) {
  return wrapper.findAll('[data-field]').map(node => node.attributes('data-field'))
}

function button(wrapper: ReturnType<typeof mount>, label: string) {
  return wrapper.findAll('button').find(node => node.text() === label)
}

describe('the payment methods admin list', () => {
  beforeEach(() => resetNuxt())

  it('lists /payment_methods in their checkout order, sorted by name or position from their headings, with create and search', () => {
    const wrapper = mount(PaymentMethods, { global })

    const list = wrapper.findComponent(CwaAdminList)
    expect(list.props()).toMatchObject({ title: 'Payment methods', fetchUrl: '/payment_methods', noun: 'payment methods', createNoun: 'payment method' })
    expect(list.props('defaultOrder')).toEqual({ position: 'asc' })
    expect((list.props('columns') as { label: string, sort?: string }[]).map(column => [column.label, column.sort])).toEqual([['Payment method', 'name'], ['Kind', undefined], ['Gateway', undefined], ['Position', 'position'], ['Status', undefined]])
  })

  it('shows each method\'s name, code, kind, gateway, position and whether it is enabled, and opens it in the payment methods screen', () => {
    listRoute.value = { segment: 'ecommerce', page: 'payment-methods' }
    listRows.value = [method(), method({ '@id': '/_api/payment_methods/m2', 'code': 'bank', 'name': 'Bank transfer', 'kind': 'offline', 'gatewayFactory': 'offline', 'position': 2, 'enabled': false })]
    const wrapper = mount(PaymentMethods, { global })

    const rows = wrapper.findAll('[data-stub="row"]')
    expect(rows.map(row => [row.find('strong').text(), row.find('small').text()])).toEqual([['Card', 'card'], ['Bank transfer', 'bank']])
    expect(rows.map(row => row.findAll('[data-stub="cell"]').map(cell => cell.text()))).toEqual([
      ['Card', 'acme', '0', 'Enabled'],
      ['Offline', 'offline', '2', 'Disabled'],
    ])
    expect(rows[1]!.attributes('data-dim')).toBe('true')
    expect(wrapper.findComponent({ name: 'CwaAdminListRow' }).props('to')).toEqual({ name: '_cwa-ecommerce-payment-methods-iri', params: { iri: methodIri } })
  })
})

describe('the payment method dialog', () => {
  beforeEach(() => {
    resetNuxt()
    route.params = { iri: methodIri }
    cwa.fetch.mockImplementation(({ path }: { path: string }) => ({ response: Promise.resolve({ _data: path === '/payment_gateways' ? { member: [acme, offline] } : {} }) }))
  })

  it('edits a method from /payment_methods, with its gateway\'s settings for its kind under gatewayConfig', async () => {
    showItem(method())
    const wrapper = mount(PaymentMethod, { global })
    await flushPromises()

    expect(adminItem.ops).toMatchObject({ createEndpoint: '/payment_methods', resourceType: 'PaymentMethod' })
    expect(wrapper.get('h2').text()).toBe('Card')
    expect(fields(wrapper)).toEqual(expect.arrayContaining(['name', 'description', 'instructions', 'position', 'enabled']))
    expect(fields(wrapper)).not.toContain('code')
    expect(fields(wrapper)).not.toContain('gatewayFactory')
    const settings = wrapper.get('[data-stub="descriptor-fields"]')
    expect(settings.findAll('[data-field]').map(node => [node.attributes('data-field'), node.attributes('data-kind')])).toEqual([
      ['gatewayConfig.vendorName', 'string'],
      ['gatewayConfig.integrationKey', 'secret'],
      ['gatewayConfig.sandbox', 'bool'],
    ])
    expect(wrapper.get('[data-tab="details"]').text()).toContain('Acme')

    await wrapper.get('[data-dialog-save]').trigger('click')
    expect(adminItem.saveResource).toHaveBeenCalled()
  })

  it('shows the gateway\'s settings for the method\'s own kind', async () => {
    showItem(method({ kind: 'paypal' }))
    const wrapper = mount(PaymentMethod, { global })
    await flushPromises()

    expect(fields(wrapper)).toContain('gatewayConfig.paypalCallback')
  })

  it('creates a method with its code, gateway and kind, the kinds from the chosen gateway', async () => {
    showItem({ '@type': 'PaymentMethod', 'code': '', 'name': '', 'position': 0, 'enabled': true, 'gatewayFactory': '', 'kind': null, 'gatewayConfig': {} }, true)
    route.params = { iri: 'add' }
    const wrapper = mount(PaymentMethod, { global })
    await flushPromises()

    expect(wrapper.get('h2').text()).toBe('New payment method')
    expect(fields(wrapper)).toEqual(expect.arrayContaining(['code', 'gatewayFactory', 'kind']))
    const select = (field: string) => wrapper.findAllComponents({ name: 'CwaUiSelect' }).find(node => node.props('field') === field)!
    expect(select('gatewayFactory').props('options')).toEqual([{ label: 'Acme', value: 'acme' }, { label: 'Offline', value: 'offline' }])
    expect(select('kind').props('options')).toEqual([])

    adminItem.localResourceData.value!.gatewayFactory = 'acme'
    await flushPromises()
    expect(select('kind').props('options')).toEqual([{ label: 'Card', value: 'card' }, { label: 'PayPal', value: 'paypal' }])
    expect(wrapper.find('[data-tab="info"]').exists()).toBe(false)
    expect(button(wrapper, 'Test connection')).toBeUndefined()
  })

  it('tests the saved connection and shows the gateway\'s answer', async () => {
    const calls = routeApi({ [`POST ${api}${methodIri}/test-connection`]: [() => ({ ok: true, message: 'Connected to Acme.' }), () => ({ ok: false, message: 'The integration key was refused.' })] })
    showItem(method())
    const wrapper = mount(PaymentMethod, { global })
    await flushPromises()

    await button(wrapper, 'Test connection')!.trigger('click')
    await flushPromises()
    expect(calls[0]!.options.body).toEqual({})
    const alert = () => wrapper.get('[data-testid="connection-result"]')
    expect([alert().attributes('data-tone'), alert().text()]).toEqual(['success', 'Connected to Acme.'])

    await button(wrapper, 'Test connection')!.trigger('click')
    await flushPromises()
    expect([alert().attributes('data-tone'), alert().text()]).toEqual(['danger', 'The integration key was refused.'])
  })

  it('says when the gateway has no connection to test, or the test fails', async () => {
    routeApi({ [`POST ${api}${methodIri}/test-connection`]: [() => { throw httpError(409, { detail: 'This payment method\'s gateway has no connection to test.' }) }, () => { throw httpError(500) }] })
    showItem(method())
    const wrapper = mount(PaymentMethod, { global })
    await flushPromises()

    await button(wrapper, 'Test connection')!.trigger('click')
    await flushPromises()
    expect(wrapper.get('[data-testid="connection-result"]').text()).toBe('This payment method\'s gateway has no connection to test.')

    await button(wrapper, 'Test connection')!.trigger('click')
    await flushPromises()
    expect(wrapper.get('[data-testid="connection-result"]').text()).toBe('The connection couldn\'t be tested.')
  })

  it('asks for unsaved changes to be saved before testing the connection', async () => {
    showItem(method())
    adminItem.form.unsavedFields = ['gatewayConfig.vendorName']
    const wrapper = mount(PaymentMethod, { global })
    await flushPromises()

    const test = wrapper.findAllComponents({ name: 'CwaUiButton' }).find(node => node.props('label') === 'Test connection')!
    expect(test.props()).toMatchObject({ disabled: true, disabledReason: 'Save your changes first: the test uses the saved settings.' })
  })

  it('deletes a method after a confirm naming it', async () => {
    showItem(method())
    const wrapper = mount(PaymentMethod, { global })
    await flushPromises()

    await button(wrapper, 'Delete payment method')!.trigger('click')
    await flushPromises()

    expect(confirm).toHaveBeenCalledWith(expect.objectContaining({ title: 'Delete “Card”?', go: 'Delete payment method', tone: 'danger' }))
    expect(adminItem.deleteResource).toHaveBeenCalledWith(undefined, undefined, true)
  })
})
