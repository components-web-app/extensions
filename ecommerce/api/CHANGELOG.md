# Changelog

## 0.1.0-alpha.11 (2026-12-30)

### Changed
- Needs the `components-web-app/api-components-bundle` 2.0.0-beta.6 or later, which stores the first response to each `Idempotency-Key`. The API Components Bundle now handles the key for `POST /checkout` and `POST /orders/{id}/payments`: a retry gets the first response again, including the 422 or 502 for a payment the gateway refused or didn't answer. A request refused before anything is saved, such as the 409 for a payment already in progress or a validation 422, isn't stored, so a retry with that key is checked again. The key must be a UUID, or the request is a 400. The same key with a different request, or from another customer, is a 422.
- A payment is saved first, and the gateway is called only after that save commits, outside any database transaction. A payment the gateway refuses or doesn't answer keeps its `failed` or `pending` record, and a retry with the same key never calls the gateway again.
- Order and payment events wait for the API Components Bundle's transaction to commit, and are dropped if it rolls back.
- `ecommerce:payments:reconcile` no longer removes idempotency keys; the API Components Bundle's `cwa:api:purge-idempotency-keys` does.

### Fixed
- On `components-web-app/api-components-bundle` 2.0.0-beta.4 or later, 0.1.0-alpha.10 lost the record of a payment the gateway refused or didn't answer: the API Components Bundle runs a request with an `Idempotency-Key` in a transaction, and the error rolled the payment back. This release keeps it.

### Removed
- The bundle's own idempotency store and its `ecommerce_idempotency_record` table. Run `doctrine:migrations:diff` and apply the migration: it drops that table and adds the API Components Bundle's new columns.

## 0.1.0-alpha.10 (2026-12-27)

### Changed
- Needs `components-web-app/api-components-bundle` 2.0.0-beta.2 or later. Nothing else changes in this bundle. Upgrading the API Components Bundle needs a database migration: follow its UPGRADE.md.

### Warning
- Keep `components-web-app/api-components-bundle` below 2.0.0-beta.4 with this release. From 2.0.0-beta.4, a payment the gateway refuses or doesn't answer leaves no record. Use 0.1.0-alpha.11 with 2.0.0-beta.6 instead.

## 0.1.0-alpha.9 (2026-12-23)

### Changed
- Needs `components-web-app/api-components-bundle` 2.0.0-beta.1 or later. It has the same code as alpha.82, and nothing else changes in this bundle.

## 0.1.0-alpha.8 (2026-12-20)

### Changed
- Released with `@cwa/nuxt-ecommerce` 0.1.0-alpha.8; nothing changes in this bundle.

## 0.1.0-alpha.7 (2026-12-20)

### Added
- `GET /shop_status` (admins only): `appOriginProblem` says what to set when the shop's web address is missing or invalid, or is null.

### Changed
- The settings `cwa add` installs take the shop's address from the site's own (`BROWSER_SERVER_NAME`), so a new shop needs no `ECOMMERCE_APP_ORIGIN`. Setting it still overrides the address. A shop already installed keeps its settings file.
- A missing `ECOMMERCE_APP_ORIGIN` is reported with what to set, not as "Environment variable not found". An order is still paid without it, but its emails are not sent. No migration.

## 0.1.0-alpha.6 (2026-12-19)

### Added
- `GET /product_reviews` takes `search` (part of the title, comment or author name, whatever the case) and `order[createdAt]` or `order[rating]`. Newest first is still the default. No migration.
- `GET /reports/sales/summary?compare=previous` gives the previous period's `series` beside its `totals`.

## 0.1.0-alpha.5 (2026-12-19)

### Changed
- Released with `@cwa/nuxt-ecommerce` 0.1.0-alpha.5, whose admin needs `@cwa/nuxt` 2.0.0-alpha.62.
- Needs `components-web-app/api-components-bundle` 2.0.0-alpha.74 or later.

### Fixed
- Starting a payment, download links and other actions no longer answer 500 with API Platform 5.1, which api-components-bundle 2.0.0-alpha.74 fixes.

## 0.1.0-alpha.4 (2026-12-17)

### Breaking
- Needs `components-web-app/api-components-bundle` 2.0.0-alpha.70 or later, which renames that bundle to `Cwa\ApiBundle` with no aliases. `AbstractProduct` and the other entities, the CWA components and the customer now use `Cwa\ApiBundle\…`. The bundle reads the API bundle's `cwa_api` config (was `silverback_api_components`), and emails extend `@CwaApi/emails/_template.html.twig`. A site's user must extend `Cwa\ApiBundle\Entity\User\AbstractUser`. Update the site to template 2.0.0-alpha.69 (api-components-bundle 2.0.0-alpha.70) with this release. Tables, routes and API paths are unchanged.

## 0.1.0-alpha.3 (2026-12-15)

### Added
- The method an imported payment was taken with (#3). `PaymentSnapshot` takes optional `kind` (`Card` by default), `methodCode` and `methodName`, so the payment report groups the payment by its method rather than the import gateway, and it is labelled by its card or else its method name. A snapshot without them imports as before.
- `OrderImporter::correctPayment()` corrects an imported order's payment, paid or refunded: its kind, method code and name, card type, last four digits and label. It refuses a payment taken through an installed gateway. No schema change.

## 0.1.0-alpha.2 (2026-12-14)

### Added
- Postage on orders (#2). `Order` has `postage` (new column `ecommerce_order.postage`, default 0), included in its `total` (lines, less discount, plus postage), and `refundedPostage`. `OrderSnapshot` takes `postage`, so imported orders keep theirs to the penny; an imported refunded order, or one `recordRefund()` marks refunded, gives it back too.
- Refunds can give postage back: `POST /orders/{id}/refund` takes `postage`, up to what is left of it (422 otherwise), and `lines` may be empty to refund postage only. An empty body refunds everything left, postage included, and an order becomes `refunded` only once its postage is. `OrderRefund` has `postage` (new column `ecommerce_order_refund.postage`, default 0), included in its `amount`; its constructor takes it last.
- The sales summary's `totals` add `postage`: charged on the period's orders, less postage refunded in it. Net revenue and `PaymentReport` include postage; the rows of `GET /reports/sales` (`SalesReport`) never do.
- Receipts (`postage`), receipt PDFs, order and refund emails show postage as its own line when there is any, with VAT at the shop's `vat_rate`. `Model\Receipt` takes `postage` last, 0 by default, and each of its `refunds` has `postage`.

### Changed
- `RefundInput::$lines` may be an empty list, as long as postage is refunded; a refund of nothing is still a 422 (`Choose at least one product to refund.`).

## 0.1.0-alpha.1 (2026-12-09)

### Breaking
- The shop keeps its own customer: `Entity\Customer` (new table `ecommerce_customer`: `id`, `user_id` unique and deleted with the user, `created_at`), linked one-to-one to the site's CWA user and created the first time a signed-in user needs one (a basket, checkout, saved address or review, or signing in with a guest basket). `Order::$customer`, `Basket::$customer`, `CustomerAddress::$customer`, `DownloadEntitlement::$customer` and `ProductReview::$author` point at it, as do `Checkout::placeOrder()`, `CheckoutCustomerResolverInterface::resolve()`, `CouponUsageInterface::countUsesBy()`, `DownloadAccessCheckerInterface::check()`, `DownloadLinks::isForCustomer()`, `ReviewRateLimiter::consume()` and `OrderSnapshot::$customer`. `Model\CustomerInterface` and the `customer_class` setting are removed; the user class is the API Components Bundle's `user.class_name`, or the new `user_class` setting, and must extend its `AbstractUser`. `Customer\CurrentCustomer::get()` returns the signed-in user's `Customer` (created if needed), `find()` returns it without creating one, and `of($user)` replaces `managed()`. `Model\NewsletterSubscriberInterface` no longer extends `CustomerInterface`: the site's user implements it on its own (`getEmailAddress()`, `isSubscribedToNewsletter()`). Each customer foreign key now references `ecommerce_customer`: an existing site creates a customer for each user with shop data, with the user's own id, before the foreign keys are re-added, so no other row changes. The README's Upgrading section has the migration.
- Opayo moves to its own bundle, `components-web-app/ecommerce-opayo-bundle` (`Silverback\EcommerceOpayoBundle`). This bundle now has only the `offline` gateway. A site taking Opayo payments requires that package, registers `SilverbackEcommerceOpayoBundle`, moves `silverback_ecommerce.opayo.sandbox_host` and `live_host` to `silverback_ecommerce_opayo`, and imports `@SilverbackEcommerceOpayoBundle/config/routes.php` under the same prefix as this bundle's routes for the old `POST /payments/{paymentId}/opayo/3ds` address. `Payment\Opayo\OpayoGatewayFactory` and `OpayoPiGateway` become `Silverback\EcommerceOpayoBundle\OpayoGatewayFactory` and `OpayoPiGateway`, `Controller\OpayoThreeDsController` becomes `Silverback\EcommerceOpayoBundle\Controller\OpayoThreeDsController`, and the HTTP client service `silverback_ecommerce.opayo.http_client` becomes `silverback_ecommerce_opayo.http_client`. The gateway's name (`opayo`), settings, stored methods and the 3-D Secure route's name are unchanged.
- The package is versioned from 0.1.0-alpha.1 and released from the `components-web-app/extensions` repository.
- `OrderRefundedEvent` carries the `OrderRefund` and is also dispatched for a part refund. A refund the provider refuses, or that throws because the provider cannot be reached, is a 424 with its reason (no longer a 502, or a 422), so a client can tell it from a refund that cannot be made and offer to record it only. `PaymentManager::refund()` takes the recording admin's identifier as its third argument.
- Products are CWA page data: the `Product` entity and `/products` are replaced by `Entity\AbstractProduct`, which the site's page data class extends and names in the new required `product_class` setting. It keeps `active`, `averageRating`, `reviewCount` and `variants`; the title is the page data's, and the slug is gone (the page data's route is the product's page). A product not on sale is still readable, with no `variants` for visitors. `ProductVariant::$product` and `ProductReview::$product` point at the site's class. The API docs describe them, and any other property typed as `AbstractProduct`, as the site's class. The `ecommerce_product` table is no longer mapped.
- The API Components Bundle 2.0.0-alpha.48 or later is required: the bundle builds on CWA, and its tests boot it. Alpha.48 stops a to-many association on page data (a product's `variants`) being treated as a component slot.
- `emails.from` is removed: every email is sent from the API Components Bundle's `MAILER_EMAIL`.
- `PreparingGatewayInterface::prepare()` takes a `PrepareContext` (the Apple Pay `domain`), and `StartContext` carries the customer's `clientIp`.
- Payments go through admin-managed payment methods and gateway factories. The `opayo` settings are now only `sandbox_host` and `live_host`; the vendor name, integration key and password are a payment method's `gatewayConfig`, set with `ecommerce:payment-method:configure`, and `OPAYO_*` variables are no longer read. Payments record the gateway `opayo`, no longer `opayo_pi`.
- `POST /orders/{id}/payments/opayo/session` is replaced by `POST /orders/{id}/payments/prepare` with `{method}`, which returns `{method, clientData}`.
- A payment's `method` (card or PayPal) is serialized as `kind`.
- `POST /orders/{id}/payments` takes `{method, payload, browser, immediateAccessConsent, termsAccepted}`, where `method` is a payment method's code and `payload` is the gateway's own input (for an Opayo card, `{merchantSessionKey, cardIdentifier}`). The response is `{paymentId, status, statusDetail, action}`, with `action` `null` or `{type, url, fields, data}` in place of `acsUrl`, `cReq` and `redirectUrl`. A gateway's field errors are violations under `payload.`. The agreements under `checkout` apply to every kind of method, offline included. `Model\CardPaymentInput` is now `Model\StartPaymentInput`.
- `RedirectPaymentGatewayInterface` is removed and `PaymentGatewayInterface` is now `Payment\Gateway\PaymentGatewayInterface`, built by a gateway factory, returning `GatewayResult` (with `GatewayOutcome`, also moved to `Payment\Gateway`) and extended by capability interfaces. `Model\PaymentMethod` is now `Model\PaymentMethodKind`.

### Added
- Record-only refunds: `POST /orders/{id}/refund` takes `recordOnly` (default false) to record a refund the admin made at the payment provider themselves, without calling it, for imported orders, gateways that cannot refund, and refunds the provider refused or could not be reached for. A record-only refund needs a `reason` and the `refundedTotal` the admin saw, and is otherwise like any refund. `OrderRefund` adds `recordedOnly` and `recordedBy` (admins only; new columns `ecommerce_order_refund.recorded_only`, default false, and `recorded_by`), and an admin reading one order gets `refundableThroughProvider`.
- `Report\PaymentReport::rows($from, $until)`: what was taken and given back by payment method and currency (`Report\PaymentReportRow`: `kind` `sale` or `refund`, `method`, `currency`, `amount` in minor units). It covers the same orders and periods as `SalesReport`: an order's total when it was paid, and each refund when it was made, both under the payment that paid the order (`PaymentReport::payingPayment()`, its earliest completed payment for the order's amount, refunded or not). A payment with no method code counts under its gateway, and orders with nothing to pay add nothing. It has no endpoint.
- `cwa add ecommerce` creates the site's product page data class, `App\Entity\ProductPageData` (`src/Entity/ProductPageData.php`, extending `Entity\AbstractProduct`, table `product_page_data`), and its `product_class` setting names it. The bundle's tests boot the test app with it as the product.
- Payments keep the provider's own answer when it does not take one, as `gatewayMessage`, which only admins see (`GatewayResult::withAdminMessage()`). Adds the `ecommerce_payment.gateway_message` column.
- Part refunds: `POST /orders/{id}/refund` takes `lines`, `reason`, `note`, `removeDownloads` and `refundedTotal`. Orders have `refunds` and `refundedTotal`, and their lines `position` and `refundedAmount`. The reports count each refund when it was made. Adds the `ecommerce_order_refund` and `ecommerce_order_refund_line` tables and `ecommerce_order.refunded_total`: a site with refunded orders must add a refund for each, or its reports lose them.
- Receipt PDFs: `GET /orders/{id}/receipt/pdf`, and `/orders/{id}/refunds/{number}/receipt/pdf` for each refund's own receipt (`<order number>-R1`), also attached to the order confirmation and refund emails. The receipt endpoint adds `vatRate`, `vat`, each line's `vat`, `pdfUrl` and `refunds`. New `receipt.vat_rate` setting (default 0). Requires `dompdf/dompdf`.
- Each order keeps the seller and VAT details its receipt was issued with. Adds the `ecommerce_order.receipt_details` column; orders without it show today's settings.
- The shop's emails use the API Components Bundle's email template, logo and site name.
- `GET /reports/sales/summary` (admins only, `private, no-store`): a period's net revenue, orders, units, refunds and average order value in the shop's currency, a daily (or, over 92 days, monthly) series of net revenue and refunds with empty points at zero, and with `compare=previous` the totals of the period before. It takes the sales report's `month`, or `from` and `to`, read by the new `State\ReportPeriodReader`.
- `GET /reports/sales` (admins only): units, gross, discount and net per variant over `month` or `from` and `to`, sold on its own or in a bundle (a bundle counted through its components' allocations), with refunds as negative `refund` rows in the period they were refunded in. `Accept: text/csv` returns the same rows as CSV. Both are `private, no-store`. The new `reports.timezone` setting (default `UTC`) is the timezone the period is read in.
- `GET /payment_methods` takes `search` (part of the name, whatever the case) and `order[position]` or `order[name]` (`asc` or `desc`), for the admin list.
- Apple Pay and Google Pay through Opayo Pi: `apple_pay` and `google_pay` methods on the `opayo` gateway. Apple Pay prepares an Opayo Apple Pay session (`{merchantSessionKey, applePaySession}`, optional `domain` on the prepare input) and takes `{merchantSessionKey, paymentData, displayName, sessionValidationToken}`; Google Pay prepares `{merchantSessionKey}`, takes `{merchantSessionKey, token}`, shows `publicConfig` `{gatewayMerchantId, environment, merchantId}` from the new `googlePayGatewayMerchantId`, `googlePayMerchantId` and `googlePayEnvironment` settings, and can be 3-D Secure challenged.
- `GET /apple-pay/domain-association` serves the enabled Apple Pay method's `applePayDomainAssociation` setting as `text/plain` (public, five minutes), or 404.
- Gateway settings can apply to some kinds only (`GatewayConfigField::$kinds`, listed in `GET /payment_gateways`) and be `text`; factories can shape `publicConfig` (`PublicConfigGatewayFactoryInterface`) and validate settings together (`ValidatingGatewayFactoryInterface`).
- `NewsletterPreferenceChangedEvent` (`subscribed`, `unsubscribed` or `email_changed`, with the previous email address), dispatched after a flush that changes the newsletter choice or a subscriber's email of a customer implementing `Model\NewsletterSubscriberInterface`. `Customer\NewsletterPreferenceTracker::suspend()` saves changes without it.
- Review requests: `ecommerce:orders:request-reviews [--limit]` asks each paid order once, `review_requests.delay_days` (default 30) after payment, through `Review\ReviewRequestSenderInterface`. The default `MailerReviewRequestSender` sends the new `review_request` email. Orders more than `review_requests.window_days` (default 30) past due are skipped. `Order::$reviewRequestState` (`pending`, `sent`, `skipped`) and `$reviewRequestedAt`, not serialised; adds the `ecommerce_order.review_request_state` and `review_requested_at` columns. `OrderSnapshot::$reviewRequest` defaults to `skipped`, so imported orders are never asked.
- API Components Bundle components `EcommerceBasket`, `EcommerceCheckout` and `EcommerceAccount` (`Silverback\EcommerceBundle\Cwa`), which put the basket, checkout and an account section (`section`: `dashboard`, `profile`, `password`, `addresses` or `orders`) on a CWA page for `@cwa/nuxt-ecommerce`'s components of the same names. They are mapped only when the API Components Bundle is registered. Adds the `ecommerce_basket_component`, `ecommerce_checkout_component` and `ecommerce_account_component` tables.
- The address book: `CustomerAddress` (`/customer_addresses`), a signed-in customer's own saved addresses with the billing address's fields and rules (`AddressFields`, which `BillingAddress` now uses too). `GET` lists the default first, then oldest first; `POST`, `PATCH` and `DELETE` change them; `POST /customer_addresses/{id}/default` makes one the default. A customer's first address is their default, and deleting the default makes the oldest left the default. Nobody else sees or changes them, admins included (404), and the customer is never serialised. `CustomerAddress::toBillingAddress()`. Adds the `ecommerce_customer_address` table.
- `GET /coupons` is in code order, with `search` (part of the code) and `order[code|startsAt|endsAt]`.
- `GET /products` takes `search` (part of the title or slug) and `order[title]`.
- `GET /downloads?order=<order IRI>` keeps the customer's downloads of one order.
- `GET /orders?number=…` keeps the order with exactly that number; a customer finds only their own.
- Order lines show `componentSkus`, the SKUs a bundle line was sold with, so a customer can match a bundle's downloads to its line.

### Changed
- A PayPal payment Opayo doesn't start is logged as an error, so production logs keep Opayo's reason.
- `downloads.page_path` defaults to `/account/orders/{id}`, the order's page, where its downloads now are; `{id}` is the order's id.
- Basket lines show `imageUrl` and `pageUrl`, which the site supplies through `Catalogue\ProductLinksInterface`. The default `NoProductLinks` gives null for both.
- Order notes, after Sylius's `Order.notes`: `POST /checkout` takes an optional `notes` string of up to 2,000 characters (`Order::NOTES_MAX_LENGTH`, a 422 on `notes` beyond that), trimmed, with a blank one stored as null. Orders show `notes` to their customer and admins, and the `admin_new_order` email shows them (a `notes` variable) when present. Adds the nullable `ecommerce_order.notes` text column. `Checkout::placeOrder()` takes them as a third argument.
- Product reviews, after Sylius's: `ProductReview` (`/product_reviews`) with a product, a rating from 1 to 5, a title, a comment, the author's chosen name, a status (`new`, `accepted`, `rejected`) and a creation date. Signed-in customers write them (status `new`, one per product), anyone reads accepted reviews of active products (newest first, ten a page, `?product=` by IRI or id), and admins see all of them (`?status=`, private responses), accept or reject them (`POST /product_reviews/{id}/accept` and `/reject`, 409 when unchanged), correct them (`PATCH`) and delete them. The author and their email address are never serialised.
- `Product::$averageRating` and `$reviewCount`, read-only, recalculated from the accepted reviews whenever a review changes.
- `review_rate_limit` setting: each customer and each IP address can send 5 reviews an hour by default, then gets a 429.
- The `admin_new_review` email to `emails.admin_recipients` for each new review.
- Payment methods (`/payment_methods`, admin-managed, enabled ones listed publicly with their public settings), installed gateways (`GET /payment_gateways`), connection tests (`POST /payment_methods/{id}/test-connection`) and secrets sealed with the `secrets_key` setting (`ECOMMERCE_SECRETS_KEY`).
- Gateway factories (`GatewayFactoryInterface`, autoconfigured) and gateway capabilities: preparing, return handling, status lookups, refunds, connection tests and manual settlement.
- An offline gateway: its payment stays pending, with the method's `instructions` on the order, until an admin calls `POST /orders/{id}/mark-paid`.
- `PaymentStartedEvent`, `PaymentSucceededEvent`, `PaymentFailedEvent` and `PaymentRefundedEvent`, dispatched after commit.
- One payment return route for every gateway, `GET` and `POST /payments/{paymentId}/return`, which the gateway verifies before the provider is asked. Opayo's 3-D Secure notification and PayPal callback now use it; `/payments/{paymentId}/opayo/3ds` still works for payments already started and is removed in the next release.
- Payments show `methodName`, `label` and `instructions`, and admins also see `gateway`, `methodCode` and `transactionId`.
- `ecommerce:payment-method:configure` creates or updates a payment method, reading settings such as secrets from environment variables. `--keep-details` changes only the settings of a method that exists.
- Redirect payment methods, with PayPal through Opayo Pi: `POST /orders/{id}/payments` with `method: "paypal"` returns a `redirectUrl` for the browser, and the bundle route `GET /payments/{paymentId}/return` records the outcome and redirects to `app_origin` with `payment.return_path` (default `/checkout/complete/{id}`) and `?payment=…&status=…`. The return's `transactionId` must be the one the gateway gave at the start, and the outcome is looked up with the stored one. `RedirectPaymentGatewayInterface` (`supportsRedirectMethod()`, `startRedirectPayment()`) and `GatewayOutcome::Redirect`. A payment has a `method` (`card` or `paypal`), and a PayPal payment's `cardType` is `PayPal`. The admin order email shows "Paid with: PayPal" for a payment with no card digits.
- A gateway answer that names another payment's `vendorTxCode` is ignored and logged as critical.
- Immediate access consent: an order with a line that grants a file shows `immediateAccessConsentRequired`, paying for it needs `immediateAccessConsent: true` (422 before the gateway is called otherwise), and the order records `immediateAccessConsentAt`.
- `checkout.require_immediate_access_consent` setting (default `true`) turns the immediate access consent on or off.
- `checkout.require_terms_acceptance` setting (default `false`): with `true`, every order shows `termsAcceptanceRequired: true`, paying for it (card or PayPal) needs `termsAccepted: true` (422 on `termsAccepted` before the gateway is called otherwise), and the order records `termsAcceptedAt`. Orders show `termsAcceptanceRequired` whatever the setting. Adds the nullable `ecommerce_order.terms_accepted_at` column.
- Several copies of a variant: a basket line takes a `quantity` of 1 to 99 (`BasketLine::MAX_QUANTITY`), set on `POST /baskets/{id}/lines` or `PATCH /basket_lines/{id}`. Checkout refuses a line with more than 99 copies. Order lines, coupon discounts and bundle revenue allocations cover every copy; downloads are still granted once per variant per order. The order emails show "× n" beside a line with more than one copy.
- The bundle, with a `currency` setting (ISO 4217, default `GBP`).
- Catalogue: `Product` (`/products`) and `ProductVariant` (`/product_variants`) resources. A variant has a unique SKU, a format, a price in minor units and an optional private file path, and a bundle variant lists its component variants. Anyone reads active products and their variants; inactive ones, the file path and every write are admin-only.
- `customer_class` setting (required): the site's user entity, which implements `Silverback\EcommerceBundle\Model\CustomerInterface` and is mapped through Doctrine `resolve_target_entities`.
- Basket: `POST /baskets` returns the requester's basket, creating it if needed. A guest's is identified by an HTTP-only `ecommerce_basket` token cookie (stored hashed); a signed-in customer has one. `POST /baskets/{id}/lines` adds a line (a variant already in the basket adds to its line), `PATCH` and `DELETE /basket_lines/{id}` change and remove one. Unit prices, line totals and the subtotal come from the current variant prices, in minor units and the configured currency. Only the token holder or the customer can read or change a basket (404 otherwise), an inactive product's variant cannot be added (422), and signing in merges the guest basket into the customer's.
- `GET /baskets/current` returns the requester's basket, or 404 when they have none.
- Basket lines show the product `title` and the variant `format`.
- `ecommerce:baskets:prune` deletes guest baskets created more than 30 days ago, when their token cookie has expired.
- Coupons: the admin-only `Coupon` resource (`/coupons`): percentage or fixed amount, minimum subtotal, optional variants, total and per-customer usage limits, and a start and end. Codes are unique regardless of case. `POST` and `DELETE /baskets/{id}/coupon` apply and remove a basket's one coupon. A refused code gives a 422 with the reason. The basket shows `discount`, `total`, `couponCode` and `couponProblem`. A basket that stops qualifying keeps the code with no discount and says why. Uses are counted through `CouponUsageInterface`, which counts none until checkout records them.
- Requires `ext-intl`.
- Checkout: `POST /checkout` turns the basket into an `Order` awaiting payment, with a billing address. It refuses an empty basket, a line whose product is inactive and a coupon that no longer applies, and replaces an earlier unpaid order from the same basket. `CheckoutCustomerResolverInterface` decides who places the order; the default needs a signed-in customer.
- Orders: `/orders` for their customer and admins, with a sequential `number` (`order_number_prefix` setting), line snapshots of SKU, title, format and price, the coupon discount split across lines, and admin-only bundle revenue allocations split by list price to the penny. An `ecommerce_order` state machine (`awaiting_payment`, `paid`, `cancelled`, `refunded`) whose `pay` needs a succeeded payment of the exact total.
- Changing a basket cancels its unpaid order, or does so once a payment in progress settles without succeeding.
- Coupon uses are counted from orders: reserved while awaiting payment, used once paid or refunded, released on cancellation.
- Payments: `PaymentGatewayInterface` and its Opayo Pi implementation (`opayo` settings, read from `OPAYO_*` environment variables by default). It covers merchant session keys, payments with the drop-in form's card identifier, 3-D Secure 2 challenges finalised on the server at `/payments/{paymentId}/opayo/3ds` (bundle routes), status lookups and full refunds (`POST /orders/{id}/refund`, admins). An `ecommerce_payment` state machine. A 3-D Secure 1 response fails, an amount that differs from the order fails the payment, and a success on an order that can no longer be paid is refunded at once.
- `Idempotency-Key` handling for `POST /checkout` and `POST /orders/{id}/payments`.
- `ecommerce:payments:reconcile`: finalises payments left in progress, abandons stale ones, cancels expired unpaid orders and removes old idempotency keys (`order.unpaid_lifetime`, `payment.reconcile_after` and `payment.abandon_after` settings).
- Events dispatched after commit: `OrderPaidEvent`, `OrderCancelledEvent`, `OrderRefundedEvent` and `PaymentAlertEvent`.
- `app_origin` setting: the front end's origin, the only target of the 3-D Secure page's message.
- Requires `symfony/workflow` and `symfony/http-client`.
- `coupon_rate_limit` setting: each basket and each IP address can try 10 coupon codes in 10 minutes by default, then gets a 429. Requires `symfony/rate-limiter`.
- `PaymentAlertEvent::OUTCOME_UNKNOWN_ABANDONED`: the reconcile command abandoned a payment the gateway never answered about, which is also logged as critical.
- Downloads: a paid order grants a `DownloadEntitlement` for each variant with a file, including the components of a bundle line, and a refund revokes them. `GET /downloads` lists the customer's own. `POST /downloads/{id}/link` returns a signed link valid for `downloads.link_lifetime` seconds (300 by default), after `DownloadAccessCheckerInterface` allows it (the default allows all). The link route `/downloads/{id}/file` (bundle routes) streams the file from the Flysystem storage named by `downloads.storage` as a private attachment and counts the download.
- Receipts: `GET /orders/{id}/receipt` for a paid or refunded order, with the seller, VAT number and VAT wording from the `receipt` settings.
- Emails (`emails` settings): order confirmation, refund confirmation, and admin emails for each paid order and each payment alert, from Twig templates a site can override. Links use `app_origin` with `downloads.page_path` and `receipt.page_path`.
- An `ecommerce_money` Twig filter.
- Requires `league/flysystem`, `symfony/mailer` and `symfony/twig-bundle`.
- `ecommerce:downloads:grant [numbers...]` and `ecommerce:downloads:grant --all-paid` grant the downloads of paid orders that have none, such as imported orders or ones whose grant failed. Running it again changes nothing.
- Importing orders from another shop: `Import\OrderImporter::import()` builds and persists a paid or refunded `Order` from an `OrderSnapshot` (lines, bundle allocations by given weights, coupon code and a payment marked with the gateway it was taken through) without running a workflow or dispatching an event, and `OrderImporter::recordRefund()` marks an imported order refunded.
- `ProductVariant::$active` (true by default): an inactive variant is hidden from everyone but admins, like an inactive product, cannot be added to a basket, and is refused at checkout.
- `GatewayOutcome::AwaitingCustomer`: a status lookup that finds a payment still waiting for its 3-D Secure challenge.
- `GET /orders?mine=true` lists the requester's own orders only, admins included. Any value but true or false is a 422 on `mine`.
- `GET /orders` filters and sorting: `state` (one or more states, 422 for any other), `search` (part of the number or email, whatever the case), `createdAt[after]` and `createdAt[before]` (inclusive, ISO 8601, 422 otherwise), and `order[createdAt]` or `order[total]` (`asc` or `desc`, 422 otherwise). A customer still sees only their own orders.
- `GET /orders/{id}/downloads` (admins): an order's downloads, revoked ones included, with `revokedAt`.
- `POST /orders/{id}/downloads/regrant` (admins): grants a paid order the downloads it is missing and returns `{"granted": n}`; 409 for an order that is not paid. `DownloadEntitlements::grantMissing()` does the same from code.
- `POST /orders/{id}/confirmation-email` (admins): sends a paid order's confirmation email again and returns `{"sent": true}`; 409 for an order that is not paid or while `emails.enabled` is false, 502 if the mailer fails.
- The `silverback_ecommerce.emails.enabled` container parameter.
- `Validator\Iso8601`: an ISO 8601 date, or date and time, constraint.
- `Doctrine\DateRangeFilter`: an inclusive `[after]`/`[before]` API Platform filter for parameters, compared in PHP's default timezone.
- `Exception\DownloadAccessDeniedException`: the 403 from `POST /downloads/{id}/link` when `DownloadAccessCheckerInterface` refuses a link has the problem `type` `/errors/download-access`, with the reason as `detail`.

### Changed
- Customers may buy several copies again: the earlier one-of-each rule (a `quantity` other than 1 refused, a variant already in the basket a 422 on `variant`, checkout refusing other quantities) is replaced by 1 to 99 copies per line. Posting a variant already in the basket adds to its line. `Checkout::ONE_EACH` is replaced by `Checkout::TOO_MANY`. A merged guest basket still keeps the customer basket's line for a variant both hold.
- `Order::isImmediateAccessConsentRequired()` is now `Order::hasDownloads()`; whether the consent applies comes from `CheckoutAgreements`, and the order's `immediateAccessConsentRequired` field is added by `OrderNormalizer`.
- A product's `variants` are serialised as IRIs instead of embedded objects. Fetch each variant from its own IRI.
- An unknown, not yet valid or expired coupon code all give "This code is not valid.". `CouponChecker::NOT_STARTED` and `CouponChecker::EXPIRED` are removed.
- A coupon's `startsAt` and `endsAt` are kept and compared in UTC.
- A bundle variant that includes itself or another bundle, or whose components are all free, is refused with a 422 on `components`.
- A payment that could not be sent to the gateway is failed, so the customer can try again, instead of being left pending. An exception from `PaymentGatewayInterface::startPayment()` means nothing was sent.
- The bundle refuses a `customer_class` that does not implement `CustomerInterface`.
- `CustomerInterface` has `getEmailAddress()`, which a CWA user already has.
- `CouponUsageInterface` methods take the basket whose own unpaid order is not counted. The order-based count replaces `UnrecordedCouponUsage`.
- `CustomerInterface` has `getId()`, which a CWA user already has. A download belongs to the customer with the same id, not the same username.
- A download link is bound to its customer: the customer's id is signed into it, and the file is only served to that customer signed in (401 without credentials, 403 for anyone else, admins included). The link needs the customer's session.
- The reconcile command alerts on abandoning a payment whenever the gateway gave no answer about it in that run, or never gave it a transaction id, whatever its stored status; a challenge whose lookup failed now alerts. One the gateway says is still waiting for its challenge does not. `PaymentFinaliser::abandon()` takes whether the outcome is unknown.
- `DownloadEntitlements::grant()` grants nothing unless the order is paid, and returns how many downloads it granted.
- `PaymentManager::refund()` throws a `ConflictHttpException` (409) for an order that is not paid or whose payment was taken through another gateway, such as an imported one, and returns only the gateway's refusal.
- A variant that is a component of a bundle cannot be given components, and a price change that leaves a bundle with no priced component is refused with a 422 on `price`.
- `OrderLineAllocation`'s constructor takes the SKU, title and format as values, and its variant may be null.
- `OrderImporter::recordRefund()` revokes the order's downloads. `OrderImporter` takes `DownloadEntitlements`.
- `ecommerce:downloads:grant` refuses order numbers given with `--all-paid`.
- `Order::belongsTo()` compares customer ids, not usernames, like a download.

### Fixed
- The address book (`/customer_addresses`) sends `Cache-Control: private, no-store`, like the basket and orders, so no shared cache keeps a customer's addresses.
- The text `admin_new_order` email put the card line and the country on one line.
- Baskets, basket lines, coupons, orders, downloads and the 3-D Secure notification are sent with `Cache-Control: private, no-store`, so a shared cache never stores or merges one guest's basket into another's response. Before, a guest's `GET /baskets/current` was `public, s-maxage=60` under API Platform's default cache headers.
- `POST /baskets`, checkout and the sign-in merge work when the firewall's user is not managed by the entity manager, for example when a stateless token provider loaded it.
- Two checkouts creating the order number sequence at the same time no longer fail.
- A bundle whose components all have a price of 0 is split equally between them instead of failing the checkout.
- A product's inactive variants are left out for non-admins by checking each variant, so a product whose variants are normalised as IRIs or without `active` keeps its active ones.
- A title whose ASCII form has a slash or backslash, such as "Half ½ price", or that holds a slash lookalike (⁄ ∕ ／ ＼), no longer breaks its download. A download is counted only once its response is built.
