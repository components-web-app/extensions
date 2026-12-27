import { describe, expect, it, vi } from 'vitest'
import { areaSections, type CwaExtensionAreaPage } from '#cwa/build-shared/extension-areas'

const pages: { name?: string, path: string, file?: string, meta?: Record<string, unknown> }[] = []
const templates: { filename: string, getContents: () => string, write?: boolean }[] = []
const installed = new Set<string>(['@cwa/nuxt'])
const serverHandlers: { route: string, handler: string }[] = []

vi.mock('@nuxt/kit', () => ({
  defineNuxtModule: (definition: unknown) => definition,
  createResolver: () => ({ resolve: (path: string) => path }),
  addComponentsDir: vi.fn(),
  addImportsDir: vi.fn(),
  addPlugin: vi.fn(),
  extendPages: (extend: (list: typeof pages) => void) => extend(pages),
  addTemplate: (template: { filename: string, getContents: () => string, write?: boolean }) => {
    templates.push(template)
    return { ...template, dst: `/build/${template.filename}` }
  },
  resolveAlias: (path: string) => path.replace(/^~\//, '/site/app/'),
  hasNuxtModule: (name: string) => installed.has(name),
  addServerHandler: (handler: { route: string, handler: string }) => serverHandlers.push(handler),
}))

interface Definition {
  defaults: Record<string, unknown>
  setup: (options: Record<string, unknown>, nuxt: unknown) => void
}

async function setup(options: Record<string, unknown> = {}) {
  pages.length = 0
  templates.length = 0
  serverHandlers.length = 0
  const definition = (await import('../src/module')).default as unknown as Definition
  const hooks: Record<string, ((...args: unknown[]) => unknown)[]> = {}
  const nuxt = {
    options: { runtimeConfig: { public: {} as Record<string, Record<string, unknown>> }, build: { transpile: [] as string[] }, alias: {} as Record<string, string> },
    hook: (name: string, handler: (...args: unknown[]) => unknown) => {
      (hooks[name] ??= []).push(handler)
    },
    callHook: async (name: string, ...args: unknown[]) => {
      for (const handler of hooks[name] ?? []) {
        await handler(...args)
      }
    },
  }
  definition.setup({ ...definition.defaults, ...options }, nuxt)
  const callHook = (name: string, ...args: unknown[]) => hooks[name]?.forEach(handler => handler(...args))
  return { nuxt, pages, callHook }
}

describe('module', () => {
  it('serves Apple Pay\'s domain association file from the API', async () => {
    await setup()

    expect(serverHandlers).toEqual([{ route: '/.well-known/apple-developer-merchantid-domain-association', handler: './runtime/server/apple-pay-domain-association' }])
  })

  it('adds the account pages with the site\'s layout', async () => {
    const { pages } = await setup({ layout: 'shop' })

    expect(pages.filter(page => page.name?.startsWith('ecommerce-account')).map(page => [page.name, page.path])).toEqual([
      ['ecommerce-account', '/account'],
      ['ecommerce-account-profile', '/account/profile'],
      ['ecommerce-account-addresses', '/account/addresses'],
      ['ecommerce-account-orders', '/account/orders'],
      ['ecommerce-account-order', '/account/orders/:orderId'],
      ['ecommerce-account-receipt', '/account/orders/:orderId/receipt'],
    ])
    expect(pages.every(page => page.meta?.layout === 'shop')).toBe(true)
  })

  it('puts the account menu in the public runtime config, in order and with the site\'s labels', async () => {
    const { nuxt: defaults } = await setup()
    expect(defaults.options.runtimeConfig.public.ecommerce?.accountMenu).toEqual([
      { section: 'dashboard', label: 'Dashboard', path: '/account' },
      { section: 'profile', label: 'Personal information', path: '/account/profile' },
      { section: 'addresses', label: 'Address book', path: '/account/addresses' },
      { section: 'orders', label: 'Order history', path: '/account/orders' },
    ])

    const { nuxt } = await setup({ accountPage: '/my-account', account: { menu: [{ section: 'orders', label: 'Orders' }, { section: 'dashboard', label: 'My account' }] } })
    expect(nuxt.options.runtimeConfig.public.ecommerce?.accountMenu).toEqual([
      { section: 'orders', label: 'Orders', path: '/my-account/orders' },
      { section: 'dashboard', label: 'My account', path: '/my-account' },
    ])
  })

  it('leaves a switched-off section out of the menu and the pages', async () => {
    const { nuxt, pages } = await setup({ account: { menu: [{ section: 'dashboard' }, { section: 'orders', enabled: false }] } })

    expect(nuxt.options.runtimeConfig.public.ecommerce?.accountMenu).toEqual([{ section: 'dashboard', label: 'Dashboard', path: '/account' }])
    expect(pages.filter(page => page.name?.startsWith('ecommerce-account')).map(page => page.name)).toEqual(['ecommerce-account'])
  })

  it('puts the site\'s account headings and breadcrumb in the public runtime config', async () => {
    const { nuxt } = await setup({ account: { homeLabel: 'Products', headings: { orders: { subtitle: 'Browse your orders from the past' } } } })

    expect(nuxt.options.runtimeConfig.public.ecommerce).toMatchObject({
      accountHomeLabel: 'Products',
      accountHeadings: { dashboard: { title: 'My account' }, orders: { title: 'Order history', subtitle: 'Browse your orders from the past' } },
    })
  })

  it('adds the change password page and menu entry once the site names its CWA form', async () => {
    const form = '/_api/component/forms/change-password'
    const { pages, nuxt } = await setup({ changePasswordForm: form })

    expect(pages.find(page => page.name === 'ecommerce-account-password')?.path).toBe('/account/password')
    expect(nuxt.options.runtimeConfig.public.ecommerce?.changePasswordForm).toBe(form)
    expect(nuxt.options.runtimeConfig.public.ecommerce?.accountMenu).toEqual([
      { section: 'dashboard', label: 'Dashboard', path: '/account' },
      { section: 'profile', label: 'Personal information', path: '/account/profile' },
      { section: 'password', label: 'Change password', path: '/account/password' },
      { section: 'addresses', label: 'Address book', path: '/account/addresses' },
      { section: 'orders', label: 'Order history', path: '/account/orders' },
    ])

    const { pages: without } = await setup()
    expect(without.some(page => page.name === 'ecommerce-account-password')).toBe(false)
  })

  it('leaves the account pages to the site when asked', async () => {
    const { pages, nuxt } = await setup({ accountPage: false })

    expect(pages.some(page => page.name?.startsWith('ecommerce-account'))).toBe(false)
    expect(nuxt.options.runtimeConfig.public.ecommerce?.accountPath).toBe('/account')
  })

  it('puts the account path in the public runtime config, and no provider\'s settings', async () => {
    const { nuxt } = await setup({ accountPage: '/my-account' })

    expect(nuxt.options.runtimeConfig.public.ecommerce).toMatchObject({ accountPath: '/my-account' })
    expect(Object.keys(nuxt.options.runtimeConfig.public.ecommerce ?? {}).filter(key => /opayo/i.test(key))).toEqual([])
  })

  it('puts the payment assurance options in the public runtime config', async () => {
    const { nuxt: defaults } = await setup()
    expect(defaults.options.runtimeConfig.public.ecommerce).toMatchObject({
      paymentProcessor: '',
      paymentGateway: '',
      cardBrands: ['visa', 'mastercard'],
      paymentInfoPath: '',
      paymentInfoLabel: '',
    })

    const { nuxt: partial } = await setup({ payment: { infoPath: '/privacy' } })
    expect(partial.options.runtimeConfig.public.ecommerce).toMatchObject({ paymentProcessor: '', cardBrands: ['visa', 'mastercard'], paymentInfoPath: '/privacy' })

    const { nuxt } = await setup({ payment: { processor: 'Example Bank', gateway: 'Example Pay', cardBrands: ['visa', 'amex'], infoPath: '/privacy', infoLabel: 'Privacy' } })
    expect(nuxt.options.runtimeConfig.public.ecommerce).toMatchObject({
      paymentProcessor: 'Example Bank',
      paymentGateway: 'Example Pay',
      cardBrands: ['visa', 'amex'],
      paymentInfoPath: '/privacy',
      paymentInfoLabel: 'Privacy',
    })
  })

  it('gives every page the site\'s CWA layout, by its reference, so the layout\'s components load on a direct visit', async () => {
    const { pages } = await setup({ cwaLayout: 'main' })

    expect(pages.length).toBeGreaterThan(0)
    expect(pages.map(page => page.meta?.cwa)).toEqual(pages.map(() => ({ layout: 'main' })))
  })

  it('leaves the CWA layout out when the site names none', async () => {
    const { pages } = await setup()

    expect(pages.map(page => page.meta?.cwa)).toEqual(pages.map(() => undefined))
  })

  it('gives the basket and checkout pages the site\'s layout too', async () => {
    const { pages } = await setup({ layout: 'shop' })

    expect(pages.filter(page => ['ecommerce-basket', 'ecommerce-checkout'].includes(page.name ?? '')).map(page => page.meta?.layout)).toEqual(['shop', 'shop'])
  })

  it('passes the site\'s components to the basket page as its slots', async () => {
    const { nuxt } = await setup({ slots: { basket: { header: '~/components/BasketHeader.vue', empty: '/abs/BasketEmpty.vue' } } })

    const template = templates.find(entry => entry.filename === 'ecommerce-slots.mjs')!
    expect(nuxt.options.alias['#ecommerce-slots']).toBe('/build/ecommerce-slots.mjs')
    const contents = template.getContents()
    expect(contents).toContain('import s0 from "/site/app/components/BasketHeader.vue"')
    expect(contents).toContain('import s1 from "/abs/BasketEmpty.vue"')
    expect(contents).toContain('export default {"basket":{"header":s0,"empty":s1}}')
    const types = templates.find(entry => entry.filename === 'ecommerce-slots.d.mts')!
    expect(types.write).toBe(true)
    expect(types.getContents()).toContain('export default slots')
  })

  it('gives the basket page no slots by default', async () => {
    await setup()

    expect(templates.find(entry => entry.filename === 'ecommerce-slots.mjs')!.getContents()).toBe('export default {}\n')
  })

  it('registers the site\'s payment method components, and those other modules add through the hook', async () => {
    const { nuxt } = await setup({ paymentMethods: {
      'stripe:card': { component: '~/components/StripeCard.vue', available: '~/payment/stripe-available.ts', payButton: true, payLabel: 'Pay now' },
      'offline': '~/components/BankTransfer.vue',
    } })
    nuxt.hook('ecommerce:payment-methods', (entries: unknown) => {
      (entries as Record<string, unknown>)['acme:paypal'] = { component: '/acme/PayPal.vue' }
    })

    await nuxt.callHook('modules:done')

    const template = templates.find(entry => entry.filename === 'ecommerce-payment-methods.mjs')!
    expect(nuxt.options.alias['#ecommerce-payment-methods']).toBe('/build/ecommerce-payment-methods.mjs')
    expect(template.getContents()).toBe([
      'import c0 from "/site/app/components/StripeCard.vue"',
      'import a0 from "/site/app/payment/stripe-available.ts"',
      'import c1 from "/site/app/components/BankTransfer.vue"',
      'import c2 from "/acme/PayPal.vue"',
      'export default {"stripe:card":{component:c0,available:a0,payButton:true,payLabel:"Pay now"},"offline":{component:c1},"acme:paypal":{component:c2}}',
      '',
    ].join('\n'))
    expect(templates.find(entry => entry.filename === 'ecommerce-payment-methods.d.mts')!.getContents()).toContain('PaymentMethodRegistry')
  })

  it('registers no payment method components of the site\'s by default', async () => {
    const { nuxt } = await setup()
    await nuxt.callHook('modules:done')

    expect(templates.find(entry => entry.filename === 'ecommerce-payment-methods.mjs')!.getContents()).toBe('export default {}\n')
  })

  it('refuses to build without @cwa/nuxt', async () => {
    const { callHook } = await setup()
    expect(() => callHook('modules:done')).not.toThrow()

    installed.delete('@cwa/nuxt')
    try {
      const { callHook: callWithout } = await setup()
      expect(() => callWithout('modules:done')).toThrow('@cwa/nuxt-ecommerce needs @cwa/nuxt')
    }
    finally {
      installed.add('@cwa/nuxt')
    }
  })

  it('registers the shop admin with CWA as the E-commerce area: its screens and their counts, the products list and the product formats tab', async () => {
    const { callHook } = await setup()
    const extensions: Record<string, unknown>[] = []
    callHook('cwa:build:extend', (extension: Record<string, unknown>) => extensions.push(extension))

    expect(extensions).toEqual([{
      name: '@cwa/nuxt-ecommerce',
      prefix: 'Ecommerce',
      label: 'E-commerce',
      description: 'Orders, coupons, sales, reviews, payment methods and products.',
      icon: 'lucide:shopping-cart',
      dir: './runtime/cwa',
      pageCache: { '/basket': false, '/checkout': false, '/checkout/**': false, '/account': false, '/account/**': false },
      adminPages: [
        { path: 'orders', label: 'Orders', group: 'Sales', position: 1, file: './runtime/admin/orders.vue', item: './runtime/admin/order.vue' },
        { path: 'coupons', label: 'Coupons', group: 'Sales', position: 2, file: './runtime/admin/coupons.vue', item: './runtime/admin/coupon.vue' },
        { path: 'sales', label: 'Sales report', group: 'Sales', position: 3, file: './runtime/admin/sales.vue' },
        { path: 'reviews', label: 'Reviews', file: './runtime/admin/reviews.vue', item: './runtime/admin/review.vue' },
        { path: 'payment-methods', label: 'Payment methods', file: './runtime/admin/payment-methods.vue', item: './runtime/admin/payment-method.vue' },
      ],
      counts: './runtime/admin/counts',
      pageDataTabs: [
        { key: 'formats', label: 'Formats and prices', file: './runtime/admin/ProductFormats.vue', forTypesWithProperty: 'variants' },
      ],
      pageDataLists: [
        { path: 'products', label: 'Products', position: 4, forTypesWithProperty: 'variants', columns: [{ label: 'From', file: './runtime/admin/ProductPriceColumn.vue' }] },
      ],
    }])
  })

  it('makes a menu of Sales (Orders, Coupons, Sales report), the site\'s products, Reviews and Payment methods, opening on Orders', async () => {
    const { callHook } = await setup({ products: { label: { singular: 'cheese' } } })
    type PositionedPage = CwaExtensionAreaPage & { position?: number }
    const extensions: { adminPages: PositionedPage[], pageDataLists: PositionedPage[] }[] = []
    callHook('cwa:build:extend', (extension: typeof extensions[number]) => extensions.push(extension))

    const { adminPages, pageDataLists } = extensions[0]!
    const menu = areaSections([...adminPages, ...pageDataLists].sort((a, b) => (a.position ?? Infinity) - (b.position ?? Infinity) || 0))

    expect(menu.map(section => [section.label, section.pages.map(page => [page.label, page.path])])).toEqual([
      ['Sales', [['Orders', 'orders'], ['Coupons', 'coupons'], ['Sales report', 'sales']]],
      ['Cheeses', [['Cheeses', 'products']]],
      ['Reviews', [['Reviews', 'reviews']]],
      ['Payment methods', [['Payment methods', 'payment-methods']]],
    ])
  })

  it('names the products list and the products as the site does', async () => {
    const { nuxt, callHook } = await setup({ products: { label: { singular: 'cheese', plural: 'cheeses' } } })
    const extensions: { pageDataLists?: { label: string }[] }[] = []
    callHook('cwa:build:extend', (extension: { pageDataLists?: { label: string }[] }) => extensions.push(extension))

    expect(extensions[0]!.pageDataLists!.map(list => list.label)).toEqual(['Cheeses'])
    expect(nuxt.options.runtimeConfig.public.ecommerce?.productLabel).toEqual({ singular: 'cheese', plural: 'cheeses' })
  })

  it('makes the plural from the singular when the site gives only that, and calls them products by default', async () => {
    const named = await setup({ products: { label: { singular: 'book' } } })
    expect(named.nuxt.options.runtimeConfig.public.ecommerce?.productLabel).toEqual({ singular: 'book', plural: 'books' })

    const unnamed = await setup()
    expect(unnamed.nuxt.options.runtimeConfig.public.ecommerce?.productLabel).toEqual({ singular: 'product', plural: 'products' })
  })

  it('keeps the shop\'s own paths out of the page cache wherever the site puts them', async () => {
    const { callHook } = await setup({ basketPage: '/cart', checkoutPage: '/pay', accountPage: '/me' })
    const extensions: { pageCache?: Record<string, false> }[] = []
    callHook('cwa:build:extend', (extension: { pageCache?: Record<string, false> }) => extensions.push(extension))

    expect(extensions[0]!.pageCache).toEqual({ '/cart': false, '/pay': false, '/pay/**': false, '/me': false, '/me/**': false })
  })

  it('adds only the routes with parameters when the site\'s CWA pages hold the basket, checkout and account', async () => {
    const { pages } = await setup({ cwaPages: true, cwaLayout: 'main', layout: 'shop' })

    expect(pages.map(page => [page.name, page.path])).toEqual([
      ['ecommerce-checkout-complete', '/checkout/complete/:orderId'],
      ['ecommerce-account-order', '/account/orders/:orderId'],
      ['ecommerce-account-receipt', '/account/orders/:orderId/receipt'],
    ])
    expect(pages.every(page => page.meta?.layout === 'shop' && JSON.stringify(page.meta?.cwa) === JSON.stringify({ layout: 'main' }))).toBe(true)
  })

  it('still adds the order pages with CWA pages unless the orders section is switched off', async () => {
    const { pages } = await setup({ cwaPages: true, account: { menu: [{ section: 'dashboard' }, { section: 'orders', enabled: false }] } })

    expect(pages.map(page => page.name)).toEqual(['ecommerce-checkout-complete'])
  })
})
