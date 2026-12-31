# Components Web App: E-commerce Bundle

E-commerce for [Components Web App](https://github.com/components-web-app) sites: catalogue, basket, coupons, checkout
through any payment gateway, orders, digital downloads, receipts and sales reporting. Digital goods first.

Pair it with the `@cwa/nuxt-ecommerce` Nuxt module. Payment providers come as their own bundles, such as
`components-web-app/ecommerce-opayo-bundle`.

Status: alpha. Released from [components-web-app/extensions](https://github.com/components-web-app/extensions).

## Requirements
CWA's API Components Bundle, which the bundle builds on, and PHP's `intl` extension (to word money amounts in coupon
messages and emails). Symfony Mailer and TwigBundle send the order emails, and a Flysystem storage holds the paid files.
The bundle maps its entities and API resources from `src/Entity` itself; the host generates the migration.

Every email is sent from the API Components Bundle's `MAILER_EMAIL`, such as `Shop <shop@example.com>`.

The site's products are its own CWA page data class, extending `Silverback\EcommerceBundle\Entity\AbstractProduct`
and named in `product_class`. The container fails to build if the class does not extend it. The concrete class is a
normal CWA page data entity with its own table, which gets the product's columns (`active`, `average_rating`,
`review_count`):
```php
#[ORM\Entity]
#[ApiResource]
class BookPageData extends AbstractProduct
{
}
```

The shop keeps its own customer, `Silverback\EcommerceBundle\Entity\Customer` (table `ecommerce_customer`), linked
one-to-one to the site's CWA user (`user_id`, unique, deleted with the user). Baskets, orders, saved addresses, downloads
and reviews belong to the customer, and the site's user needs nothing from the bundle. The user class is the API
Components Bundle's `user.class_name`, or `user_class` when it is set; either must extend
`Cwa\ApiBundle\Entity\User\AbstractUser`, or the container fails to build. A signed-in user's customer is
created the first time they need one: their first basket, checkout, saved address or review, or signing in with a guest
basket. Reading orders or downloads creates none. `Customer\CurrentCustomer` finds the signed-in user's (`get()`
creates it, `find()` does not), and `of($user)` any user's, for imports; a created customer is saved with the next flush.
The customer is never serialised.
```yaml
silverback_ecommerce:
    currency: GBP
    # user_class: App\Entity\User            # the default: the API Components Bundle's user.class_name
    product_class: App\Entity\BookPageData
    order_number_prefix: SHOP-                 # SHOP-000001, SHOP-000002, ...
    app_origin: '%env(default::ECOMMERCE_APP_ORIGIN)%' # the default: the front end's origin, such as https://example.com
    order:
        unpaid_lifetime: 86400                 # seconds before an unpaid order is cancelled
    checkout:
        require_immediate_access_consent: true # the default: paying for downloads needs immediateAccessConsent
        require_terms_acceptance: false        # the default: true makes paying for any order need termsAccepted
    payment:
        reconcile_after: 900                   # seconds before a payment in progress is checked with its gateway
        abandon_after: 3600                    # seconds before a payment in progress is abandoned
        return_path: /checkout/complete/{id}   # the default: where the browser goes after PayPal
    coupon_rate_limit:                         # coupon codes tried per basket and per IP address, in a sliding window
        enabled: true
        limit: 10
        interval: 10 minutes
        cache_pool: cache.app                  # where the attempts are kept
    review_rate_limit:                         # reviews sent per customer and per IP address, in a sliding window
        enabled: true
        limit: 5
        interval: 1 hour
        cache_pool: cache.app
    receipt:
        seller_name: Example Ltd               # all four default to empty
        seller_address: ['1 High Street', 'London', 'SW1A 1AA']
        vat_number: GB123456789
        vat_rate: 0                            # the VAT percentage included in prices
        vat_wording: 'VAT: zero-rated'         # on receipts and order emails
        page_path: /account/orders/{id}/receipt  # the default; {id} and {number} are the order's
    downloads:
        storage: ecommerce.storage             # a League\Flysystem\FilesystemOperator service id
        link_lifetime: 300                     # seconds a signed download link works for (10 to 3600)
        page_path: /account/orders/{id}        # the default: the order's page, with its downloads
    emails:
        enabled: true
        admin_recipients: [orders@example.com] # emailed about each paid order and each payment alert
    secrets_key: '%env(default::ECOMMERCE_SECRETS_KEY)%'  # the default: encrypts payment method secrets
```

`app_origin` is the address order emails link to, and where 3-D Secure and PayPal send the customer back. The settings
`cwa add` installs use the CWA site's own address (`https://` and `BROWSER_SERVER_NAME`) unless `ECOMMERCE_APP_ORIGIN` is
set. Without a valid one orders are still paid, but their emails are not sent and each is logged as critical with what to
set. `GET /shop_status` (admins only) gives the same explanation as `appOriginProblem`, or null when the address is fine.

`ECOMMERCE_SECRETS_KEY` is a base64 32-byte key, made with `php -r "echo base64_encode(random_bytes(32));"`. It is
read only when a payment method's secret is saved or used, so a site with no secrets needs none, and a missing or
malformed key then fails that request with a 500 that never names the key or the secret. Changing the key makes every
stored secret unreadable: enter them again.

The bundle defines two Symfony Workflow state machines, `ecommerce_order` and `ecommerce_payment`. Import its routes
for the payment return, the Apple Pay domain association and download links, under a prefix your web server sends to PHP (with CWA, under `/_api`):
```yaml
# config/routes/silverback_ecommerce.yaml
silverback_ecommerce:
    resource: '@SilverbackEcommerceBundle/config/routes.php'
    prefix: /_api/_ecommerce
```

Guests use the basket without signing in, so if the host's `access_control` requires authentication for writes, put
these rules before that one (with the host's API and bundle route prefixes):
```yaml
- { path: ^/_api/baskets(/[^/]+/(lines|coupon))?$, roles: PUBLIC_ACCESS, methods: [POST] }
- { path: ^/_api/baskets/[^/]+/coupon$, roles: PUBLIC_ACCESS, methods: [DELETE] }
- { path: ^/_api/basket_lines/[^/]+$, roles: PUBLIC_ACCESS, methods: [PATCH, DELETE] }
- { path: ^/_api/_ecommerce/payments/[^/]+/return$, roles: PUBLIC_ACCESS, methods: [GET, POST] }
- { path: ^/_api/_ecommerce/downloads/[^/]+/file$, roles: PUBLIC_ACCESS, methods: [GET] }
```
The card issuer's page posts the 3-D Secure result inside the checkout's iframe, without the customer's credentials, so
the payment return must be public and must not need a CSRF token. The download route checks the signed link and the signed-in
customer itself, so it can be public too and answers a request without credentials with its own 401. The browser
arrives at the payment return from the gateway, and the route needs no credentials, so it must be public as well.

A guest's token cookie lasts 30 days. Run this daily to delete guest baskets older than that:
```bash
bin/console ecommerce:baskets:prune
```

Run this every 10 minutes:
```bash
bin/console ecommerce:payments:reconcile
```
It asks each payment's gateway about payments still in progress after `reconcile_after` and finalises them, abandons those still in
progress after `abandon_after`, and cancels orders unpaid after `unpaid_lifetime` that have no payment in progress. It
exits with a failure if anything could not be reconciled.

## Catalogue
A product is CWA page data: its title is the page data's `title`, its page is the page data's route, and it is read and
written as the site's page data resource (`/page_data/...`), with CWA's own access rules. It adds `active` (on sale,
false unless set), `averageRating` and `reviewCount` (from its accepted reviews, read only) and `variants`. A product
with no page of its own, such as a bundle, is page data with no route and `isReachableWithoutRoute`, so visitors can
still read it.

`/product_variants` are written by admins. A variant has its `product`, a unique `sku`, a `format`, a `price` above zero
in minor units, `active` (true unless set otherwise) and an optional private `filePath`, shown to admins only. Others
see only the active variants of products on sale: any other variant is left out of collections and of its product's
`variants`, and reading it is a 404. A product not on sale stays readable page data with no `variants`. Its variants,
and inactive variants, cannot be added to a basket or checked out.

A product's `variants` are IRIs (`/product_variants/{id}`), never embedded objects: fetch each variant from its own
IRI, so a change to one variant purges only the cached responses and pages that fetched it.

A bundle is a variant with `components`, other variants that are not bundles themselves. Giving a variant components is
refused (422 on `components`) if it includes itself or a bundle, if none of its components has a price, or if the
variant is already a component of a bundle. Changing a component's price so that a bundle including it has no priced
component left is refused with a 422 on `price`.

## Reviews
`/product_reviews` follows Sylius's product reviews. A review has the `product` (IRI), a `rating` from 1 to 5, a `title`
(up to 255 characters), a `comment` (up to 5000), the `authorName` its writer chose to show (up to 64), a `status`
(`new`, `accepted` or `rejected`) and `createdAt`. Who wrote it, and their email address, are never serialised.

- **Writing:** `POST /product_reviews` with `{product, rating, title, comment, authorName}` by a signed-in customer
  (401 otherwise) creates a review with status `new`, whatever else is sent. Text is trimmed. Each customer reviews a
  product once, whatever the status of their first review (422 on `product`, "You have already reviewed this
  product."), and an inactive or unknown product is a 422 on `product`. Unlike Sylius, guests cannot review: a site
  that wants them would need spam protection the bundle does not have. Each customer and each IP address can send
  `review_rate_limit.limit` reviews per `interval`, counted whether or not they are accepted, then gets a 429 with
  `Retry-After`.
- **Reading:** anyone reads the accepted reviews of active products, newest first, ten a page (`view.next` links the
  next page). `?product=` takes the product's IRI or id. `?search=` matches part of the title, comment or
  author name, and `order[createdAt]` or `order[rating]` sorts. Others are a 404, and are left out of collections.
- **Moderation (admins):** admins see every review at the same URLs, with `?status=new` or
  `status[]=new&status[]=rejected` (anything else is a 422), and their responses are `Cache-Control: private,
  no-store`. A front end showing reviews to visitors should ask for `status=accepted`, so an admin browsing the shop
  sees what visitors see. `POST /product_reviews/{id}/accept` and `/reject` set the status, from any other status (409
  if it already has it). `PATCH` corrects `title`, `comment`, `rating` and `authorName`; `DELETE` removes a review.
  Anyone else gets a 403.

A product shows `averageRating` (the mean of its accepted reviews, to two decimal places, 0 without any) and
`reviewCount` (how many are accepted). They are recalculated in the same flush as any review is created, changed or
removed, through the API or not, so the product's cached responses are purged with it.

Admins are emailed about each new review (`admin_new_review`, see Emails).

`ProductReview`'s constructor takes the product, author, rating, title, comment, author name and creation date, and
`setStatus()` moderates it, so a site can import reviews from another shop.

### Review requests
`bin/console ecommerce:orders:request-reviews [--limit=N]` asks customers to review what they bought, once per order, by
calling `Review\ReviewRequestSenderInterface::send()` for each paid order paid at least `review_requests.delay_days`
(default 30) ago, oldest first. A pending order more than `review_requests.window_days` (default 30) past that is marked
`skipped` instead, so a pause never sends a backlog. Run it once a day.

An order's `reviewRequestState` is `pending` (new orders), `sent` (with `reviewRequestedAt`) or `skipped`. `send()`
returning false skips the order (nothing to review); an exception leaves it pending for the next run, is logged as an
error, and makes the command fail. While the sender's `isEnabled()` is false the command sends nothing and changes
nothing.

The default sender, `MailerReviewRequestSender`, emails the order's address the `review_request` template (see Emails)
with each product of the order once, linked to its page through `ProductLinksInterface`, and is enabled with
`emails.enabled`. To send through a mailing service instead, alias the interface to your own service;
`Review\ReviewableProducts::of($order)` gives the products with absolute URLs.

## Basket
- `GET /baskets/current` returns the requester's basket, or 404 when they have none. It never creates one.
- `POST /baskets` returns the requester's basket, creating it if needed.
- `POST /baskets/{id}/lines`, `PATCH` and `DELETE /basket_lines/{id}` change the lines. Each line shows the product
  `title`, the variant `format`, `quantity`, `unitPrice` and `total` (`unitPrice` × `quantity`). A line holds 1 to 99
  copies (`BasketLine::MAX_QUANTITY`); any other `quantity` is a 422 on `quantity`. Posting a variant already in the
  basket adds the posted `quantity` (1 by default) to its line and returns that line, unless that would pass 99. A
  coupon's discount, the order line totals and a bundle's revenue split all follow the line total, so they cover every
  copy. Signing in keeps the customer basket's line for a variant both baskets hold.
- `POST /baskets/{id}/coupon` with `{"code": "..."}` applies a coupon (200 with the basket), replacing any other.
  `DELETE /baskets/{id}/coupon` removes it (204).

A basket shows `subtotal`, `discount` and `total` in minor units, plus `couponCode` and `couponProblem`. Prices and
coupon rules are checked every time the basket is read. If a basket with a coupon stops qualifying, for example because
a line was removed or the coupon expired, the code stays on the basket, `discount` is 0, and `couponProblem` says why.

Each line also shows `imageUrl` and `pageUrl`, from `Silverback\EcommerceBundle\Catalogue\ProductLinksInterface`
(`imageUrl(ProductVariant)`, `pageUrl(ProductVariant)`). The default, `NoProductLinks`, gives null for both. A site
whose product pages and pictures live outside the bundle aliases the interface to its own service:

```php
$services->alias(ProductLinksInterface::class, App\Ecommerce\MyProductLinks::class);
```

## Coupons
`/coupons` is admin-only. A coupon has:
- `code`: trimmed and upper-cased, so codes are unique and matched without regard to case.
- `type` and `value`: `percentage` (`value` 1 to 100) or `fixed` (`value` in minor units).
- `minimumSubtotal`: compared with the basket subtotal before discount.
- `variants`: when set, only lines for these variants are discounted.
- `usageLimit` and `usageLimitPerCustomer`: optional.
- `startsAt` and `endsAt`: optional, kept in UTC whatever offset they are given with. `endsAt` is exclusive.

`GET /coupons` is in code order. `search` matches part of the code, whatever the case, and `order[code]`,
`order[startsAt]` or `order[endsAt]` (`asc` or `desc`) sorts it.

The discount applies to the eligible lines' amount and never exceeds it. A percentage is rounded up to a whole minor
unit, in the customer's favour. A code that is used up, already used by this customer, for nothing in the basket, or
below the minimum is refused with a 422 violation on `code` that gives the reason. A code that is unknown, not started
or expired gets the same "This code is not valid.", so codes cannot be found by guessing, and each basket and IP address
can try `coupon_rate_limit.limit` codes per `interval` before getting a 429 with `Retry-After`. The per-customer limit is
checked once the basket belongs to a signed-in customer.

Uses are counted through `Silverback\EcommerceBundle\Coupon\CouponUsageInterface`. The default counts orders: an order
awaiting payment reserves a use, a paid or refunded order has used it, and a cancelled order releases it. A basket's own
unpaid order is not counted against it.

## Checkout
`POST /checkout` with `{"billingAddress": {...}}` and an `Idempotency-Key` header turns the requester's basket into an
order awaiting payment (201). The billing address needs `firstName`, `lastName`, `address1`, `city`, `postalCode` (not
for IE), a two-letter `country` and, for the US, `state`. `address2` is optional. An optional `notes` string (the
customer's extra notes, up to 2,000 characters once trimmed, or a 422 on `notes`) is kept on the order, trimmed, with a
blank one stored as null.

Checkout is refused with a 422 for an empty basket (`lines`), a line whose product or variant is no longer active
(`lines`), a line with more than 99 copies (`lines`) or a coupon that no longer applies (`couponCode`). It is refused with a 409 while a payment for the basket's previous order
is in progress. A new checkout replaces any earlier unpaid order from the same basket. An order that costs nothing is
paid at once.

`Silverback\EcommerceBundle\Checkout\CheckoutCustomerResolverInterface` decides who places the order. The default needs
a signed-in customer and gives a 401 otherwise. Alias the interface to your own service to change that.

## Orders
## Address book

`/customer_addresses` is the signed-in customer's own address book, with the fields and rules of an order's billing
address (`firstName`, `lastName`, `address1`, `address2`, `city`, `postalCode`, `country`, `state`) and a read-only
`default`:
- `GET /customer_addresses` lists them, the default first, then the oldest first, without pagination.
- `POST /customer_addresses` adds one. A customer's first address becomes their default.
- `PATCH` and `DELETE /customer_addresses/{id}` change or remove one. Deleting the default makes the oldest left the
  default.
- `POST /customer_addresses/{id}/default` makes one the default and every other one not.

Anyone else, admins included, gets a 404, and a request without credentials a 401. The customer is never serialised and
can't be set. `CustomerAddress::toBillingAddress()` copies one into an order's billing address.

`GET /orders` and `GET /orders/{id}` show an order to its customer and to admins only. An order belongs to the customer
with the same id. `GET /orders?mine=true` lists the requester's own orders only, admins included, so an account page
never needs to know who is an admin; `mine=false` or no `mine` lists everything the requester may see, and any other
value is a 422 on `mine`. An order has:
- `number`: the prefix and six digits, in sequence.
- `state`, `email`, `currency`, `subtotal`, `discount`, `total`, `couponCode` and `billingAddress`.
- `notes`: the customer's extra notes from the checkout, when they gave any.
- `lines`: snapshots of the variant's `sku`, product `title`, `format` and `unitPrice` at checkout, with `quantity`,
  `subtotal`, `discount` and `total`. A coupon's discount is split across the lines it applies to in proportion to their
  amounts, to the penny. `componentSkus` lists the SKUs a bundle line was sold with (empty for other lines), so its
  downloads can be shown on it.
- `payments`: each with `method` (`card` or `paypal`), `status`, `statusDetail`, `amount`, `currency`, `cardType`
  (`PayPal` for a PayPal payment) and `lastFourDigits`.
- `createdAt`, `paidAt`, `cancelledAt` and `refundedAt`.
- `termsAcceptanceRequired` and `immediateAccessConsentRequired`: what paying for it needs (see Payments), and
  `termsAcceptedAt` and `immediateAccessConsentAt` once given.

`GET /orders` also takes these query parameters, which combine with each other and with `mine`. A customer still sees
only their own orders whatever they search for.
- `state`: one or more of `awaiting_payment`, `paid`, `cancelled` and `refunded`, as `state=paid` or
  `state[]=paid&state[]=refunded`. Any other state is a 422.
- `number`: exactly this order number, as `number=000004932`, such as for an old link that names the number.
- `search`: part of the order number or of the email address, whatever the case, as `search=000123` or
  `search=ada@`.
- `createdAt[after]` and `createdAt[before]`: both inclusive, as an ISO 8601 date (`2026-11-01`, which is midnight) or
  date and time (`2026-11-01T09:30:00Z`, with an optional fraction of a second and an offset written `%2B01:00` in a
  URL). Anything else is a 422. Without an offset, the time is in PHP's default timezone, which is how the orders are
  stored.
- `order[createdAt]` and `order[total]`: `asc` or `desc`. Anything else is a 422. The default is `createdAt` newest
  first.

```
GET /orders?state[]=paid&state[]=refunded&search=example.com&createdAt[after]=2026-11-01&order[total]=desc
```

A bundle line also records `allocations`, shown to admins only. They split the line's total across the bundle's
components by their list prices at the time of sale, or equally if none of them has a price. Each share is rounded down
and the pennies left over go to the largest remainders, so the allocations add up to the line total exactly.

Order states (`ecommerce_order`): `awaiting_payment` goes to `paid` (`pay`) or `cancelled` (`cancel`), and `paid` goes
to `refunded` (`refund`). `pay` needs a succeeded payment of exactly the order's total and currency, or an order that
costs nothing.

Changing a basket cancels its order awaiting payment. A change is a line added, changed or removed, a coupon applied or
removed, or a guest basket merged in at sign-in. An order with a payment in progress is kept until that payment
settles, and is cancelled then unless the payment succeeded. Once an order is paid, its lines and coupon are removed
from the basket.

## Payment methods and gateways
A **gateway factory** is a service that implements `Payment\Gateway\GatewayFactoryInterface` (autoconfigured with the
`silverback_ecommerce.gateway_factory` tag). It names its gateway, lists its settings as `GatewayConfigField`s (type
`string`, `text`, `bool` or `int`, whether each is required, secret or public, and the kinds it applies to, every kind
when it names none), lists the kinds it takes
(`PaymentMethodKind`: `card`, `paypal`, `apple_pay`, `google_pay`, `offline`) and builds a gateway from a method's
settings. The bundle has one: `offline` (no settings,
offline kind). Provider bundles add their own, such as `opayo` from `components-web-app/ecommerce-opayo-bundle`. A factory may also implement `PublicConfigGatewayFactoryInterface`, to shape a kind's `publicConfig` from
its public settings, and `ValidatingGatewayFactoryInterface`, for rules across settings (each a 422 on its setting).
A setting for another kind is refused (422) and left out of both views, and saving a method drops the stored settings
that do not apply to its kind.

A gateway implements `PaymentGatewayInterface::start(Payment, PaymentMethod, payload, StartContext)` and any of these:
`PreparingGatewayInterface` (`prepare()` gives the front end `clientData` before it starts),
`ReturnHandlingGatewayInterface` (verifies a browser return or a 3-D Secure result with the provider),
`StatusFetchingGatewayInterface` (the reconcile command's status lookup), `RefundingGatewayInterface`,
`ConnectionTestingGatewayInterface`, and `ManuallySettledGatewayInterface` (paid only when an admin marks it paid; the
reconcile command leaves it alone). Each step returns a `GatewayResult`: `paid`, `declined` (with field errors when the
details were refused), `pending` (no answer: the provider may have taken it) or `actionRequired` with a `GatewayAction`
of type `redirect` (a URL), `challenge` (a URL and the fields to post to it) or `client` (data for the front end), or no
action when the customer pays outside the site. A gateway never throws because the provider is unreachable: it returns
`pending`. An exception from `start()` means nothing was sent, so the payment is failed and logged as critical.

A **payment method** (`/payment_methods`) is what the customer chooses: a unique `code` (lower-case letters and digits
joined by `-` or `_`, set when created), `name`, `description`, `instructions`, `position`, `enabled`, `gatewayFactory`,
`kind` (one the factory takes) and `gatewayConfig`. Admins create, change and delete them. Everyone else lists only the
enabled methods, by position, with `code`, `name`, `description`, `gatewayFactory`, `kind` and `publicConfig` (the
settings marked public, as the gateway shapes them). Admins also read `instructions`, `position`, `enabled` and `gatewayConfig`, where each secret is
only `{"set": true|false}`. A write that leaves out a secret keeps it, and `null` clears one that is not required. Each
unknown setting, wrong type, missing required setting, unknown gateway and kind the gateway does not take is a 422 on
its own path, such as `gatewayConfig.vendorName`. Secrets are stored sealed with `secrets_key` (libsodium secretbox,
prefixed `v1:`) and are never serialized, logged or put in an exception message. A method that payments reference
cannot be deleted (422): disable it instead. `POST /payment_methods/{id}/test-connection` (admins) gives `{ok, message}`,
or a 409 for a gateway with nothing to test. `GET /payment_gateways` (admins) lists the installed gateways with their
`name`, `label`, `kinds` and `configFields` (each with the `kinds` it applies to). All of these are `private, no-store`. The list takes `search` (part of the name, whatever the case) and `order[position]` or `order[name]` (`asc` or `desc`).

A deploy creates or updates a method with `ecommerce:payment-method:configure`, reading secrets from environment
variables, so they never appear in a command line or the shell history. For example, with the Opayo bundle:
```bash
bin/console ecommerce:payment-method:configure card --gateway=opayo --kind=card --name="Credit or debit card" \
    --config=vendorName=myvendor --config=sandbox=false \
    --secret-env=integrationKey=OPAYO_INTEGRATION_KEY --secret-env=integrationPassword=OPAYO_INTEGRATION_PASSWORD
bin/console ecommerce:payment-method:configure paypal --gateway=opayo --kind=paypal --name=PayPal --position=1 \
    --config=vendorName=myvendor --config=sandbox=false \
    --secret-env=integrationKey=OPAYO_INTEGRATION_KEY --secret-env=integrationPassword=OPAYO_INTEGRATION_PASSWORD
```
Running it again updates the method and keeps any secret it is not given. `--disable` disables it; otherwise an
existing method keeps its `enabled` and `position`. With `--keep-details`, an existing method keeps its name, kind,
gateway, position and `enabled` too and only its settings change, so a deploy that runs the command every time never
undoes an admin's changes; a new method is still created from every option. `--secret-env` reads any setting, secret or
not, from an environment variable. An invalid method exits 2 and lists every problem.

Each payment keeps its method (`paymentMethod`, cleared if the method is deleted), a snapshot of the method's code,
name and kind, and a display `label` (the gateway's, else "Visa ending 4242", else the card type, else the method name).
Orders show each payment's `kind`, `methodName`, `label` and `instructions` (the method's current ones); admins also
see `gateway`, `methodCode` and `transactionId`. A payment taken before methods existed uses the first method on its
gateway.

### Paying
1. `POST /orders/{id}/payments/prepare` with `{method: code}` (the order's customer, while it awaits payment) returns
   `{method, clientData}`: for example, for the Opayo bundle's card method, `{merchantSessionKey, expiry}` for the drop-in form; for Google
   Pay, `{merchantSessionKey}`; for Apple Pay, `{merchantSessionKey, applePaySession}` (see below); `{}` for a gateway
   with nothing to prepare. `domain` (optional, a host name of up to 100 characters) is the domain Apple Pay is shown
   on, defaulting to `app_origin`'s host. An unknown or disabled method is a 422 on `method`, an order that cannot be paid a
   409, and a provider that cannot be reached a 502. No payment is made, so preparing again is harmless.
2. `POST /orders/{id}/payments` with an `Idempotency-Key` header takes the payment, with
   `{method, payload, browser, immediateAccessConsent, termsAccepted}`. `method` is an enabled method's `code` (a 422 on
   `method` otherwise, before the gateway is called). `payload` is whatever that gateway takes: for example, for the Opayo bundle's card method,
   `{merchantSessionKey, cardIdentifier}` from the drop-in form; for Apple Pay,
   `{merchantSessionKey, paymentData, displayName, sessionValidationToken}`; for Google Pay, `{merchantSessionKey, token}`;
   nothing for PayPal or an offline method. `browser` is
   `{javascriptEnabled, javaEnabled, language, colorDepth, screenHeight, screenWidth, timezoneOffset, userAgent}`, where
   `timezoneOffset` is `Date.getTimezoneOffset()`, and an Opayo card or Google Pay method needs it. The IP address and Accept header
   come from the request, and the amount always comes from the order. The response is always
   `{paymentId, status, statusDetail, action}`, where `action` is `null` or `{type, url, fields, data}`:
   - `succeeded`: the order is paid.
   - `failed`, with `statusDetail`: the order still awaits payment and the customer can try again.
   - `challenge`, with an action of type `challenge`: post every one of `fields` to `url` in an iframe (Opayo: `creq`
     and `threeDSSessionData`). A card that needs 3-D Secure version 1 fails.
   - `pending`, with an action of type `redirect`: set `window.location` to `url` (PayPal).
   - `pending`, with an action of type `client`: hand `data` to the provider's script in the browser.
   - `pending` with no action: an offline method; the order shows the method's `instructions`.

   What the customer must agree to is set under `checkout`, and the order says which applies:
   - `require_immediate_access_consent` (default `true`): an order with any line that grants a file, directly or
     through a bundle's components, has `immediateAccessConsentRequired: true`, and paying for it needs
     `immediateAccessConsent: true`: the customer's agreement to get the files straight away, which under UK and EU
     consumer law ends their right to cancel once the files are supplied. The order records the time as
     `immediateAccessConsentAt`. With `false`, `immediateAccessConsentRequired` is always `false`.
   - `require_terms_acceptance` (default `false`): with `true`, every order has `termsAcceptanceRequired: true`, and
     paying for it needs `termsAccepted: true`, recorded as `termsAcceptedAt`.

   A missing agreement is a 422 on `termsAccepted` or `immediateAccessConsent` before the gateway is called, whatever the
   method's kind, offline included. Each time is
   recorded once, when the first payment starts.

   A gateway's field errors come back as a 422 with violations under `payload`, for example on
   `payload.cardIdentifier`, or on `browser`. A 409 means the order
   is not awaiting payment, a payment is already in progress, or the method is unavailable (422). A 502 means the
   provider gave no answer: the payment stays in progress until the gateway confirms it or the reconcile command
   abandons it. A payment that could not be sent is failed and logged as critical, and the request gives a 500.
3. The provider returns to `GET` or `POST /payments/{paymentId}/return` (under the routes prefix): the 3-D Secure result
   for a card, the browser after PayPal. The gateway first checks the return is for this payment (Opayo: the
   `threeDSSessionData` for a challenge, and the `transactionId` given at the start, if any, for a redirect), or the
   request is a 400 and the provider is not asked. The outcome is then read from the provider, never taken from the
   URL. A payment already settled answers with its status without asking again. A challenged payment's page sends
   `postMessage({paymentId, status})` to `app_origin` only; any other return is redirected to `app_origin` with
   `payment.return_path` (`/checkout/complete/{id}` by default; `{id}` and `{number}` are the order's) and
   `?payment={paymentId}&status={status}`. Either way the front end re-reads `GET /orders/{id}` rather than trusting
   the status.

### Apple Pay domain association
Apple fetches `/.well-known/apple-developer-merchantid-domain-association` from each live domain. A gateway that takes
`apple_pay` can offer an `applePayDomainAssociation` setting (text, never public) to hold the file, and
`GET /apple-pay/domain-association` (under the routes prefix) serves the enabled Apple Pay method's as `text/plain`,
publicly cacheable for five minutes, or 404 when there is none. The front end proxies the well-known path to it.

A payment that succeeds for an order that can no longer be paid is refunded at once. A success for an amount other than
the order's fails the payment. A payment the reconcile command abandons may have been charged when the gateway never
gave it a transaction id, or gave no answer when asked about it in that run, whether it was `pending` or in a
`challenge`. One that the gateway says is still waiting for the customer has not been charged. All three cases are
logged as critical and dispatched as a `PaymentAlertEvent`.

An offline payment stays `pending`, and blocks other payments on its order, until an admin calls
`POST /orders/{id}/mark-paid`, which pays it through the same path as any gateway (409 when the order has no offline
payment in progress). The reconcile command never abandons it, but cancels the order once it is unpaid for
`unpaid_lifetime` only when it has no payment in progress, so an unpaid offline order stays until an admin acts.

Admins refund some or all of a paid order with `POST /orders/{id}/refund`. An empty body refunds everything left,
postage included. Otherwise:
- `lines`: `{position, amount}` for each order line to refund, in minor units, up to what is left on it. An empty list
  refunds postage only.
- `postage`: postage to refund, in minor units, up to what is left of it. By default, what is left when `lines` is
  left out, and none when it is given.
- `reason`: shown to the customer on the refund's email and receipt. `note`: only admins see it.
- `removeDownloads` (default true): revokes the chosen lines' files, except those another line of the order still gives.
- `refundedTotal`: the order's `refundedTotal` the admin was looking at. A 409 if it has changed since.

Each refund is an `OrderRefund`, never changed later, and is in the order's `refunds`, with its `amount` and the
`postage` that amount includes. The order stays `paid`, with a `refundedTotal` and `refundedPostage`, until nothing is
left, its postage included, then becomes `refunded`. Copies count as returned in the reports only with the
refund that leaves nothing on their line; money back before that is a discount. A bundle's refund is split between its
components in proportion to what is left of each one's allocation. Lines or amounts that cannot be refunded get a 422.

An order that is not paid, whose payment was taken
through a gateway that is not installed, such as an imported order's, or whose gateway cannot refund, gets a 409; a
refund the provider does not accept, or cannot be reached for, gets a 424 with its reason, and nothing is recorded.

When the provider cannot make the refund, the admin makes it there themselves and records it with `recordOnly: true`,
which never calls the provider. It needs a `reason` and the `refundedTotal` the admin was looking at (a 422 without
them), so a refund the provider has made since is never recorded twice. Otherwise it is like any refund: the same
lines and limits, reports, email, events and downloads. Its `OrderRefund` has `recordedOnly` true and `recordedBy` (the
admin's user identifier), which only admins read. Admins also read each order's `refundableThroughProvider`, false when
its payment's gateway is not installed or cannot refund, so only recording is possible.

Payment states (`ecommerce_payment`): `new`, `pending`, `challenge`, `succeeded`, `failed`, `refunded` and `abandoned`.
The merchant session key, card identifier and challenge result are never stored or logged.

## Downloads
When an order is paid, its customer is granted a download for each variant with a `filePath`: each line's variant, and
the components a bundle line was sold with, once each, however many copies the line has. Variants without a file, such as a paperback, are skipped. A
refund revokes the order's downloads.

- `GET /downloads` and `GET /downloads/{id}` show the signed-in customer's own downloads that are not revoked, admins
  included: `sku`, `title`, `format`, `order`, `orderNumber`, `grantedAt`, `downloadCount` and `lastDownloadedAt`. The
  file path is never shown. Others get a 404, and a request without credentials a 401. `?order=<order IRI>` keeps one
  order's downloads.
- `POST /downloads/{id}/link` returns `{url, expiresAt}`: a link signed for that download and its customer, whose id
  is one of the signed parameters, valid for `downloads.link_lifetime` seconds.
- The link (`GET /downloads/{id}/file` under the routes prefix) streams the file from the `downloads.storage`
  Flysystem storage as an attachment named after the title, with `Cache-Control: private, no-store`, and counts the
  download. The link alone is not enough: it needs the customer's session, so open it in the browser that is signed in
  to the API (with CWA, the same site's auth cookie), not from an email or another device. Without credentials it gets
  a 401. An expired, unsigned or altered link, or one opened by anyone but its customer, admins included, gets a 403. A
  revoked download, or a file missing from storage, gets a 404.

The files are read from the variant when downloaded, so replacing a file reaches everyone who bought it. Keep the
storage private: with league/flysystem-bundle,
```yaml
flysystem:
    storages:
        ecommerce.storage:
            adapter: local
            options:
                directory: '%kernel.project_dir%/var/ebooks'
```
Without `downloads.storage`, a link gives a 503 and a critical log.

Before issuing a link, the bundle asks `Silverback\EcommerceBundle\Download\DownloadAccessCheckerInterface`, which
returns null to allow it or the reason for a 403, shown to the customer. The default allows every customer their own
downloads. Alias the interface to your own service to, for example, require a verified email address outside the
session the order was placed in. That 403 is a problem response whose `type` is `/errors/download-access`
(`Silverback\EcommerceBundle\Exception\DownloadAccessDeniedException::TYPE`) and whose `detail` is the reason, so a
front end shows `detail` when it sees that type and its own message for any other error.

`Silverback\EcommerceBundle\Download\DownloadEntitlements::grant()` grants a paid order's downloads and returns how many.
It does nothing for an order that is not paid, or that was granted before. To grant the downloads of imported orders, or
of orders whose grant failed (logged as critical), run:
```bash
bin/console ecommerce:downloads:grant SHOP-000123 SHOP-000124   # these orders
bin/console ecommerce:downloads:grant --all-paid                # every paid order without downloads
```
Running it again changes nothing. An order number that is not found or not paid is reported, and the command exits with
a failure. Order numbers and `--all-paid` together are refused, and nothing is granted.

For admins only (403 for anyone else, 401 without credentials):
- `GET /orders/{id}/downloads` lists an order's downloads, revoked ones included, by `sku`: `sku`, `title`, `format`,
  `order`, `orderNumber`, `grantedAt`, `downloadCount`, `lastDownloadedAt` and `revokedAt`, with nulls shown. The file
  path is never shown. An order that does not exist gives an empty list.
- `POST /orders/{id}/downloads/regrant` grants a paid order the downloads it is missing, for example for variants given
  a file after the sale, and returns `{"granted": 2}`. It adds a download only for a variant the order has none for,
  revoked or not, so running it again grants 0 and never duplicates one. An order that is not paid, refunded included,
  or that has lost its customer, gets a 409. `DownloadEntitlements::grantMissing()` does the same from code.

## Importing orders
`Silverback\EcommerceBundle\Import\OrderImporter` brings settled orders over from another shop. Describe each with an
`OrderSnapshot` of the values it was sold with: `number`, `customer` (a `Customer`, from `CurrentCustomer::of($user)`), `currency`, `billingAddress`, `createdAt`, `paidAt`,
`state` (`paid`, or `refunded` with `refundedAt`), optional `email` (the customer's by default), `postage` (in minor
units, default 0), `couponCode` and `coupon`, `reviewRequest` (default `skipped`, so an imported order is never asked for a review; `sent` or `pending`), a list of `OrderLineSnapshot` (`sku`, `title`, `format`, `unitPrice`, `quantity`, `discount`, optional
`variant` and, for a bundle line, a list of `AllocationSnapshot` with `sku`, `title`, `format`, `weight` and optional
`variant`), and an optional `PaymentSnapshot` (`gateway`, the system it was taken through, `requestedAt`, and optional
`completedAt`, `transactionId`, `statusDetail`, `cardType`, `lastFourDigits`, `kind` (a `PaymentMethodKind`, `Card` by
default), `methodCode` (1 to 64 characters) and `methodName`). The payment report groups an imported payment by its
`methodCode`, or by its gateway when it has none. Its label is "Visa ending 4242" when it has a card type and last four
digits, the card type alone, or else its `methodName`.
```php
$order = $importer->import(new OrderSnapshot(
    number: 'OLD-1001', customer: $currentCustomer->of($user), currency: 'GBP', billingAddress: $address,
    createdAt: $placedAt, paidAt: $paidAt,
    lines: [new OrderLineSnapshot('book-pdf', 'The Book', 'PDF', 1299, variant: $variant)],
    payment: new PaymentSnapshot('old_shop', $paidAt),
));
$entityManager->flush();
```
`import()` persists the order, its lines, allocations and payment without flushing, and reads nothing from the
variants: their prices and titles are left alone. An order's `total` is its lines, less their discount, plus its
`postage`. A line may sell a variant with no file, such as a paperback, active or not: it grants no download and still
counts in the reports. A bundle line's total is split between its allocations by weight, or
equally when every weight is 0. No workflow runs and no event is dispatched, so no email is sent and no download is
granted (run `ecommerce:downloads:grant` afterwards), and the order number sequence is not moved. A payment cannot claim
the configured gateway's name, so an imported order can never be refunded through it. `recordRefund()` marks an imported
order refunded when it was refunded where it was paid, without a workflow or an event. It revokes the order's downloads
at once, and marks the order and its payment refunded without flushing, so flush afterwards. `correctPayment()` corrects
how an imported order's payment was taken, paid or refunded: its `kind`, `methodCode`, `methodName`, and optional
`cardType`, `lastFourDigits` and `label`. Those left out are cleared, and the label is then built as on import. It
refuses a payment taken through an installed gateway, and does not flush.

## Receipts
An order's receipt is a snapshot: the items, prices, email and billing address are the order's own, and the seller, VAT
number, wording and rate are kept on it when it is paid or imported (`Order::$receiptDetails`). Later settings or account
changes never alter it.

`GET /orders/{id}/receipt/pdf` (a bundle route, so under the site's prefix) downloads the receipt as a PDF, and
`/orders/{id}/refunds/{number}/receipt/pdf` a refund's own receipt, numbered `<order number>-R1`, `-R2` and so on. The
original stays as issued. Only the order's customer and admins get them (404 otherwise), and the receipt endpoint's
`pdfUrl`, and each of its `refunds`' `pdfUrl`, link to them. Both PDFs use `templates/receipt/receipt.html.twig` and the API Components Bundle's email
logo (PNG or JPEG). Without a `vat_number` they are plain receipts with no VAT columns.

An order with postage has it on its receipt (`postage`), PDF and emails as a line of its own, and a refund that gives it
back has it on the refund's. Postage takes the shop's `vat_rate`, like the goods it carries: none for a zero-rated shop.

`GET /orders/{id}/receipt` returns the VAT receipt of a paid or refunded order to its customer and to admins (404
otherwise): `number` (the order number), `state`, `paidAt`, `refundedAt`, `seller` (`name`, `address` and `vatNumber`
from the `receipt` settings), `vatWording`, `email`, `billingAddress`, `lines` (`title`, `format`, `sku`, `quantity`,
`unitPrice`, `subtotal`, `discount` and `total`), `currency`, `subtotal`, `discount`, `total`, `couponCode` and
`payment` (`cardType` and `lastFourDigits`, or null for a free order). The front end renders it as a page.

## Sales report
`GET /reports/sales` (admins only) lists the units and revenue of each variant over a period: `?month=2026-07`, or
`?from=2026-07-01&to=2026-07-31` (both days included). Days and months are read in `reports.timezone` (default `UTC`):
```yaml
silverback_ecommerce:
    reports:
        timezone: Europe/London
```
Each row has `kind`, `sku`, `title`, `format`, `bundleSku`, `bundleTitle`, `currency`, `units`, `gross` (list price
times units), `discount` (gross less net) and `net`, in minor units. A sale counts in the period the order was paid in,
refunded later or not, as a `sale` row; a refund counts in the period it was refunded in, as a `refund` row with
negative amounts. A bundle line has no row of its own: each component has a row with that bundle's `bundleSku` and
`bundleTitle`, its list price at the time of sale as `gross` and its allocation as `net`, so summing `net` gives the
revenue once. A variant sold on its own has null `bundleSku` and `bundleTitle`. Send `Accept: text/csv` for the same
rows as CSV. `Report\SalesReport::rows($from, $until)` returns them for any other use, such as royalties.

`GET /reports/sales/summary` (admins only) takes the same period, counts the same way and returns, in the shop's
`currency` and minor units, the period's `from`, `to` and `totals`: `netRevenue` (sales less refunds), `orders` (paid in
the period), `units` (less those refunded), `refunds` and `refundCount` (refunded in the period),
`averageOrderValue` (sales over orders, or null) and `postage` (charged on the period's orders, less postage refunded in
it). Net revenue includes postage; the rows of `GET /reports/sales` never do, since postage is no product's revenue. `series` has a point per day, or per month for a period over 92 days,
with `period` (`2026-07-01` or `2026-07`), `netRevenue` and `refunds`, empty ones at zero. `interval` says which.
`?compare=previous` adds `previous` (`from`, `to`, `totals` and `series`) for the period before of the same length: the same
number of calendar months for whole months, such as the month or quarter before, or else of days. Otherwise
`previous` is null.

`Report\PaymentReport::rows($from, $until)` gives what was taken and given back over a period by payment method and
currency, for posting to a bookkeeping system. A row has `kind` (`sale` or `refund`), `method`, `currency` and `amount`
(minor units, positive for refunds too). It covers the same orders as the sales report: an order's total when it was
paid and each refund when it was made, both under the payment that paid the order
(`PaymentReport::payingPayment()`). `method` is that payment's method code, or its gateway when it has none, such as an
imported payment. Orders with nothing to pay add nothing. It has no endpoint.

## Emails
They extend the API Components Bundle's email template, with its `website_name`, `emails.logo` and `emails.logo_width`,
so overriding `@CwaApi/emails/_template.html.twig` restyles them too. The order confirmation and the
refund email have their receipt PDF attached. If the PDF cannot be made, the email is sent without it and a critical
error is logged.

The bundle sends these with Symfony Mailer, from Twig templates in `templates/email/`, each as HTML and text:

| Template | To | When |
|---|---|---|
| `order_confirmation` | The customer | An order is paid. Lines (with "× 2" for more than one copy), totals, the VAT wording, and links to the downloads page (when the order has downloads) and the receipt page. |
| `refund_confirmation` | The customer | An order is refunded. The amount, and that the files can no longer be downloaded. |
| `admin_new_order` | `emails.admin_recipients` | An order is paid. The customer, payment, country, lines and the customer's notes when there are any (`notes`). |
| `admin_payment_alert` | `emails.admin_recipients` | A `PaymentAlertEvent`. |
| `admin_new_review` | `emails.admin_recipients` | A customer writes a review. Its product, rating, name, title, comment and id. A failure is logged as critical and the review is kept. |
| `review_request` | The customer | `ecommerce:orders:request-reviews`, with the default sender (see Review requests). `products` (`title`, `url`, `imageUrl`) and `order_number`. |

The links are `app_origin` followed by `downloads.page_path` or `receipt.page_path`. Override a template in
`templates/bundles/SilverbackEcommerceBundle/email/`; `{% do email.setSubject('...') %}` changes its subject. The
templates get plain data only (a `receipt` like the receipt endpoint's, and URLs), so the emails can be sent through
Messenger. The `ecommerce_money` filter formats minor units, as in `{{ receipt.total|ecommerce_money(receipt.currency) }}`.
An email that cannot be sent is logged as critical and does not stop the others. `emails.enabled: false` sends none.

Admins send a paid order's confirmation to its customer again with `POST /orders/{id}/confirmation-email`, which returns
`{"sent": true}`. The admin emails are not sent again. Anyone else gets a 403. An order that is not paid, refunded
included, or that has no email address, gets a 409, as does any order while `emails.enabled` is false. A mailer
transport failure gives a 502.

## HTTP caching

Reviews sent to admins are private too (see Reviews). Baskets, basket lines, coupons, orders (including payment preparation and starts), downloads, the address book,
payment methods, payment gateways and the payment return are always sent with
`Cache-Control: private, no-store`, whatever API Platform's default `cache_headers` are. A guest's basket depends only on
its cookie, so a shared cache must never store or merge these responses. Products and variants keep the defaults.

## Idempotency
`POST /checkout` and `POST /orders/{id}/payments` need an `Idempotency-Key` header holding a new UUID for each press of
the button, or they give a 400. The API Components Bundle handles the key: a retry with the same key and request within
a day gets the first response again, with `Idempotent-Replayed: true`, including the 422 or 502 for a payment the
gateway refused or didn't answer. A request refused before anything is saved, such as the 409 for a payment already in
progress or a validation 422, isn't stored under the key, so a retry with that key is checked again. The bundle's README
lists the other answers, such as a 422 for the same key with a different request. A payment is saved before its gateway is called, and
the gateway is called once the save has committed, outside any database transaction.

## Events
These are dispatched after the change is committed. A listener that fails is logged and does not undo the change.
- `OrderPaidEvent` (the order, and its payment unless the order was free): the bundle grants the downloads, then sends
  the confirmation and admin emails.
- `OrderCancelledEvent` (the order, and the reason `basket_changed`, `replaced` or `expired`).
- `OrderRefundedEvent` (the order, payment and `OrderRefund`), for each refund of some or all of an order: the bundle
  revokes the refund's downloads and sends its email.
- `PaymentStartedEvent`, `PaymentSucceededEvent`, `PaymentFailedEvent` and `PaymentRefundedEvent` (the payment).
- `PaymentAlertEvent` (the payment, and the reason `amount_mismatch`, `late_success_refunded`,
  `late_success_not_refunded` or `outcome_unknown_abandoned`): the bundle emails the admin recipients.

- `NewsletterPreferenceChangedEvent`, for a user class that implements `Model\NewsletterSubscriberInterface`
  (`getEmailAddress()`, which a CWA user has, and `isSubscribedToNewsletter()`): dispatched after a flush that subscribes a user (a new one included), unsubscribes
  one, or changes a subscriber's email address. It has the user as `customer`, the `change` (`subscribed`, `unsubscribed` or
  `email_changed`), the `emailAddress`, the `previousEmailAddress` when the address changed in the same flush, and
  `subscribed` and `wasSubscribed`. A mailing list keyed by email removes `previousEmailAddress` and adds
  `emailAddress`. `Customer\NewsletterPreferenceTracker::suspend($callback)` saves changes without the event, for
  imports of choices the list already has.

The workflows' own events, such as `workflow.ecommerce_order.completed.pay`, run inside the transaction instead.

## CWA page components
When the API Components Bundle is registered, the bundle also maps three of its components, in
`Silverback\EcommerceBundle\Cwa`, so a site can put the shop on CWA pages and editors can add content around it:

| Component | Table | Fields |
|---|---|---|
| `EcommerceBasket` | `ecommerce_basket_component` | none |
| `EcommerceCheckout` | `ecommerce_checkout_component` | none |
| `EcommerceAccount` | `ecommerce_account_component` | `section`: `dashboard` (default), `profile`, `password`, `addresses` or `orders` |

They are plain components (`/component/ecommerce_baskets` and so on, CWA's own access rules) that `@cwa/nuxt-ecommerce`
renders with its components of the same names (its `cwaPages` option). Without the API Components Bundle they are not
mapped, so the bundle runs on its own. The site makes the pages and the migration for the tables.

## Upgrading

### To 0.1.0-alpha.2: postage
Orders and refunds hold postage. Run `bin/console doctrine:migrations:diff`; on PostgreSQL it adds two columns, which
leave existing orders and refunds with none:
```sql
ALTER TABLE ecommerce_order ADD postage INT DEFAULT 0 NOT NULL;
ALTER TABLE ecommerce_order_refund ADD postage INT DEFAULT 0 NOT NULL;
```
The sales summary's `totals` gain `postage`, and `Model\Receipt` a `postage` argument, last and 0 by default.

### To the bundle's own customer
In development versions before 0.1.0-alpha.1 the site's user was the customer: it implemented `Model\CustomerInterface`, was named in
`customer_class`, and the shop's tables pointed at the user table. Both are gone. To move a site:

1. Remove `customer_class` from `config/packages/silverback_ecommerce.yaml` (set `user_class` only if the user class is
   not the API Components Bundle's `user.class_name`), and `implements CustomerInterface` from the user. A user that
   implements `NewsletterSubscriberInterface` keeps it.
2. Give `OrderSnapshot`, `CouponUsageInterface::countUsesBy()` and `DownloadAccessCheckerInterface::check()` a
   `Customer` where they had the user (`CurrentCustomer::of($user)`), and read the user through
   `Order::getCustomer()?->getUser()`.
3. Run `bin/console doctrine:migrations:diff`. On PostgreSQL it creates `ecommerce_customer`, then drops and re-adds the
   foreign key of `ecommerce_order.customer_id`, `ecommerce_basket.customer_id`, `ecommerce_customer_address.customer_id`,
   `ecommerce_download_entitlement.customer_id` and `ecommerce_product_review.author_id` to point at it:
   ```sql
   CREATE TABLE ecommerce_customer (created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, id UUID NOT NULL, user_id UUID NOT NULL, PRIMARY KEY (id));
   CREATE UNIQUE INDEX UNIQ_1A4CDEBCA76ED395 ON ecommerce_customer (user_id);
   ALTER TABLE ecommerce_customer ADD CONSTRAINT FK_1A4CDEBCA76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE;
   ALTER TABLE ecommerce_order DROP CONSTRAINT fk_f24ad5159395c3f3;
   ALTER TABLE ecommerce_order ADD CONSTRAINT FK_F24AD5159395C3F3 FOREIGN KEY (customer_id) REFERENCES ecommerce_customer (id) ON DELETE SET NULL NOT DEFERRABLE;
   -- and the same for ecommerce_basket, ecommerce_product_review, ecommerce_download_entitlement and ecommerce_customer_address
   ```
4. Add one statement to that migration, after the `ecommerce_customer` table and its constraint and before the first
   `DROP CONSTRAINT`. It gives every user with shop data a customer with **the user's own id**, so the existing
   `customer_id` and `author_id` values stay valid as they are and no other row is rewritten:
   ```sql
   INSERT INTO ecommerce_customer (id, user_id, created_at)
   SELECT u.id, u.id, u.created_at FROM "user" u
   WHERE u.id IN (
       SELECT customer_id FROM ecommerce_order
       UNION SELECT customer_id FROM ecommerce_basket
       UNION SELECT customer_id FROM ecommerce_customer_address
       UNION SELECT customer_id FROM ecommerce_download_entitlement
       UNION SELECT author_id FROM ecommerce_product_review
   );
   ```
   Use the site's user table name (`"user"` above; on MySQL or MariaDB quote it with backticks). Without this
   statement the first re-added foreign key fails on the existing rows. Users with no shop data get their customer when
   they first need one.
5. Its `down()` drops the five foreign keys, re-adds them against the user table, and drops `ecommerce_customer`: the
   ids are the users', so nothing else changes back.

Download links signed before the upgrade name the user's id, which is now their customer's, so they keep working.

## Tests
```bash
composer install
vendor/bin/phpunit
```
The functional suite runs on the test app in `tests/Functional/app` (SQLite in memory, rolled back per test). Its users are
entities (`tests/Functional/TestBundle`): `admin`, `customer` and `other`, each with their username as password, signed
in by HTTP basic or JSON login at `/login`. No payment provider is called: the test app installs a `fake` gateway
(`TestBundle\Payment`, kinds `card`, `paypal` and `apple_pay`) and seeds its methods `card` and `paypal`. Its start
outcome is chosen by the payload or queued with `FakeProvider::answerWith()`, and `FakeProvider` records what was
charged and refunded.
Paid files are kept in an in-memory Flysystem storage (`TestBundle\Flysystem\TestStorage`), and emails go to the
`null://` mailer, checked with Symfony's mailer assertions.
`tests/Install` boots the same test app in an `install` environment whose product is the extension's
`install/api/src/Entity/ProductPageData.php`, the class `cwa add ecommerce` creates, and sells it. It is skipped where
that folder is missing, as in the split `components-web-app/ecommerce-bundle` repository.
