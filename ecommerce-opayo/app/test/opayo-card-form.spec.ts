import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import OpayoCardForm from '../src/runtime/components/CardForm.vue'
import { resetNuxt, runtimeConfig } from './stubs/imports'
import { global, httpError } from './support'
import { installFakeOpayo } from './fake-opayo'
import { loadScript } from '../src/runtime/drop-in'

vi.mock('ofetch', () => ({ $fetch: vi.fn() }))
vi.mock('../src/runtime/drop-in', async original => ({
  ...await original<typeof import('../src/runtime/drop-in')>(),
  loadScript: vi.fn(async () => undefined),
}))

const order = { '@id': '/_api/orders/o1', number: 'SHOP-000001', state: 'awaiting_payment', email: 'reader@example.com', currency: 'GBP', subtotal: 1299, discount: 0, total: 1299, lines: [], payments: [] }
const method = { code: 'card', name: 'Credit or debit card', gatewayFactory: 'opayo', kind: 'card', publicConfig: { sandbox: true } }
const TIMED_OUT = 'The card form timed out. Enter your card details again.'

function session(key: string, lifetime = 400_000) {
  return () => ({ merchantSessionKey: key, expiry: new Date(Date.now() + lifetime).toISOString() })
}

type CardForm = { payload: () => Promise<{ merchantSessionKey: string, cardIdentifier: string }>, reset: () => Promise<void> }

let sessions: (() => unknown)[]
const prepare = vi.fn(async (): Promise<Record<string, unknown>> => {
  const next = sessions.shift()
  if (!next) {
    throw httpError(404)
  }
  return next() as Record<string, unknown>
})

function serve(...answers: (() => unknown)[]) {
  sessions = answers
  return prepare
}

let opayo: ReturnType<typeof installFakeOpayo>
let wrapper: VueWrapper | undefined

async function mountForm(publicConfig: Record<string, unknown> = { sandbox: true }) {
  wrapper = mount(OpayoCardForm, { props: { order, method: { ...method, publicConfig }, prepare }, global, attachTo: document.body })
  await flushPromises()
  return wrapper.vm as unknown as CardForm
}

async function tokenise(form: CardForm, cardIdentifier: string) {
  const token = form.payload()
  opayo.answer({ success: true, cardIdentifier })
  return await token
}

describe('OpayoCardForm', () => {
  beforeEach(() => {
    resetNuxt()
    opayo = installFakeOpayo()
    prepare.mockClear()
    vi.mocked(loadScript).mockClear()
  })
  afterEach(() => {
    wrapper?.unmount()
    wrapper = undefined
    vi.useRealTimers()
    document.body.innerHTML = ''
  })

  it('mounts Opayo\'s form with a merchant session key the method prepared for the order', async () => {
    serve(session('msk-1'))

    const form = await mountForm()

    expect(prepare).toHaveBeenCalledOnce()
    expect(opayo.mounted.map(mounted => mounted.merchantSessionKey)).toEqual(['msk-1'])
    await expect(tokenise(form, 'card-1')).resolves.toEqual({ merchantSessionKey: 'msk-1', cardIdentifier: 'card-1' })
  })

  it('requests a new merchant session key when expired', async () => {
    vi.useFakeTimers({ toFake: ['Date'] })
    serve(session('msk-1'), session('msk-2'))
    const form = await mountForm()

    vi.setSystemTime(Date.now() + 400_000 - 10_000)
    await expect(form.payload()).rejects.toThrow(TIMED_OUT)
    await flushPromises()

    expect(prepare).toHaveBeenCalledTimes(2)
    expect(opayo.mounted.map(mounted => mounted.merchantSessionKey)).toEqual(['msk-1', 'msk-2'])
    expect(opayo.tokenised).toBe(0)
    await expect(tokenise(form, 'card-2')).resolves.toEqual({ merchantSessionKey: 'msk-2', cardIdentifier: 'card-2' })
  })

  it('requests a new merchant session key after three cards were tokenised with it', async () => {
    serve(session('msk-1'), session('msk-2'))
    const form = await mountForm()

    for (const card of ['card-1', 'card-2', 'card-3']) {
      await expect(tokenise(form, card)).resolves.toMatchObject({ merchantSessionKey: 'msk-1' })
    }
    await expect(form.payload()).rejects.toThrow(TIMED_OUT)
    await flushPromises()

    expect(prepare).toHaveBeenCalledTimes(2)
    expect(opayo.tokenised).toBe(3)
    await expect(tokenise(form, 'card-4')).resolves.toEqual({ merchantSessionKey: 'msk-2', cardIdentifier: 'card-4' })
  })

  it('offers to try again when no merchant session key could be had, without the API\'s detail', async () => {
    serve(() => {
      throw httpError(500, { detail: 'Opayo said: Invalid vendor' })
    }, session('msk-2'))
    await mountForm()

    expect(wrapper!.get('[role="alert"]').text()).toContain('The card form could not be loaded.')
    expect(wrapper!.text()).not.toContain('Invalid vendor')
    await wrapper!.get('[role="alert"] button').trigger('click')
    await flushPromises()

    expect(opayo.mounted.map(mounted => mounted.merchantSessionKey)).toEqual(['msk-2'])
    expect(wrapper!.find('[role="alert"]').exists()).toBe(false)
  })

  it('loads Opayo\'s script from the sandbox or live host, as the method is set up', async () => {
    serve(session('msk-1'), session('msk-2'))

    await mountForm({ sandbox: true })
    wrapper!.unmount()
    await mountForm({ sandbox: false })

    expect(vi.mocked(loadScript).mock.calls.map(([url]) => url)).toEqual([
      'https://sandbox.opayo.eu.elavon.com/api/v1/js/sagepay.js',
      'https://live.opayo.eu.elavon.com/api/v1/js/sagepay.js',
    ])
  })

  it('falls back to the environment option when the method does not say, and prefers a script URL the site set', async () => {
    serve(session('msk-1'), session('msk-2'))
    const opayo = runtimeConfig.public.ecommerceOpayo as Record<string, unknown>

    opayo.environment = 'live'
    await mountForm({})
    wrapper!.unmount()
    opayo.scriptUrl = 'https://opayo.test/sagepay.js'
    await mountForm({ sandbox: true })
    opayo.environment = 'sandbox'
    opayo.scriptUrl = ''

    expect(vi.mocked(loadScript).mock.calls.map(([url]) => url)).toEqual([
      'https://live.opayo.eu.elavon.com/api/v1/js/sagepay.js',
      'https://opayo.test/sagepay.js',
    ])
  })
})
