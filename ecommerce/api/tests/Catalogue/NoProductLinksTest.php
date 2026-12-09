<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Catalogue;

use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Catalogue\NoProductLinks;
use Silverback\EcommerceBundle\Entity\ProductVariant;

final class NoProductLinksTest extends TestCase
{
    public function test_it_gives_no_image_or_page_url(): void
    {
        $links = new NoProductLinks();
        $variant = new ProductVariant();

        self::assertNull($links->imageUrl($variant));
        self::assertNull($links->pageUrl($variant));
    }
}
