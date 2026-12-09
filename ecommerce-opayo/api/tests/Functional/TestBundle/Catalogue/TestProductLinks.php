<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Catalogue;

use Silverback\EcommerceBundle\Catalogue\ProductLinksInterface;
use Silverback\EcommerceBundle\Entity\ProductVariant;

final class TestProductLinks implements ProductLinksInterface
{
    /**
     * @var array<string, array{?string, ?string}>
     */
    private static array $links = [];

    public static function link(string $sku, ?string $imageUrl, ?string $pageUrl): void
    {
        self::$links[$sku] = [$imageUrl, $pageUrl];
    }

    public static function reset(): void
    {
        self::$links = [];
    }

    public function imageUrl(ProductVariant $variant): ?string
    {
        return self::$links[$variant->getSku()][0] ?? null;
    }

    public function pageUrl(ProductVariant $variant): ?string
    {
        return self::$links[$variant->getSku()][1] ?? null;
    }
}
