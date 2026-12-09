import type { PaymentMethodRegistry } from '../../src/runtime/payment/registry'
import TestCardForm from '../fixtures/TestCardForm.vue'
import TestPayPalButton from '../fixtures/TestPayPalButton.vue'
import TestWalletButton from '../fixtures/TestWalletButton.vue'
import { walletAvailable } from '../fixtures/test-provider'

const methods: PaymentMethodRegistry = {
  'test:card': { component: TestCardForm, payButton: true },
  'test:paypal': { component: TestPayPalButton },
  'test:apple_pay': { component: TestWalletButton, available: walletAvailable },
}

export default methods
