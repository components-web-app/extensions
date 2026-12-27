# @cwa/nuxt-ecommerce

A Nuxt module adding e-commerce to [Components Web App](https://github.com/components-web-app) sites: prices, a
basket, a one-page checkout that takes payment through the shop's payment methods (an offline method is built in, and
each provider's module adds its own, such as `@cwa/nuxt-ecommerce-opayo`), the customer's orders, downloads and receipts, and later the shop admin.

Pair it with `components-web-app/ecommerce-bundle` on the API.

Status: alpha. Released from [components-web-app/extensions](https://github.com/components-web-app/extensions). It ships a build
(`dist/`) made with `@nuxt/module-builder`.

## Setup

```ts
export default defineNuxtConfig({
  modules: ['@cwa/nuxt-ecommerce'],
  ecommerce: {
    locale: 'en-GB',          // Intl.NumberFormat locale for prices
    currency: 'GBP',          // used when a price has no currency of its own
    apiUrl: '',               // empty: runtimeConfig.public.cwa.apiUrlBrowser
    basketPage: '/basket',    // or false to provide your own page
    checkoutPage: '/checkout', // with /checkout/complete/:orderId; or false
    accountPage: '/account',  // with /orders, /orders/:orderId and /orders/:orderId/receipt; or false
    account: {
      menu: [                 // the account menu, in order; enabled: false drops a section and its pages
        { section: 'dashboard', label: 'Dashboard' },
        { section: 'profile', label: 'Personal information' },
        { section: 'password', label: 'Change password' }, // only with changePasswordForm
        { section: 'addresses', label: 'Address book' },
        { section: 'orders', label: 'Order history' },
      ],
      headings: {             // each page's heading and sub-heading
        orders: { title: 'Order history', subtitle: '' },
      },
      homeLabel: 'Home',      // the breadcrumb's first link, to /
      receiptLabel: '',       // the receipt PDF's button; empty: 'Download receipt'
      downloadNotice: '',     // shown with an order's download buttons; empty: nothing
    },
    products: {
      label: { singular: 'product', plural: 'products' }, // as written mid-sentence; the plural defaults to the singular + 's'
    },
    commonCountries: [],      // two-letter codes listed first in address forms; new addresses start on the first
    registerForm: '',         // IRI of a CWA form using UserRegisterType; empty offers sign-in only
    changePasswordForm: '',   // IRI of a CWA form using ChangePasswordType; empty leaves out the Change password page
    vatLabel: '',             // the site's VAT wording under the totals, e.g. 'VAT: zero-rated'
    paymentMethods: {         // optional: payment method components, see "Payment methods"
      'stripe:card': { component: '~/components/StripeCard.vue', available: '~/payment/stripe-available.ts', payButton: true },
    },
    payment: {                // what the checkout's Pay step says about the payment
      processor: '',          // "Payments are processed by …", and the admin's record-only refund warning; empty: not said (a provider module may fill it)
      gateway: '',            // "Your card details go straight to …'s secure form"; empty: not said
      cardBrands: ['visa', 'mastercard'], // in order; also 'maestro' and 'amex'
      infoPath: '',           // the site's payments or privacy page; empty shows no link
      infoLabel: '',          // the link's text; empty: 'How we handle your payment'
      merchantName: '',       // who the customer pays, on the Apple Pay and Google Pay sheets; empty: the method's name
    },
    layout: 'shop',           // optional Nuxt layout for the module's pages
    cwaLayout: '',            // optional CWA layout reference, so the pages show its header and footer groups
    slots: {                  // optional: the site's components for a page's slots
      basket: { header: '~/components/BasketHeader.vue' },
      account: { 'menu-icon': '~/components/AccountMenuIcon.vue' },
    },
  },
})
```

The options are public runtime config, so a deployment can override them, for example
`NUXT_PUBLIC_ECOMMERCE_VAT_LABEL`.

`@cwa/nuxt` (2.0.0-alpha.45) does not look the module's pages up as CWA routes. Give them a Nuxt layout
with your site's header and footer through `layout`: it is set on each page's route, so `@cwa/nuxt` keeps it.

The module needs `@cwa/nuxt` (as a module or through its layer) and stops the build without it: it reads the session
and fetches products through `useCwa()`.

### Page slots

A page can't take slots from the site directly, so `slots` names a component file for each slot, by page. The module
imports them at build time and renders each in place of the slot's default, passing it the slot's props. The basket
page takes the slots of `EcommerceBasket`, and the checkout page those of `EcommerceCheckout` (below).

```ts
slots: {
  basket: {
    header: '~/components/BasketHeader.vue',     // props: heading
    empty: '~/components/BasketEmpty.vue',       // props: heading, shopPath
    checkout: '~/components/BasketCheckoutLabel.vue',
    added: '~/components/BasketAdded.vue',       // props: item, dismiss
    coupon: '~/components/BasketCoupon.vue',
    remove: '~/components/BasketRemoveLabel.vue', // props: line
  },
  checkout: {
    'payment-assurance': '~/components/PaymentAssurance.vue', // props: processor, gateway, cardBrands
  },
},
```

With Tailwind, add the package to your sources so its layout classes are generated:

```css
@source "../node_modules/@cwa/nuxt-ecommerce/dist/runtime";
```

## Theming

The components use these CSS custom properties, each with a neutral fallback, so a site can match its own look without
passing class props:

| Property | Used for | Fallback |
|---|---|---|
| `--ecommerce-primary`, `--ecommerce-on-primary` | Main buttons | black, white |
| `--ecommerce-radius` | Buttons, fields and the checkout summary | `0` |
| `--ecommerce-border` | Fields and secondary buttons | `rgb(0 0 0 / 0.3)` |
| `--ecommerce-divider`, `--ecommerce-divider-strong` | Lines between rows and sections | `rgb(0 0 0 / 0.1)`, `rgb(0 0 0 / 0.2)` |
| `--ecommerce-error` | Error messages | `#b91c1c` |
| `--ecommerce-link`, `--ecommerce-link-hover` | Text links | `inherit` |
| `--ecommerce-primary-hover`, `--ecommerce-primary-hover-border` | Main buttons on hover | `--ecommerce-primary` |
| `--ecommerce-focus-ring` | Focus ring of main buttons and the variant picker's choices | `currentColor` |
| `--ecommerce-secondary`, `--ecommerce-on-secondary`, `--ecommerce-secondary-hover` | The mini basket's "View and edit basket" | `currentColor` border, no fill |
| `--ecommerce-accent`, `--ecommerce-on-accent` | The basket page's Apply button | `currentColor`, `inherit` |
| `--ecommerce-on-error` | Text on the basket page's Remove button when hovered | `#fff` |
| `--ecommerce-field-focus`, `--ecommerce-field-focus-ring` | The basket page's code field when focused | `currentColor`, none |
| `--ecommerce-muted` | Loading messages and the Pay step's reassurance lines | `inherit` |
| `--ecommerce-secure` | The Pay step's lock icon | `currentColor` |
| `--ecommerce-card`, `--ecommerce-card-border` | The basket page's panels; `border` also frames the accepted card marks | white, `rgb(0 0 0 / 0.125)` |
| `--ecommerce-table-header`, `--ecommerce-on-table-header` | Column headings of the basket and the variant picker | none, `inherit` |
| `--ecommerce-hover` | A variant picker row on hover | `rgb(0 0 0 / 0.04)` |
| `--ecommerce-radio` | The variant picker's unchosen radio | `#ddd` |
| `--ecommerce-badge`, `--ecommerce-on-badge` | The variant picker's prices | none, `inherit` |
| `--ecommerce-mini-basket-background`, `--ecommerce-mini-basket-active`, `--ecommerce-mini-basket-color` | The mini basket's button; `active` when open or hovered | none, `rgb(0 0 0 / 0.05)`, `inherit` |
| `--ecommerce-mini-basket-panel`, `--ecommerce-mini-basket-on-panel`, `--ecommerce-mini-basket-divider` | The mini basket's dropdown | white, `inherit`, `--ecommerce-divider` |
| `--ecommerce-star`, `--ecommerce-star-empty` | Filled and unfilled stars of ratings and the review form | `#e7a614`, `rgb(0 0 0 / 0.15)` |
| `--ecommerce-star-size`, `--ecommerce-star-gap` | `EcommerceStarRating`'s stars | `1em`, `0.1em` |
| `--ecommerce-star-input-size` | The review form's rating stars | `1.5rem` |
| `--ecommerce-review-author` | A review's author name | `inherit` |
| `--ecommerce-notice-success`, `-error`, `-warning`, `-info` | The payment result and checkout error panels: the border, icon and heading, and a tint behind | `#15803d`, `#b91c1c`, `#b45309`, `#1d4ed8` |
| `--ecommerce-success`, `--ecommerce-success-border`, `--ecommerce-on-success` | The basket page's "has been added" notice | none, `currentColor`, `inherit` |

Each page's heading has the class `ecommerce-page__heading`. The components' parts have BEM classes
(`ecommerce-<component>__<part>`, and `--<modifier>` for a state), so a site can size or space them in its own CSS,
which overrides the components' Tailwind classes when it isn't in a cascade layer:

```css
.ecommerce-price__currency { font-size: 0.8em; margin-right: 0.1em; }
.ecommerce-mini-basket__toggle { padding: 0.8rem 1rem; }
.ecommerce-basket__checkout { font-size: 1.25rem; }
```

## Pages

- `/basket`: `EcommerceBasket` in an `ecommerce-basket-page` wrapper: the lines, the discount code field, the summary
  and a link to the checkout. Its slots come from the `slots.basket` option.
- `/checkout`: one page in three sections, with the order summary (lines, discount code, totals, VAT wording) beside
  them:
  1. **You:** "Signed in as …", or sign in with CWA's `$cwa.auth.signIn()`. With `registerForm`, a new customer can
     create an account there: the form is submitted to `<registerForm>/submit`, the customer is signed in and told their
     account was created and a verification email sent. If the API refuses unverified sign-ins, they are asked to
     verify their email and sign in.
  2. **Billing details:** first and last name, address lines 1 and 2, town or city, postcode (not for Ireland), country
     and, for the United States, state. Prefilled from the customer's own last order (`GET /orders?mine=true`, so an admin's too) and cleared on sign-out. Then optional "Extra notes"
     (up to 2,000 characters), which show under the address once the order is placed. "Continue to payment" places the order
     (`POST /checkout` with a new `Idempotency-Key`, and the notes when there are any).
  3. **Pay:** `EcommercePaymentAssurance`, then the shop's payment methods from `GET /payment_methods`, in the API's
     order. Methods with no component (see "Payment methods") and those that say they can't run here (Apple Pay off
     Apple devices, Google Pay where Google says the customer can't pay) are left out. With several, they are radios in
     a fieldset ("How would you like to pay?"), each labelled by its name and described by its description, the first
     chosen; with one, its name and description show without a radio. The chosen method's component renders below. A
     provider module adds its own (cards, PayPal, wallets: see `@cwa/nuxt-ecommerce-opayo`); for Apple Pay, the module
     serves Apple's domain association file at `/.well-known/apple-developer-merchantid-domain-association`, fetched
     server-side from the API's `/_ecommerce/apple-pay/domain-association` (404 when no Apple Pay method has one). The
     API base is `runtimeConfig.cwa.apiUrl`, falling back to the public CWA API URLs.
     - **Offline** (built in, any gateway): a note that the payment details follow, and "Place order".

     The terms and immediate access tick boxes sit below the method. Pay (or a wallet's own button) needs them ticked
     first. Every payment sends the browser's details and a new `Idempotency-Key`. A 3-D Secure challenge (for any
     method) opens in a modal (only for an `https` page): each of the gateway's fields is posted to the card issuer
     inside its frame, and the page waits for a `{paymentId, status}` message from the API's origin, then re-reads
     the order rather than trusting the message. A redirect goes to its `https` URL; a pending payment with no action
     (offline) goes to the confirmation.

  Changing the basket after the order was placed (for example applying a code) drops that order, and the customer
  continues to payment again; a change made while a payment was in progress is acted on once it is declined or the
  challenge is closed. An order that costs nothing goes straight to the confirmation.
- `/checkout/complete/:orderId`: the order, its lines, totals, payment card and the customer's notes. It says a
  confirmation was emailed only for a paid order. For an order awaiting an offline payment it shows the method's name
  and `instructions`. A coloured panel (`EcommerceNotice`) says whether the payment was successful, did not go through
  (with a button back to the checkout), is being confirmed, or has not been made. While it is being confirmed the page
  checks the order every 10 seconds for up to 15 minutes. 3-D Secure and redirect payments (PayPal) come back here through
  the API's `/payments/{id}/return`, with `?payment=&status=`; the page reads the order and ignores `status`.

Every account page sits in `EcommerceAccountShell`: a breadcrumb (home, My account, the page), the account menu (full
width below `lg`, then a column beside the page) and the page's heading with its sub-heading, from the `account`
options. The site restyles it through the `account` slots: `breadcrumb` (`{ crumbs }`), `heading`
(`{ title, subtitle, page }`), `menu-icon` (`{ section, active }`) and `state-icon` (`{ state }`, beside an order's
state badge), and the `--ecommerce-heading`, `--ecommerce-subheading`, `--ecommerce-menu-link`,
`--ecommerce-menu-hover`, `--ecommerce-menu-on-hover`, `--ecommerce-menu-active`, `--ecommerce-account-menu-width`,
`--ecommerce-state-<state>` and `--ecommerce-on-state-<state>` variables.

- `/account`: the dashboard: the customer's name (once the API's user has `firstName` and `lastName`), their email
  address with a Verified or Not verified badge, a Verify button that sends the verification email again through the
  CWA auth API (`resendVerifyEmail`), and links to the profile and Change password pages when they are in the menu.
- `/account/profile`: first and last name, email, phone number and "Get exclusive deals and news by email", saved with
  `PATCH` on the signed-in user's IRI (`@id` from the CWA user, which must have `firstName`, `lastName`, `phoneNumber`
  and `subscribedToNewsletter`). Changing the email asks for the current password and sends `newEmailAddress` and
  `oldPassword`, so CWA emails a confirmation link and the address changes once it is followed.
- `/account/addresses`: the bundle's address book (`/customer_addresses`), the default first, with Set default, Edit,
  Delete (confirmed first) and Add address. The checkout starts from the default address and offers the others.
- `/account/password` (with `changePasswordForm`): current, new and confirmed passwords, submitted to the CWA form's
  `/submit` as `change_password`. Passwords that do not match are not sent; the form's reasons show when it refuses.
- `/account/orders`: the customer's own orders (`GET /orders?mine=true&page=n`, so an admin sees only theirs), newest
  first, in a table of number, date, billing name, total and state, with Show, and Pay for an unpaid order. Page
  numbers come from the collection's `view` and link to `?page=n`.
- `/account/orders/:orderId`: the order's date, state and currency, Pay while it is unpaid, the billing address, an
  Item / Price / Qty / Subtotal table with the totals (postage among them when the order has any), the payments, the notes and a link to the receipt (paid or
  refunded). Each line of a paid order has a "Download file" button for each of its downloads
  (`GET /downloads?order=<iri>`, matched by the line's `sku` and `componentSkus`). The button asks for a signed link
  (`POST /downloads/{id}/link`) and goes to it, only if it is on the API's origin over `https`. A 403 whose problem
  `type` is `/errors/download-access` shows its `detail`, the reason the bundle's `DownloadAccessCheckerInterface`
  writes for the customer; any other error shows a generic message. An `:orderId` that is not a UUID is taken as an
  order number (`GET /orders?mine=true&number=…`), as old order emails link to `/account/orders/<number>`, and the
  page moves to the order's own address.
- `/account/orders/:orderId/receipt`: the receipt from `GET /orders/{id}/receipt`, postage as its own total when there
  is any, with buttons to print it and download its PDF, and a
  refunded order's refund receipt PDF. The original stays as issued. Printing
  a page with a receipt on it shows only the receipt, and other pages print as they are.
- Pay goes to `/checkout?order=<id>`, where `EcommerceCheckout` (its `orderId` prop) takes payment of that unpaid
  order with the order's own lines, whatever is in the basket. A paid order goes to its confirmation, and one that
  can no longer be paid says so.

The account pages show the sign-in form (with "Create an account" when `registerForm` is set) to a signed-out visitor.
These paths match the bundle's `receipt.page_path` and `downloads.page_path`, which its emails link to. The pages are
thin wrappers: `EcommerceAccount` (`section`) shows a section in its shell wherever it is placed, such as inside a CWA
page component.

### On CWA pages (`cwaPages`)

The basket, checkout and account can instead be CWA pages, so they keep the CWA admin bar, take the layout chosen in
the CWA admin and let editors add content around the shop. The module registers its `runtime/cwa` folder with
`@cwa/nuxt` (`cwa:build:extend`), which adds three CWA components in the **Shop** group, each for the API Components Bundle
component of the same `@type` that the e-commerce bundle adds beside it:

- `EcommerceBasket`: the basket page above.
- `EcommerceCheckout`: the checkout page above.
- `EcommerceAccount`: one account section with the account shell, chosen by the resource's `section` (`dashboard`,
  `profile`, `password`, `addresses` or `orders`; anything else shows the dashboard). `?register` opens the
  dashboard's sign-up form, as on `/account`.

With `cwaPages: true` the module adds no page at `basketPage`, `checkoutPage` or `accountPage`, nor at the account
sections without parameters (`/profile`, `/password`, `/addresses`, `/orders`): the site makes a CWA page at each path
it uses, holding the matching component (one `EcommerceAccount` page per section, so each section keeps its own
address, which the account menu and the bundle's emails link to). The module still adds the pages with parameters,
which a CWA page cannot hold: `/checkout/complete/:orderId`, `/account/orders/:orderId` and its `/receipt`, with
`meta.cwa = { layout: cwaLayout }` and the `layout` option, as before.

Whatever `cwaPages` is, the extension keeps the basket, checkout and account paths (and everything under the checkout
and account) out of CWA's page cache, as they differ for every visitor.

## Components

All are registered with the `Ecommerce` prefix.

| Component | Props | Notes |
|---|---|---|
| `EcommercePrice` | `amount` (minor units), `currency?`, `locale?`, `split?` | `Intl.NumberFormat`, minor units by the currency's digits. `split` wraps each part in a span classed by its type (`ecommerce-price__currency`, `__integer`, `__group`, `__decimal`, `__fraction`, `__literal`) for the site to size, hidden from screen readers, which read the whole price |
| `EcommerceAddToBasket` | `variant` (IRI), `quantity?` (copies to add, 1 by default), `itemLabel?`, `label?`, `addingLabel?`, `addedLabel?` (`'Added {item} to your basket.'`, `{item}` is replaced), `disabled?`, `buttonClass?` | Loads the basket itself; busy while adding; each press adds another copy. Shows nothing else once added: a visually hidden polite live region announces `addedLabel`. Keeps focus on the button. Emits `added`. Classes `ecommerce-add-to-basket__button`, `__error` |
| `EcommerceMiniBasket` | `label?`, `dropdown?`, `emptyLabel?`, `emptyText?`, `subtotalLabel?`, `basketLabel?`, `checkoutLabel?` | Link to the basket with the item count (for screen readers) and total; `#icon` slot. With `dropdown`, a button with the total and item count opens a panel (`role="region"`, labelled by the button) with the lines, subtotal and links to the basket and checkout, or "Your basket is empty." (`#empty` slot). It closes on a click outside, a link, a change of page, or Escape, which returns focus to the button. Classes `ecommerce-mini-basket__toggle` (`--open`), `__count`, `__panel`, `__lines`, `__line`, `__subtotal`, `__empty`, `__action` (`--basket`, `--checkout`) |
| `EcommerceVariantPicker` | `variants` (`{ '@id', format, price, currency? }[]`), `v-model` (the chosen IRI), `itemLabel?`, `heading?`, `optionLabel?`, `priceLabel?`, `addLabel?`, `addingLabel?`, `addedLabel?`, `goToBasket?`, `quantityField?`, `quantityLabel?` (`'Quantity'`), `quantityLabelClass?`, `quantityClass?`, `buttonClass?` | A labelled group of radios with each variant's price, the first chosen until the customer picks one, and `EcommerceAddToBasket` for the chosen one. `quantityField` adds a labelled number field (1 to 99, any other value is put back) between the choices and the button, and adds that many copies. `goToBasket` goes to the basket after adding, leaving it a notice of what was added (`useBasketNotice()`), which the basket page shows once. `#variant` slot (`{ variant }`) for the site's markup after a variant's name. Emits `added`. Renders nothing without variants. Classes `ecommerce-variant-picker__options`, `__header`, `__option` (`--selected`), `__radio`, `__name`, `__price`, `__badge`, `__quantity` |
| `EcommerceBasket` | `heading?`, `loadingText?`, `itemLabel?`, `quantityLabel?` (`'Qty'`), `totalLabel?`, `summaryLabel?`, `checkoutLabel?`, `shopPath?`, `addedLabel?` (`'{item} has been added to your basket.'`), `dismissLabel?` (`'Dismiss'`) | The basket page's content: the lines under Item, Qty and Total headings with a remove button at the end of each line, the code field under them, and the summary with the checkout link beside them. After `EcommerceVariantPicker`'s `goToBasket`, a polite status region at the top says what was added until dismissed. Slots: `added` (`{ item, dismiss }`), `header` (`{ heading }`), `empty` (`{ heading, shopPath }`), `coupon` (replaces the code field), `remove` (`{ line }`, the remove button's content; the button keeps its "Remove …" label), `confirm-remove` (`{ line, confirm, cancel }`, replaces the remove question, see `EcommerceBasketLines`), `checkout` (the checkout link's content), `after` (under the lines and summary, only while the basket has lines). Classes `ecommerce-basket__notice`, `__added`, `__dismiss`, `__loading`, `__error`, `__layout`, `__card`, `__items`, `__columns`, `__lines`, `__coupon`, `__aside`, `__summary`, `__summary-heading`, `__checkout` |
| `EcommerceBasketLines` | `readonly?`, `quantityLabel?`, `quantityLabelClass?`, `listClass?`, `lineClass?`, `removeClass?`, `quantityClass?`, `imageClass?`, `removeTitle?` (`'Are you sure?'`), `removeMessage?` (`'Remove {item} from your basket?'`), `removeConfirmLabel?` (`'Remove'`), `removeCancelLabel?` (`'Cancel'`) | Title, format, quantity and price per line. A line with an `imageUrl` shows it (decorative, `alt=""`), and one with a `pageUrl` links its title there. The quantity is a number field labelled "Quantity" and described by the line's title and format; a change from 1 to 99 updates the line, and any other value is put back. `readonly` shows "× n" instead. The remove button asks first in `EcommerceConfirmDialog`; the line goes only once confirmed. `#confirm-remove` slot (`{ line, confirm, cancel }`) replaces that dialog with the site's own, `#remove` slot (`{ line }`) for the remove button's content, `#empty` slot. Classes `ecommerce-basket-lines__name`, `__image`, `__text`, `__title`, `__format`, `__quantity`, `__total` |
| `EcommerceConfirmDialog` | `title`, `message`, `confirmLabel?` (`'Ok'`), `cancelLabel?` (`'Cancel'`) | A modal native `<dialog>`, open while mounted, named by its title and described by its message. Emits `confirm` and `cancel` (the Cancel button or Escape). Classes `ecommerce-confirm-dialog`, `__body`, `__title`, `__message`, `__actions`, `__cancel`, `__confirm` |
| `EcommerceBasketSummary` | `label?` | Subtotal, discount with its code, total and the VAT wording; default slot for actions |
| `EcommerceCouponField` | `label?`, `placeholder?`, `labelClass?`, `inputClass?`, `buttonClass?`, `linkClass?` | Apply or remove a code; shows the discount, the API's reason for a refusal, or why a code no longer applies |
| `EcommerceCheckout` | `orderId?` (an unpaid order to pay instead of the basket), `shopPath?`, `forgotPasswordPath?`, `methodsLegend?`, `immediateAccessConsentLabel?`, `termsLabel?` (`'I agree to the'`), `termsLinkLabel?` (`'Terms and Conditions'`), `termsPath?` (`'/terms'`), `notesLabel?` (`'Extra notes'`), `notesClass?`, class props | The checkout page's content. Pay needs a tick box ticked first for each agreement the order requires: the terms (`termsAcceptanceRequired`, its link opening in a new tab) and immediate access to downloads (`immediateAccessConsentRequired`). The bundle's `checkout` settings decide which. `#payment-assurance` slot (`{ processor, gateway, cardBrands }`) replaces `EcommercePaymentAssurance` above the card form |
| `EcommercePaymentAssurance` | `processor?`, `gateway?`, `cardBrands?`, `infoPath?`, `infoLabel?`, `linkClass?` | The Pay step's "Secure payment" block. Each prop defaults to its `payment` option. Card marks (`visa`, `mastercard`, `maestro`, `amex`; unknown names are skipped, `[]` shows none) are inline SVGs from the CC0 [SVG Logos](https://github.com/gilbarbara/logos) set, each `role="img"` with the brand's name as its label, in a list labelled "Cards accepted". `#info` slot replaces the link. Classes `ecommerce-payment-assurance__header`, `__heading`, `__lock`, `__cards`, `__card` (with `data-card-brand`), `__processor`, `__notes`, `__note`, `__info`, `__link` |
| `EcommerceCheckoutIdentity` | `initialMode?`, `forgotPasswordPath?`, `verifyNotice?`, class props | Section 1 |
| `EcommerceCheckoutBilling` | `v-model`, `errors?`, `disabled?`, `savedAddresses?`, `savedAddressesLabel?` (`'Saved addresses'`) | Section 2's fields; default slot for actions |
| `EcommercePaymentMethodPicker` | `methods`, `v-model` (the chosen code), `disabled?`, `legend?` | The Pay step's choice of method. Classes `ecommerce-payment-method-picker` (`--single`), `__legend`, `__option` (`--selected`), `__radio`, `__name`, `__description` |
| `EcommerceOfflinePayment` | `notice?` | Class `ecommerce-offline-payment` |
| `EcommerceThreeDsChallenge` | `url`, `fields`, `paymentId`, `origin` | Posts every one of `fields` to `url` in its frame. Emits `complete(status)` and `cancel` |
| `EcommerceOrderConfirmation` | `orderId` | Default slot with the order |
| `EcommerceOrderSummary` | `order` | Lines, discount, total, VAT wording and card |
| `EcommerceOrderNotes` | `notes`, `label?` (`'Extra notes'`), `headingTag?` (`h2`), `headingClass?` | The customer's notes with their line breaks; class `ecommerce-order-notes` |
| `EcommerceAccountGate` | `initialMode?`, `heading?`, `headingTag?`, `verifyNotice?`, `forgotPasswordPath?` | Default slot for a signed-in customer, the sign-in form otherwise |
| `EcommerceAccountDashboard` | label props, `sentText?`, `failedText?`, `buttonClass?`, `linkClass?` | The dashboard's details. Classes `ecommerce-account-dashboard__details`, `__badge` (`data-verified`), `__sent`, `__error`, `__links`; colours `--ecommerce-verified`, `--ecommerce-unverified` and their `--ecommerce-on-*` |
| `EcommerceAccountPassword` | label props, `changedText?`, `mismatchText?`, `failedText?`, `labelClass?`, `inputClass?`, `buttonClass?` | The change password form. Classes `ecommerce-account-password`, `__error`, `__changed` |
| `EcommerceAccountProfile` | `fields?` (any of `firstName`, `lastName`, `phoneNumber`, `subscribedToNewsletter`), label and message props, `inputClass?`, `buttonClass?` | The profile form. Classes `ecommerce-account-profile`, `__pending`, `__error`, `__saved` |
| `EcommerceAccountAddresses` | label and message props, `headingClass?`, `buttonClass?`, `secondaryButtonClass?` | The address book. Classes `ecommerce-account-addresses__notice`, `__error`, `__editor`, `__empty`, `__list`, `__card` (`--default`) |
| `EcommerceAccount` | `section?` (`dashboard`, `profile`, `password`, `addresses`, `orders`), `initialMode?` | A section of the account in its shell, behind the sign-in form; the orders section reads `?page` |
| `EcommerceAccountLayout` | `page`, `crumbs?`, `title?`, `subtitle?`, `initialMode?` | `EcommerceAccountShell` behind `EcommerceAccountGate`; default and `actions` slots |
| `EcommerceAccountShell` | `page`, `crumbs?` (after the section), `title?`, `subtitle?`, `menuLabel?` (`'Your account'`), `components?` (the `account` slots by default) | Breadcrumb, menu and heading around the default slot; `breadcrumb`, `heading`, `menu-icon` and `actions` slots. Classes `ecommerce-account__breadcrumb`, `__menu`, `__menu-link` (`--active`), `__content`, `__header`, `__title`, `__subtitle` |
| `EcommerceOrderList` | `page?`, `emptyText?` (`'There are no results to display'`), class props | The customer's orders, a page at a time |
| `EcommerceOrderStateBadge` | `state` | The state's label on its `--ecommerce-state-<state>` colour, with the `state-icon` slot's component; class `ecommerce-order-state`, `data-state` |
| `EcommerceOrderDetail` | `orderId` (or an order number), class props | One order; emits `loaded(order)`; default slot with the order |
| `EcommerceDownloadButton` | `download`, `label?` (`'Download'`), `buttonClass?` | Starts one download through a signed link |
| `EcommerceReceiptButton` | `orderId`, `refund?` (its number), `label?`, `buttonClass?` | Downloads the order's receipt PDF, or with `refund` that refund's |
| `EcommerceReceipt` | `orderId`, `titleTag?` (`h1`) | The receipt and its print button |
| `EcommerceStarRating` | `rating`, `label?`, `locale?` | Five stars to the nearest half, as one `role="img"` labelled "4.5 out of 5" (the rating to one decimal place, or `label`). Display only. Classes `ecommerce-star-rating__star` with `--full`, `--half` or `--empty` |
| `EcommerceProductReviews` | `product` (IRI), `emptyText?`, `moreLabel?`, `loadingText?`, `titleTag?`, `moreClass?` | Loads the product's accepted reviews in the browser (`status=accepted`, so an admin sees what visitors see), newest first: author name, date, stars, title and comment. A "Show more reviews" button loads the next page. Slots: `review` (`{ review }`) replaces each review's markup, `empty`. Classes `ecommerce-product-reviews__list`, `__review`, `__meta`, `__author`, `__date`, `__rating`, `__title`, `__comment`, `__more`, `__empty`, `__loading`, `__error` |
| `EcommerceReviewForm` | `product` (IRI), label props, `sentText?`, `signInPath?` (default the account page), `signInLabel?`, `inputClass?`, `buttonClass?`, `linkClass?` | For a signed-in customer: the rating as five labelled radios in a fieldset ("Your rating", drawn as stars), title, review and the name to show, with the API's reasons beside each field. Once sent it says the review will appear when approved and emits `submitted`. A signed-out visitor sees a sign-in link instead. Classes `ecommerce-review-form__rating`, `__star` (`--on`, `--off`), `__hint`, `__error`, `__failure`, `__submit`, `__sent`, `__sign-in` |
| `EcommerceStat` | `label`, `value` (formatted), `change?` (a fraction, such as `0.12`, or null), `increase?` (`'good'`, `'bad'` or `'neutral'`: what a rise means), `comparedTo?` (`'the previous period'`), `sparkline?` (numbers), `loading?`, `locale?` | A figure on the kit's `CwaUiStat`, with its change as an arrow and a whole percentage (flat at 0%, nothing when `change` is null) coloured by `increase`, "on …" under it, and an optional sparkline. `data-stat` |
| `EcommerceChart` | `type` (`line`, `bar` or `hbar`), `label`, `data` (`{ label, …values }[]`), `series` (`{ key, label, muted?, dotted? }[]`), `format?` (a value as text), `totalFormat?` (an `hbar` row's total as text), `empty?`, `height?` (220) | One accent colour on the CwaUi kit's tokens, light and dark: the first series in the accent, the rest in a lighter shade of it, `muted` ones in the muted text colour and `dotted` ones a fainter, dotted line, which stops where it has no value. `line` draws lines, with `muted` series as bars (such as refunds below zero); `bar` stacks bars. Both use Unovis (`@unovis/vue`) in the browser only, loaded when first shown, with a crosshair tooltip, and a value axis stepped in whole minor units from zero, or a single zero line when every value is zero. `hbar` is plain HTML: a row per item in `data` order, its label and total, and a bar with a segment per series scaled to the largest row (`data-bar`, `data-segment` with `data-series` and `data-shade`). A key shows for two or more series |

## Payment methods

The checkout renders each payment method with a component chosen by the method's `gatewayFactory` and `kind`: the
registry is looked up by `<gatewayFactory>:<kind>` first, then by `<kind>` alone. The only built-in entry is
`offline`. A site adds or replaces entries
with the `paymentMethods` option, and a provider's bridge module through the `ecommerce:payment-methods` hook, which
gets the same object before the registry is built:

```ts
// a bridge module's setup
nuxt.hook('ecommerce:payment-methods', (methods) => {
  methods['stripe:card'] = { component: resolve('./runtime/StripeCard.vue'), available: resolve('./runtime/available.ts'), payButton: true }
})
```

A provider module's runtime code imports the module's helpers from `@cwa/nuxt-ecommerce/runtime`: `useEcommerceConfig`,
`loadScript`, `resetScripts`, `decimalAmount`, `describeError`, and the types `OrderResource`, `PaymentMethodResource`,
`PaymentMethodProps`, `PaymentOutcome`, `BrowserData` and the registry's. Nothing else is public.

Each entry is a component path, or `{ component, available?, payButton?, payLabel? }`:
- `available`: a module whose default export is `(method, { order }) => boolean | Promise<boolean>`. A method that
  answers `false`, throws, or takes more than 5 seconds is left out.
- `payButton: true`: the checkout's Pay button takes the payment, labelled by `payLabel` (`{amount}` is the order
  total; default `Pay {amount}`). The component renders above the agreements and exposes
  `payload(): Promise<object>` (throw an `Error` to show its message instead) and optionally `reset()`, called after
  a decline. Without it, the component renders in the Pay button's place, below the agreements, and is its own
  submit (a wallet button).

### The method component contract

Props (declare those you use and set `inheritAttrs: false`, as the checkout passes them all):

| Prop | Type | |
|---|---|---|
| `order` | `OrderResource` | The order being paid |
| `method` | `PaymentMethodResource` | `code`, `name`, `description`, `gatewayFactory`, `kind`, `publicConfig` |
| `prepare` | `(extra?) => Promise<object>` | `POST /orders/{id}/payments/prepare` with `{...extra, method: code}`; resolves to `clientData` |
| `submit` | `(payload) => Promise<PaymentOutcome \| null>` | Checks the agreements, starts the payment with `payload`, the browser's details and the agreements, and handles the result (below). `null` when it did not start or was refused |
| `requireAgreements` | `() => boolean` | Synchronous: `false`, with the checkout showing what to tick, when an agreement is missing. Call it in the click handler before opening a wallet's sheet, which must open in the same user gesture |
| `agreements` | `{ termsRequired, termsAccepted, immediateAccessConsentRequired, immediateAccessConsent, ready }` | Read-only |
| `settle` | `() => Promise<void>` | Re-reads the order and goes to the confirmation if it is paid, or shows why not |
| `busy` | `boolean` | A payment is in progress: disable the button |
| `buttonClass` | `string` | The checkout's main button classes |

The checkout handles every outcome of `submit`, so a component only reacts to the returned value (for example to
close a wallet sheet with success or failure):
- `succeeded`: goes to the confirmation.
- `failed`: shows a decline (worded for cards for a `card` method, else "Your payment was not completed…") and calls
  `reset()`.
- `challenge` with a `challenge` action: opens `EcommerceThreeDsChallenge` with its `url` and `fields`.
- `pending` with a `redirect` action: `window.location.assign(url)`, for an `https` URL only.
- `pending` with a `client` action: nothing; the component finishes with the provider's script, then calls `settle()`.
- `pending` with no action (offline): goes to the confirmation, which shows the method's instructions.
- A 4xx shows the API's violation messages (such as `payload.cardIdentifier`), a 409 or 502 re-reads the order.

## Composables

- `useBasket()`: one basket per app. `lines`, `itemCount`, `subtotal`, `discount`, `total`, `currency`, `couponCode`,
  `couponProblem`, `loading`, `error`, `revision`, `load()`, `add(variantIri, quantity?)`, `setQuantity(lineIri, quantity)`,
  `remove(lineIri)`, `applyCoupon(code)`, `removeCoupon()`, `contains(variantIri)`, `quantityOf(variantIri)`,
  `reset()`. Each line has `quantity`, `imageUrl` and `pageUrl` (null unless the API gives them), and `itemCount` counts copies.
  `load()` reads `GET /baskets/current` (404: no basket); the first `add()` creates one with `POST /baskets`, and a
  basket the API no longer has is recreated on add. Nothing is kept in browser storage: the API knows the requester's
  basket from its guest cookie or the signed-in customer. Changes run one at a time, so overlapping adds create one
  basket. Adding a variant already in the basket adds another copy to its line. The basket is forgotten on
  sign-out and reloaded on sign-in. It runs in the browser only: the basket is never part of a server-rendered (and
  cached) page.
- `useEcommerceConfig()`: the resolved module options.
- `useEcommerceProducts(references)`: products by IRI, from a getter of product IRIs (`null` and `undefined` are
  skipped). It fetches each product with `$cwa.fetchResource`, then its variants' IRIs, skipping any already in CWA's
  store, and fetches products added to the getter later. Returns `loaded`, a promise to await in `setup` so the server
  renders the prices; `resolve(iri)`, the product or `undefined` (for one the API doesn't have, such as a 404); and
  `activeVariants(iri)`, its variants not marked `active: false`. Products and variants are always referenced by IRI,
  never embedded. A product is the site's page data, so its IRI is the page data's own (`@id`), and it has `active`,
  `variants`, `averageRating` and `reviewCount` from its accepted reviews.

Requests send credentials, and only to the configured API origin: any other absolute URL is refused before it is sent.
Serve the app and the API from the same site (and scheme) so the guest basket cookie reaches the API. The 3-D Secure
result is expected from the API URL's origin (the page's origin when `apiUrl` is relative), where the bundle's routes
are served.

Error messages show the API's violation messages for a 4xx response, and a generic message otherwise; an error's
`detail` is never shown, except a refused download link's (see `/account/orders/:orderId`).

## Admin

The module registers its admin with `@cwa/nuxt` (2.0.0-beta.2 or later) through the `cwa:build:extend` hook, as the
E-commerce area (`/_cwa/ecommerce`, listed under Extensions), open to `ROLE_ADMIN`. Its menu has Sales (with Orders,
Coupons and Sales report as tabs), Products, Reviews and Payment methods.
Reviews shows how many are waiting for moderation, from `runtime/admin/counts.ts`. Each item opens
as a dialog at `/_cwa/ecommerce/<screen>/<IRI>`. Link between them with `cwaAdminRoute('ecommerce', '<screen>', iri?)`,
never a route name. They are built from the CWA admin kit (`CwaAdminList`, `useCwaAdminItem`, `CwaUiDialog` and the
`CwaUi*` components), so they look and behave like the built-in screens.

- **Orders** (`/_cwa/orders`): the orders from `GET /orders`, newest first, with the number, date, billing name and
  email, total and a state badge. Search matches the number or email; filter by state (`state[]`) and by the days
  placed (`createdAt[after]` and `createdAt[before]`, the last day included); sort by the Date or Total heading. A warning above
  the list says when the shop has no valid web address, so its order emails can't be sent (`GET /shop_status`). An order shows its
  summary, lines, totals, billing address and notes, its payments (date, gateway, method and card, status, amount,
  reference) and its downloads (`GET /orders/{id}/downloads`: granted, download count, last downloaded, revoked). An
  order waiting for an offline payment can, after a confirm, be marked paid (`POST /orders/{id}/mark-paid`). A paid order can have its confirmation email resent (`POST /orders/{id}/confirmation-email`), its missing downloads
  granted (`POST /orders/{id}/downloads/regrant`) and, after a confirm, be refunded (`POST /orders/{id}/refund`).
  The gateway and reference show once the API serialises them for admins. In its tables, SKUs, amounts, dates,
  statuses and references never wrap, a payment's gateway message and a refund's private note show on a line under it,
  and on a narrow screen each row stacks into label and value pairs. Refund amounts take the order's currency sign.
  An order whose `refundableThroughProvider` is false (an imported order, or a gateway that cannot refund) is refunded
  by recording it on the website only (`recordOnly`), and when the provider refuses a refund or cannot be reached (the
  API's 424) the dialog shows the reason and offers "Record it on the website only". Both need a reason and warn,
  inline and in the confirm, "This records the refund on the website only. Refund the money yourself in …", naming
  `payment.processor` or "your payment provider". A refund recorded only says so, and who recorded it, under its row.
  An order with `postage` shows it in its totals, and a refund that gave it back lists it with the products. While any
  is left (`postage` less `refundedPostage`), the refund dialog offers Postage beside the products, up to what is left,
  so postage can be refunded with them or on its own (`postage` in the request).
- **Coupons** (`/_cwa/coupons`): the coupons from `GET /coupons` with their discount, minimum, window and whether
  they are live, scheduled or ended, searched by code and sorted by the Coupon (code) or Window (end date)
  heading. Create, edit and delete a
  coupon: code, percentage or fixed amount, minimum subtotal, the variants it is limited to, the total and
  per-customer usage limits, and the start and end. Amounts are typed in major units (`5.00`) and saved in minor
  units, after the shop's currency sign; an empty limit means no limit. The API's 422s show on their fields.
  Each variant is named by its product's title, read from the product's own IRI.
- **Reviews** (`/_cwa/ecommerce/reviews`): the reviews from `GET /product_reviews`, newest first, with their title,
  author, product, rating, date and whether they are waiting, accepted or rejected, filtered by status, searched by
  title, text or author and sorted by the Rating or Date heading. A review opens to be read and accepted or rejected
  (`POST /product_reviews/{id}/accept` or `/reject`); the one it already is isn't offered. The menu's count
  (`GET /product_reviews?status=new`) loads when the area opens and after each review moderated there, not when a new
  review arrives meanwhile.
- **Payment methods** (`/_cwa/ecommerce/payment-methods`): the methods from `GET /payment_methods` in their checkout
  order, with their name, code, kind, gateway, position and whether they are enabled, searched by name and sorted by
  the Position or Payment method (name) heading. A method's dialog edits its name, description, instructions, position and enabled flag, and its
  gateway's settings for its kind from `GET /payment_gateways`'s field descriptors (`CwaUiDescriptorFields` under
  `gatewayConfig`). A secret reads back as `{ set }` and is edited in `CwaUiSecretInput`: Replace, or Remove (sent as
  `null`), either undone with Keep current before Save. Save sends only the changed keys, as a merge. A new method also
  takes its code, gateway and kind, which can't change later. Test connection (`POST /payment_methods/{id}/test-connection`)
  tests the saved settings, so it waits for unsaved changes to be saved, and shows the gateway's answer. Delete asks
  first; the API keeps a method that has taken payments.
- **Sales report** (`/_cwa/ecommerce/sales`): a day, week, month, quarter, year or any days, from `CwaUiPeriodPicker` (not past
  the current one), last month by default. The address keeps it: `?period=day&from=2026-06-03`,
  `?period=week&from=2026-06-01`, `?month=2026-06`, `?period=quarter&quarter=2026-Q2`, `?period=year&year=2026` or
  `?period=custom&from=…&to=…`, and `compare=off` when
  "Compare to previous period" is off. From `GET /reports/sales/summary`: Net revenue (with a sparkline), Orders, Units
  sold, Refunds, Postage (only when the period or the one before charged any) and Avg order, each with its change on
  the period before, and a chart of net revenue with refunds as
  muted bars below zero and, while comparing, the period before as a dotted line from its own first day (left out for a single day). From `GET /reports/sales`: By product (products ranked by net, bundle sales the lighter part
  of each bar, refunds taken off; named by `products.label`, such as "By book") and By format (each format's net and share), and Sales by product and format: a row for each, its
  bundle sales and refunds included, with totals (and any postage) that add up to the net revenue; on a phone, two lines
  a row. Download
  CSV saves the period's rows as `sales-<day|month|quarter|year|from-to-to>.csv` (`Accept: text/csv`, through
  `$cwa.cwaFetch`). Needs the bundle's sales report and summary.
- **Products** (`/_cwa/ecommerce/products`, its tab named by `products.label`'s plural): a page-data list from `@cwa/nuxt` of every page data type whose API docs
  list `variants`, with a From column (`runtime/admin/ProductPriceColumn.vue`: the lowest price of the active formats,
  "From £x", or "£x" when they all cost the same, "—" with none, and "Loading…" until they are in). A product opens in CWA's page-data dialog, which
  edits its title and page. The list's own heading, search and count come from `@cwa/nuxt`, named after the page data
  type.
- **Formats and prices** (the page-data dialog's `formats` tab, for the same types): `runtime/admin/ProductFormats.vue`
  takes the page data's `iri` and `data` and saves as it goes, so its saves never count towards the dialog's Save: the
  On sale switch sends `PATCH {active}` when toggled (and is put back if that fails). The formats are a
  `CwaUiItemList`: each shows its format, its SKU and file, and its price, dimmed and marked Not on sale when inactive,
  and opens when chosen; Delete asks first. A format is added or edited in its own small dialog: SKU, format, price
  (typed in major units after the shop's currency sign, saved in minor units), active and the private file path, with a bundle's components shown by SKU, read-only. It emits `saved` after
  each change.

## Tests

```sh
pnpm test
```

Vitest with `@vue/test-utils` and happy-dom; `#imports` is replaced by `test/stubs/imports.ts`, so no Nuxt app is needed.
The checkout is tested against a provider of its own (`test/fixtures`: a card form, a PayPal-like redirect button and a
wallet button registered as the `test` gateway), so the suite needs no payment provider. The admin screens' CWA components and `useCwaAdminItem` are
stubbed in `test/stubs/cwa-admin.ts`; the app's `nuxi typecheck` checks them against the real ones.
