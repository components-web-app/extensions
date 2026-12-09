<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Import;

use Silverback\EcommerceBundle\Entity\ProductVariant;

/**
 * One component of an imported bundle line. The line's total is split between its components by weight, to the penny,
 * and the weight is recorded as the allocation's list price.
 */
final readonly class AllocationSnapshot
{
    public function __construct(
        public string $sku,
        public string $title,
        public string $format,
        public int $weight,
        public ?ProductVariant $variant = null,
    ) {
        if ($weight < 0) {
            throw new \InvalidArgumentException('An allocation weight cannot be negative.');
        }
    }
}
