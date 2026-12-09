export interface FakeGoogleButtonOptions {
  onClick: () => void
  buttonType?: string
  buttonColor?: string
  buttonSizeMode?: string
}

export function installFakeGooglePay({ ready = true }: { ready?: boolean | (() => Promise<{ result: boolean }>) } = {}) {
  const fake = {
    clients: [] as { environment: string }[],
    readyRequests: [] as unknown[],
    buttons: [] as FakeGoogleButtonOptions[],
    paymentRequests: [] as unknown[],
    answer: undefined as undefined | { resolve: (data: unknown) => void, reject: (error: unknown) => void },
    uninstall() {
      delete (window as unknown as { google?: unknown }).google
    },
  }
  class PaymentsClient {
    constructor(options: { environment: string }) {
      fake.clients.push(options)
    }

    isReadyToPay(request: unknown) {
      fake.readyRequests.push(request)
      return typeof ready === 'function' ? ready() : Promise.resolve({ result: ready })
    }

    createButton(options: FakeGoogleButtonOptions) {
      fake.buttons.push(options)
      const button = document.createElement('button')
      button.className = 'gpay-button'
      button.addEventListener('click', options.onClick)
      return button
    }

    loadPaymentData(request: unknown) {
      fake.paymentRequests.push(request)
      return new Promise((resolve, reject) => {
        fake.answer = { resolve, reject }
      })
    }
  }
  ;(window as unknown as { google: unknown }).google = { payments: { api: { PaymentsClient } } }
  return fake
}
