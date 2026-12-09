export const orderId = '0b9c7ad2-2f5e-4c43-9d1e-5a51a6a0c001'
export const orderIri = `/_api/orders/${orderId}`

export const address = { firstName: 'Ada', lastName: 'Lovelace', address1: '1 St James’s Square', address2: null, city: 'London', postalCode: 'SW1Y 4JU', country: 'GB', state: null }

export function accountOrder(extra: Record<string, unknown> = {}) {
  return {
    '@id': orderIri,
    'number': 'SHOP-000042',
    'state': 'paid',
    'email': 'reader@example.com',
    'currency': 'GBP',
    'subtotal': 3398,
    'discount': 300,
    'total': 3098,
    'couponCode': 'SPRING',
    'billingAddress': address,
    'lines': [
      { sku: 'bee-pdf', title: 'The Beekeeping Handbook', format: 'PDF', unitPrice: 1299, quantity: 1, subtotal: 1299, discount: 300, total: 999 },
      { sku: 'abc-epub', title: 'Atlas of Coastal Birds', format: 'ePub', unitPrice: 2099, quantity: 1, subtotal: 2099, discount: 0, total: 2099 },
    ],
    'payments': [{ status: 'succeeded', amount: 3098, currency: 'GBP', cardType: 'Visa', lastFourDigits: '0006' }],
    'createdAt': '2026-11-20T12:00:00+00:00',
    'paidAt': '2026-11-20T12:01:00+00:00',
    ...extra,
  }
}

export function receipt(extra: Record<string, unknown> = {}) {
  return {
    number: 'SHOP-000042',
    state: 'paid',
    paidAt: '2026-11-20T12:01:00+00:00',
    refundedAt: null,
    seller: { name: 'Example Shop', address: ['1 Publisher Row', 'London'], vatNumber: 'GB123456789' },
    vatWording: 'VAT: zero-rated',
    email: 'reader@example.com',
    billingAddress: address,
    lines: accountOrder().lines,
    currency: 'GBP',
    subtotal: 3398,
    discount: 300,
    total: 3098,
    couponCode: 'SPRING',
    payment: { cardType: 'Visa', lastFourDigits: '0006' },
    ...extra,
  }
}

export function download(id: string, extra: Record<string, unknown> = {}) {
  return {
    '@id': `/_api/downloads/${id}`,
    'order': orderIri,
    'orderNumber': 'SHOP-000042',
    'sku': 'bee-pdf',
    'title': 'The Beekeeping Handbook',
    'format': 'PDF',
    'grantedAt': '2026-11-20T12:01:00+00:00',
    'downloadCount': 0,
    'lastDownloadedAt': null,
    ...extra,
  }
}
