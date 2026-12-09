import { addComponentsDir, createResolver, defineNuxtModule, hasNuxtModule } from '@nuxt/kit'
import { defu } from 'defu'
import type { OpayoEnvironment, OpayoPublicConfig } from './runtime/config'

export interface ModuleOptions {
  /** Which of Opayo's hosts serves `sagepay.js` when a method has no `sandbox` setting. */
  environment: OpayoEnvironment
  /** A `sagepay.js` URL to use instead of the environment's. */
  scriptUrl?: string
}

export const OPAYO_PROCESSOR = 'Opayo, part of Elavon'
export const OPAYO_GATEWAY = 'Opayo'

interface PaymentMethodOption {
  component: string
  available?: string
  payButton?: boolean
  payLabel?: string
}

export default defineNuxtModule<ModuleOptions>({
  meta: {
    name: '@cwa/nuxt-ecommerce-opayo',
    configKey: 'ecommerceOpayo',
    compatibility: { nuxt: '>=4.0.0' },
  },
  defaults: {
    environment: 'sandbox',
  },
  setup(options, nuxt) {
    const { resolve } = createResolver(import.meta.url)

    nuxt.options.runtimeConfig.public.ecommerceOpayo = defu(nuxt.options.runtimeConfig.public.ecommerceOpayo as Partial<OpayoPublicConfig> | undefined, {
      environment: options.environment,
      scriptUrl: options.scriptUrl ?? '',
    })

    nuxt.options.build.transpile.push(resolve('./runtime'))

    addComponentsDir({
      path: resolve('./runtime/components'),
      prefix: 'EcommerceOpayo',
      pathPrefix: false,
    })

    const builtIn: Record<string, PaymentMethodOption> = {
      'opayo:card': { component: resolve('./runtime/components/CardForm.vue'), payButton: true },
      'opayo:paypal': { component: resolve('./runtime/components/PayPalButton.vue') },
      'opayo:apple_pay': { component: resolve('./runtime/components/ApplePayButton.vue'), available: resolve('./runtime/apple-pay-available') },
      'opayo:google_pay': { component: resolve('./runtime/components/GooglePayButton.vue'), available: resolve('./runtime/google-pay-available') },
    }
    nuxt.hook('ecommerce:payment-methods', (methods: Record<string, string | PaymentMethodOption>) => {
      for (const [key, entry] of Object.entries(builtIn)) {
        methods[key] ??= entry
      }
    })

    nuxt.hook('modules:done', () => {
      if (!hasNuxtModule('@cwa/nuxt-ecommerce')) {
        throw new Error('@cwa/nuxt-ecommerce-opayo needs @cwa/nuxt-ecommerce: add it to the site\'s modules.')
      }
      const ecommerce = nuxt.options.runtimeConfig.public.ecommerce as { paymentProcessor?: string, paymentGateway?: string } | undefined
      if (ecommerce) {
        ecommerce.paymentProcessor ||= OPAYO_PROCESSOR
        ecommerce.paymentGateway ||= OPAYO_GATEWAY
      }
    })
  },
})

declare module '@nuxt/schema' {
  interface PublicRuntimeConfig {
    ecommerceOpayo: OpayoPublicConfig
  }
}
