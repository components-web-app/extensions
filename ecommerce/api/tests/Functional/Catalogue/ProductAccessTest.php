<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Catalogue;

use ApiPlatform\Test\Client;
use PHPUnit\Framework\Attributes\DataProvider;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;

class ProductAccessTest extends FunctionalTestCase
{
    public function test_anyone_can_read_active_products_and_their_variants(): void
    {
        $client = static::createClient();
        [$product, $variant] = self::createProductWithVariant($client, true);

        $read = $client->request('GET', $product['@id'])->toArray();
        self::assertResponseIsSuccessful();
        self::assertSame(['Book', [$variant['@id']]], [$read['title'], $read['variants']]);

        $client->request('GET', $variant['@id']);
        self::assertResponseIsSuccessful();
    }

    public function test_a_product_not_on_sale_is_still_public_page_data_but_its_variants_are_admin_only(): void
    {
        $client = static::createClient();
        [$product, $variant] = self::createProductWithVariant($client, false);

        $read = $client->request('GET', $product['@id'])->toArray();
        self::assertResponseIsSuccessful();
        self::assertSame([false, []], [$read['active'], $read['variants']]);
        $client->request('GET', $variant['@id']);
        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $client->request('GET', '/product_variants')->toArray()['member']);

        self::assertSame([$variant['@id']], $client->request('GET', $product['@id'], self::ADMIN)->toArray()['variants']);
        $client->request('GET', $variant['@id'], self::ADMIN);
        self::assertResponseIsSuccessful();
    }

    public function test_a_product_with_no_page_is_public_only_when_reachable_without_a_route(): void
    {
        $client = static::createClient();
        $reachable = self::postProduct($client, ['title' => 'Bundle', 'active' => true]);
        $unreachable = self::postProduct($client, ['title' => 'Draft', 'active' => true, 'isReachableWithoutRoute' => false]);

        self::assertSame('Bundle', $client->request('GET', $reachable['@id'])->toArray()['title']);
        $client->request('GET', $unreachable['@id']);
        self::assertResponseStatusCodeSame(401);
        self::assertSame('Draft', $client->request('GET', $unreachable['@id'], self::ADMIN)->toArray()['title']);
        self::assertSame([], $client->request('GET', self::PRODUCTS)->toArray()['member'], 'A product with no page is left out of the public list.');
        self::assertCount(2, $client->request('GET', self::PRODUCTS, self::ADMIN)->toArray()['member']);
    }

    public function test_a_variant_is_active_unless_an_admin_says_otherwise(): void
    {
        $client = static::createClient();
        [, $variant] = self::createProductWithVariant($client, true);

        self::assertTrue($variant['active']);
        self::assertTrue($client->request('GET', $variant['@id'])->toArray()['active']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function publicReaders(): iterable
    {
        yield 'an anonymous visitor' => [[]];
        yield 'a customer' => [self::CUSTOMER];
    }

    #[DataProvider('publicReaders')]
    public function test_an_inactive_variant_of_an_active_product_is_only_shown_to_admins(array $auth): void
    {
        $client = static::createClient();
        [$product, $hidden] = self::createProductWithVariant($client, true, ['active' => false]);
        $shown = self::postAsAdmin($client, '/product_variants', ['product' => $product['@id'], 'sku' => 'book-epub', 'format' => 'EPUB', 'price' => 999]);

        self::assertSame([$shown['@id']], array_column($client->request('GET', '/product_variants', $auth)->toArray()['member'], '@id'));
        $client->request('GET', $hidden['@id'], $auth);
        self::assertResponseStatusCodeSame(404);
        self::assertSame([$shown['@id']], $client->request('GET', $product['@id'], $auth)->toArray()['variants']);

        self::assertEqualsCanonicalizing([$hidden['@id'], $shown['@id']], array_column($client->request('GET', '/product_variants', self::ADMIN)->toArray()['member'], '@id'));
        self::assertFalse($client->request('GET', $hidden['@id'], self::ADMIN)->toArray()['active']);
        self::assertEqualsCanonicalizing([$hidden['@id'], $shown['@id']], $client->request('GET', $product['@id'], self::ADMIN)->toArray()['variants']);
    }

    public function test_the_private_file_path_is_never_serialised_publicly(): void
    {
        $client = static::createClient();
        [$product, $variant] = self::createProductWithVariant($client, true, ['filePath' => 'ebooks/bee.pdf']);

        self::assertSame([$variant['@id']], $client->request('GET', $product['@id'])->toArray()['variants']);
        self::assertArrayNotHasKey('filePath', $client->request('GET', $variant['@id'])->toArray());
        self::assertArrayNotHasKey('filePath', $client->request('GET', $variant['@id'], self::CUSTOMER)->toArray());
        self::assertSame('ebooks/bee.pdf', $client->request('GET', $variant['@id'], self::ADMIN)->toArray()['filePath']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int}>
     */
    public static function nonAdmins(): iterable
    {
        yield 'an anonymous visitor' => [[], 401];
        yield 'a customer' => [self::CUSTOMER, 403];
    }

    #[DataProvider('nonAdmins')]
    public function test_only_admins_can_write(array $auth, int $status): void
    {
        $client = static::createClient();
        [$product, $variant] = self::createProductWithVariant($client, true);
        $patch = ['headers' => ['Content-Type' => 'application/merge-patch+json']];

        $client->request('POST', self::PRODUCTS, $auth + ['json' => ['title' => 'Book', 'page' => $product['page'], 'active' => true]]);
        self::assertResponseStatusCodeSame($status);
        $client->request('PATCH', $product['@id'], $auth + $patch + ['json' => ['active' => false]]);
        self::assertResponseStatusCodeSame($status);
        $client->request('DELETE', $product['@id'], $auth);
        self::assertResponseStatusCodeSame($status);

        $client->request('POST', '/product_variants', $auth + ['json' => ['product' => $product['@id'], 'sku' => 'other', 'format' => 'PDF', 'price' => 100]]);
        self::assertResponseStatusCodeSame($status);
        $client->request('PATCH', $variant['@id'], $auth + $patch + ['json' => ['price' => 1]]);
        self::assertResponseStatusCodeSame($status);
        $client->request('DELETE', $variant['@id'], $auth);
        self::assertResponseStatusCodeSame($status);
    }

    /**
     * @param array<string, mixed> $variantFields
     *
     * @return array{array<string, mixed>, array<string, mixed>}
     */
    private static function createProductWithVariant(Client $client, bool $active, array $variantFields = []): array
    {
        $product = self::postProduct($client, ['title' => 'Book', 'active' => $active]);
        $variant = self::postAsAdmin($client, '/product_variants', $variantFields + ['product' => $product['@id'], 'sku' => 'book-pdf', 'format' => 'PDF', 'price' => 1299]);

        return [$product, $variant];
    }
}
