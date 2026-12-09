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

use ApiPlatform\Test\Client;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;

class BasketMergeTest extends FunctionalTestCase
{
    use BasketTrait;

    public function test_a_signed_in_customer_always_gets_their_one_basket(): void
    {
        $client = static::createClient();

        $first = $client->request('POST', '/baskets', self::CUSTOMER + ['json' => []]);
        self::assertResponseStatusCodeSame(201);
        self::assertArrayNotHasKey('set-cookie', $first->getHeaders());
        $second = self::createBasket($client, self::CUSTOMER);

        self::assertSame($first->toArray()['@id'], $second['@id']);
        $client->request('GET', $second['@id'], self::CUSTOMER);
        self::assertResponseIsSuccessful();
    }

    public function test_a_signed_in_customer_the_entity_manager_does_not_hold_gets_and_fills_their_basket(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        $detached = self::CUSTOMER + self::DETACHED_USER;

        $basket = self::createBasket($client, $detached);
        self::addLine($client, $basket, $variant, 1, $detached);

        self::assertSame($basket['@id'], self::createBasket($client, $detached)['@id']);
        $read = $client->request('GET', $basket['@id'], self::CUSTOMER)->toArray();
        self::assertSame([$variant['@id'] => 1], array_column($read['lines'], 'quantity', 'variant'));
        $client->request('GET', $basket['@id'], self::OTHER_CUSTOMER);
        self::assertResponseStatusCodeSame(404);
    }

    public function test_signing_in_merges_the_guest_basket_into_the_customer_basket(): void
    {
        $client = static::createClient();
        $shared = self::createVariant($client, 'bee-pdf', 1299);
        $guestOnly = self::createVariant($client, 'abc-pdf', 2499);
        $customerBasket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $customerBasket, $shared, 1, self::CUSTOMER);
        $guestBasket = self::createBasket($client);
        self::addLine($client, $guestBasket, $shared, 1);
        self::addLine($client, $guestBasket, $guestOnly, 1);

        self::signIn($client, 'customer');

        self::assertNull($client->getKernelBrowser()->getCookieJar()->get(self::BASKET_COOKIE));
        $read = $client->request('GET', $customerBasket['@id'], self::CUSTOMER)->toArray();
        self::assertSame([$shared['@id'] => 1, $guestOnly['@id'] => 1], array_column($read['lines'], 'quantity', 'variant'));
        self::assertSame(1299 + 2499, $read['subtotal']);
        $client->request('GET', $guestBasket['@id'], self::CUSTOMER);
        self::assertResponseStatusCodeSame(404);
    }

    public function test_signing_in_without_a_customer_basket_makes_the_guest_basket_theirs(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        $guestBasket = self::createBasket($client);
        self::addLine($client, $guestBasket, $variant, 1);

        self::signIn($client, 'customer');

        $customerBasket = self::createBasket($client, self::CUSTOMER);
        self::assertSame($guestBasket['@id'], $customerBasket['@id']);
        self::assertSame([$variant['@id'] => 1], array_column($customerBasket['lines'], 'quantity', 'variant'));
    }

    private static function signIn(Client $client, string $username): void
    {
        $client->request('POST', '/login', [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => json_encode(['username' => $username, 'password' => $username], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(204);
    }
}
