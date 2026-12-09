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
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Silverback\EcommerceBundle\Entity\ProductVariant;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;

class ProductTest extends FunctionalTestCase
{
    private const array MERGE_PATCH = ['headers' => ['Content-Type' => 'application/merge-patch+json']];

    public function test_an_admin_can_create_product_page_data_with_variants(): void
    {
        $client = static::createClient();
        $product = self::postProduct($client, ['title' => 'Beekeeping Handbook', 'active' => true]);
        $variant = self::postAsAdmin($client, '/product_variants', ['product' => $product['@id'], 'sku' => 'bee-pdf', 'format' => 'PDF', 'price' => 1299]);

        $read = $client->request('GET', $product['@id'])->toArray();

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith(self::PRODUCTS . '/', $product['@id']);
        self::assertSame('Beekeeping Handbook', $read['title']);
        self::assertTrue($read['active']);
        self::assertSame([$variant['@id']], $read['variants'], 'A product references its variants by IRI.');
        self::assertSame([0, 0], [$read['averageRating'], $read['reviewCount']]);
        $readVariant = $client->request('GET', $variant['@id'])->toArray();
        self::assertSame([$product['@id'], 'bee-pdf', 'PDF', 1299], [$readVariant['product'], $readVariant['sku'], $readVariant['format'], $readVariant['price']]);
    }

    public function test_the_rating_and_variants_are_not_written_through_the_product(): void
    {
        $client = static::createClient();
        $product = self::postProduct($client, ['title' => 'Book', 'active' => true, 'averageRating' => 5, 'reviewCount' => 9, 'variants' => ['/product_variants/x']]);

        self::assertSame([0, 0, []], [$product['averageRating'], $product['reviewCount'], $product['variants']]);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function nonPositivePrices(): iterable
    {
        yield 'a price of zero' => [0];
        yield 'a negative price' => [-1];
    }

    #[DataProvider('nonPositivePrices')]
    public function test_a_price_of_zero_or_less_is_rejected(int $price): void
    {
        $client = static::createClient();
        $product = self::postProduct($client, ['title' => 'Book', 'active' => true]);

        $response = $client->request('POST', '/product_variants', self::ADMIN + ['json' => ['product' => $product['@id'], 'sku' => 'book-pdf', 'format' => 'PDF', 'price' => $price]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['price'], array_column($response->toArray(false)['violations'], 'propertyPath'));
    }

    public function test_a_duplicate_sku_is_rejected(): void
    {
        $client = static::createClient();
        $product = self::postProduct($client, ['title' => 'Book', 'active' => true]);
        self::postAsAdmin($client, '/product_variants', ['product' => $product['@id'], 'sku' => 'book-pdf', 'format' => 'PDF', 'price' => 999]);

        $response = $client->request('POST', '/product_variants', self::ADMIN + ['json' => ['product' => $product['@id'], 'sku' => 'book-pdf', 'format' => 'E-book', 'price' => 999]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['sku'], array_column($response->toArray(false)['violations'], 'propertyPath'));
    }

    public function test_a_bundle_variant_lists_its_component_variants(): void
    {
        $client = static::createClient();
        $first = self::postProduct($client, ['title' => 'First', 'active' => true]);
        $second = self::postProduct($client, ['title' => 'Second', 'active' => true]);
        $firstPdf = self::postAsAdmin($client, '/product_variants', ['product' => $first['@id'], 'sku' => 'first-pdf', 'format' => 'PDF', 'price' => 1299]);
        $secondPdf = self::postAsAdmin($client, '/product_variants', ['product' => $second['@id'], 'sku' => 'second-pdf', 'format' => 'PDF', 'price' => 2499]);
        $bundle = self::postProduct($client, ['title' => 'Bundle', 'active' => true]);

        $bundlePdf = self::postAsAdmin($client, '/product_variants', ['product' => $bundle['@id'], 'sku' => 'bundle-pdf', 'format' => 'PDF', 'price' => 3499, 'components' => [$firstPdf['@id'], $secondPdf['@id']]]);

        $read = $client->request('GET', $bundlePdf['@id'])->toArray();
        self::assertSame(3499, $read['price']);
        self::assertEqualsCanonicalizing([$firstPdf['@id'], $secondPdf['@id']], $read['components']);
    }

    public function test_a_bundle_whose_components_are_all_free_is_rejected(): void
    {
        $client = static::createClient();
        $first = self::variant($client, 'first', 1299);
        $second = self::variant($client, 'second', 2499);
        $manager = static::getContainer()->get('doctrine')->getManager();
        \assert($manager instanceof EntityManagerInterface);
        $manager->createQueryBuilder()->update(ProductVariant::class, 'variant')->set('variant.price', 0)->getQuery()->execute();

        $response = $client->request('POST', '/product_variants', self::ADMIN + ['json' => self::bundleFields($client, [$first['@id'], $second['@id']])]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([['components', 'A bundle needs at least one component with a price, to share its revenue by.']], self::violations($response->toArray(false)));
    }

    public function test_a_bundle_cannot_include_itself(): void
    {
        $client = static::createClient();
        $component = self::variant($client, 'first', 1299);
        $bundle = self::postAsAdmin($client, '/product_variants', self::bundleFields($client, [$component['@id']]));

        $response = $client->request('PATCH', $bundle['@id'], self::ADMIN + ['headers' => ['Content-Type' => 'application/merge-patch+json'], 'json' => ['components' => [$component['@id'], $bundle['@id']]]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([['components', 'A bundle cannot include itself.']], self::violations($response->toArray(false)));
    }

    public function test_a_bundle_cannot_include_another_bundle(): void
    {
        $client = static::createClient();
        $component = self::variant($client, 'first', 1299);
        $inner = self::postAsAdmin($client, '/product_variants', self::bundleFields($client, [$component['@id']], 'inner'));

        $response = $client->request('POST', '/product_variants', self::ADMIN + ['json' => self::bundleFields($client, [$inner['@id'], self::variant($client, 'second', 2499)['@id']], 'outer')]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([['components', 'A bundle cannot include another bundle.']], self::violations($response->toArray(false)));
    }

    public function test_a_variant_in_a_bundle_cannot_be_given_components(): void
    {
        $client = static::createClient();
        $component = self::variant($client, 'first', 1299);
        self::postAsAdmin($client, '/product_variants', self::bundleFields($client, [$component['@id']]));

        $response = $client->request('PATCH', $component['@id'], self::ADMIN + self::MERGE_PATCH + ['json' => ['components' => [self::variant($client, 'second', 2499)['@id']]]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([['components', 'A variant that is part of a bundle cannot be a bundle itself.']], self::violations($response->toArray(false)));
    }

    public function test_a_price_change_that_leaves_a_bundle_with_no_priced_component_is_rejected(): void
    {
        $client = static::createClient();
        $first = self::variant($client, 'first', 1299);
        $second = self::variant($client, 'second', 2499);
        self::postAsAdmin($client, '/product_variants', self::bundleFields($client, [$first['@id'], $second['@id']]));
        self::entityManager()->createQueryBuilder()->update(ProductVariant::class, 'variant')->set('variant.price', 0)->where('variant.sku = :sku')->setParameter('sku', 'second')->getQuery()->execute();

        $response = $client->request('PATCH', $first['@id'], self::ADMIN + self::MERGE_PATCH + ['json' => ['price' => 0]]);

        self::assertResponseStatusCodeSame(422);
        self::assertContains(['price', 'The bundle bundle would have no component with a price to share its revenue by.'], self::violations($response->toArray(false)));
    }

    public function test_a_price_change_that_leaves_a_priced_component_in_each_bundle_is_accepted(): void
    {
        $client = static::createClient();
        $first = self::variant($client, 'first', 1299);
        $second = self::variant($client, 'second', 2499);
        self::postAsAdmin($client, '/product_variants', self::bundleFields($client, [$first['@id'], $second['@id']]));

        $client->request('PATCH', $first['@id'], self::ADMIN + self::MERGE_PATCH + ['json' => ['price' => 999]]);

        self::assertResponseIsSuccessful();
    }

    private static function entityManager(): EntityManagerInterface
    {
        $manager = static::getContainer()->get('doctrine')->getManager();
        \assert($manager instanceof EntityManagerInterface);

        return $manager;
    }

    /**
     * @return array<string, mixed>
     */
    private static function variant(Client $client, string $sku, int $price): array
    {
        $product = self::postProduct($client, ['title' => $sku, 'active' => true]);

        return self::postAsAdmin($client, '/product_variants', ['product' => $product['@id'], 'sku' => $sku, 'format' => 'PDF', 'price' => $price]);
    }

    /**
     * @param list<string> $components
     *
     * @return array<string, mixed>
     */
    private static function bundleFields(Client $client, array $components, string $sku = 'bundle'): array
    {
        $product = self::postProduct($client, ['title' => $sku, 'active' => true]);

        return ['product' => $product['@id'], 'sku' => $sku, 'format' => 'PDF bundle', 'price' => 3499, 'components' => $components];
    }

    /**
     * @param array<string, mixed> $error
     *
     * @return list<array{string, string}>
     */
    private static function violations(array $error): array
    {
        return array_map(static fn (array $violation): array => [$violation['propertyPath'], $violation['message']], $error['violations'] ?? []);
    }
}
