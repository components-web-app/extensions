# @cwa/nuxt-ecommerce-opayo

Opayo Pi payments for `@cwa/nuxt-ecommerce`: Opayo's drop-in card form, a PayPal button, Apple Pay and Google Pay. Pair
it with `components-web-app/ecommerce-opayo-bundle` on the API.

Status: alpha. Released from [components-web-app/extensions](https://github.com/components-web-app/extensions). It ships
a build (`dist/`) made with `@nuxt/module-builder`.

## Setup

```ts
export default defineNuxtConfig({
  modules: ['@cwa/nuxt-ecommerce', '@cwa/nuxt-ecommerce-opayo'],
  ecommerceOpayo: {
    environment: 'sandbox', // or 'live': which Opayo host serves sagepay.js when the method has no sandbox setting
    scriptUrl: '',          // optional sagepay.js URL to use instead
  },
})
```

The options are public runtime config, so a deployment sets `NUXT_PUBLIC_ECOMMERCE_OPAYO_ENVIRONMENT=live`. It must
match the API's Opayo methods. No key or secret is ever set here: the API holds them.

The build stops without `@cwa/nuxt-ecommerce`. The module adds `opayo:card`, `opayo:paypal`, `opayo:apple_pay` and
`opayo:google_pay` through `@cwa/nuxt-ecommerce`'s `ecommerce:payment-methods` hook, leaving any entry the site already
set under those keys. When the site leaves `ecommerce.payment.processor` and `gateway` empty, it sets them to
"Opayo, part of Elavon" and "Opayo" for the checkout's payment assurance.

## Methods
- **Card**: Opayo's drop-in card form, mounted with a merchant session key from
  `POST /orders/{id}/payments/prepare` (`{method}`), then "Pay £X": the card is tokenised to a `cardIdentifier`
  and sent as the payload of `POST /orders/{id}/payments`. `sagepay.js` comes from Opayo's sandbox or live host
  as the method's `sandbox` setting says (the `ecommerceOpayo` options when it has none, and `ecommerceOpayo.scriptUrl`
  always wins). A decline, a card error or a timed-out card form shows a message and mounts the form again with a new
  session key.
- **PayPal**: a PayPal button. The payment starts and the browser goes to PayPal's `https` page.
- **Apple Pay**: Apple's button, only where `ApplePaySession.canMakePayments()` is true. It opens the
  payment sheet for the order total, has the API validate the merchant (`prepare` with `validationUrl` and
  `domain`), and pays with Apple's payment data.
  `@cwa/nuxt-ecommerce` serves Apple's domain association file from the method's `applePayDomainAssociation`
  setting.
- **Google Pay**: Google's own button, only where `isReadyToPay` says yes. Google's script loads only
  when a Google Pay method is enabled. It pays with Google's token, tokenised for Opayo (`opayoelavon`).

## Components

| Component | Props | |
|---|---|---|
| `EcommerceOpayoCardForm` | method component props | Opayo's drop-in form. Exposes `payload()` (`tokenise()`) and `reset()` (`renew()`) |
| `EcommerceOpayoPayPalButton` | method component props, `label?`, `busyLabel?` | Class `ecommerce-paypal-button`; `--ecommerce-paypal` and `--ecommerce-paypal-radius` |
| `EcommerceOpayoApplePayButton` | method component props, `label?` | Apple's button (`-apple-pay-button`), class `ecommerce-apple-pay-button`; `--ecommerce-apple-pay-radius` where Apple's styling is not supported |
| `EcommerceOpayoGooglePayButton` | method component props, `buttonColor?` (`default`, `black`, `white`), `buttonType?` (`pay`) | Google's button in `ecommerce-google-pay__button` |

## API shapes
The Apple Pay and Google Pay components use these shapes from the Opayo bundle:
- **Apple Pay:** `publicConfig` may have `countryCode` (default `GB`) and `supportedNetworks` (default `visa`,
  `masterCard`, `amex`, `maestro`). `prepare` gets `{validationUrl, domain}` and returns
  `{merchantSessionKey, applePaySession}`; `applePaySession` goes to `completeMerchantValidation()` without `status`,
  `statusDetail` and `sessionValidationToken`. The payload is
  `{merchantSessionKey, paymentData, displayName, sessionValidationToken}` from Apple's token and the session.
- **Google Pay:** `publicConfig` is `{gatewayMerchantId, environment: 'TEST' | 'PRODUCTION'}`, and may have
  `merchantId` (Google's, needed in production), `countryCode` (default `GB`) and `allowedCardNetworks` (default
  `AMEX`, `MASTERCARD`, `VISA`). Auth methods are `PAN_ONLY` and `CRYPTOGRAM_3DS`. `prepare` returns
  `{merchantSessionKey}` and the payload is `{merchantSessionKey, token}`, where `token` is
  `paymentMethodData.tokenizationData.token`.

## Tests

```sh
pnpm test
```

Vitest with happy-dom against fakes of Opayo's drop-in, Apple's `ApplePaySession` and Google's payments client.
