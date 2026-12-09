import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import OrderList from '../src/runtime/components/OrderList.vue'
import { cwa, resetNuxt } from './stubs/imports'
import { api, global, httpError, routeApi } from './support'
import { accountOrder, orderId } from './account-fixtures'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const listOrders = `GET ${api}/_api/orders?mine=true&page=1`
const unpaid = accountOrder({ '@id': '/_api/orders/o2', 'number': '000004932', 'state': 'awaiting_payment', 'total': 1299, 'createdAt': '2026-11-19T12:00:00+00:00', 'billingAddress': { ...accountOrder().billingAddress, firstName: 'Charles', lastName: 'Babbage' } })

function cells(row: ReturnType<ReturnType<typeof mount>['get']>) {
  return row.findAll('td').map(cell => cell.text())
}

describe('OrderList', () => {
  beforeEach(() => {
    resetNuxt()
    cwa.signInAs('reader@example.com')
  })

  it('lists the customer\'s orders in a table with their number, date, name, total and state', async () => {
    routeApi({ [listOrders]: () => ({ member: [accountOrder(), unpaid] }) })

    const wrapper = mount(OrderList, { global })
    await flushPromises()

    expect(wrapper.findAll('thead th').map(cell => cell.text())).toEqual(['Number', 'Date', 'Name', 'Total', 'State', 'Actions'])
    const rows = wrapper.findAll('tbody tr')
    expect(rows).toHaveLength(2)
    expect(cells(rows[0]!).slice(0, 5)).toEqual(['#SHOP-000042', '20/11/2026', 'Ada Lovelace', '£30.98', 'Paid'])
    expect(cells(rows[1]!).slice(0, 5)).toEqual(['#000004932', '19/11/2026', 'Charles Babbage', '£12.99', 'Awaiting payment'])
    expect(rows[0]!.get('.ecommerce-order-state').attributes('data-state')).toBe('paid')
    expect(rows[1]!.get('.ecommerce-order-state').attributes('data-state')).toBe('awaiting_payment')
  })

  it('offers Show on every order and Pay on unpaid ones only', async () => {
    routeApi({ [listOrders]: () => ({ member: [accountOrder(), unpaid] }) })

    const wrapper = mount(OrderList, { global })
    await flushPromises()

    const rows = wrapper.findAll('tbody tr')
    expect(rows[0]!.findAll('td:last-child a').map(link => [link.text(), link.attributes('href')])).toEqual([['Show', `/account/orders/${orderId}`]])
    expect(rows[1]!.findAll('td:last-child a').map(link => [link.text(), link.attributes('href')])).toEqual([['Show', '/account/orders/o2'], ['Pay', '/checkout?order=o2']])
  })

  it('numbers the pages from the collection\'s view and loads the one asked for', async () => {
    const calls = routeApi({ [`GET ${api}/_api/orders?mine=true&page=2`]: () => ({
      member: [unpaid],
      view: { '@id': '/_api/orders?mine=true&page=2', 'first': '/_api/orders?mine=true&page=1', 'last': '/_api/orders?mine=true&page=3', 'previous': '/_api/orders?mine=true&page=1', 'next': '/_api/orders?mine=true&page=3' },
    }) })

    const wrapper = mount(OrderList, { props: { page: 2 }, global })
    await flushPromises()

    expect(calls.map(call => call.key)).toEqual([`GET ${api}/_api/orders?mine=true&page=2`])
    const pages = wrapper.get('nav[aria-label="Pages"]')
    expect(pages.findAll('a').map(link => [link.text(), link.attributes('href'), link.attributes('aria-current') ?? null])).toEqual([
      ['Previous', '/account/orders?page=1', null],
      ['1', '/account/orders?page=1', null],
      ['2', '/account/orders?page=2', 'page'],
      ['3', '/account/orders?page=3', null],
      ['Next', '/account/orders?page=3', null],
    ])
  })

  it('shows no page numbers when the orders fit on one page', async () => {
    routeApi({ [listOrders]: () => ({ member: [accountOrder()], view: { '@id': '/_api/orders?mine=true&page=1' } }) })

    const wrapper = mount(OrderList, { global })
    await flushPromises()

    expect(wrapper.find('nav[aria-label="Pages"]').exists()).toBe(false)
  })

  it('says when the customer has no orders', async () => {
    routeApi({ [listOrders]: () => ({ member: [] }) })

    const wrapper = mount(OrderList, { global })
    await flushPromises()

    expect(wrapper.text()).toContain('There are no results to display')
    expect(wrapper.find('table').exists()).toBe(false)
  })

  it.each([['ROLE_ADMIN'], ['ROLE_SUPER_ADMIN']])('lists an %s\'s own orders like any customer\'s', async (role) => {
    cwa.signInAs('admin@example.com', [role])
    const calls = routeApi({ [listOrders]: () => ({ member: [accountOrder()] }) })

    const wrapper = mount(OrderList, { global })
    await flushPromises()

    expect(calls.map(call => call.key)).toEqual([listOrders])
    expect(wrapper.findAll('tbody tr')).toHaveLength(1)
  })

  it('shows a generic message when the orders cannot be loaded', async () => {
    routeApi({ [listOrders]: () => {
      throw httpError(500, { detail: 'SQLSTATE[08006]' })
    } })

    const wrapper = mount(OrderList, { global })
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toBe('Your orders could not be loaded. Please try again.')
  })
})
