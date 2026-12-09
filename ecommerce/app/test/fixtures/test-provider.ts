export interface TokenAnswer {
  success: boolean
  token?: string
}

export const testProvider = {
  mounted: [] as { session: string }[],
  tokenised: 0,
  walletAvailable: false,
  walletSessions: 0,
  pending: undefined as ((answer: TokenAnswer) => void) | undefined,
  answer(answer: TokenAnswer) {
    const pending = testProvider.pending
    testProvider.pending = undefined
    pending?.(answer)
  },
  reset() {
    testProvider.mounted = []
    testProvider.tokenised = 0
    testProvider.walletAvailable = false
    testProvider.walletSessions = 0
    testProvider.pending = undefined
  },
}

export function walletAvailable(): boolean {
  return testProvider.walletAvailable
}
