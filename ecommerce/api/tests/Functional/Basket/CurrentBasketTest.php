<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Basket;

use PHPUnit\Framework\Attributes\DataProvider;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;

class CurrentBasketTest extends FunctionalTestCase
{
    use BasketTrait;

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function shoppers(): iterable
    {
        yield 'a guest holding the token' => [[]];
        yield 'a signed-in customer' => [self::CUSTOMER];
    }

    #[DataProvider('shoppers')]
    public function test_current_returns_the_requesters_basket_under_its_own_iri(array $auth): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        $basket = self::createBasket($client, $auth);
        self::addLine($client, $basket, $variant, 1, $auth);

        $response = $client->request('GET', '/baskets/current', $auth);

        self::assertResponseIsSuccessful();
        $current = $response->toArray();
        self::assertSame($basket['@id'], $current['@id']);
        self::assertSame([$variant['@id'] => 1], array_column($current['lines'], 'quantity', 'variant'));
        self::assertSame(1299, $current['subtotal']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, string>}>
     */
    public static function requestersWithoutABasket(): iterable
    {
        yield 'a guest without a token' => [[], []];
        yield 'a guest with an unknown token' => [[], ['Cookie' => self::BASKET_COOKIE . '=' . str_repeat('0', 64)]];
        yield 'a customer without a basket' => [self::OTHER_CUSTOMER, []];
    }

    #[DataProvider('requestersWithoutABasket')]
    public function test_current_is_not_found_without_a_basket_and_creates_none(array $auth, array $headers): void
    {
        $client = static::createClient();
        self::createBasket($client, self::CUSTOMER);
        self::forgetCookies($client);

        $response = $client->request('GET', '/baskets/current', $auth + ['headers' => $headers]);

        self::assertResponseStatusCodeSame(404);
        self::assertArrayNotHasKey('set-cookie', $response->getHeaders(false));
        $client->request('GET', '/baskets/current', $auth + ['headers' => $headers]);
        self::assertResponseStatusCodeSame(404);
    }
}
