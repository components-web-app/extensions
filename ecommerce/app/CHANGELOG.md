# Changelog

## 0.1.0-alpha.11 (2026-12-30)

### Changed
- Needs `@cwa/nuxt` 2.0.0-beta.3 or later. Nothing else changes in this module.

## 0.1.0-alpha.10 (2026-12-27)

### Changed
- Needs `@cwa/nuxt` 2.0.0-beta.2 or later. The module now registers its admin through the `cwa:build:extend` hook. Earlier versions used `cwa:extend`, which `@cwa/nuxt` deprecates and will remove in 2.0.0.

## 0.1.0-alpha.9 (2026-12-23)

### Changed
- Needs `@cwa/nuxt` 2.0.0-beta.1 or later. It has the same code as alpha.89, and nothing else changes in this module.

## 0.1.0-alpha.8 (2026-12-20)

### Fixed
- The order complete page (`EcommerceOrderConfirmation`) hid nothing when the customer signed out there, or their session ended. It now clears the order, downloads and receipt and says to sign in. A guest who never signed in still sees their order.

## 0.1.0-alpha.7 (2026-12-20)

### Added
- Mark paid in an order's dialog, for an order waiting for an offline payment such as a bank transfer. It asks first, as it can't be undone.
- The Orders page warns admins when order emails can't be sent because the shop has no valid web address, with what to set. Needs `components-web-app/ecommerce-bundle` of the same version.

## 0.1.0-alpha.6 (2026-12-19)

### Breaking
- Needs `@cwa/nuxt` 2.0.0-alpha.66 or later, whose extension areas can have a menu in a set order.

### Added
- Reviews admin (`/_cwa/ecommerce/reviews`): each review's product, rating, date and status, filtered by status, searched by title, text or author, and sorted by date or rating. A review opens to accept or reject it. Needs `components-web-app/ecommerce-bundle` of the same version, for the search and sorting.
- The Reviews link counts the reviews waiting for moderation. It loads when the shop admin opens and follows each review accepted or rejected there.
- The Sales report's Net revenue chart draws the previous period as a dotted line while comparing. Needs `components-web-app/ecommerce-bundle` of the same version.
- `EcommerceChart` series take `dotted`, for a faded, dotted line that stops where it has no value.

### Changed
- The shop admin has a menu: Sales (with Orders, Coupons and Sales report as its tabs), the products list, Reviews and Payment methods. Every page keeps its address.
- The Sales page is called Sales report.
- The Sales report's collapsed Details table is now Sales by product and format, always shown: a row per product and format with its bundle sales and refunds, by net, with totals that add up to the net revenue. On a phone each row takes two lines. SKUs and which bundle a sale was in are in the CSV, which hasn't changed.

## 0.1.0-alpha.5 (2026-12-19)

### Breaking
- Needs `@cwa/nuxt` 2.0.0-alpha.62 or later, whose admin lists sort by their column headings.
- `EcommerceStat` is drawn with the kit's `CwaUiStat`: it no longer has `data-stat-label`, `data-stat-value` or `data-stat-change`, and a change is an arrow and a percentage with "on …" under it.

### Added
- The Sales page can show a day or a week, with quick choices such as Last 7 days, from the kit's `CwaUiPeriodPicker`. Addresses saved for a month, quarter, year or custom days still work.
- `EcommerceStat` takes `increase` (`good`, `bad` or `neutral`), which colours its change, and `loading`. On the Sales page a rise in refunds shows as bad.

### Changed
- Orders sort by their Date and Total headings, Coupons by Coupon and Window, and Payment methods by Payment method and Position.
- The Sales page uses the kit's sections and figure tiles, and its figures show as loading while a period loads.
- A coupon's start and end are cleared with the date picker's own Clear button.

### Fixed
- A refund's "Recorded only" and its private note show on separate lines.
- The products list's From column says "Loading…" until the prices are in, instead of "—".

## 0.1.0-alpha.4 (2026-12-17)

### Changed
- Released with `components-web-app/ecommerce-bundle` 0.1.0-alpha.4, which needs api-components-bundle 2.0.0-alpha.70 (`Cwa\ApiBundle`); nothing changes in this module.

## 0.1.0-alpha.3 (2026-12-15)

### Changed
- `package.json` names its repository (`components-web-app/extensions`, with its folder), which npm needs to check the package's provenance.
- Released with `components-web-app/ecommerce-bundle` 0.1.0-alpha.3, which records the method an imported payment was taken with; nothing changes in this module.

## 0.1.0-alpha.2 (2026-12-14)

### Added
- Postage (#2), from the bundle's `postage` on orders, refunds and receipts. The order confirmation, the account's order page and the receipt show it as its own total when there is any. In the admin, an order shows it in its totals, a refund lists the postage it gave back, and the refund dialog offers Postage beside the products while any is left, so it can be refunded with them or on its own. The Sales page has a Postage figure, with its change, when the period or the one before charged any. `OrderResource`, `ReceiptResource` and its `refunds` have an optional `postage`.

## 0.1.0-alpha.1 (2026-12-09)

### Breaking
- Opayo moves to its own module, `@cwa/nuxt-ecommerce-opayo`. This module now has only the `offline` payment method built in. A site taking Opayo payments adds that module after this one and moves `ecommerce.opayo` (`environment`, `scriptUrl`) to `ecommerceOpayo`. The public runtime config's `ecommerce.opayoEnvironment` and `ecommerce.opayoScriptUrl` become `ecommerceOpayo.environment` and `ecommerceOpayo.scriptUrl`; the environment variable `NUXT_PUBLIC_ECOMMERCE_OPAYO_ENVIRONMENT` is unchanged. The components keep their names (`EcommerceOpayoCardForm`, `EcommerceOpayoPayPalButton`, `EcommerceOpayoApplePayButton`, `EcommerceOpayoGooglePayButton`) and registry keys (`opayo:card`, `opayo:paypal`, `opayo:apple_pay`, `opayo:google_pay`).
- `useEcommerceConfig()` no longer has `opayoScriptUrl` or `opayoScriptOverride`, and the `CardToken` type, the Opayo drop-in helpers and the Apple Pay and Google Pay helpers move to `@cwa/nuxt-ecommerce-opayo`.
- `payment.processor` and `payment.gateway` default to empty, and `EcommercePaymentAssurance` leaves out each sentence whose name is empty. `@cwa/nuxt-ecommerce-opayo` fills them with "Opayo, part of Elavon" and "Opayo" when the site leaves them empty.
- The package is versioned from 0.1.0-alpha.1 and released from the `components-web-app/extensions` repository.
- Payments go through the bundle's payment methods. The card form's merchant session key comes from
  `POST /orders/{id}/payments/prepare` (`{method}`); the old `POST /orders/{id}/payments/opayo/session` is gone.
  `POST /orders/{id}/payments` sends `{method, payload, browser, immediateAccessConsent, termsAccepted}`, and its
  answer is `{paymentId, status, statusDetail, action}`. Needs the bundle's payment methods.
- `createCheckoutApi()` has `paymentMethods()`, `preparePayment(orderIri, method, extra?)` and
  `startPayment(orderIri, {method, payload?, browser?, immediateAccessConsent?, termsAccepted?})` instead of
  `merchantSession()` and `pay()`.
- `EcommerceOpayoCardForm` takes the method component props (`order`, `method`, `prepare`) instead of `orderIri`, and
  also exposes `payload()` and `reset()`.
- `EcommerceThreeDsChallenge` takes `url` and `fields` (each posted to the card issuer) instead of `acsUrl` and `cReq`.

### Changed
- The package publishes a build, `dist/`, made with `@nuxt/module-builder` (`module.mjs`, `types.d.mts`, and the runtime as `.js` with its `.vue` files), instead of its TypeScript source, which Nitro does not transpile in `node_modules`: a site failed to start with a `RollupError` on `runtime/server/apple-pay-domain-association.ts`. `@cwa/nuxt-ecommerce/runtime` is built too. The Apple Pay domain association handler imports its server helpers from `#imports`, since Nitro does not auto-import in `node_modules`.
- With Tailwind, the package's source to add is `node_modules/@cwa/nuxt-ecommerce/dist/runtime`.

### Added
- The order dialog records a refund on the website only, for an order its provider cannot refund (`refundableThroughProvider` false) or after the provider refused a refund or could not be reached (a 424, whose reason it shows, with "Record it on the website only"). It needs a reason, sends `recordOnly: true`, and warns inline and in the confirm to refund the money in `payment.processor`, or "your payment provider". A refund recorded only is marked "Recorded only", with who recorded it, in the Refunds table.
- The `products.label` option (`{ singular, plural }`, default `product` and `products`) names the products: the Products tab in the E-commerce admin, the Sales page's By product chart and its table's first column.
- `EcommerceChart`'s value axis steps in whole minor units from zero, so it no longer repeats a label such as £0.01, and shows a single zero line when every value is zero.
- `@cwa/nuxt-ecommerce/runtime`: the helpers and types a provider module's runtime code needs (`useEcommerceConfig`, `loadScript`, `resetScripts`, `decimalAmount`, `describeError`, and the order, payment method and registry types).
- The order confirmation and the checkout's errors are coloured panels with an icon (`EcommerceNotice`, themed with `--ecommerce-notice-*`): successful, unsuccessful, being confirmed or payment needed. A payment being confirmed updates by itself. `EcommerceOrderConfirmation` no longer takes `titleClass` or `linkClass`.
- The admin order's payments show the gateway's own message for a payment that failed or is unconfirmed.
- Admins refund chosen products, in full or in part, from the order dialog, with a reason the customer sees, a private note and whether to remove the downloads. An order with some money refunded shows as "Partly refunded", and lists its refunds with their receipts. Needs the bundle's part refunds.
- `EcommerceReceiptButton` downloads an order's receipt PDF, or its refund's, on the order, receipt and order success pages. The `account.receiptLabel` option names it. A receipt page no longer marks the original receipt as refunded: the refund has its own.
- The `account.downloadNotice` option, shown with an order's download buttons.
- `EcommerceOrderConfirmation` shows a paid order's download buttons, with the download notice, and a "View your order" link.
- The `commonCountries` option lists countries first in address forms. New addresses start on the first one.
- `EcommerceOrderDetail` shows each payment's method and when it was attempted and refunded.
- `/.well-known/apple-developer-merchantid-domain-association`, a server route serving Apple Pay's domain association file from the API's `/_ecommerce/apple-pay/domain-association`.
- The Pay step lists the shop's enabled payment methods (`GET /payment_methods`) by position, as radios with each
  method's name and description, the first chosen; one method shows without a radio. The chosen method's component
  renders below it, and methods without a component or that can't run here are left out. `EcommercePaymentMethodPicker`
  and `EcommerceCheckout`'s `methodsLegend` prop.
- A registry of payment method components, by `<gatewayFactory>:<kind>` or `<kind>`, with the `paymentMethods` option
  and the `ecommerce:payment-methods` hook for sites and bridge modules to add or replace entries. The method component
  contract is in the README.
- Built-in methods: Opayo card (`opayo:card`), `EcommerceOpayoPayPalButton` (`opayo:paypal`, a redirect to PayPal),
  `EcommerceOpayoApplePayButton` (`opayo:apple_pay`, only where `ApplePaySession.canMakePayments()`),
  `EcommerceOpayoGooglePayButton` (`opayo:google_pay`, Google's button after `isReadyToPay`, `opayoelavon` gateway)
  and `EcommerceOfflinePayment` (`offline`, "Place order"). Apple Pay and Google Pay follow the planned API shapes
  for the Opayo gateway, described in the README.
- The card form loads `sagepay.js` from the sandbox or live host as the method's `sandbox` setting says; the
  `opayo.environment` option applies only to a method without it.
- The `payment.merchantName` option, shown on the Apple Pay and Google Pay sheets.
- A 3-D Secure challenge, a redirect (`https` only) and an offline payment's pending order are handled for any method.
- The confirmation shows how to pay an order awaiting an offline payment (the method's name and `instructions`), and
  says when the last payment is being confirmed or did not go through. It never trusts the return's `status`.
- `EcommerceStat` (a figure with its change as ▲ or ▼ and a sparkline) and `EcommerceChart` (`line` and `bar` through Unovis in the browser only, `hbar` rankings in HTML), on the CwaUi kit's colours. Adds `@unovis/vue` and `@unovis/ts`.
- The Sales admin's Month, Quarter, Year and Custom periods with previous and next, Compare to previous period, the totals with their changes, the net revenue chart, By product and By format, and the rows under Show details. Needs the bundle's `GET /reports/sales/summary`.
- Sales admin (`/_cwa/ecommerce/sales`): a month's rows from the bundle's `GET /reports/sales` (product, format, SKU, sold on its own or in a bundle, sale or refund, units, gross, discount, net) with the month's sales, refunds and net revenue, and Download CSV. The month is in the address (`?month=`) and defaults to last month.
- The admin is the E-commerce area of `@cwa/nuxt` 2.0.0-alpha.43 (`label`, `description`, `icon: 'lucide:shopping-cart'`): Orders, Coupons and Payment methods as its admin pages, and Products as a page-data list of the types whose API docs list `variants`, with a From column (`ProductPriceColumn`).
- Payment methods admin (`/_cwa/ecommerce/payment-methods`): list with search and sorting by position or name, and create, edit and delete, with the gateway's settings from its field descriptors (`CwaUiDescriptorFields`), secrets through `CwaUiSecretInput`, merge saves of the changed keys only, and Test connection. Needs the bundle's `GET /payment_methods` `search` and `order` parameters.
- `ProductFormats` is the page-data dialog's Formats and prices tab (`pageDataTabs`, for types with `variants`), taking the page data's `iri` and `data`.
- `cwaPages` option and the CWA components `EcommerceBasket`, `EcommerceCheckout` and `EcommerceAccount` (`section`), registered through `cwa:extend` from `runtime/cwa`, so the basket, checkout and account sections can be CWA pages the site makes. With `cwaPages: true` the module adds only the pages with parameters (the checkout's confirmation, an order and its receipt). Needs the bundle's components of the same names.
- The extension keeps the basket, checkout and account paths out of CWA's page cache (`pageCache`).
- Personal information (`EcommerceAccountProfile`, `/account/profile`): first and last name, email, phone number and the newsletter choice, saved with `PATCH` on the signed-in CWA user. A new email address needs the current password and changes once confirmed (CWA's `newEmailAddress`), and one waiting to be confirmed is shown. `fields` picks which of the name, phone and newsletter fields show.
- The address book (`EcommerceAccountAddresses`, `/account/addresses`): the default address first under "Your default address", Set default, Edit and Delete (asked first in `EcommerceConfirmDialog`), and Add address, through the billing fields and their checks.
- The checkout's billing step starts from the customer's default saved address (then their last order's, as before), and `EcommerceCheckoutBilling`'s `savedAddresses` puts a "Saved addresses" choice above the fields.
- Account sections `profile` and `addresses` in the menu, with their pages; a section's page exists only when the menu offers it.
- The shop admin, registered with `@cwa/nuxt` through `cwa:extend` for `ROLE_ADMIN`. Orders (`/_cwa/orders`): the order list with search, state and date range filters and sorting by date or total, and an order dialog with its lines, totals, billing address, notes, payments and downloads, and Resend confirmation email, Regrant downloads and Refund (after a confirm) for a paid order.
- Coupons admin (`/_cwa/coupons`): list with search, sorting and a Live, Scheduled or Ended badge, and create, edit and delete with every coupon field, amounts in major units and the API's violations on their fields. Needs the bundle's `GET /coupons` `search` and `order` parameters.
- `ProductFormats` (`runtime/admin/ProductFormats.vue`): a product's on-sale switch and its formats. It saves as it goes: the switch on toggle, and each format added, edited or deleted in its own dialog, with a bundle's components read-only.
- The account dashboard (`EcommerceAccountDashboard`): name, email address with a Verified or Not verified badge, a Verify button that resends the verification email, and links to the profile and Change password pages.
- Change password (`EcommerceAccountPassword`, `/account/password`), through the CWA form the `changePasswordForm` option names; the page and its menu entry appear only when it is set.
- The account shell, after the old Sylius account: `EcommerceAccountShell` puts a breadcrumb, the account menu and each page's heading and sub-heading around every account page, and `EcommerceAccount` (`section`) shows a section in it anywhere. The `account` option sets the menu's sections, labels, order and on/off switches (`menu`), the headings (`headings`) and the breadcrumb's home label (`homeLabel`); the `account` slots (`breadcrumb`, `heading`, `menu-icon`, `state-icon`) and CSS variables restyle it.
- Order history as a table of number, date, billing name, total and a state badge (`EcommerceOrderStateBadge`), with Show, Pay for an unpaid order, and page numbers from the collection's view (`?page=n`).
- The order page has an Item / Price / Qty / Subtotal table with a "Download file" button on each paid line that has a file (`EcommerceDownloadButton`, from `GET /downloads?order=`), the payments, and Pay while unpaid. An order number in its address (`/account/orders/000004932`) finds the customer's order and moves to its own address.
- Pay resumes payment: `EcommerceCheckout`'s `orderId` (the checkout page's `?order=`) pays that unpaid order with its own lines.
- `cwaLayout` option: the reference of the CWA layout every module page shows (`meta.cwa.layout`), so its header and footer groups load on a direct visit.
- `EcommerceReceipt`'s `titleTag`.

### Removed
- The Products admin (`/_cwa/products`, `runtime/admin/products.vue` and `product.vue`): a product is now the site's page data, edited in the CWA admin.
- The coupon dialog no longer reads `GET /products`: each variant is named by its product's title, read from the product's IRI.
- The `/account/downloads` page, `EcommerceDownloads` and `EcommerceAccountMenu`: downloads are on each order's lines, and the menu is in the shell. Sign out is left to the site's header.
- Quantity on the product page: `EcommerceVariantPicker`'s `quantityField` adds a labelled number field (1 to 99) between the choices and the button, worded and styled by `quantityLabel`, `quantityLabelClass` and `quantityClass`. `EcommerceAddToBasket` takes a `quantity`, and `useBasket().add(variantIri, quantity?)` posts it.
- Basket lines show the line's image and link its title to its page when the API gives `imageUrl` and `pageUrl` (the bundle's `ProductLinksInterface`). `EcommerceBasketLines` has an `imageClass` prop.
- Removing a basket line asks first. `EcommerceConfirmDialog` (a modal native `<dialog>`) asks by default, worded by `EcommerceBasketLines`' `removeTitle`, `removeMessage`, `removeConfirmLabel` and `removeCancelLabel`; the `confirm-remove` slot (`{ line, confirm, cancel }`) on `EcommerceBasketLines` and `EcommerceBasket` takes the site's own.
- `EcommerceBasket`'s `after` slot, under the lines and summary while the basket has lines.
- Order notes: the checkout's billing step has an optional "Extra notes" textarea (3 rows, up to 2,000 characters) above "Continue to payment", sent trimmed with `POST /checkout` and left out when blank. The API's reason shows under it. Once the order is placed the notes show under the billing address, and the order detail and confirmation show them too. `EcommerceOrderNotes` (`notes`, `label?`, `headingTag?`, `headingClass?`, class `ecommerce-order-notes`), `EcommerceCheckout`'s `notesLabel?` and `notesClass?` props, `OrderResource.notes` and `placeOrder(billingAddress, notes?)`.
- Product reviews: `EcommerceStarRating` (display only, "4.5 out of 5", half stars), `EcommerceProductReviews` (a product's accepted reviews with "Show more reviews") and `EcommerceReviewForm` (rating radios, title, review and display name for a signed-in customer; a sign-in link otherwise; "It will appear here once it has been approved." once sent). Themed with `--ecommerce-star`, `--ecommerce-star-empty`, `--ecommerce-star-size`, `--ecommerce-star-gap`, `--ecommerce-star-input-size` and `--ecommerce-review-author`, BEM classes and slots.
- `EcommerceProduct` has `averageRating` and `reviewCount`.
- The checkout's Pay step says the payment is secure, who processes it ("Payments are processed by Opayo, part of
  Elavon."), which cards are accepted (small Visa and Mastercard marks by default; Maestro and American Express
  available), that card details go straight to the gateway's secure form, and that the bank may ask for 3-D Secure,
  with an optional link to the site's payments or privacy page. Set with the `payment` option (`processor`, `gateway`,
  `cardBrands`, `infoPath`, `infoLabel`); `EcommercePaymentAssurance` takes the same as props and an `#info` slot, and
  `EcommerceCheckout`'s `#payment-assurance` slot (or `slots.checkout['payment-assurance']`) replaces the whole block.
- Several copies of a variant. `useBasket()` has `quantityOf(variantIri)` and `setQuantity(lineIri, quantity)`, its
  lines have `quantity`, and `add()` adds another copy of a variant already in the basket. `EcommerceBasketLines` has a
  labelled number field (1 to 99) per line, `quantityLabel` and `quantityClass` props, and shows "× n" when
  `readonly`. `EcommerceMiniBasket`'s lines show their quantity, and `EcommerceOrderSummary` (order confirmation and
  order detail) shows "× n" beside a line with more than one copy.
- `EcommerceAddToBasket` and `EcommerceVariantPicker` announce an addition to screen readers in a visually hidden polite
  live region, worded by `addedLabel` (`'Added {item} to your basket.'`).
- After `EcommerceVariantPicker`'s `goToBasket`, the basket page says what was added ("The Book, PDF has been added to
  your basket.") in a polite status region at the top until dismissed, once. `useBasketNotice()` holds the notice.
  `EcommerceBasket` takes it through the `added` slot (`{ item, dismiss }`) and the `addedLabel` and `dismissLabel`
  props, themed with `--ecommerce-success`, `--ecommerce-success-border` and `--ecommerce-on-success`.
- `EcommerceBasket` has a Qty column (`quantityLabel`, `'Qty'`) between Item and Total, a `coupon` slot to replace the
  code field and a `remove` slot (`{ line }`) for the remove button's content. `EcommerceBasketLines` has the `remove`
  slot and a `quantityLabelClass` prop, and `EcommerceCouponField` has `placeholder` and `labelClass` props and the
  classes `ecommerce-coupon-field__field` and `__label`.
- The checkout's Pay step shows a required "I agree to the Terms and Conditions" tick box when the order has
  `termsAcceptanceRequired`, linking to the `termsPath` prop (default `/terms`) in a new tab, worded by the `termsLabel`
  and `termsLinkLabel` props, and sends `termsAccepted`. Pay says what is missing, and marks the box `aria-invalid`,
  until it is ticked. Needs the bundle's `checkout.require_terms_acceptance`.
- The checkout's Pay step shows a required immediate access agreement when the order has downloads (`immediateAccessConsentRequired`), sends `immediateAccessConsent`, and refuses to pay until it is ticked. Word it with the `immediateAccessConsentLabel` prop.
- The Nuxt module, with `locale`, `currency`, `apiUrl`, `basketPage`, `checkoutPage`, `registerForm`, `vatLabel`,
  `opayo.environment`, `opayo.scriptUrl` and `layout` options.
- `useBasket()`: the requester's basket from `GET /baskets/current`, shared across the app, recreated when it has
  expired, with coupons; changes run one at a time; forgotten on sign-out.
- `EcommercePrice`, `EcommerceAddToBasket`, `EcommerceMiniBasket`, `EcommerceBasketLines`, `EcommerceBasketSummary`
  and `EcommerceCouponField`.
- The `/basket` page.
- The one-page `/checkout` (sign in or create an account, billing details, Opayo's drop-in card form, 3-D Secure in a
  modal) and the `/checkout/complete/:orderId` confirmation.
- Credentialed requests go only to the API origin; errors show violation messages for 4xx responses only.
- The `accountPage` option and the account pages: `/account`, `/account/orders`, `/account/orders/:orderId`,
  `/account/orders/:orderId/receipt` (printable) and `/account/downloads`, with `EcommerceAccountGate`,
  `EcommerceAccountMenu`, `EcommerceOrderList`, `EcommerceOrderDetail`, `EcommerceReceipt`, `EcommerceDownloads` and
  `EcommerceOrderSummary`.
- After creating an account in the checkout, the customer is told it was created and a verification email sent.
- Theming through CSS custom properties, each with a neutral fallback: `--ecommerce-primary` and
  `--ecommerce-on-primary` (main buttons), `--ecommerce-radius`, `--ecommerce-border` (fields and secondary buttons),
  `--ecommerce-divider`, `--ecommerce-divider-strong`, `--ecommerce-error` and `--ecommerce-link`.
- An `ecommerce-page__heading` class on each page's heading, and on the order and confirmation headings, for the site to
  style.
- `initialMode` (`signIn` or `register`) on `EcommerceCheckoutIdentity` and `EcommerceAccountGate`; `/account?register`
  opens on account creation when `registerForm` is set.
- `split` on `EcommercePrice`: each part of the price in a span classed by its type, for the site to size.
- `dropdown` on `EcommerceMiniBasket`: a button with the total and item count that opens the lines, subtotal and links
  to the basket and checkout; closes on a click outside, a link, a change of page or Escape (focus back on the button).
- `EcommerceVariantPicker`: choose a variant by its price and add it to the basket, with a `#variant` slot and
  `goToBasket`.
- `useEcommerceProducts()`: products and their variants by IRI through `$cwa.fetchResource`, awaitable for server
  rendering.
- `EcommerceBasket`, the basket page's content, with `header`, `empty` and `checkout` slots, and the `slots` option to
  fill a page's slots with the site's components.
- BEM classes on the new components' parts and on `EcommerceAddToBasket`'s button, link and error, and the theme
  properties listed in the README's Theming table.
- The build stops with an explanation when `@cwa/nuxt` isn't installed.

### Changed
- The shop admin uses the CwaUi kit of `@cwa/nuxt` 2.0.0-alpha.45, which it now needs: a product's Formats and prices tab lists its formats in `CwaUiItemList` (open to edit, Delete beside each); Price, Amount off, Minimum subtotal and a refund's amount show the currency sign as the input's prefix, from the shop's currency (the order's for a refund), in place of "In GBP."; and the order's tables keep SKUs, amounts, dates, statuses and references on one line, show a payment's gateway message and a refund's private note under its row (no longer as columns), and stack on narrow screens.
- Needs `@cwa/nuxt` 2.0.0-alpha.45: the module's pages no longer set `cwa.disabled`, the Orders admin uses `useCwaQueryBoundModel`, and the checkout waits for the session check before it resumes an order or fills in the billing details.
- Needs `@cwa/nuxt` 2.0.0-alpha.44, which needs the API Components Bundle 2.0.0-alpha.49 (users' `adminPreferences`).
- Needs `@cwa/nuxt` 2.0.0-alpha.41: the admin pages are at `/_cwa/ecommerce/<screen>`, each with a `label` instead of `menu`.
- **Breaking:** `EcommerceAddToBasket` and `EcommerceVariantPicker` no longer show a status line under the button ("Added
  The Book, PDF. 2 in your basket · View basket"). The props `inBasketCountLabel`, `viewBasketLabel`, `inBasketLabel`,
  `statusClass` and `linkClass`, and the classes `ecommerce-add-to-basket__status` and `__link`, are removed.
  `addedLabel` now words only the screen-reader announcement.
- The basket page lays each line out as Item, Qty, Total and remove columns, with the quantity field's label visually
  hidden (the Qty heading shows it), the remove button at the end of the line, and the code field aligned to the end
  under the lines. The panels no longer stretch to the same height.
- `EcommerceAddToBasket` stays an "Add to basket" button once the variant is in the basket, and adding again adds
  another copy; it no longer turns into an "In your basket" link or moves focus.
- `useBasket().itemCount` counts copies, not lines, so `EcommerceMiniBasket` shows "3 items" for three copies of one
  book.
- `createCheckoutApi().pay()` takes `{ immediateAccessConsent, termsAccepted }` as its fourth argument instead of a
  boolean, and always sends both.
- The `/basket` page is laid out as the lines and code field beside a summary and checkout link, under column headings,
  and takes the site's markup through `slots.basket`.
- A declined payment's message also asks the customer to check that the billing address is the one their card is registered to, the usual cause of an address-check decline.
- The billing prefill and `/account/orders` read `GET /orders?mine=true`, so an admin's own orders are used and listed
  like any customer's, and the module no longer checks roles. Needs the bundle's `mine` filter.

### Fixed
- Pay no longer sticks on "Processing payment" when Opayo's card form refuses the details: Opayo shows those errors in its own form and never answers, so the checkout asks the customer to check the card details as soon as Opayo's form grows to show its errors (or after 10 seconds), and lets them try again.
- The card form no longer fails with "Form function selector result cannot be null": it tokenises through Opayo's drop-in object instead of calling `form()`, which needs the card fields inside a `<form>`.
- Billing details are never prefilled from other customers' orders, and are cleared on sign-out.
- The receipt's print styles apply only to a page with a receipt on it.
- A download refusal shows the API's `detail` only for a `/errors/download-access` problem, and a generic message for
  any other 403.
- Every coupon error, including a failed refresh after removing a code, shows a generic message rather than the API's.
- A 3-D Secure challenge whose card issuer page is not `https` is refused.
- A basket change made while a payment was in progress drops the order once the payment is declined or the challenge
  closes.
