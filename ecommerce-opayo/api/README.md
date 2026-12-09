# Components Web App: E-commerce Opayo Bundle

Opayo Pi payments for `components-web-app/ecommerce-bundle`: cards with 3-D Secure, PayPal, Apple Pay and Google Pay,
as the `opayo` gateway. Pair it with the `@cwa/nuxt-ecommerce-opayo` Nuxt module.

Status: alpha. Released from [components-web-app/extensions](https://github.com/components-web-app/extensions).

## Install
```bash
composer require components-web-app/ecommerce-opayo-bundle
```
It needs `components-web-app/ecommerce-bundle`, and the container fails to build without it. Register the bundle after
it (Symfony Flex does this for you):
```php
Silverback\EcommerceOpayoBundle\SilverbackEcommerceOpayoBundle::class => ['all' => true],
```
The gateway registers itself through the e-commerce bundle's `silverback_ecommerce.gateway_factory` tag.

```yaml
# config/packages/silverback_ecommerce_opayo.yaml (the defaults; only needed to change them)
silverback_ecommerce_opayo:
    sandbox_host: https://sandbox.opayo.eu.elavon.com/api/v1
    live_host: https://live.opayo.eu.elavon.com/api/v1
```

Import its routes under the e-commerce bundle's prefix:
```yaml
# config/routes/silverback_ecommerce_opayo.yaml
silverback_ecommerce_opayo:
    resource: '@SilverbackEcommerceOpayoBundle/config/routes.php'
    prefix: /_api/_ecommerce
```
That is `POST /payments/{paymentId}/opayo/3ds`, the old 3-D Secure notification address, kept for payments started
before the e-commerce bundle's single payment return route. The card issuer posts to it without the customer's
credentials, so put this rule beside the e-commerce bundle's public rules in `access_control`:
```yaml
- { path: ^/_api/_ecommerce/payments/[^/]+/opayo/3ds$, roles: PUBLIC_ACCESS, methods: [POST] }
```

## Payment methods
Each method on the `opayo` gateway has these settings:

| Setting | | Kinds |
|---|---|---|
| `vendorName` | required | all |
| `integrationKey` | required, secret | all |
| `integrationPassword` | required, secret | all |
| `sandbox` | public: which Opayo host to use, and which `sagepay.js` the card form loads | all |
| `applePayDomainAssociation` | text, never public | `apple_pay` |
| `googlePayGatewayMerchantId` | required, public | `google_pay` |
| `googlePayMerchantId` | public | `google_pay` |
| `googlePayEnvironment` | public, `TEST` or `PRODUCTION` | `google_pay` |

Keys are never read from committed config. Enter them in the admin, where secrets are sealed with the e-commerce
bundle's `secrets_key`, or have a deploy read them from environment variables:
```bash
bin/console ecommerce:payment-method:configure card --gateway=opayo --kind=card --name="Credit or debit card" \
    --config=vendorName=myvendor --config=sandbox=false \
    --secret-env=integrationKey=OPAYO_INTEGRATION_KEY --secret-env=integrationPassword=OPAYO_INTEGRATION_PASSWORD
```

## Cards
Preparing a card method returns `{merchantSessionKey, expiry}` for Opayo's drop-in form, and the payment's payload is
`{merchantSessionKey, cardIdentifier}`. It needs the `browser` details for 3-D Secure. A challenge is posted to the
card issuer with `creq` and `threeDSSessionData`, and the payment return checks the `threeDSSessionData` before asking
Opayo for the outcome. A card that needs 3-D Secure version 1 fails.

## PayPal
Opayo takes PayPal for a vendor whose MyOpayo account has the PayPal business account added (Vendor Settings > Digital
Wallets); otherwise it refuses with code 1030 and the payment fails. The customer's browser goes to PayPal as a full
page, never in an iframe.

## Apple Pay and Google Pay
Both are methods on the `opayo` gateway, of kind `apple_pay` and `google_pay`, and need the wallet added to the vendor
in MyOpayo (Settings > Pay Methods); otherwise Opayo refuses them.

**Apple Pay** uses the Opayo-managed certificate, so the site holds no Apple certificate. Preparing asks Opayo for a
merchant session key and then for an Apple Pay session (`POST /applepay/sessions` with `vendorName` and `domainName`),
and returns Opayo's session response unchanged as `applePaySession`. The front end removes `status`, `statusDetail` and
`sessionValidationToken` from it before `completeMerchantValidation()`, and sends the token back when it starts the
payment. `paymentData` is the `token.paymentData` object Apple gives `onpaymentauthorized`; the API sends it to Opayo
base64-encoded as `paymentMethod.applePay.paymentData`, with its header's `applicationData`, `displayName` (cut to 20
characters), the session validation token and the customer's IP address. Apple Pay is authenticated on the device, so
no 3-D Secure step follows: the payment is `succeeded` or `failed`. Each missing or invalid payload field is a 422 on
`payload.<field>`. Apple fetches `/.well-known/apple-developer-merchantid-domain-association` from each live domain;
the method's `applePayDomainAssociation` setting (text, never public) holds the file, and
`GET /apple-pay/domain-association` (under the routes prefix) serves it as `text/plain`, publicly cacheable for five
minutes, or 404 when there is no enabled Apple Pay method with one. The front end proxies the well-known path to it.
Apple does not check domains in Opayo's sandbox.

**Google Pay** settings: `googlePayGatewayMerchantId` (required: the Gateway Merchant ID MyOpayo shows under Settings >
Pay Methods > Add Google Pay), `googlePayMerchantId` (Google's own merchant ID, required in `PRODUCTION`) and
`googlePayEnvironment` (`TEST` or `PRODUCTION`, by default `TEST` when `sandbox` is set and `PRODUCTION` otherwise).
Its `publicConfig` is exactly `{gatewayMerchantId, environment, merchantId}`; the front end tokenises with gateway
`opayoelavon` and auth methods `PAN_ONLY` and `CRYPTOGRAM_3DS`. `token` is
`paymentData.paymentMethodData.tokenizationData.token`, which the API base64-encodes into
`paymentMethod.googlePay.payload`, with the customer's IP address and the `strongCustomerAuthentication` a card sends,
so it needs `browser`. A `PAN_ONLY` card can be challenged: the payment is `challenge` with the same action as a
card's, and the result comes back through the return route.

## Tests
```bash
composer install
vendor/bin/phpunit
```
The test app boots both bundles. Opayo is never called: its HTTP client is a `MockHttpClient` answered by
`TestBundle\Opayo\OpayoMock`, which fails the test on any request it has no response for.
