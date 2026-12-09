<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Serializer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Entity\ProductVariant;
use Silverback\EcommerceBundle\Serializer\ProductNormalizer;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Catalogue\Product;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

class ProductNormalizerTest extends TestCase
{
    /**
     * @return iterable<string, array{list<mixed>, list<mixed>}>
     */
    public static function normalizedVariants(): iterable
    {
        yield 'as IRIs' => [['/product_variants/a', '/product_variants/b', '/product_variants/c'], ['/product_variants/a', '/product_variants/c']];
        yield 'without the active flag' => [[['sku' => 'a'], ['sku' => 'b'], ['sku' => 'c']], [['sku' => 'a'], ['sku' => 'c']]];
    }

    /**
     * @param list<mixed> $normalized
     * @param list<mixed> $expected
     */
    #[DataProvider('normalizedVariants')]
    public function test_inactive_variants_are_left_out_by_the_variant_whatever_it_was_normalised_to(array $normalized, array $expected): void
    {
        self::assertSame(['title' => 'Book', 'variants' => $expected], self::normalize($normalized, admin: false));
    }

    public function test_admins_see_every_variant(): void
    {
        $normalized = ['/product_variants/a', '/product_variants/b', '/product_variants/c'];

        self::assertSame(['title' => 'Book', 'variants' => $normalized], self::normalize($normalized, admin: true));
    }

    /**
     * @param list<mixed> $variants
     *
     * @return array<string, mixed>
     */
    private static function normalize(array $variants, bool $admin): array
    {
        $inner = new class(['title' => 'Book', 'variants' => $variants]) implements NormalizerInterface {
            /**
             * @param array<string, mixed> $normalized
             */
            public function __construct(private readonly array $normalized)
            {
            }

            public function normalize(mixed $data, ?string $format = null, array $context = []): array
            {
                return $this->normalized;
            }

            public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
            {
                return true;
            }

            public function getSupportedTypes(?string $format): array
            {
                return ['*' => false];
            }
        };
        $authorizationChecker = self::createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn($admin);
        $normalizer = new ProductNormalizer($authorizationChecker);
        $normalizer->setNormalizer($inner);

        $result = $normalizer->normalize(self::product(), 'jsonld');
        \assert(\is_array($result));

        return $result;
    }

    private static function product(): Product
    {
        $product = new Product();
        $product->setActive(true);
        foreach (['a' => true, 'b' => false, 'c' => true] as $sku => $active) {
            $variant = new ProductVariant();
            $variant->setSku($sku);
            $variant->setActive($active);
            $variant->setProduct($product);
            $product->getVariants()->add($variant);
        }

        return $product;
    }
}
