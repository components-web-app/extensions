<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Payment;

use ApiPlatform\Test\Client;
use Ramsey\Uuid\Uuid;
use Silverback\EcommerceBundle\Tests\Functional\Checkout\CheckoutTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;
use Symfony\Contracts\HttpClient\ResponseInterface;

class StartPaymentTest extends FunctionalTestCase
{
    use CheckoutTrait;
    use PaymentMethodTrait;

    protected function tearDown(): void
    {
        unset($_SERVER['TEST_REQUIRE_TERMS_ACCEPTANCE'], $_SERVER['TEST_REQUIRE_IMMEDIATE_ACCESS_CONSENT']);
        parent::tearDown();
    }

    public function testAPaymentStartsWithTheChosenMethodAndHandsItsPayloadToTheGateway(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);

        $response = self::start($client, $order, ['method' => 'fake-card', 'payload' => ['outcome' => 'paid', 'token' => 'tok_1'], 'browser' => self::BROWSER]);

        self::assertResponseStatusCodeSame(201);
        $outcome = $response->toArray();
        self::assertSame(['succeeded', null], [$outcome['status'], $outcome['action']]);
        $start = array_values(array_filter(FakeProvider::$calls, static fn (array $call): bool => 'start' === $call['call']))[0];
        self::assertSame([['outcome' => 'paid', 'token' => 'tok_1'], true], [$start['payload'], $start['browser']]);
        self::assertSame('paid', self::readOrder($client, $order['@id'])['state']);
    }

    public function testARedirectIsReturnedAsAnAction(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);

        $outcome = self::start($client, $order, ['method' => 'fake-card', 'payload' => ['outcome' => 'redirect']])->toArray();

        self::assertSame('pending', $outcome['status']);
        self::assertSame(['type', 'url', 'fields', 'data'], array_keys($outcome['action']));
        self::assertSame(['redirect', [], []], [$outcome['action']['type'], $outcome['action']['fields'], $outcome['action']['data']]);
        self::assertStringStartsWith('https://pay.fake.test/', $outcome['action']['url']);
    }

    public function testAChallengeIsReturnedAsAnActionWithTheFieldsToPost(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);

        $outcome = self::start($client, $order, ['method' => 'fake-card', 'payload' => ['outcome' => 'challenge']])->toArray();

        self::assertSame('challenge', $outcome['status']);
        self::assertSame(['challenge', 'https://acs.fake.test/challenge', 'fake-creq'], [$outcome['action']['type'], $outcome['action']['url'], $outcome['action']['fields']['creq']]);
        self::assertSame(['creq', 'session'], array_keys($outcome['action']['fields']));
    }

    public function testClientDataIsReturnedAsAnAction(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);

        $outcome = self::start($client, $order, ['method' => 'fake-card', 'payload' => ['outcome' => 'client']])->toArray();

        self::assertSame(['client', null, []], [$outcome['action']['type'], $outcome['action']['url'], $outcome['action']['fields']]);
        self::assertSame(['clientSecret'], array_keys($outcome['action']['data']));
    }

    public function testAGatewaysFieldErrorsAreViolationsUnderThePayload(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);

        $response = self::start($client, $order, ['method' => 'fake-card', 'payload' => ['outcome' => 'invalid']]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([['payload.token', 'The token has expired.']], array_map(static fn (array $v): array => [$v['propertyPath'], $v['message']], $response->toArray(false)['violations']));
    }

    public function testAnUnknownOrDisabledMethodIsRefusedBeforeTheGatewayIsCalled(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client, 'fake-off', ['enabled' => false]);
        $order = self::placeOrder($client);

        foreach (['bitcoin', 'fake-off', ''] as $method) {
            $response = self::start($client, $order, ['method' => $method, 'payload' => ['outcome' => 'paid']]);
            self::assertResponseStatusCodeSame(422);
            self::assertSame(['method'], array_column($response->toArray(false)['violations'], 'propertyPath'), $method);
        }
        self::assertSame([], FakeProvider::$calls);
        self::assertSame([], self::readOrder($client, $order['@id'])['payments']);
    }

    public function testAnOfflinePaymentNeedsTheRequiredTermsAccepted(): void
    {
        $_SERVER['TEST_REQUIRE_TERMS_ACCEPTANCE'] = '1';
        $client = static::createClient();
        self::createOfflineMethod($client);
        $order = self::placeOrder($client);

        $response = self::start($client, $order, ['method' => 'bank']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['termsAccepted'], array_column($response->toArray(false)['violations'], 'propertyPath'));
        self::assertSame([], self::readOrder($client, $order['@id'])['payments']);

        $outcome = self::start($client, $order, ['method' => 'bank', 'termsAccepted' => true])->toArray();

        self::assertResponseStatusCodeSame(201);
        self::assertSame(['pending', null], [$outcome['status'], $outcome['action']]);
        $read = self::readOrder($client, $order['@id']);
        self::assertNotNull($read['termsAcceptedAt']);
        self::assertSame(['Pay to sort code 00-00-00, account 12345678.'], array_column($read['payments'], 'instructions'));
    }

    public function testAnOfflinePaymentForDownloadsNeedsTheImmediateAccessAgreement(): void
    {
        $client = static::createClient();
        self::createOfflineMethod($client);
        $product = self::postProduct($client, ['title' => 'BEE', 'active' => true]);
        $variant = self::postAsAdmin($client, '/product_variants', ['product' => $product['@id'], 'sku' => 'bee-pdf', 'format' => 'PDF', 'price' => 1299, 'filePath' => 'ebooks/bee.pdf']);
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, $variant, 1, self::CUSTOMER);
        $order = self::checkout($client)->toArray();

        $response = self::start($client, $order, ['method' => 'bank']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['immediateAccessConsent'], array_column($response->toArray(false)['violations'], 'propertyPath'));

        self::start($client, $order, ['method' => 'bank', 'immediateAccessConsent' => true]);

        self::assertResponseStatusCodeSame(201);
        self::assertNotNull(self::readOrder($client, $order['@id'])['immediateAccessConsentAt']);
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $body
     */
    private static function start(Client $client, array $order, array $body): ResponseInterface
    {
        return $client->request('POST', $order['@id'] . '/payments', self::CUSTOMER + [
            'json' => $body,
            'headers' => ['Idempotency-Key' => Uuid::uuid4()->toString(), 'Accept' => 'application/ld+json'],
        ]);
    }
}
