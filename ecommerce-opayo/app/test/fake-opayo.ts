interface TokeniseResult {
  success: boolean
  cardIdentifier?: string
  error?: { errorCode?: string, errorMessage?: string }
}

export function installFakeOpayo() {
  const fake = {
    mounted: [] as { merchantSessionKey: string, containerSelector: string }[],
    destroyed: 0,
    tokenised: 0,
    onTokenise: undefined as ((result: TokeniseResult) => void) | undefined,
    answer(result: TokeniseResult) {
      fake.onTokenise?.(result)
    },
    showFieldErrors(height = '260px') {
      ;(fake.container as HTMLElement | undefined)?.style.setProperty('height', height)
    },
    container: undefined as Element | undefined,
  }
  ;(window as unknown as { sagepayCheckout: unknown }).sagepayCheckout = (options: { merchantSessionKey: string, containerSelector: string, onTokenise: (result: TokeniseResult) => void }) => {
    const container = document.querySelector(options.containerSelector)
    if (!container) {
      throw new Error('API parameters invalid\n - Container selector does not match any element')
    }
    fake.container = container
    ;(container as HTMLElement).style.setProperty('height', '200px')
    fake.mounted.push({ merchantSessionKey: options.merchantSessionKey, containerSelector: options.containerSelector })
    fake.onTokenise = options.onTokenise
    return {
      form() {
        if (!container.closest('form')) {
          throw new Error('API parameters invalid\n - Form function selector result cannot be null')
        }
      },
      tokenise() {
        fake.tokenised++
      },
      destroy() {
        fake.destroyed++
      },
    }
  }
  return fake
}
