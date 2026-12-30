# Changelog

## 0.1.0-alpha.11 (2026-12-30)

### Changed
- Needs `@cwa/nuxt` 2.0.0-beta.3 or later, as `@cwa/nuxt-ecommerce` does. Nothing else changes in this module.

## 0.1.0-alpha.10 (2026-12-27)

### Changed
- Needs `@cwa/nuxt` 2.0.0-beta.2 or later, as `@cwa/nuxt-ecommerce` does. Nothing else changes in this module.

## 0.1.0-alpha.9 (2026-12-23)

### Changed
- Needs `@cwa/nuxt` 2.0.0-beta.1 or later. It has the same code as alpha.89, and nothing else changes in this module.

## 0.1.0-alpha.8 (2026-12-20)

### Changed
- Released with `@cwa/nuxt-ecommerce` 0.1.0-alpha.8; nothing changes in this module.

## 0.1.0-alpha.7 (2026-12-20)

### Changed
- Released with `@cwa/nuxt-ecommerce` 0.1.0-alpha.7; nothing changes in this module.

## 0.1.0-alpha.6 (2026-12-19)

### Changed
- `extension.json` asks for `@cwa/nuxt` 2.0.0-alpha.66, as `@cwa/nuxt-ecommerce` does; nothing changes in this module.

## 0.1.0-alpha.5 (2026-12-19)

### Changed
- `extension.json` asks for `@cwa/nuxt` 2.0.0-alpha.62 and api-components-bundle 2.0.0-alpha.74, as `@cwa/nuxt-ecommerce` does; nothing changes in this module.

## 0.1.0-alpha.4 (2026-12-17)

### Changed
- Released with `@cwa/nuxt-ecommerce` 0.1.0-alpha.4; nothing changes in this module.

## 0.1.0-alpha.3 (2026-12-15)

### Changed
- `package.json` names its repository (`components-web-app/extensions`, with its folder), which npm needs to check the package's provenance.
- Released with `@cwa/nuxt-ecommerce` 0.1.0-alpha.3; nothing changes in this module.

## 0.1.0-alpha.2 (2026-12-14)

### Changed
- Released with `@cwa/nuxt-ecommerce` 0.1.0-alpha.2, which adds postage to orders; nothing changes in this module.

## 0.1.0-alpha.1 (2026-12-09)

### Added
- Opayo payments for `@cwa/nuxt-ecommerce` 0.1.0-alpha.1, moved out of that module: `EcommerceOpayoCardForm` (`opayo:card`), `EcommerceOpayoPayPalButton` (`opayo:paypal`), `EcommerceOpayoApplePayButton` (`opayo:apple_pay`) and `EcommerceOpayoGooglePayButton` (`opayo:google_pay`), registered through the `ecommerce:payment-methods` hook without replacing a site's own entries.
- The `ecommerceOpayo` options `environment` and `scriptUrl`, which were `ecommerce.opayo.*`, as public runtime config (`NUXT_PUBLIC_ECOMMERCE_OPAYO_ENVIRONMENT`).
- Fills `ecommerce.payment.processor` and `gateway` with "Opayo, part of Elavon" and "Opayo" when the site leaves them empty.
- The build stops without `@cwa/nuxt-ecommerce`.
- The package publishes a build, `dist/`, made with `@nuxt/module-builder` (`module.mjs`, `types.d.mts`, and the runtime as `.js` with its `.vue` files), since Nitro does not transpile TypeScript in `node_modules`.
