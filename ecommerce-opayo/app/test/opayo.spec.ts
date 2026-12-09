import { afterEach, describe, expect, it, vi } from 'vitest'
import { loadScript, mountDropIn, resetScripts } from '../src/runtime/drop-in'
import { installFakeOpayo } from './fake-opayo'

function fakeDocument() {
  const appended: { src: string, async: boolean, crossOrigin?: string | null, listeners: Record<string, () => void> }[] = []
  const doc = {
    createElement: () => {
      const element = {
        src: '',
        async: false,
        crossOrigin: null as string | null,
        listeners: {} as Record<string, () => void>,
        addEventListener(type: string, listener: () => void) {
          this.listeners[type] = listener
        },
        remove: vi.fn(),
      }
      return element
    },
    head: { append: (element: typeof appended[number]) => appended.push(element) },
  } as unknown as Document
  return { doc, appended }
}

describe('loadScript', () => {
  afterEach(() => resetScripts())

  it('adds Opayo\'s script once', async () => {
    const { doc, appended } = fakeDocument()

    const first = loadScript('https://sandbox.opayo.eu.elavon.com/api/v1/js/sagepay.js', doc)
    const second = loadScript('https://sandbox.opayo.eu.elavon.com/api/v1/js/sagepay.js', doc)
    appended[0]?.listeners.load?.()

    await expect(Promise.all([first, second])).resolves.toBeDefined()
    expect(appended).toHaveLength(1)
    expect(appended[0]?.src).toBe('https://sandbox.opayo.eu.elavon.com/api/v1/js/sagepay.js')
  })

  it('tries again after the script failed to load', async () => {
    const { doc, appended } = fakeDocument()

    const failed = loadScript('https://opayo.test/sagepay.js', doc)
    appended[0]?.listeners.error?.()
    await expect(failed).rejects.toThrow()

    void loadScript('https://opayo.test/sagepay.js', doc)
    expect(appended).toHaveLength(2)
  })
})

describe('mountDropIn', () => {
  afterEach(() => {
    resetScripts()
    delete (window as { sagepayCheckout?: unknown }).sagepayCheckout
  })

  it('mounts Opayo\'s form with the merchant session key and tokenises the card', async () => {
    const opayo = installFakeOpayo()
    const container = document.createElement('div')
    document.body.append(container)

    const form = await mountDropIn({ merchantSessionKey: 'msk-1', container, load: async () => undefined })

    expect(opayo.mounted).toEqual([{ merchantSessionKey: 'msk-1', containerSelector: `#${container.id}` }])
    const tokenised = form.tokenise()
    opayo.answer({ success: true, cardIdentifier: 'card-1' })
    await expect(tokenised).resolves.toBe('card-1')
    container.remove()
  })

  it('rejects with Opayo\'s message when the card cannot be tokenised', async () => {
    const opayo = installFakeOpayo()
    const container = document.createElement('div')
    document.body.append(container)
    const form = await mountDropIn({ merchantSessionKey: 'msk-1', container, load: async () => undefined })

    const tokenised = form.tokenise()
    opayo.answer({ success: false, error: { errorCode: '1002', errorMessage: 'The card number is invalid.' } })

    await expect(tokenised).rejects.toThrow('The card number is invalid.')
    container.remove()
  })

  it('gives up when Opayo keeps the card details back, because it shows their errors in its own form', async () => {
    vi.useFakeTimers()
    const opayo = installFakeOpayo()
    const container = document.body.appendChild(document.createElement('div'))
    const form = await mountDropIn({ merchantSessionKey: 'msk-1', container, load: async () => undefined })

    const tokenised = form.tokenise()
    const outcome = expect(tokenised).rejects.toThrow('Please check the card details in the form and try again.')
    await vi.advanceTimersByTimeAsync(10_000)

    await outcome
    expect(opayo.tokenised).toBe(1)
    opayo.answer({ success: true, cardIdentifier: 'late' })
    vi.useRealTimers()
    container.remove()
  })

  it('gives up at once when Opayo shows field errors in its form', async () => {
    vi.useFakeTimers()
    const opayo = installFakeOpayo()
    const container = document.body.appendChild(document.createElement('div'))
    const form = await mountDropIn({ merchantSessionKey: 'msk-1', container, load: async () => undefined })

    const tokenised = form.tokenise()
    const outcome = expect(tokenised).rejects.toThrow('Please check the card details in the form and try again.')
    opayo.showFieldErrors()
    await vi.advanceTimersByTimeAsync(100)

    await outcome
    vi.useRealTimers()
    container.remove()
  })

  it('still takes a card identifier that arrives before the wait is over', async () => {
    vi.useFakeTimers()
    const opayo = installFakeOpayo()
    const container = document.body.appendChild(document.createElement('div'))
    const form = await mountDropIn({ merchantSessionKey: 'msk-1', container, load: async () => undefined })

    const tokenised = form.tokenise()
    await vi.advanceTimersByTimeAsync(9_000)
    opayo.answer({ success: true, cardIdentifier: 'card-1' })

    await expect(tokenised).resolves.toBe('card-1')
    vi.useRealTimers()
    container.remove()
  })

  it('removes Opayo\'s form when destroyed', async () => {
    const opayo = installFakeOpayo()
    const container = document.body.appendChild(document.createElement('div'))
    const form = await mountDropIn({ merchantSessionKey: 'msk-1', container, load: async () => undefined })

    form.destroy()

    expect(opayo.destroyed).toBe(1)
    container.remove()
  })
})
