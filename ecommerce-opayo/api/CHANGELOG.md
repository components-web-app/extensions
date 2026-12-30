# Changelog

## 0.1.0-alpha.11 (2026-12-30)

### Changed
- Needs `components-web-app/ecommerce-bundle` 0.1.0-alpha.11, which leaves `Idempotency-Key` to the API Components Bundle. A payment the gateway refuses or doesn't answer keeps its record.
- Every request to Opayo gives up after 30 seconds, and after 10 seconds without data.

## 0.1.0-alpha.10 (2026-12-27)

### Changed
- Needs `components-web-app/api-components-bundle` 2.0.0-beta.2 or later, as `components-web-app/ecommerce-bundle` does. Nothing else changes in this bundle.

## 0.1.0-alpha.9 (2026-12-23)

### Changed
- Needs `components-web-app/api-components-bundle` 2.0.0-beta.1 or later, as `components-web-app/ecommerce-bundle` does. Nothing else changes in this bundle.

## 0.1.0-alpha.8 (2026-12-20)

### Changed
- Released with `components-web-app/ecommerce-bundle` 0.1.0-alpha.8; nothing changes in this bundle.

## 0.1.0-alpha.7 (2026-12-20)

### Changed
- Released with `components-web-app/ecommerce-bundle` 0.1.0-alpha.7; nothing changes in this bundle.

## 0.1.0-alpha.6 (2026-12-19)

### Changed
- Released with `components-web-app/ecommerce-bundle` 0.1.0-alpha.6; nothing changes in this bundle.

## 0.1.0-alpha.5 (2026-12-19)

### Changed
- Released with `@cwa/nuxt-ecommerce-opayo` 0.1.0-alpha.5, whose admin needs `@cwa/nuxt` 2.0.0-alpha.62.
- Needs `components-web-app/api-components-bundle` 2.0.0-alpha.74 or later, as `components-web-app/ecommerce-bundle` does from this release. Nothing else changes in this bundle.

## 0.1.0-alpha.4 (2026-12-17)

### Breaking
- Needs `components-web-app/api-components-bundle` 2.0.0-alpha.70 or later (`Cwa\ApiBundle`), as `components-web-app/ecommerce-bundle` does from this release. Nothing else changes in this bundle.

## 0.1.0-alpha.3 (2026-12-15)

### Changed
- Released with `components-web-app/ecommerce-bundle` 0.1.0-alpha.3; nothing changes in this bundle.

## 0.1.0-alpha.2 (2026-12-14)

### Changed
- Released with `components-web-app/ecommerce-bundle` 0.1.0-alpha.2, which adds postage to orders; nothing changes in this bundle.

## 0.1.0-alpha.1 (2026-12-09)

### Added
- A refund Opayo refuses, or does not answer, reaches the admin as the core's 424 with Opayo's reason, and can then be recorded on the website only with the core's `recordOnly`.
- The `opayo` gateway for `components-web-app/ecommerce-bundle` 0.1.0-alpha.1, moved out of that bundle: Opayo Pi cards with 3-D Secure, PayPal, Apple Pay (Opayo-managed certificate) and Google Pay, with refunds, status lookups for the reconcile command and Test connection.
- `silverback_ecommerce_opayo` settings `sandbox_host` and `live_host`, which were `silverback_ecommerce.opayo.*`.
- The old 3-D Secure notification route, `POST /payments/{paymentId}/opayo/3ds` (`silverback_ecommerce_opayo_3ds`), in `@SilverbackEcommerceOpayoBundle/config/routes.php`.
- The container fails to build when `SilverbackEcommerceBundle` is not registered.
