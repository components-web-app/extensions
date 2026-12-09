<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional\Basket;

use ApiPlatform\Test\Client;

trait BasketTrait
{
    protected const string BASKET_COOKIE = 'ecommerce_basket';
    protected const array MERGE_PATCH = ['headers' => ['Content-Type' => 'application/merge-patch+json']];

    /**
     * @return array<string, mixed>
     */
    protected static function createVariant(Client $client, string $sku, int $price, bool $active = true): array
    {
        $product = self::postProduct($client, ['title' => $sku, 'active' => $active]);

        return self::postAsAdmin($client, '/product_variants', ['product' => $product['@id'], 'sku' => $sku, 'format' => 'PDF', 'price' => $price]);
    }

    /**
     * @param array<string, mixed> $auth
     *
     * @return array<string, mixed>
     */
    protected static function createBasket(Client $client, array $auth = []): array
    {
        $response = $client->request('POST', '/baskets', $auth + ['json' => []]);
        self::assertResponseStatusCodeSame(201);

        return $response->toArray();
    }

    /**
     * @param array<string, mixed> $basket
     * @param array<string, mixed> $variant
     * @param array<string, mixed> $auth
     *
     * @return array<string, mixed>
     */
    protected static function addLine(Client $client, array $basket, array $variant, int $quantity, array $auth = []): array
    {
        $response = $client->request('POST', $basket['@id'] . '/lines', $auth + ['json' => ['variant' => $variant['@id'], 'quantity' => $quantity]]);
        self::assertResponseStatusCodeSame(201);

        return $response->toArray();
    }

    protected static function forgetCookies(Client $client): void
    {
        $client->getKernelBrowser()->getCookieJar()->clear();
    }
}
