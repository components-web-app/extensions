import { useRuntimeConfig } from '#imports'
import { accountHeadings, accountMenu, type AccountHeading, type AccountMenuEntry, type AccountPage } from '../account/sections'
import { DEFAULT_CARD_BRANDS, isCardBrand, type CardBrand } from '../payment/card-brands'

export interface ProductLabel {
  singular: string
  plural: string
}

export interface EcommercePublicConfig {
  locale: string
  currency: string
  apiUrl: string
  basketPath: string
  checkoutPath: string
  accountPath: string
  accountMenu: AccountMenuEntry[]
  accountHeadings: Record<AccountPage, AccountHeading>
  accountHomeLabel: string
  registerForm: string
  changePasswordForm: string
  vatLabel: string
  paymentProcessor: string
  paymentGateway: string
  cardBrands: string[]
  paymentInfoPath: string
  paymentInfoLabel: string
  paymentMerchantName: string
  downloadNotice: string
  receiptLabel: string
  commonCountries: string[]
  productLabel: ProductLabel
}

export type EcommerceConfig = Omit<EcommercePublicConfig, 'cardBrands'> & { cardBrands: CardBrand[] }

export function useEcommerceConfig(): EcommerceConfig {
  const config = useRuntimeConfig().public as unknown as {
    ecommerce?: Partial<EcommercePublicConfig>
    cwa?: { apiUrlBrowser?: string, apiUrl?: string }
  }
  const ecommerce = config.ecommerce ?? {}
  const accountPath = ecommerce.accountPath || '/account'
  return {
    locale: ecommerce.locale || 'en-GB',
    currency: ecommerce.currency || 'GBP',
    apiUrl: ecommerce.apiUrl || config.cwa?.apiUrlBrowser || config.cwa?.apiUrl || '',
    basketPath: ecommerce.basketPath || '/basket',
    checkoutPath: ecommerce.checkoutPath || '/checkout',
    accountPath,
    accountMenu: Array.isArray(ecommerce.accountMenu) ? ecommerce.accountMenu : accountMenu(accountPath),
    accountHeadings: accountHeadings(ecommerce.accountHeadings),
    accountHomeLabel: ecommerce.accountHomeLabel || 'Home',
    registerForm: ecommerce.registerForm || '',
    changePasswordForm: ecommerce.changePasswordForm || '',
    vatLabel: ecommerce.vatLabel || '',
    paymentProcessor: ecommerce.paymentProcessor || '',
    paymentGateway: ecommerce.paymentGateway || '',
    cardBrands: Array.isArray(ecommerce.cardBrands) ? ecommerce.cardBrands.filter(isCardBrand) : DEFAULT_CARD_BRANDS,
    paymentInfoPath: ecommerce.paymentInfoPath || '',
    paymentInfoLabel: ecommerce.paymentInfoLabel || '',
    downloadNotice: ecommerce.downloadNotice || '',
    receiptLabel: ecommerce.receiptLabel || 'Download receipt',
    commonCountries: Array.isArray(ecommerce.commonCountries) ? ecommerce.commonCountries : [],
    paymentMerchantName: ecommerce.paymentMerchantName || '',
    productLabel: {
      singular: ecommerce.productLabel?.singular || 'product',
      plural: ecommerce.productLabel?.plural || 'products',
    },
  }
}
