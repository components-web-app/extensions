import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
import { defineComponent, h } from 'vue'
import AccountShell from '../src/runtime/components/AccountShell.vue'
import { resetNuxt, runtimeConfig } from './stubs/imports'
import { global } from './support'

const ecommerce = runtimeConfig.public.ecommerce as Record<string, unknown>

function crumbs(wrapper: ReturnType<typeof mount>) {
  return wrapper.findAll('nav[aria-label="Breadcrumb"] li').map(item => [item.text(), item.find('a').exists() ? item.get('a').attributes('href') : null])
}

describe('AccountShell', () => {
  beforeEach(() => {
    resetNuxt()
    delete ecommerce.accountMenu
    delete ecommerce.accountHeadings
    delete ecommerce.accountHomeLabel
  })

  it('shows the breadcrumb, the menu with the current section, and the page\'s heading around the page', () => {
    const wrapper = mount(AccountShell, { props: { page: 'orders' }, slots: { default: () => h('p', { class: 'content' }, 'The orders') }, global })

    expect(crumbs(wrapper)).toEqual([['Home', '/'], ['My account', '/account'], ['Order history', null]])
    expect(wrapper.get('nav[aria-label="Breadcrumb"] li:last-child').attributes('aria-current')).toBe('page')
    const links = wrapper.findAll('nav[aria-label="Your account"] a')
    expect(links.map(link => [link.text(), link.attributes('href'), link.attributes('aria-current') ?? null])).toEqual([
      ['Dashboard', '/account', null],
      ['Personal information', '/account/profile', null],
      ['Address book', '/account/addresses', null],
      ['Order history', '/account/orders', 'page'],
    ])
    expect(wrapper.get('h1').text()).toBe('Order history')
    expect(wrapper.get('.content').text()).toBe('The orders')
  })

  it('ends the breadcrumb at My account on the dashboard', () => {
    const wrapper = mount(AccountShell, { props: { page: 'dashboard' }, global })

    expect(crumbs(wrapper)).toEqual([['Home', '/'], ['My account', null]])
    expect(wrapper.get('nav[aria-label="Your account"] a[aria-current="page"]').text()).toBe('Dashboard')
  })

  it('takes the site\'s menu, headings and breadcrumb label from the config', () => {
    ecommerce.accountMenu = [
      { section: 'orders', label: 'Orders', path: '/account/orders' },
      { section: 'dashboard', label: 'My account', path: '/account' },
    ]
    ecommerce.accountHeadings = { orders: { title: 'Order history', subtitle: 'Browse your orders from the past' } }
    ecommerce.accountHomeLabel = 'Products'

    const wrapper = mount(AccountShell, { props: { page: 'orders' }, global })

    expect(wrapper.findAll('nav[aria-label="Your account"] a').map(link => link.text())).toEqual(['Orders', 'My account'])
    expect(crumbs(wrapper)).toEqual([['Products', '/'], ['My account', '/account'], ['Orders', null]])
    expect(wrapper.get('h1').text()).toContain('Order history')
    expect(wrapper.get('h1 .ecommerce-account__subtitle').text()).toBe('Browse your orders from the past')
  })

  it('lets a page add to the breadcrumb and set its own heading', () => {
    const wrapper = mount(AccountShell, {
      props: { page: 'order', crumbs: [{ label: 'Order #000004932' }], title: 'Order #000004932' },
      global,
    })

    expect(crumbs(wrapper)).toEqual([['Home', '/'], ['My account', '/account'], ['Order history', '/account/orders'], ['Order #000004932', null]])
    expect(wrapper.get('nav[aria-label="Your account"] a[aria-current="page"]').text()).toBe('Order history')
    expect(wrapper.get('h1').text()).toBe('Order #000004932')
  })

  it('lets the site restyle the breadcrumb, the heading and the menu icons', () => {
    const wrapper = mount(AccountShell, {
      props: { page: 'orders' },
      slots: {
        'breadcrumb': (props: { crumbs: { label: string }[] }) => h('p', { class: 'site-breadcrumb' }, props.crumbs.map(crumb => crumb.label).join(' > ')),
        'heading': (props: { title: string, subtitle?: string }) => h('h1', { class: 'site-heading' }, `${props.title}!`),
        'menu-icon': (props: { section: string, active: boolean }) => h('i', { class: `icon-${props.section}${props.active ? ' active' : ''}` }),
      },
      global,
    })

    expect(wrapper.get('.site-breadcrumb').text()).toBe('Home > My account > Order history')
    expect(wrapper.get('.site-heading').text()).toBe('Order history!')
    expect(wrapper.findAll('nav[aria-label="Your account"] i').map(icon => icon.classes().join(' '))).toEqual(['icon-dashboard', 'icon-profile', 'icon-addresses', 'icon-orders active'])
  })

  it('takes components as slots, as the site configures them', () => {
    const Icon = defineComponent({ props: { section: { type: String, required: true } }, setup: props => () => h('b', props.section) })

    const wrapper = mount(AccountShell, { props: { page: 'dashboard', components: { 'menu-icon': Icon } }, global })

    expect(wrapper.findAll('nav[aria-label="Your account"] b').map(icon => icon.text())).toEqual(['dashboard', 'profile', 'addresses', 'orders'])
  })
})
