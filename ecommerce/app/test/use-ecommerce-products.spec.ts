import { effectScope, nextTick, ref } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useEcommerceProducts } from '../src/runtime/composables/useEcommerceProducts'
import { cwa, resetNuxt } from './stubs/imports'

const product = '/_api/products/p1'
const pdf = { '@id': '/_api/product_variants/v1', format: 'PDF', price: 1299 }
const epub = { '@id': '/_api/product_variants/v2', format: 'EPUB', price: 1099, active: true }
const retired = { '@id': '/_api/product_variants/v3', format: 'Audio', price: 999, active: false }

function serve(resources: Record<string, unknown>[]) {
  cwa.fetchResource.mockImplementation(async ({ path }: { path: string }) => {
    const found = resources.find(resource => resource['@id'] === path)
    if (found) {
      cwa.store(path, found)
    }
    return found ? { data: found } : undefined
  })
}

function fetched() {
  return cwa.fetchResource.mock.calls.map(([event]) => event.path)
}

describe('useEcommerceProducts', () => {
  beforeEach(() => resetNuxt())

  it('fetches the products, then their variants, by IRI, for the caller to await', async () => {
    serve([{ '@id': product, variants: [pdf['@id'], epub['@id'], retired['@id']] }, pdf, epub, retired])

    const products = useEcommerceProducts(() => [product, null, undefined, product])
    await products.loaded

    expect(fetched()).toEqual([product, pdf['@id'], epub['@id'], retired['@id']])
    expect(products.resolve(product)?.['@id']).toBe(product)
    expect(products.activeVariants(product)).toEqual([pdf, epub])
    expect(products.activeVariants(null)).toEqual([])
  })

  it('skips resources already in the store', async () => {
    serve([pdf, epub])
    cwa.store(product, { '@id': product, variants: [pdf['@id'], epub['@id']] })
    cwa.store(pdf['@id'], pdf)

    await useEcommerceProducts(() => [product]).loaded

    expect(fetched()).toEqual([epub['@id']])
  })

  it('resolves undefined for a product the API does not have', async () => {
    serve([])

    const products = useEcommerceProducts(() => [product])
    await expect(products.loaded).resolves.toBeUndefined()

    expect(products.resolve(product)).toBeUndefined()
    expect(products.activeVariants(product)).toEqual([])
  })

  it('still resolves when a fetch fails', async () => {
    cwa.fetchResource.mockRejectedValue(new Error('HTTP 500'))

    const products = useEcommerceProducts(() => [product])

    await expect(products.loaded).resolves.toBeUndefined()
    expect(products.activeVariants(product)).toEqual([])
  })

  it('fetches products added to the references later', async () => {
    serve([{ '@id': product, variants: [pdf['@id']] }, pdf])
    const references = ref<string[]>([])
    const scope = effectScope()

    const products = scope.run(() => useEcommerceProducts(() => references.value))!
    await products.loaded
    references.value = [product]
    await nextTick()
    await vi.waitFor(() => expect(products.activeVariants(product)).toEqual([pdf]))

    scope.stop()
  })
})
