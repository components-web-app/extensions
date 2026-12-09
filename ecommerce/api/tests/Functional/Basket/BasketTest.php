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
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Catalogue\TestProductLinks;

class BasketTest extends FunctionalTestCase
{
    use BasketTrait;

    public function test_a_guest_gets_a_basket_identified_by_an_http_only_token_cookie(): void
    {
        $client = static::createClient();

        $response = $client->request('POST', '/baskets', ['json' => []]);

        self::assertResponseStatusCodeSame(201);
        $basket = $response->toArray();
        self::assertEqualsCanonicalizing(['@context', '@id', '@type', 'lines', 'subtotal', 'discount', 'total', 'couponCode', 'couponProblem', 'currency', '_metadata'], array_keys($basket));
        $setCookie = $response->getHeaders()['set-cookie'][0];
        self::assertStringStartsWith(self::BASKET_COOKIE . '=', $setCookie);
        self::assertStringContainsStringIgnoringCase('httponly', $setCookie);
        self::assertStringContainsStringIgnoringCase('samesite=lax', $setCookie);
        $token = $client->getKernelBrowser()->getCookieJar()->get(self::BASKET_COOKIE)?->getValue();
        self::assertNotNull($token);
        self::assertGreaterThanOrEqual(32, \strlen($token));

        $client->request('GET', $basket['@id']);
        self::assertResponseIsSuccessful();
    }

    public function test_a_guest_holding_a_token_keeps_their_basket(): void
    {
        $client = static::createClient();
        $first = self::createBasket($client);

        $response = $client->request('POST', '/baskets', ['json' => []]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame($first['@id'], $response->toArray()['@id']);
        self::assertArrayNotHasKey('set-cookie', $response->getHeaders());
    }

    public function test_a_guest_can_add_and_remove_lines(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        $basket = self::createBasket($client);

        $line = self::addLine($client, $basket, $variant, 1);
        self::assertSame($variant['@id'], $line['variant']);
        self::assertSame(1, $line['quantity']);
        $read = $client->request('GET', $basket['@id'])->toArray();
        self::assertSame([$line['@id'] => 1], array_column($read['lines'], 'quantity', '@id'));

        $client->request('DELETE', $line['@id']);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $client->request('GET', $basket['@id'])->toArray()['lines']);
    }

    public function test_adding_a_variant_already_in_the_basket_adds_to_its_quantity(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        $basket = self::createBasket($client);
        $first = self::addLine($client, $basket, $variant, 1);

        $response = $client->request('POST', $basket['@id'] . '/lines', ['json' => ['variant' => $variant['@id'], 'quantity' => 2]]);

        self::assertResponseStatusCodeSame(201);
        $line = $response->toArray();
        self::assertSame([$first['@id'], 3, 3897], [$line['@id'], $line['quantity'], $line['total']]);
        $read = $client->request('GET', $basket['@id'])->toArray();
        self::assertSame([$first['@id'] => 3], array_column($read['lines'], 'quantity', '@id'));
        self::assertSame(3897, $read['subtotal']);
    }

    public function test_adding_past_the_most_copies_of_a_line_is_refused(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        $basket = self::createBasket($client);
        $line = self::addLine($client, $basket, $variant, 98);

        $response = $client->request('POST', $basket['@id'] . '/lines', ['json' => ['variant' => $variant['@id'], 'quantity' => 2]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([['quantity', 'You can buy up to 99 of each item.']], array_map(static fn (array $violation): array => [$violation['propertyPath'], $violation['message']], $response->toArray(false)['violations']));
        self::assertSame([$line['@id'] => 98], array_column($client->request('GET', $basket['@id'])->toArray()['lines'], 'quantity', '@id'));
    }

    public function test_a_line_quantity_can_be_changed_from_one_to_ninety_nine(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        $basket = self::createBasket($client);
        $line = self::addLine($client, $basket, $variant, 2);
        self::assertSame([2, 2598], [$line['quantity'], $line['total']]);

        foreach ([99, 1] as $quantity) {
            $response = $client->request('PATCH', $line['@id'], self::MERGE_PATCH + ['json' => ['quantity' => $quantity]]);
            self::assertResponseIsSuccessful();
            self::assertSame([$quantity, 1299 * $quantity], [$response->toArray()['quantity'], $response->toArray()['total']]);
        }
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function quantitiesOutOfRange(): iterable
    {
        yield 'a quantity of zero' => [0];
        yield 'a negative quantity' => [-1];
        yield 'a quantity of 100' => [100];
    }

    #[DataProvider('quantitiesOutOfRange')]
    public function test_a_quantity_outside_one_to_ninety_nine_is_rejected(int $quantity): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        $basket = self::createBasket($client);

        $response = $client->request('POST', $basket['@id'] . '/lines', ['json' => ['variant' => $variant['@id'], 'quantity' => $quantity]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['quantity'], array_column($response->toArray(false)['violations'], 'propertyPath'));
        self::assertSame([], $client->request('GET', $basket['@id'])->toArray()['lines']);

        $line = self::addLine($client, $basket, $variant, 1);
        $response = $client->request('PATCH', $line['@id'], self::MERGE_PATCH + ['json' => ['quantity' => $quantity]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['quantity'], array_column($response->toArray(false)['violations'], 'propertyPath'));
        self::assertSame([$line['@id'] => 1], array_column($client->request('GET', $basket['@id'])->toArray()['lines'], 'quantity', '@id'));
    }

    public function test_lines_show_the_product_title_and_the_variant_format(): void
    {
        $client = static::createClient();
        $product = self::postProduct($client, ['title' => 'The Beekeeping Handbook', 'active' => true]);
        $variant = self::postAsAdmin($client, '/product_variants', ['product' => $product['@id'], 'sku' => 'bee-epub', 'format' => 'EPUB', 'price' => 1299]);
        $basket = self::createBasket($client);

        $line = self::addLine($client, $basket, $variant, 1);
        self::assertSame('The Beekeeping Handbook', $line['title']);
        self::assertSame('EPUB', $line['format']);

        $read = $client->request('GET', $basket['@id'])->toArray();
        self::assertSame([['The Beekeeping Handbook', 'EPUB']], array_map(static fn (array $line): array => [$line['title'], $line['format']], $read['lines']));
    }

    public function test_lines_have_no_image_or_page_url_unless_the_site_provides_them(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        $basket = self::createBasket($client);

        $line = self::addLine($client, $basket, $variant, 1);
        self::assertSame([null, null], [$line['imageUrl'], $line['pageUrl']]);
    }

    public function test_lines_show_the_image_and_page_url_the_site_provides_for_their_variant(): void
    {
        TestProductLinks::link('bee-pdf', 'https://cdn.test/bee.jpg', '/products/bee');
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        $other = self::createVariant($client, 'abc-pdf', 2499);
        $basket = self::createBasket($client);

        $line = self::addLine($client, $basket, $variant, 1);
        self::assertSame(['https://cdn.test/bee.jpg', '/products/bee'], [$line['imageUrl'], $line['pageUrl']]);
        self::addLine($client, $basket, $other, 1);

        $read = $client->request('GET', $basket['@id'])->toArray();
        self::assertSame(
            [['https://cdn.test/bee.jpg', '/products/bee'], [null, null]],
            array_map(static fn (array $line): array => [$line['imageUrl'], $line['pageUrl']], $read['lines']),
        );
    }

    public function test_line_unit_prices_come_from_the_variant_never_from_the_client(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        $basket = self::createBasket($client);

        $response = $client->request('POST', $basket['@id'] . '/lines', ['json' => ['variant' => $variant['@id'], 'quantity' => 1, 'unitPrice' => 1, 'total' => 1]]);
        self::assertResponseStatusCodeSame(201);
        $line = $response->toArray();
        self::assertSame(1299, $line['unitPrice']);

        $client->request('PATCH', $line['@id'], self::MERGE_PATCH + ['json' => ['unitPrice' => 1]]);
        self::assertResponseIsSuccessful();
        self::assertSame(1299, $client->request('GET', $basket['@id'])->toArray()['lines'][0]['unitPrice']);

        $cookie = $client->getKernelBrowser()->getCookieJar()->get(self::BASKET_COOKIE);
        self::forgetCookies($client);
        $client->request('PATCH', $variant['@id'], self::ADMIN + self::MERGE_PATCH + ['json' => ['price' => 999]]);
        self::assertResponseIsSuccessful();
        $client->getKernelBrowser()->getCookieJar()->set($cookie);

        self::assertSame(999, $client->request('GET', $basket['@id'])->toArray()['lines'][0]['unitPrice']);
    }

    public function test_the_basket_shows_its_subtotal_in_minor_units_and_the_configured_currency(): void
    {
        $client = static::createClient();
        $first = self::createVariant($client, 'bee-pdf', 1299);
        $second = self::createVariant($client, 'abc-pdf', 2499);
        $basket = self::createBasket($client);
        self::assertSame(0, $basket['subtotal']);
        self::assertSame('EUR', $basket['currency']);

        self::addLine($client, $basket, $first, 1);
        self::addLine($client, $basket, $second, 1);

        $read = $client->request('GET', $basket['@id'])->toArray();
        self::assertSame([1299, 2499], array_column($read['lines'], 'total'));
        self::assertSame(3798, $read['subtotal']);
        self::assertSame('EUR', $read['currency']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function shoppers(): iterable
    {
        yield 'a guest, who cannot see the variant' => [[]];
        yield 'an admin, who can' => [self::ADMIN];
    }

    #[DataProvider('shoppers')]
    public function test_an_inactive_products_variant_cannot_be_added(array $auth): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299, false);
        $basket = self::createBasket($client, $auth);

        $response = $client->request('POST', $basket['@id'] . '/lines', $auth + ['json' => ['variant' => $variant['@id'], 'quantity' => 1]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['variant'], array_column($response->toArray(false)['violations'], 'propertyPath'));
        self::assertSame([], $client->request('GET', $basket['@id'], $auth)->toArray()['lines']);
    }

    #[DataProvider('shoppers')]
    public function test_an_inactive_variant_cannot_be_added(array $auth): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        $client->request('PATCH', $variant['@id'], self::ADMIN + ['headers' => ['Content-Type' => 'application/merge-patch+json'], 'json' => ['active' => false]]);
        self::assertResponseIsSuccessful();
        $basket = self::createBasket($client, $auth);

        $response = $client->request('POST', $basket['@id'] . '/lines', $auth + ['json' => ['variant' => $variant['@id'], 'quantity' => 1]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([['variant', 'This variant is not available.']], array_map(static fn (array $violation): array => [$violation['propertyPath'], $violation['message']], $response->toArray(false)['violations']));
        self::assertSame([], $client->request('GET', $basket['@id'], $auth)->toArray()['lines']);
    }
}
