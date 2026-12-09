<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional\Payment;

use ApiPlatform\Test\Client;
use PHPUnit\Framework\Attributes\DataProvider;
use Ramsey\Uuid\Uuid;
use Silverback\EcommerceBundle\Event\OrderPaidEvent;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceOpayoBundle\Tests\Functional\Checkout\CheckoutTrait;
use Silverback\EcommerceOpayoBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\EventListener\EventRecorder;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Opayo\OpayoMock;
use Symfony\Contracts\HttpClient\ResponseInterface;

class OpayoWalletPaymentTest extends FunctionalTestCase
{
    use CheckoutTrait;
    use OpayoWalletTrait;

    private const array APPLE_PAYMENT_DATA = [
        'version' => 'EC_v1',
        'data' => '3+f4oOTwPa6f1UZ6tG/CE=',
        'signature' => 'MIAGCSqGSIb3DQ/AAAA==',
        'header' => [
            'applicationData' => 'FOeVKLA/PFE4wrw==',
            'ephemeralPublicKey' => 'MFkwEwYHK/Mdw==',
            'publicKeyHash' => 'l0CnXdMv/D1I=',
            'transactionId' => '32b4f3',
        ],
    ];
    private const string GOOGLE_TOKEN = '{"signature":"MEQCIH6Q4OwQ0jAceFEkGF0JID6sJNXxOEi4r+mA7biRxqBQAiAondqoUpU/bdsrAOpZIsrHQS9nwiiNwOrr24RyPeHA0Q==","protocolVersion":"ECv2","signedMessage":"{\"encryptedMessage\":\"ZW5jcnlwdGVk\",\"tag\":\"dGFn\"}"}';

    public function testApplePayPrepareReturnsAMerchantSessionKeyAndOpayosApplePaySession(): void
    {
        $client = static::createClient();
        self::createApplePayMethod($client);
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::merchantSessionKey(self::MERCHANT_SESSION_KEY), OpayoMock::applePaySession());

        $response = self::prepare($client, $order, ['method' => 'apple_pay', 'validationUrl' => 'https://apple-pay-gateway.apple.com/paymentservices/startSession', 'domain' => 'shop.example.com']);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['method' => 'apple_pay', 'clientData' => ['merchantSessionKey' => self::MERCHANT_SESSION_KEY, 'applePaySession' => OpayoMock::applePaySessionBody()]], array_diff_key($response->toArray(), ['@context' => 1, '@id' => 1, '@type' => 1]));
        [$session, $applePay] = OpayoMock::requests();
        self::assertSame(['POST', OpayoMock::HOST . '/merchant-session-keys', ['vendorName' => 'testvendor']], [$session['method'], $session['url'], $session['body']]);
        self::assertSame(['POST', OpayoMock::HOST . '/applepay/sessions', ['vendorName' => 'testvendor', 'domainName' => 'shop.example.com']], [$applePay['method'], $applePay['url'], $applePay['body']]);
        self::assertSame(['Authorization: Basic ' . base64_encode('test-integration-key:test-integration-password')], $applePay['headers']['authorization']);
    }

    public function testApplePayPrepareNamesTheAppOriginsDomainWhenTheBrowserGivesNone(): void
    {
        $client = static::createClient();
        self::createApplePayMethod($client);
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::merchantSessionKey(self::MERCHANT_SESSION_KEY), OpayoMock::applePaySession());

        self::prepare($client, $order, ['method' => 'apple_pay']);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['vendorName' => 'testvendor', 'domainName' => 'app.example.com'], OpayoMock::lastRequest()['body']);
    }

    public function testApplePayPrepareRefusesADomainThatIsNotAHostName(): void
    {
        $client = static::createClient();
        self::createApplePayMethod($client);
        $order = self::placeOrder($client);

        $response = self::prepare($client, $order, ['method' => 'apple_pay', 'domain' => 'https://shop.example.com/checkout']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['domain'], array_column($response->toArray(false)['violations'], 'propertyPath'));
        self::assertSame([], OpayoMock::requests());
    }

    public function testAnApplePaySessionOpayoRefusesIsABadGateway(): void
    {
        $client = static::createClient();
        self::createApplePayMethod($client);
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::merchantSessionKey(self::MERCHANT_SESSION_KEY), OpayoMock::walletNotEnrolled());

        self::prepare($client, $order, ['method' => 'apple_pay']);

        self::assertResponseStatusCodeSame(502);
    }

    public function testApplePaySendsTheEncodedPaymentDataToOpayoAndIsPaid(): void
    {
        $client = static::createClient();
        self::createApplePayMethod($client);
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::walletPaid(1299));

        $response = self::payWith($client, $order, 'apple_pay', self::applePayload());

        self::assertResponseStatusCodeSame(201);
        $outcome = $response->toArray();
        self::assertSame(['succeeded', null], [$outcome['status'], $outcome['action']]);
        $transaction = OpayoMock::lastRequest();
        self::assertSame(['POST', OpayoMock::HOST . '/transactions'], [$transaction['method'], $transaction['url']]);
        self::assertSame([
            'transactionType' => 'Payment',
            'paymentMethod' => ['applePay' => [
                'merchantSessionKey' => self::MERCHANT_SESSION_KEY,
                'clientIpAddress' => '127.0.0.1',
                'sessionValidationToken' => 'session-validation-token-1',
                'paymentData' => base64_encode(json_encode(self::APPLE_PAYMENT_DATA, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES)),
                'applicationData' => 'FOeVKLA/PFE4wrw==',
                'displayName' => 'Visa 1234',
            ]],
            'vendorTxCode' => $outcome['paymentId'],
            'amount' => 1299,
            'currency' => 'EUR',
            'description' => 'Order ' . $order['number'],
            'customerFirstName' => 'Ada',
            'customerLastName' => 'Lovelace',
            'billingAddress' => ['address1' => '12 St James\'s Square', 'city' => 'London', 'postalCode' => 'SW1Y 4LB', 'country' => 'GB'],
            'customerEmail' => 'customer@example.com',
        ], $transaction['body']);
        $payment = self::findPayment($outcome['paymentId']);
        self::assertSame([PaymentMethodKind::ApplePay, OpayoMock::TRANSACTION_ID, 'Apple Pay'], [$payment->getKind(), $payment->getTransactionId(), $payment->getLabel()]);
        self::assertSame('paid', self::readOrder($client, $order['@id'])['state']);
        self::assertCount(1, EventRecorder::of(OrderPaidEvent::class));
    }

    public function testADeclinedApplePayPaymentFails(): void
    {
        $client = static::createClient();
        self::createApplePayMethod($client);
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::declined(1299));

        $outcome = self::payWith($client, $order, 'apple_pay', self::applePayload())->toArray();

        self::assertSame(['failed', 'The Authorisation was Declined by the bank.', null], [$outcome['status'], $outcome['statusDetail'], $outcome['action']]);
        self::assertSame('awaiting_payment', self::readOrder($client, $order['@id'])['state']);
    }

    public function testAnApplePayDisplayNameIsCutToOpayosLimit(): void
    {
        $client = static::createClient();
        self::createApplePayMethod($client);
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::walletPaid(1299));

        self::payWith($client, $order, 'apple_pay', ['displayName' => 'MasterCard 1234 Debit Platinum'] + self::applePayload());

        self::assertSame('MasterCard 1234 Debi', OpayoMock::lastRequest()['body']['paymentMethod']['applePay']['displayName']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidApplePayloads(): iterable
    {
        yield 'no merchant session key' => [['merchantSessionKey' => null], 'merchantSessionKey'];
        yield 'a blank merchant session key' => [['merchantSessionKey' => ''], 'merchantSessionKey'];
        yield 'no payment data' => [['paymentData' => null], 'paymentData'];
        yield 'payment data that is not an object' => [['paymentData' => 'eyJkYXRhIjoiIn0='], 'paymentData'];
        yield 'empty payment data' => [['paymentData' => []], 'paymentData'];
        yield 'no session validation token' => [['sessionValidationToken' => null], 'sessionValidationToken'];
        yield 'a display name that is not text' => [['displayName' => ['Visa']], 'displayName'];
    }

    /**
     * @param array<string, mixed> $change
     */
    #[DataProvider('invalidApplePayloads')]
    public function testAnInvalidApplePayPayloadFieldIsRefused(array $change, string $field): void
    {
        $client = static::createClient();
        self::createApplePayMethod($client);
        $order = self::placeOrder($client);

        $response = self::payWith($client, $order, 'apple_pay', array_filter($change + self::applePayload(), static fn (mixed $value): bool => null !== $value));

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['payload.' . $field], array_column($response->toArray(false)['violations'], 'propertyPath'));
        self::assertSame([], OpayoMock::requests());
    }

    public function testGooglePayPrepareReturnsOnlyAMerchantSessionKey(): void
    {
        $client = static::createClient();
        self::createGooglePayMethod($client);
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::merchantSessionKey(self::MERCHANT_SESSION_KEY));

        $response = self::prepare($client, $order, ['method' => 'google_pay']);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['method' => 'google_pay', 'clientData' => ['merchantSessionKey' => self::MERCHANT_SESSION_KEY]], array_diff_key($response->toArray(), ['@context' => 1, '@id' => 1, '@type' => 1]));
        self::assertCount(1, OpayoMock::requests());
    }

    public function testGooglePaySendsTheBase64EncodedTokenToOpayoAndIsPaid(): void
    {
        $client = static::createClient();
        self::createGooglePayMethod($client);
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::walletPaid(1299));

        $response = self::payWith($client, $order, 'google_pay', self::googlePayload());

        self::assertResponseStatusCodeSame(201);
        $outcome = $response->toArray();
        self::assertSame(['succeeded', null], [$outcome['status'], $outcome['action']]);
        $body = OpayoMock::lastRequest()['body'];
        self::assertSame(['googlePay' => ['merchantSessionKey' => self::MERCHANT_SESSION_KEY, 'clientIpAddress' => '127.0.0.1', 'payload' => base64_encode(self::GOOGLE_TOKEN)]], $body['paymentMethod']);
        self::assertSame(['Payment', $outcome['paymentId'], 1299, 'EUR', 'Ada', 'Lovelace'], [$body['transactionType'], $body['vendorTxCode'], $body['amount'], $body['currency'], $body['customerFirstName'], $body['customerLastName']]);
        self::assertSame([
            'website' => 'https://app.example.com',
            'notificationURL' => 'http://example.com/payments/' . $outcome['paymentId'] . '/return',
            'browserIP' => '127.0.0.1',
        ], array_intersect_key($body['strongCustomerAuthentication'], ['website' => 1, 'notificationURL' => 1, 'browserIP' => 1]));
        self::assertSame('Google Pay', self::findPayment($outcome['paymentId'])->getLabel());
        self::assertSame('paid', self::readOrder($client, $order['@id'])['state']);
    }

    public function testADeclinedGooglePayPaymentFails(): void
    {
        $client = static::createClient();
        self::createGooglePayMethod($client);
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::declined(1299));

        $outcome = self::payWith($client, $order, 'google_pay', self::googlePayload())->toArray();

        self::assertSame(['failed', 'The Authorisation was Declined by the bank.'], [$outcome['status'], $outcome['statusDetail']]);
    }

    public function testAGooglePayChallengeCompletesThroughTheReturnRoute(): void
    {
        $client = static::createClient();
        self::createGooglePayMethod($client);
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::challenge(1299));

        $outcome = self::payWith($client, $order, 'google_pay', self::googlePayload())->toArray();

        self::assertSame('challenge', $outcome['status']);
        self::assertSame(['type' => 'challenge', 'url' => 'https://acs.example.com/challenge', 'fields' => ['creq' => 'eyJtZXNzYWdlVHlwZSI6IkNSZXEifQ', 'threeDSSessionData' => $outcome['paymentId']], 'data' => []], $outcome['action']);

        OpayoMock::queue(OpayoMock::paid(1299));
        $response = self::notifyThreeDs($client, $outcome['paymentId'], path: '/return');

        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString(\sprintf('window.parent.postMessage({"paymentId":"%s","status":"succeeded"}, "https://app.example.com");', $outcome['paymentId']), $response->getContent());
        $request = OpayoMock::lastRequest();
        self::assertSame(['POST', OpayoMock::HOST . '/transactions/' . OpayoMock::TRANSACTION_ID . '/3d-secure-challenge', ['cRes' => self::C_RES]], [$request['method'], $request['url'], $request['body']]);
        self::assertSame('paid', self::readOrder($client, $order['@id'])['state']);
    }

    public function testGooglePayNeedsTheBrowserDataFor3dSecure(): void
    {
        $client = static::createClient();
        self::createGooglePayMethod($client);
        $order = self::placeOrder($client);

        $response = self::payWith($client, $order, 'google_pay', self::googlePayload(), withBrowser: false);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['browser'], array_column($response->toArray(false)['violations'], 'propertyPath'));
        self::assertSame([], OpayoMock::requests());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidGooglePayloads(): iterable
    {
        yield 'no merchant session key' => [['merchantSessionKey' => null], 'merchantSessionKey'];
        yield 'no token' => [['token' => null], 'token'];
        yield 'a blank token' => [['token' => ''], 'token'];
        yield 'a token that is not text' => [['token' => ['signature' => 'abc']], 'token'];
    }

    /**
     * @param array<string, mixed> $change
     */
    #[DataProvider('invalidGooglePayloads')]
    public function testAnInvalidGooglePayPayloadFieldIsRefused(array $change, string $field): void
    {
        $client = static::createClient();
        self::createGooglePayMethod($client);
        $order = self::placeOrder($client);

        $response = self::payWith($client, $order, 'google_pay', array_filter($change + self::googlePayload(), static fn (mixed $value): bool => null !== $value));

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['payload.' . $field], array_column($response->toArray(false)['violations'], 'propertyPath'));
        self::assertSame([], OpayoMock::requests());
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $json
     */
    private static function prepare(Client $client, array $order, array $json): ResponseInterface
    {
        return $client->request('POST', $order['@id'] . '/payments/prepare', self::CUSTOMER + ['json' => $json]);
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $payload
     */
    private static function payWith(Client $client, array $order, string $method, array $payload, bool $withBrowser = true): ResponseInterface
    {
        return $client->request('POST', $order['@id'] . '/payments', self::CUSTOMER + [
            'json' => ['method' => $method, 'payload' => $payload, 'immediateAccessConsent' => true] + ($withBrowser ? ['browser' => self::BROWSER] : []),
            'headers' => ['Idempotency-Key' => Uuid::uuid4()->toString(), 'Accept' => 'application/ld+json'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function applePayload(): array
    {
        return [
            'merchantSessionKey' => self::MERCHANT_SESSION_KEY,
            'paymentData' => self::APPLE_PAYMENT_DATA,
            'displayName' => 'Visa 1234',
            'sessionValidationToken' => 'session-validation-token-1',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function googlePayload(): array
    {
        return ['merchantSessionKey' => self::MERCHANT_SESSION_KEY, 'token' => self::GOOGLE_TOKEN];
    }
}
