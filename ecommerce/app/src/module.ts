import { addComponentsDir, addImportsDir, addPlugin, addServerHandler, addTemplate, createResolver, defineNuxtModule, extendPages, hasNuxtModule, resolveAlias } from '@nuxt/kit'
import { defu } from 'defu'
import type { EcommercePublicConfig, ProductLabel } from './runtime/composables/useEcommerceConfig'
import { DEFAULT_CARD_BRANDS, type CardBrand } from './runtime/payment/card-brands'
import { accountHeadings, accountMenu, ALWAYS_AVAILABLE_SECTIONS, disabledSections, type AccountHeadings, type AccountMenuOption, type AccountSection } from './runtime/account/sections'

export interface PaymentMethodComponentOption {
  /** Path of the method's component. */
  component: string
  /** Path of a module whose default export says whether the method can run here: `(method, { order }) => boolean | Promise<boolean>`. */
  available?: string
  /** Whether the checkout's Pay button takes the payment, through the component's exposed `payload()`. */
  payButton?: boolean
  /** The Pay button's text, `{amount}` replaced by the order total. */
  payLabel?: string
}

export type PaymentMethodComponents = Record<string, string | PaymentMethodComponentOption>

export interface ModuleOptions {
  /** Locale for prices, passed to `Intl.NumberFormat`. */
  locale: string
  /** ISO 4217 code used when a price has none, matching the bundle's `currency`. */
  currency: string
  /** The API's browser URL, e.g. `https://example.com/_api`. Empty means `runtimeConfig.public.cwa.apiUrlBrowser`. */
  apiUrl: string
  /** Path of the basket page, or `false` to leave the page to the site. */
  basketPage: string | false
  /** Path of the checkout page (its confirmation is `<path>/complete/<orderId>`), or `false` to leave both to the site. */
  checkoutPage: string | false
  /** Path of the account pages (dashboard, orders, an order and its receipt), or `false` to leave them to the site. */
  accountPage: string | false
  /**
   * The site's own CWA pages hold the basket, checkout and account, each with the module's EcommerceBasket,
   * EcommerceCheckout or EcommerceAccount component at `basketPage`, `checkoutPage` and `accountPage` (and an
   * EcommerceAccount page per account section). The module then adds only the routes with parameters: the checkout's
   * confirmation and an order with its receipt.
   */
  cwaPages?: boolean
  account?: {
    /** The account menu, in order: each section with its label, or `enabled: false` to drop the section and its pages. */
    menu?: AccountMenuOption[]
    /** Each account page's heading and sub-heading, such as `{ orders: { subtitle: 'Browse your orders' } }`. */
    headings?: AccountHeadings
    /** The first breadcrumb's label, linking to the home page. Defaults to `Home`. */
    homeLabel?: string
    /** Shown with an order's download buttons, such as what downloading means for cancelling the order. */
    downloadNotice?: string
    receiptLabel?: string
  }
  products?: {
    /** What the site calls its products, as written mid-sentence, such as `{ singular: 'book', plural: 'books' }`. The plural defaults to the singular with an `s`. */
    label?: { singular?: string, plural?: string }
  }
  /** Two-letter codes of the countries listed first in address forms, in this order. New addresses start on the first. */
  commonCountries?: string[]
  /** IRI of a CWA form using `UserRegisterType`, for creating an account in the checkout. Empty offers sign-in only. */
  registerForm: string
  /** IRI of a CWA form using `ChangePasswordType`, for the account's Change password page. Empty leaves the page out. */
  changePasswordForm?: string
  /** The site's VAT wording under the totals, such as `VAT: zero-rated`. */
  vatLabel: string
  /** What the checkout's Pay step says about the payment. */
  payment: {
    /** Who processes card payments, as in "Payments are processed by …", also named when an admin records a refund on the website only. Empty leaves the sentence out. */
    processor?: string
    /** Whose secure card form the customer types into, as in "Your card details go straight to …'s secure form". Empty leaves the sentence out. */
    gateway?: string
    /** The accepted card marks to show, in order: `visa`, `mastercard`, `maestro`, `amex`. Defaults to Visa and Mastercard. */
    cardBrands?: CardBrand[]
    /** Path of the site's privacy or payments page, linked from the Pay step. Empty shows no link. */
    infoPath?: string
    /** The link's text. Empty means "How we handle your payment". */
    infoLabel?: string
    /** Who the customer pays, shown on wallet payment sheets such as Apple Pay and Google Pay. */
    merchantName?: string
  }
  /** Payment method components by `<gatewayFactory>:<kind>`, or `<kind>` for any gateway, added to or replacing the built-in ones. */
  paymentMethods?: PaymentMethodComponents
  /** Nuxt layout for the module's pages. */
  layout?: string
  /** Reference of the CWA layout whose components (such as the header and footer groups) the module's pages show. */
  cwaLayout?: string
  /** The site's components for a page's slots, by page and slot name, e.g. `{ basket: { header: '~/components/BasketHeader.vue' } }`. */
  slots?: Record<string, Record<string, string>>
}

function slotsModule(slots: Record<string, Record<string, string>>): string {
  const imports: string[] = []
  const pages = Object.entries(slots).map(([page, components]) => {
    const entries = Object.entries(components).map(([slot, path]) => {
      const name = `s${imports.length}`
      imports.push(`import ${name} from ${JSON.stringify(resolveAlias(path))}`)
      return `${JSON.stringify(slot)}:${name}`
    })
    return `${JSON.stringify(page)}:{${entries.join(',')}}`
  })
  return `${imports.map(line => `${line}\n`).join('')}export default {${pages.join(',')}}\n`
}

function productLabel(label: { singular?: string, plural?: string } | undefined): ProductLabel {
  const singular = label?.singular?.trim() || 'product'
  return { singular, plural: label?.plural?.trim() || `${singular}s` }
}

function capitalised(text: string) {
  return text.charAt(0).toUpperCase() + text.slice(1)
}

function shopPageCache({ basketPage, checkoutPage, accountPage }: Pick<ModuleOptions, 'basketPage' | 'checkoutPage' | 'accountPage'>): Record<string, false> {
  return Object.fromEntries([
    ...(basketPage ? [basketPage] : []),
    ...(checkoutPage ? [checkoutPage, `${checkoutPage}/**`] : []),
    ...(accountPage ? [accountPage, `${accountPage}/**`] : []),
  ].map(path => [path, false]))
}

function paymentMethodsModule(entries: PaymentMethodComponents): string {
  const imports: string[] = []
  let components = 0
  let checks = 0
  const registered = Object.entries(entries).map(([key, entry]) => {
    const option = typeof entry === 'string' ? { component: entry } : entry
    const parts: string[] = []
    const component = `c${components++}`
    imports.push(`import ${component} from ${JSON.stringify(resolveAlias(option.component))}`)
    parts.push(`component:${component}`)
    if (option.available) {
      const check = `a${checks++}`
      imports.push(`import ${check} from ${JSON.stringify(resolveAlias(option.available))}`)
      parts.push(`available:${check}`)
    }
    if (option.payButton !== undefined) {
      parts.push(`payButton:${option.payButton ? 'true' : 'false'}`)
    }
    if (option.payLabel) {
      parts.push(`payLabel:${JSON.stringify(option.payLabel)}`)
    }
    return `${JSON.stringify(key)}:{${parts.join(',')}}`
  })
  return `${imports.map(line => `${line}\n`).join('')}export default {${registered.join(',')}}\n`
}

export default defineNuxtModule<ModuleOptions>({
  meta: {
    name: '@cwa/nuxt-ecommerce',
    configKey: 'ecommerce',
    compatibility: { nuxt: '>=4.0.0' },
  },
  defaults: {
    locale: 'en-GB',
    currency: 'GBP',
    apiUrl: '',
    basketPage: '/basket',
    checkoutPage: '/checkout',
    accountPage: '/account',
    cwaPages: false,
    registerForm: '',
    changePasswordForm: '',
    vatLabel: '',
    payment: {},
  },
  setup(options, nuxt) {
    const { resolve } = createResolver(import.meta.url)
    const available: AccountSection[] = [...ALWAYS_AVAILABLE_SECTIONS, ...(options.changePasswordForm ? ['password' as const] : [])]
    const menu = accountMenu(options.accountPage || '/account', options.account?.menu, available)
    const offered = new Set(menu.map(entry => entry.section))
    const products = productLabel(options.products?.label)

    addServerHandler({ route: '/.well-known/apple-developer-merchantid-domain-association', handler: resolve('./runtime/server/apple-pay-domain-association') })

    nuxt.options.runtimeConfig.public.ecommerce = defu(nuxt.options.runtimeConfig.public.ecommerce as Partial<EcommercePublicConfig> | undefined, {
      locale: options.locale,
      currency: options.currency,
      apiUrl: options.apiUrl,
      basketPath: options.basketPage || '/basket',
      checkoutPath: options.checkoutPage || '/checkout',
      accountPath: options.accountPage || '/account',
      accountMenu: menu,
      accountHeadings: accountHeadings(options.account?.headings),
      accountHomeLabel: options.account?.homeLabel ?? 'Home',
      registerForm: options.registerForm,
      changePasswordForm: options.changePasswordForm || '',
      vatLabel: options.vatLabel,
      paymentProcessor: options.payment.processor ?? '',
      paymentGateway: options.payment.gateway ?? '',
      cardBrands: options.payment.cardBrands ?? DEFAULT_CARD_BRANDS,
      paymentInfoPath: options.payment.infoPath ?? '',
      paymentInfoLabel: options.payment.infoLabel ?? '',
      downloadNotice: options.account?.downloadNotice ?? '',
      receiptLabel: options.account?.receiptLabel ?? '',
      commonCountries: options.commonCountries ?? [],
      paymentMerchantName: options.payment.merchantName ?? '',
      productLabel: products,
    })

    nuxt.options.build.transpile.push(resolve('./runtime'))

    nuxt.hook('cwa:build:extend', (register) => {
      register({
        name: '@cwa/nuxt-ecommerce',
        prefix: 'Ecommerce',
        label: 'E-commerce',
        description: 'Orders, coupons, sales, reviews, payment methods and products.',
        icon: 'lucide:shopping-cart',
        dir: resolve('./runtime/cwa'),
        pageCache: shopPageCache(options),
        adminPages: [
          { path: 'orders', label: 'Orders', group: 'Sales', position: 1, file: resolve('./runtime/admin/orders.vue'), item: resolve('./runtime/admin/order.vue') },
          { path: 'coupons', label: 'Coupons', group: 'Sales', position: 2, file: resolve('./runtime/admin/coupons.vue'), item: resolve('./runtime/admin/coupon.vue') },
          { path: 'sales', label: 'Sales report', group: 'Sales', position: 3, file: resolve('./runtime/admin/sales.vue') },
          { path: 'reviews', label: 'Reviews', file: resolve('./runtime/admin/reviews.vue'), item: resolve('./runtime/admin/review.vue') },
          { path: 'payment-methods', label: 'Payment methods', file: resolve('./runtime/admin/payment-methods.vue'), item: resolve('./runtime/admin/payment-method.vue') },
        ],
        counts: resolve('./runtime/admin/counts'),
        pageDataTabs: [
          { key: 'formats', label: 'Formats and prices', file: resolve('./runtime/admin/ProductFormats.vue'), forTypesWithProperty: 'variants' },
        ],
        pageDataLists: [
          { path: 'products', label: capitalised(products.plural), position: 4, forTypesWithProperty: 'variants', columns: [{ label: 'From', file: resolve('./runtime/admin/ProductPriceColumn.vue') }] },
        ],
      })
    })

    nuxt.hook('modules:done', () => {
      if (!hasNuxtModule('@cwa/nuxt')) {
        throw new Error('@cwa/nuxt-ecommerce needs @cwa/nuxt: add the @cwa/nuxt module or layer to the site.')
      }
    })

    const pageSlots = options.slots ?? {}
    const slotsTemplate = addTemplate({ filename: 'ecommerce-slots.mjs', getContents: () => slotsModule(pageSlots) })
    nuxt.options.alias['#ecommerce-slots'] = slotsTemplate.dst
    addTemplate({
      filename: 'ecommerce-slots.d.mts',
      write: true,
      getContents: () => `declare const slots: Record<string, Record<string, import('vue').Component> | undefined>\nexport default slots\n`,
    })

    const paymentMethods: PaymentMethodComponents = { ...options.paymentMethods }
    nuxt.hook('modules:done', async () => {
      await nuxt.callHook('ecommerce:payment-methods', paymentMethods)
    })
    const methodsTemplate = addTemplate({ filename: 'ecommerce-payment-methods.mjs', getContents: () => paymentMethodsModule(paymentMethods) })
    nuxt.options.alias['#ecommerce-payment-methods'] = methodsTemplate.dst
    addTemplate({
      filename: 'ecommerce-payment-methods.d.mts',
      write: true,
      getContents: () => `declare const methods: import(${JSON.stringify(resolve('./runtime/payment/registry'))}).PaymentMethodRegistry\nexport default methods\n`,
    })

    addImportsDir(resolve('./runtime/composables'))
    addComponentsDir({
      path: resolve('./runtime/components'),
      prefix: 'Ecommerce',
      pathPrefix: false,
    })
    addPlugin({ src: resolve('./runtime/plugins/basket-session.client'), mode: 'client' })

    const meta = {
      ...(options.cwaLayout ? { cwa: { layout: options.cwaLayout } } : {}),
      ...(options.layout ? { layout: options.layout } : {}),
    }
    const { basketPage, checkoutPage, accountPage } = options
    const disabled = disabledSections(options.account?.menu)
    const modulePages = !options.cwaPages
    extendPages((pages) => {
      if (basketPage && modulePages) {
        pages.push({ name: 'ecommerce-basket', path: basketPage, file: resolve('./runtime/pages/basket.vue'), meta })
      }
      if (checkoutPage) {
        if (modulePages) {
          pages.push({ name: 'ecommerce-checkout', path: checkoutPage, file: resolve('./runtime/pages/checkout.vue'), meta })
        }
        pages.push({ name: 'ecommerce-checkout-complete', path: `${checkoutPage}/complete/:orderId`, file: resolve('./runtime/pages/checkout-complete.vue'), meta })
      }
      if (accountPage) {
        if (modulePages) {
          pages.push({ name: 'ecommerce-account', path: accountPage, file: resolve('./runtime/pages/account.vue'), meta })
        }
        for (const section of ['profile', 'password', 'addresses'] as const) {
          if (modulePages && offered.has(section)) {
            pages.push({ name: `ecommerce-account-${section}`, path: `${accountPage}/${section}`, file: resolve(`./runtime/pages/account-${section}.vue`), meta })
          }
        }
        if (!disabled.has('orders')) {
          if (modulePages) {
            pages.push({ name: 'ecommerce-account-orders', path: `${accountPage}/orders`, file: resolve('./runtime/pages/account-orders.vue'), meta })
          }
          pages.push({ name: 'ecommerce-account-order', path: `${accountPage}/orders/:orderId`, file: resolve('./runtime/pages/account-order.vue'), meta })
          pages.push({ name: 'ecommerce-account-receipt', path: `${accountPage}/orders/:orderId/receipt`, file: resolve('./runtime/pages/account-receipt.vue'), meta })
        }
      }
    })
  },
})

declare module '@nuxt/schema' {
  interface PublicRuntimeConfig {
    ecommerce: EcommercePublicConfig
  }
  interface NuxtHooks {
    'ecommerce:payment-methods': (methods: PaymentMethodComponents) => void | Promise<void>
  }
}
