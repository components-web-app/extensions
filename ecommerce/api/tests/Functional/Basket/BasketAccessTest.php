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

class BasketAccessTest extends FunctionalTestCase
{
    use BasketTrait;

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function ownersAndStrangers(): iterable
    {
        yield 'a guest basket and another guest' => [[], []];
        yield 'a guest basket and a customer' => [[], self::OTHER_CUSTOMER];
        yield 'a customer basket and a guest' => [self::CUSTOMER, []];
        yield 'a customer basket and another customer' => [self::CUSTOMER, self::OTHER_CUSTOMER];
        yield 'a guest basket and an admin' => [[], self::ADMIN];
        yield 'a customer basket and an admin' => [self::CUSTOMER, self::ADMIN];
    }

    #[DataProvider('ownersAndStrangers')]
    public function test_only_the_owner_can_read_or_change_a_basket(array $owner, array $stranger): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        $basket = self::createBasket($client, $owner);
        $line = self::addLine($client, $basket, $variant, 1, $owner);
        $jar = $client->getKernelBrowser()->getCookieJar();
        $ownerCookie = $jar->get(self::BASKET_COOKIE);
        self::forgetCookies($client);

        $client->request('GET', $basket['@id'], $stranger);
        self::assertResponseStatusCodeSame(404);
        $client->request('POST', $basket['@id'] . '/lines', $stranger + ['json' => ['variant' => $variant['@id'], 'quantity' => 1]]);
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', $line['@id'], $stranger);
        self::assertResponseStatusCodeSame(404);
        $client->request('PATCH', $line['@id'], $stranger + self::MERGE_PATCH + ['json' => ['quantity' => 1]]);
        self::assertResponseStatusCodeSame(404);
        $client->request('DELETE', $line['@id'], $stranger);
        self::assertResponseStatusCodeSame(404);

        self::forgetCookies($client);
        if (null !== $ownerCookie) {
            $jar->set($ownerCookie);
        }
        $read = $client->request('GET', $basket['@id'], $owner)->toArray();
        self::assertResponseIsSuccessful();
        self::assertSame([$line['@id'] => 1], array_column($read['lines'], 'quantity', '@id'));
    }

    public function test_a_forged_token_finds_no_basket(): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client);
        self::forgetCookies($client);

        $client->request('GET', $basket['@id'], ['headers' => ['Cookie' => self::BASKET_COOKIE . '=' . str_repeat('0', 64)]]);

        self::assertResponseStatusCodeSame(404);
    }
}
