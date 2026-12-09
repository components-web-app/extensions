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
use Silverback\EcommerceBundle\Tests\Functional\Checkout\CheckoutTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;

class ImmediateAccessConsentTest extends FunctionalTestCase
{
    use CheckoutTrait;

    public function test_paying_for_downloads_without_agreeing_to_immediate_access_is_refused(): void
    {
        $client = static::createClient();
        $order = self::placeDownloadOrder($client);
        self::assertTrue(self::readOrder($client, $order['@id'])['immediateAccessConsentRequired']);

        $response = self::pay($client, $order, extra: ['immediateAccessConsent' => false]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['immediateAccessConsent'], array_column($response->toArray(false)['violations'], 'propertyPath'));
        self::assertSame([], FakeProvider::$calls);
        self::assertArrayNotHasKey('immediateAccessConsentAt', self::readOrder($client, $order['@id']));
    }

    public function test_agreeing_to_immediate_access_is_recorded_on_the_order(): void
    {
        $client = static::createClient();
        $order = self::placeDownloadOrder($client);
        FakeProvider::answerWith('paid');

        self::pay($client, $order);

        self::assertResponseStatusCodeSame(201);
        $read = self::readOrder($client, $order['@id']);
        self::assertSame('paid', $read['state']);
        self::assertNotNull($read['immediateAccessConsentAt']);
    }

    public function test_an_order_without_downloads_needs_no_agreement(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        self::assertFalse(self::readOrder($client, $order['@id'])['immediateAccessConsentRequired']);
        FakeProvider::answerWith('paid');

        self::pay($client, $order, extra: ['immediateAccessConsent' => false]);

        self::assertResponseStatusCodeSame(201);
        self::assertArrayNotHasKey('immediateAccessConsentAt', self::readOrder($client, $order['@id']));
    }

    public function test_a_bundle_whose_components_have_files_needs_the_agreement(): void
    {
        $client = static::createClient();
        $component = self::downloadVariant($client, 'bee-pdf', 1299);
        $product = self::postProduct($client, ['title' => 'Bundle', 'active' => true]);
        $bundle = self::postAsAdmin($client, '/product_variants', ['product' => $product['@id'], 'sku' => 'bundle-pdf', 'format' => 'PDF bundle', 'price' => 999, 'components' => [$component['@id']]]);
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, $bundle, 1, self::CUSTOMER);

        $order = self::checkout($client)->toArray();

        self::assertTrue(self::readOrder($client, $order['@id'])['immediateAccessConsentRequired']);
    }

    /**
     * @return array<string, mixed>
     */
    private static function placeDownloadOrder(Client $client): array
    {
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, self::downloadVariant($client, 'bee-pdf', 1299), 1, self::CUSTOMER);
        $response = self::checkout($client);
        self::assertResponseStatusCodeSame(201);

        return $response->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    private static function downloadVariant(Client $client, string $sku, int $price): array
    {
        $product = self::postProduct($client, ['title' => $sku, 'active' => true]);

        return self::postAsAdmin($client, '/product_variants', ['product' => $product['@id'], 'sku' => $sku, 'format' => 'PDF', 'price' => $price, 'filePath' => 'ebooks/' . $sku . '.pdf']);
    }
}
