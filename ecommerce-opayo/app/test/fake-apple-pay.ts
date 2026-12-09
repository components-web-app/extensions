export interface FakeApplePaySession {
  version: number
  request: Record<string, unknown>
  began: boolean
  aborted: boolean
  validated?: unknown
  completed?: number
  onvalidatemerchant?: (event: { validationURL: string }) => unknown
  onpaymentauthorized?: (event: { payment: { token: Record<string, unknown> } }) => unknown
  oncancel?: () => unknown
}

export function installFakeApplePay({ canMakePayments = true }: { canMakePayments?: boolean | (() => boolean) } = {}) {
  const sessions: FakeApplePaySession[] = []
  class ApplePaySession {
    static STATUS_SUCCESS = 0
    static STATUS_FAILURE = 1
    static canMakePayments() {
      return typeof canMakePayments === 'function' ? canMakePayments() : canMakePayments
    }

    version: number
    request: Record<string, unknown>
    began = false
    aborted = false
    validated?: unknown
    completed?: number
    onvalidatemerchant?: (event: { validationURL: string }) => unknown
    onpaymentauthorized?: (event: { payment: { token: Record<string, unknown> } }) => unknown
    oncancel?: () => unknown

    constructor(version: number, request: Record<string, unknown>) {
      this.version = version
      this.request = request
      sessions.push(this)
    }

    begin() {
      this.began = true
    }

    abort() {
      this.aborted = true
    }

    completeMerchantValidation(session: unknown) {
      this.validated = session
    }

    completePayment(status: number) {
      this.completed = status
    }
  }
  ;(window as unknown as { ApplePaySession?: unknown }).ApplePaySession = ApplePaySession
  return {
    sessions,
    uninstall() {
      delete (window as unknown as { ApplePaySession?: unknown }).ApplePaySession
    },
  }
}
