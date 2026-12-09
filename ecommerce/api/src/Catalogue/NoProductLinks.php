<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Catalogue;

use Silverback\EcommerceBundle\Entity\ProductVariant;

final readonly class NoProductLinks implements ProductLinksInterface
{
    public function imageUrl(ProductVariant $variant): ?string
    {
        return null;
    }

    public function pageUrl(ProductVariant $variant): ?string
    {
        return null;
    }
}
