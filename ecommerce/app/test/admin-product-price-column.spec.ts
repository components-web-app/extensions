import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it } from 'vitest'
import ProductPriceColumn from '../src/runtime/admin/ProductPriceColumn.vue'
import { cwa, resetNuxt } from './stubs/imports'

const product = '/_api/page_data/book_page_datas/p1'

function serve(resources: Record<string, unknown>[]) {
  cwa.fetchResource.mockImplementation(async ({ path }: { path: string }) => {
    const found = resources.find(resource => resource['@id'] === path)
    if (found) {
      cwa.store(path, found)
    }
    return found ? { data: found } : undefined
  })
}

async function column(variants: Record<string, unknown>[]) {
  const data = { '@id': product, 'title': 'The Beekeeping Handbook', 'active': true, 'variants': variants.map(variant => variant['@id']) }
  serve([data, ...variants])
  const wrapper = mount(ProductPriceColumn, { props: { data } })
  await flushPromises()
  return wrapper.text()
}

describe('the products list\'s From column', () => {
  beforeEach(() => resetNuxt())

  it('shows the lowest price of the product\'s active formats', async () => {
    expect(await column([
      { '@id': '/_api/product_variants/v1', 'price': 1299, 'active': true },
      { '@id': '/_api/product_variants/v2', 'price': 999, 'active': true },
      { '@id': '/_api/product_variants/v3', 'price': 499, 'active': false },
    ])).toBe('From £9.99')
  })

  it('shows the price alone when every active format costs the same', async () => {
    expect(await column([
      { '@id': '/_api/product_variants/v1', 'price': 1299, 'active': true },
      { '@id': '/_api/product_variants/v2', 'price': 1299, 'active': true },
    ])).toBe('£12.99')
  })

  it('says it is loading until every price is in', async () => {
    const variant = { '@id': '/_api/product_variants/v1', 'price': 1299, 'active': true }
    const data = { '@id': product, 'variants': [variant['@id']] }
    serve([data, variant])
    const wrapper = mount(ProductPriceColumn, { props: { data } })

    expect(wrapper.text()).toBe('Loading…')
    await flushPromises()
    expect(wrapper.text()).toBe('£12.99')
  })

  it('shows a dash without an active format', async () => {
    expect(await column([{ '@id': '/_api/product_variants/v1', 'price': 1299, 'active': false }])).toBe('—')
  })

  it('shows a dash for a product with no formats', async () => {
    expect(await column([])).toBe('—')
  })
})
