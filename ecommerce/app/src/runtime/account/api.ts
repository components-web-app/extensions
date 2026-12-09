import type { ApiRequest } from '../basket/types'
import type { BillingAddress, OrderResource } from '../checkout/types'
import type { Collection, CustomerAddressResource, DownloadLink, DownloadResource, ReceiptResource } from './types'

export function createAccountApi(request: ApiRequest) {
  return {
    orders(page = 1) {
      return request<Collection<OrderResource>>(`/orders?mine=true&page=${page}`)
    },
    orderByNumber(number: string) {
      return request<Collection<OrderResource>>(`/orders?mine=true&number=${encodeURIComponent(number)}`)
    },
    order(id: string) {
      return request<OrderResource>(`/orders/${encodeURIComponent(id)}`)
    },
    receipt(id: string) {
      return request<ReceiptResource>(`/orders/${encodeURIComponent(id)}/receipt`)
    },
    downloads(orderIri: string) {
      return request<Collection<DownloadResource>>(`/downloads?order=${encodeURIComponent(orderIri)}`)
    },
    downloadLink(downloadIri: string) {
      return request<DownloadLink>(`${downloadIri}/link`, { method: 'POST', body: {} })
    },
    addresses() {
      return request<Collection<CustomerAddressResource>>('/customer_addresses')
    },
    addAddress(address: BillingAddress) {
      return request<CustomerAddressResource>('/customer_addresses', { method: 'POST', body: { ...address } })
    },
    updateAddress(iri: string, address: BillingAddress) {
      return request<CustomerAddressResource>(iri, { method: 'PATCH', body: { ...address } })
    },
    makeDefaultAddress(iri: string) {
      return request<CustomerAddressResource>(`${iri}/default`, { method: 'POST', body: {} })
    },
    deleteAddress(iri: string) {
      return request<void>(iri, { method: 'DELETE' })
    },
  }
}

export type AccountApi = ReturnType<typeof createAccountApi>
