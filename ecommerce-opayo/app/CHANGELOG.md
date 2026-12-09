# Changelog

## 0.1.0-alpha.1 (unreleased)

### Added
- Opayo payments for `@cwa/nuxt-ecommerce` 0.1.0-alpha.1, moved out of that module: `EcommerceOpayoCardForm` (`opayo:card`), `EcommerceOpayoPayPalButton` (`opayo:paypal`), `EcommerceOpayoApplePayButton` (`opayo:apple_pay`) and `EcommerceOpayoGooglePayButton` (`opayo:google_pay`), registered through the `ecommerce:payment-methods` hook without replacing a site's own entries.
- The `ecommerceOpayo` options `environment` and `scriptUrl`, which were `ecommerce.opayo.*`, as public runtime config (`NUXT_PUBLIC_ECOMMERCE_OPAYO_ENVIRONMENT`).
- Fills `ecommerce.payment.processor` and `gateway` with "Opayo, part of Elavon" and "Opayo" when the site leaves them empty.
- The build stops without `@cwa/nuxt-ecommerce`.
