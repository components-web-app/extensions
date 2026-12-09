import { beforeEach, describe, expect, it, vi } from 'vitest'

const installed = new Set<string>(['@cwa/nuxt', '@cwa/nuxt-ecommerce'])
const componentDirs: unknown[] = []

vi.mock('@nuxt/kit', () => ({
  defineNuxtModule: (definition: unknown) => definition,
  createResolver: () => ({ resolve: (path: string) => path }),
  addComponentsDir: (dir: unknown) => componentDirs.push(dir),
  hasNuxtModule: (name: string) => installed.has(name),
}))

interface Definition {
  meta: { name: string, configKey: string }
  defaults: Record<string, unknown>
  setup: (options: Record<string, unknown>, nuxt: unknown) => void
}

async function setup(options: Record<string, unknown> = {}, ecommerce: Record<string, unknown> = { paymentProcessor: '', paymentGateway: '' }) {
  componentDirs.length = 0
  const definition = (await import('../src/module')).default as unknown as Definition
  const hooks: Record<string, ((...args: unknown[]) => unknown)[]> = {}
  const nuxt = {
    options: { runtimeConfig: { public: { ecommerce } as Record<string, Record<string, unknown>> }, build: { transpile: [] as string[] } },
    hook: (name: string, handler: (...args: unknown[]) => unknown) => {
      (hooks[name] ??= []).push(handler)
    },
  }
  definition.setup({ ...definition.defaults, ...options }, nuxt)
  const callHook = async (name: string, ...args: unknown[]) => {
    for (const handler of hooks[name] ?? []) {
      await handler(...args)
    }
  }
  return { definition, nuxt, callHook }
}

describe('module', () => {
  beforeEach(() => {
    installed.add('@cwa/nuxt-ecommerce')
  })

  it('takes its options under ecommerceOpayo and puts them in the public runtime config', async () => {
    const { definition, nuxt } = await setup({ environment: 'live', scriptUrl: 'https://opayo.test/sagepay.js' })

    expect([definition.meta.name, definition.meta.configKey]).toEqual(['@cwa/nuxt-ecommerce-opayo', 'ecommerceOpayo'])
    expect(nuxt.options.runtimeConfig.public.ecommerceOpayo).toEqual({ environment: 'live', scriptUrl: 'https://opayo.test/sagepay.js' })
    expect((await setup()).nuxt.options.runtimeConfig.public.ecommerceOpayo).toEqual({ environment: 'sandbox', scriptUrl: '' })
  })

  it('registers its components with the EcommerceOpayo prefix', async () => {
    await setup()

    expect(componentDirs).toEqual([{ path: './runtime/components', prefix: 'EcommerceOpayo', pathPrefix: false }])
  })

  it('adds the Opayo payment methods through the e-commerce hook, leaving the site\'s own entries alone', async () => {
    const { callHook } = await setup()
    const methods: Record<string, unknown> = { 'opayo:paypal': '~/components/MyPayPal.vue' }

    await callHook('ecommerce:payment-methods', methods)

    expect(methods).toEqual({
      'opayo:paypal': '~/components/MyPayPal.vue',
      'opayo:card': { component: './runtime/components/CardForm.vue', payButton: true },
      'opayo:apple_pay': { component: './runtime/components/ApplePayButton.vue', available: './runtime/apple-pay-available' },
      'opayo:google_pay': { component: './runtime/components/GooglePayButton.vue', available: './runtime/google-pay-available' },
    })
  })

  it('names Opayo in the payment assurance unless the site named someone', async () => {
    const { nuxt, callHook } = await setup()
    await callHook('modules:done')
    expect(nuxt.options.runtimeConfig.public.ecommerce).toEqual({ paymentProcessor: 'Opayo, part of Elavon', paymentGateway: 'Opayo' })

    const named = await setup({}, { paymentProcessor: 'Elavon', paymentGateway: 'Opayo Pi' })
    await named.callHook('modules:done')
    expect(named.nuxt.options.runtimeConfig.public.ecommerce).toEqual({ paymentProcessor: 'Elavon', paymentGateway: 'Opayo Pi' })
  })

  it('refuses to build without @cwa/nuxt-ecommerce', async () => {
    installed.delete('@cwa/nuxt-ecommerce')
    const { callHook } = await setup()

    await expect(callHook('modules:done')).rejects.toThrow('@cwa/nuxt-ecommerce-opayo needs @cwa/nuxt-ecommerce')
  })
})
