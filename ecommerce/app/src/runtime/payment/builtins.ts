import siteMethods from '#ecommerce-payment-methods'
import OfflinePayment from '../components/OfflinePayment.vue'
import type { PaymentMethodRegistry } from './registry'

export const builtInPaymentMethods: PaymentMethodRegistry = {
  offline: { component: OfflinePayment, payButton: true, payLabel: 'Place order' },
}

export function paymentMethodRegistry(site: PaymentMethodRegistry = siteMethods): PaymentMethodRegistry {
  return { ...builtInPaymentMethods, ...site }
}
