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

interface ProductLinksInterface
{
    /**
     * @return string|null a URL of an image of the variant, such as its cover, or null for none
     */
    public function imageUrl(ProductVariant $variant): ?string;

    /**
     * @return string|null the URL or path of the variant's product page on the site, or null for none
     */
    public function pageUrl(ProductVariant $variant): ?string;
}
