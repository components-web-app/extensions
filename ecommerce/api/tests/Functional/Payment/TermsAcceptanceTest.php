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

use Ramsey\Uuid\Uuid;
use Silverback\EcommerceBundle\Tests\Functional\Checkout\CheckoutTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;

class TermsAcceptanceTest extends FunctionalTestCase
{
    use CheckoutTrait;

    protected function tearDown(): void
    {
        unset($_SERVER['TEST_REQUIRE_TERMS_ACCEPTANCE'], $_SERVER['TEST_REQUIRE_IMMEDIATE_ACCESS_CONSENT']);
        parent::tearDown();
    }

    public function test_terms_acceptance_is_not_required_by_default(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        self::assertFalse(self::readOrder($client, $order['@id'])['termsAcceptanceRequired']);
        FakeProvider::answerWith('paid');

        self::pay($client, $order);

        self::assertResponseStatusCodeSame(201);
        self::assertArrayNotHasKey('termsAcceptedAt', self::readOrder($client, $order['@id']));
    }

    public function test_paying_without_accepting_required_terms_is_refused(): void
    {
        $_SERVER['TEST_REQUIRE_TERMS_ACCEPTANCE'] = '1';
        $client = static::createClient();
        $order = self::placeOrder($client);
        self::assertTrue(self::readOrder($client, $order['@id'])['termsAcceptanceRequired']);

        $response = self::pay($client, $order);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['termsAccepted'], array_column($response->toArray(false)['violations'], 'propertyPath'));
        self::assertSame([], FakeProvider::$calls);
        self::assertArrayNotHasKey('termsAcceptedAt', self::readOrder($client, $order['@id']));
    }

    public function test_accepting_required_terms_is_recorded_on_the_order(): void
    {
        $_SERVER['TEST_REQUIRE_TERMS_ACCEPTANCE'] = '1';
        $client = static::createClient();
        $order = self::placeOrder($client);
        FakeProvider::answerWith('paid');

        self::pay($client, $order, extra: ['termsAccepted' => true]);

        self::assertResponseStatusCodeSame(201);
        $read = self::readOrder($client, $order['@id']);
        self::assertSame('paid', $read['state']);
        self::assertNotNull($read['termsAcceptedAt']);
    }

    public function test_paypal_needs_the_required_terms_accepted(): void
    {
        $_SERVER['TEST_REQUIRE_TERMS_ACCEPTANCE'] = '1';
        $client = static::createClient();
        $order = self::placeOrder($client);

        $response = $client->request('POST', $order['@id'] . '/payments', self::CUSTOMER + [
            'json' => ['method' => 'paypal', 'termsAccepted' => false],
            'headers' => ['Idempotency-Key' => Uuid::uuid4()->toString(), 'Accept' => 'application/ld+json'],
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['termsAccepted'], array_column($response->toArray(false)['violations'], 'propertyPath'));
        self::assertSame([], FakeProvider::$calls);
        self::assertSame([], self::readOrder($client, $order['@id'])['payments']);
    }

    public function test_a_shop_can_turn_off_the_immediate_access_agreement(): void
    {
        $_SERVER['TEST_REQUIRE_IMMEDIATE_ACCESS_CONSENT'] = '0';
        $client = static::createClient();
        $product = self::postProduct($client, ['title' => 'BEE', 'active' => true]);
        $variant = self::postAsAdmin($client, '/product_variants', ['product' => $product['@id'], 'sku' => 'bee-pdf', 'format' => 'PDF', 'price' => 1299, 'filePath' => 'ebooks/bee.pdf']);
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, $variant, 1, self::CUSTOMER);
        $order = self::checkout($client)->toArray();
        self::assertFalse(self::readOrder($client, $order['@id'])['immediateAccessConsentRequired']);
        FakeProvider::answerWith('paid');

        self::pay($client, $order, extra: ['immediateAccessConsent' => false]);

        self::assertResponseStatusCodeSame(201);
        $read = self::readOrder($client, $order['@id']);
        self::assertSame('paid', $read['state']);
        self::assertArrayNotHasKey('immediateAccessConsentAt', $read);
    }
}
