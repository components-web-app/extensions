<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\HttpCache;

use Silverback\EcommerceBundle\Tests\Functional\Checkout\CheckoutTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;

class CacheHeadersTest extends FunctionalTestCase
{
    use CheckoutTrait;

    public function test_a_guest_basket_is_never_kept_by_a_shared_cache(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        $basket = self::createBasket($client);
        self::assertPrivateNoStore('POST /baskets');
        $line = self::addLine($client, $basket, $variant, 1);
        self::assertPrivateNoStore('POST lines');

        $client->request('GET', '/baskets/current');
        self::assertResponseIsSuccessful();
        self::assertPrivateNoStore('GET /baskets/current');
        $client->request('GET', $basket['@id']);
        self::assertPrivateNoStore('GET basket');
        $client->request('GET', $line['@id']);
        self::assertPrivateNoStore('GET line');
        $client->request('PATCH', $line['@id'], self::MERGE_PATCH + ['json' => ['quantity' => 1]]);
        self::assertPrivateNoStore('PATCH line');

        self::forgetCookies($client);
        $client->request('GET', '/baskets/current');
        self::assertPrivateNoStore('GET /baskets/current without a basket');
    }

    public function test_orders_and_downloads_are_never_kept_by_a_shared_cache(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);

        $client->request('GET', '/orders?mine=true', self::CUSTOMER);
        self::assertResponseIsSuccessful();
        self::assertPrivateNoStore('GET /orders');
        $client->request('GET', $order['@id'], self::CUSTOMER);
        self::assertPrivateNoStore('GET order');
        $client->request('GET', '/downloads', self::CUSTOMER);
        self::assertResponseIsSuccessful();
        self::assertPrivateNoStore('GET /downloads');
    }

    public function test_the_sales_report_is_never_kept_by_a_shared_cache(): void
    {
        $client = static::createClient();

        $client->request('GET', '/reports/sales?month=2026-07', self::ADMIN);
        self::assertResponseIsSuccessful();
        self::assertPrivateNoStore('GET /reports/sales');
        $client->request('GET', '/reports/sales?month=2026-07', self::ADMIN + ['headers' => ['Accept' => 'text/csv']]);
        self::assertResponseIsSuccessful();
        self::assertPrivateNoStore('GET /reports/sales as CSV');
        $client->request('GET', '/reports/sales/summary?month=2026-07', self::ADMIN);
        self::assertResponseIsSuccessful();
        self::assertPrivateNoStore('GET /reports/sales/summary');
    }

    public function test_the_3ds_notification_is_never_kept_by_a_shared_cache(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        FakeProvider::answerWith('challenge');
        $paymentId = self::pay($client, $order)->toArray()['paymentId'];
        FakeProvider::settle('fake-tx-' . $paymentId, 'paid');

        self::returnFromChallenge($client, $paymentId);

        self::assertResponseStatusCodeSame(200);
        self::assertPrivateNoStore('3DS notification');
    }

    public function test_the_address_book_is_never_kept_by_a_shared_cache(): void
    {
        $client = static::createClient();
        $address = $client->request('POST', '/customer_addresses', self::CUSTOMER + ['json' => self::ADDRESS])->toArray();
        self::assertResponseIsSuccessful();
        self::assertPrivateNoStore('POST /customer_addresses');

        $client->request('GET', '/customer_addresses', self::CUSTOMER);
        self::assertPrivateNoStore('GET /customer_addresses');
        $client->request('GET', $address['@id'], self::CUSTOMER);
        self::assertPrivateNoStore('GET address');
    }

    public function test_the_public_catalogue_stays_shareable(): void
    {
        $client = static::createClient();
        self::createVariant($client, 'bee-pdf', 1299);
        self::forgetCookies($client);

        $client->request('GET', '/product_variants');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Cache-Control', 'max-age=0, public, s-maxage=60');
    }

    private static function assertPrivateNoStore(string $what): void
    {
        $directives = array_map('trim', explode(',', (string) self::getClient()?->getResponse()?->headers->get('Cache-Control')));
        self::assertContains('private', $directives, $what . ' must be private');
        self::assertContains('no-store', $directives, $what . ' must be no-store');
        self::assertNotContains('public', $directives, $what);
    }
}
