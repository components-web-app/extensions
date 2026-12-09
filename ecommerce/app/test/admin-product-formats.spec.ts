import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { WritableComputedRef } from 'vue'
import ProductFormats from '../src/runtime/admin/ProductFormats.vue'
import { cwa, resetNuxt, runtimeConfig } from './stubs/imports'
import { adminItem, adminStubs, confirm, resetAdmin, showNested } from './stubs/cwa-admin'
import { api, httpError, routeApi } from './support'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))

const global = { stubs: adminStubs }
const productIri = '/_api/page_data/book_page_datas/p1'
const bundleProductIri = '/_api/page_data/book_page_datas/p2'

const variants = [
  { '@id': '/_api/product_variants/v1', '@type': 'ProductVariant', 'product': productIri, 'sku': 'BEE-PDF', 'format': 'PDF', 'price': 1299, 'active': true, 'filePath': 'ebooks/bee.pdf', 'components': [] },
  { '@id': '/_api/product_variants/v2', '@type': 'ProductVariant', 'product': productIri, 'sku': 'BEE-EPUB', 'format': 'EPUB', 'price': 1099, 'active': false, 'filePath': null, 'components': [] },
  { '@id': '/_api/product_variants/v3', '@type': 'ProductVariant', 'product': bundleProductIri, 'sku': 'BUNDLE', 'format': 'PDF bundle', 'price': 4699, 'active': true, 'filePath': null, 'components': ['/_api/product_variants/v1', '/_api/product_variants/v2'] },
]

type Field = { field: string, model: WritableComputedRef<unknown> }

function texts(wrapper: { findAll: (selector: string) => { text: () => string }[] }, selector: string) {
  return wrapper.findAll(selector).map(node => node.text())
}

function button(wrapper: ReturnType<typeof mount>, label: string) {
  return wrapper.findAll('button').filter(node => node.text() === label)
}

function fields(wrapper: ReturnType<typeof mount>) {
  return wrapper.findAll('[data-field]').map(node => node.attributes('data-field'))
}

function onSale(wrapper: ReturnType<typeof mount>) {
  return wrapper.findAllComponents({ name: 'CwaUiToggle' }).find(toggle => toggle.props('label') === 'On sale')!
}

async function mountFormats(product = productIri, active = true) {
  cwa.fetch.mockImplementation(({ path }: { path: string }) => ({
    response: Promise.resolve({ _data: path === '/product_variants' ? { member: variants } : path === product ? { '@id': product, active } : {} }),
  }))
  const wrapper = mount(ProductFormats, { global, props: { iri: product, data: { '@id': product, active } } })
  await flushPromises()
  return wrapper
}

describe('the product formats editor', () => {
  beforeEach(() => {
    resetNuxt()
    resetAdmin()
  })

  it('lists only this product\'s formats with their format, SKU, file and price, dimming those not on sale', async () => {
    const wrapper = await mountFormats()

    const list = wrapper.get('[data-item-list="Formats"]')
    expect(list.findAll('li').map(item => [
      item.get('[data-open]').text(),
      item.find('[data-sub]').text(),
      item.find('[data-end]').text(),
      item.find('[data-badge]').exists() ? item.get('[data-badge]').text() : null,
      item.attributes('data-dim') !== undefined,
      texts(item, 'button:not([data-open])'),
    ])).toEqual([
      ['PDF', 'BEE-PDF · ebooks/bee.pdf', '£12.99', null, false, ['Delete']],
      ['EPUB', 'BEE-EPUB', '£10.99', 'Not on sale', true, ['Delete']],
    ])
  })

  it('says when the formats can\'t be loaded, and loads them again on retry', async () => {
    cwa.fetch.mockImplementation(({ path }: { path: string }) => ({
      response: path === '/product_variants' ? Promise.reject(new Error('down')) : Promise.resolve({ _data: { '@id': productIri, active: true } }),
    }))
    const wrapper = mount(ProductFormats, { global, props: { iri: productIri, data: { '@id': productIri, active: true } } })
    await flushPromises()

    const list = wrapper.getComponent({ name: 'CwaUiItemList' })
    expect(list.props('failed')).toBe('The formats couldn\'t be loaded.')
    cwa.fetch.mockImplementation(({ path }: { path: string }) => ({
      response: Promise.resolve({ _data: path === '/product_variants' ? { member: variants } : { '@id': productIri, active: true } }),
    }))
    list.vm.$emit('retry')
    await flushPromises()
    expect(list.props('failed')).toBeUndefined()
    expect(list.props('items')).toHaveLength(2)
  })

  it('shows the price with the shop\'s currency sign', async () => {
    const ecommerce = runtimeConfig.public.ecommerce as Record<string, unknown>
    ecommerce.currency = 'EUR'
    try {
      const wrapper = await mountFormats()
      await wrapper.get('[data-item="/_api/product_variants/v1"] [data-open]').trigger('click')
      await flushPromises()
      showNested(adminItem, variants[0]!)
      await flushPromises()

      const price = wrapper.findAllComponents({ name: 'CwaUiInput' }).find(input => input.props('label') === 'Price')!
      expect([price.props('prefix'), price.props('info')]).toEqual(['€', undefined])
    }
    finally {
      ecommerce.currency = 'GBP'
    }
  })

  it('puts the product on and off sale as soon as the switch is toggled', async () => {
    const calls = routeApi({ [`PATCH ${api}${productIri}`]: [() => ({ active: false }), () => ({ active: true })] })
    const wrapper = await mountFormats()
    expect(onSale(wrapper).props('modelValue')).toBe(true)

    onSale(wrapper).vm.$emit('update:modelValue', false)
    await flushPromises()
    expect(calls.map(call => [call.key, call.options.body])).toEqual([[`PATCH ${api}${productIri}`, { active: false }]])
    expect(calls[0]!.options.headers?.['content-type']).toBe('application/merge-patch+json')
    expect(onSale(wrapper).props('modelValue')).toBe(false)
    expect(wrapper.emitted('saved')).toHaveLength(1)
  })

  it('puts the switch back and says so when the product can\'t be saved', async () => {
    routeApi({ [`PATCH ${api}${productIri}`]: () => { throw httpError(500) } })
    const wrapper = await mountFormats()

    onSale(wrapper).vm.$emit('update:modelValue', false)
    await flushPromises()

    expect(onSale(wrapper).props('modelValue')).toBe(true)
    expect(wrapper.get('[data-stub="alert"]').text()).toContain('The change couldn\'t be saved.')
    expect(wrapper.emitted('saved')).toBeUndefined()
  })

  it('edits a format in its own dialog, its price in major units saved in minor units, and reloads the list after', async () => {
    const wrapper = await mountFormats()

    await wrapper.get('[data-open]').trigger('click')
    await flushPromises()
    const variant = adminItem
    expect(variant.ops).toMatchObject({ createEndpoint: '/product_variants', resourceType: 'ProductVariant', openCreated: false })
    expect(variant.ops!.endpoint!.value).toBe('/_api/product_variants/v1')
    showNested(variant, variants[0]!)
    await flushPromises()

    const dialogs = wrapper.findAll('[data-stub="dialog"]')
    expect(dialogs).toHaveLength(1)
    expect(dialogs[0]!.get('h2').text()).toBe('BEE-PDF')
    expect(fields(wrapper)).toEqual(expect.arrayContaining(['sku', 'format', 'price', 'active', 'filePath']))
    const price = wrapper.findAllComponents({ name: 'CwaUiInput' }).find(input => input.props('label') === 'Price')!.props('model') as Field
    expect(price.model.value).toBe('12.99')
    price.model.value = '14.99'
    expect(variant.localResourceData.value?.price).toBe(1499)
    expect(variant.ops!.validate!({ ...variants[0], price: Number.NaN })).toEqual({ price: 'Enter a price, such as 10.00.' })

    wrapper.findComponent({ name: 'CwaUiDialog' }).vm.$emit('save')
    await flushPromises()
    expect(variant.saveResource).toHaveBeenCalledWith(false)
    expect(wrapper.emitted('saved')).toHaveLength(1)

    const loads = cwa.fetch.mock.calls.length
    variant.ops!.emit('reload')
    await flushPromises()
    expect(cwa.fetch.mock.calls.length).toBeGreaterThan(loads)
    expect(wrapper.emitted('saved')).toHaveLength(2)
    variant.ops!.emit('close')
    await flushPromises()
    expect(wrapper.findAll('[data-stub="dialog"]')).toHaveLength(0)
  })

  it('adds a format to the product in its own dialog', async () => {
    const wrapper = await mountFormats()

    await button(wrapper, 'Add format')[0]!.trigger('click')
    await flushPromises()

    const variant = adminItem
    expect(variant.ops!.endpoint!.value).toBe('add')
    expect(variant.ops!.defaultResource).toEqual({ product: productIri, sku: '', format: '', price: 0, active: true, filePath: null })
  })

  it('deletes a format once confirmed', async () => {
    const calls = routeApi({ [`DELETE ${api}/_api/product_variants/v2`]: () => undefined })
    const wrapper = await mountFormats()

    await button(wrapper, 'Delete')[1]!.trigger('click')
    await flushPromises()

    expect(confirm).toHaveBeenCalledWith(expect.objectContaining({ title: 'Delete “BEE-EPUB”?' }))
    expect(calls.map(call => call.key)).toEqual([`DELETE ${api}/_api/product_variants/v2`])
    expect(wrapper.emitted('saved')).toHaveLength(1)
  })

  it('keeps a format that wasn\'t confirmed for deletion', async () => {
    confirm.mockResolvedValue(false)
    const calls = routeApi({})
    const wrapper = await mountFormats()

    await button(wrapper, 'Delete')[0]!.trigger('click')
    await flushPromises()

    expect(calls).toEqual([])
  })

  it('shows a bundle format\'s components read-only, by SKU', async () => {
    const wrapper = await mountFormats(bundleProductIri)

    await wrapper.get('[data-open]').trigger('click')
    await flushPromises()
    showNested(adminItem, variants[2]!)
    await flushPromises()

    expect(wrapper.get('[data-stub="dialog"] [data-section="Bundle"]').text()).toMatch(/BEE-PDF.*BEE-EPUB/)
    expect(fields(wrapper)).not.toContain('components')
  })
})
