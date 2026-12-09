export interface BasketLineResource {
  '@id': string
  variant: string
  quantity: number
  title?: string
  format?: string
  unitPrice: number
  total: number
  imageUrl?: string | null
  pageUrl?: string | null
}

export interface BasketResource {
  '@id': string
  currency: string
  subtotal: number
  discount?: number
  total?: number
  couponCode?: string | null
  couponProblem?: string | null
  lines: BasketLineResource[]
}

export interface BasketLine {
  iri: string
  variantIri: string
  quantity: number
  title?: string
  format?: string
  unitPrice: number
  total: number
  imageUrl: string | null
  pageUrl: string | null
}

export interface BasketState {
  basket: BasketResource | null
  loading: boolean
  error: string | null
  revision: number
}

export interface ApiRequestOptions {
  method?: 'GET' | 'POST' | 'PATCH' | 'DELETE'
  body?: Record<string, unknown>
  headers?: Record<string, string>
}

export type ApiRequest = <T = unknown>(path: string, options?: ApiRequestOptions) => Promise<T>
