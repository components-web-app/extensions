import { loadScript as loadSharedScript, resetScripts } from '@cwa/nuxt-ecommerce/runtime'

interface TokeniseResult {
  success: boolean
  cardIdentifier?: string
  error?: { errorCode?: string, errorMessage?: string }
}

interface SagepayCheckoutForm {
  tokenise(): void
  destroy?(): void
}

type SagepayCheckout = (options: {
  merchantSessionKey: string
  containerSelector: string
  onTokenise: (result: TokeniseResult) => void
}) => SagepayCheckoutForm

export interface DropInForm {
  tokenise(): Promise<string>
  destroy(): void
}

const TOKENISE_FAILED = 'Your card details could not be checked. Please check them and try again.'
const CHECK_DETAILS = 'Please check the card details in the form and try again.'
const TOKENISE_WAIT_MS = 10_000

export { resetScripts }

export function loadScript(url: string, doc: Document = document): Promise<void> {
  return loadSharedScript(url, 'The card form could not be loaded. Check your connection and try again.', doc)
}

let containers = 0

export async function mountDropIn({ merchantSessionKey, container, load }: {
  merchantSessionKey: string
  container: HTMLElement
  load: () => Promise<void>
}): Promise<DropInForm> {
  await load()
  const sagepayCheckout = (window as unknown as { sagepayCheckout?: SagepayCheckout }).sagepayCheckout
  if (typeof sagepayCheckout !== 'function') {
    throw new Error('The card form could not be loaded. Please try again.')
  }
  if (!container.id) {
    container.id = `ecommerce-opayo-${++containers}`
  }
  let pending: { resolve: (cardIdentifier: string) => void, reject: (reason: Error) => void, timer: ReturnType<typeof setTimeout> } | undefined
  const form = sagepayCheckout({
    merchantSessionKey,
    containerSelector: `#${container.id}`,
    onTokenise(result) {
      const waiting = pending
      pending = undefined
      if (waiting) {
        clearTimeout(waiting.timer)
      }
      if (result.success && result.cardIdentifier) {
        waiting?.resolve(result.cardIdentifier)
      }
      else {
        waiting?.reject(new Error(result.error?.errorMessage || TOKENISE_FAILED))
      }
    },
  })

  const height = () => Number.parseFloat(container.style.height) || 0
  let heightBefore = 0
  const observer = typeof MutationObserver === 'function'
    ? new MutationObserver(() => {
        if (pending && height() > heightBefore) {
          const waiting = pending
          pending = undefined
          clearTimeout(waiting.timer)
          waiting.reject(new Error(CHECK_DETAILS))
        }
      })
    : undefined
  observer?.observe(container, { attributes: true, attributeFilter: ['style'] })

  return {
    tokenise() {
      if (pending) {
        clearTimeout(pending.timer)
        pending.reject(new Error(TOKENISE_FAILED))
      }
      return new Promise<string>((resolve, reject) => {
        const timer = setTimeout(() => {
          if (pending?.timer === timer) {
            pending = undefined
            reject(new Error(CHECK_DETAILS))
          }
        }, TOKENISE_WAIT_MS)
        pending = { resolve, reject, timer }
        heightBefore = height()
        form.tokenise()
      })
    },
    destroy() {
      observer?.disconnect()
      if (pending) {
        clearTimeout(pending.timer)
      }
      pending = undefined
      form.destroy?.()
      container.replaceChildren()
    },
  }
}
