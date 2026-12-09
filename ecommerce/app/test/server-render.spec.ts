/// <reference types="vite/client" />
import { createSSRApp, defineComponent, h } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { $fetch } from 'ofetch'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { resetNuxt } from './stubs/imports'
import { NuxtLink } from './support'
import Chart from '../src/runtime/components/Chart.vue'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const ClientOnly = defineComponent({
  setup(_, { slots }) {
    return () => slots.fallback?.() ?? h('span')
  },
})

const pageModules = import.meta.glob<{ default: object }>('../src/runtime/pages/*.vue')
const pages = Object.keys(pageModules)
const cwaComponentModules = import.meta.glob<{ default: object }>('../src/runtime/cwa/components/*/*.vue')
const cwaComponents = Object.keys(cwaComponentModules)
const plugins = Object.keys(import.meta.glob('../src/runtime/plugins/*'))

describe('server render', () => {
  beforeEach(() => {
    resetNuxt()
    vi.mocked($fetch).mockReset()
    vi.mocked($fetch).mockResolvedValue({ '@id': '/_api/orders/o1', number: 'SHOP-CUSTOMER-SECRET', member: [] } as never)
  })

  it.each(pages)('renders %s the same for every visitor, with no customer data fetched on the server', async (file) => {
    const page = (await pageModules[file]!()).default
    const app = createSSRApp(page)
    app.component('NuxtLink', NuxtLink)
    app.component('ClientOnly', ClientOnly)

    const html = await renderToString(app)

    expect(vi.mocked($fetch)).not.toHaveBeenCalled()
    expect(html).not.toContain('SHOP-CUSTOMER-SECRET')
  })

  it.each(cwaComponents)('renders the CWA component %s the same for every visitor, with no customer data fetched on the server', async (file) => {
    expect(cwaComponents).toHaveLength(3)
    const component = (await cwaComponentModules[file]!()).default
    const app = createSSRApp(component, { iri: '/_api/component/ecommerce_accounts/a1' })
    app.component('NuxtLink', NuxtLink)
    app.component('ClientOnly', ClientOnly)

    const html = await renderToString(app)

    expect(vi.mocked($fetch)).not.toHaveBeenCalled()
    expect(html).not.toContain('SHOP-CUSTOMER-SECRET')
  })

  it('renders a chart on the server without loading its chart library', async () => {
    const app = createSSRApp(Chart, { type: 'line', label: 'Net revenue', data: [{ label: '1 Jun', netRevenue: 1299 }], series: [{ key: 'netRevenue', label: 'Net revenue' }] })
    app.component('ClientOnly', ClientOnly)

    const html = await renderToString(app)

    expect(html).toContain('data-chart="Net revenue"')
    expect(html).not.toContain('<svg')
  })

  it('runs its plugins only in the browser', () => {
    expect(plugins).not.toHaveLength(0)
    expect(plugins.filter(file => !/\.client\.[jt]s$/.test(file))).toEqual([])
  })
})
