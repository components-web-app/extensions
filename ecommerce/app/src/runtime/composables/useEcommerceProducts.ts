import { computed, watch } from 'vue'
import { useCwa } from '#imports'

export interface EcommerceProductVariant {
  '@id': string
  format: string
  price: number
  active?: boolean
}

export interface EcommerceProduct {
  '@id': string
  variants?: string[]
  averageRating?: number
  reviewCount?: number
}

export type EcommerceProductReference = string | null | undefined

export function useEcommerceProducts(references: () => EcommerceProductReference[]) {
  const $cwa = useCwa()
  const productIris = computed(() => [...new Set(references().filter((reference): reference is string => typeof reference === 'string'))])

  function stored<T>(iri: string): T | undefined {
    return $cwa.resources.getResource(iri).value?.data as T | undefined
  }

  function fetchMissing(iris: string[]) {
    return Promise.all(iris.filter(iri => !stored(iri)).map(iri => $cwa.fetchResource({ path: iri }).catch(() => undefined)))
  }

  async function load(iris: string[]): Promise<void> {
    await fetchMissing(iris)
    await fetchMissing([...new Set(iris.flatMap(iri => stored<EcommerceProduct>(iri)?.variants ?? []))])
  }

  watch(productIris, iris => load(iris))

  function resolve(reference: EcommerceProductReference): EcommerceProduct | undefined {
    return reference ? stored<EcommerceProduct>(reference) : undefined
  }

  function activeVariants(reference: EcommerceProductReference): EcommerceProductVariant[] {
    return (resolve(reference)?.variants ?? [])
      .map(variant => stored<EcommerceProductVariant>(variant))
      .filter((variant): variant is EcommerceProductVariant => !!variant && variant.active !== false)
  }

  return { resolve, activeVariants, loaded: load(productIris.value) }
}
