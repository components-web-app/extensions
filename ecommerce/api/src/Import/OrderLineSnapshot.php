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
 * An imported order line as it was sold: the values are kept as given, never read from the variant. The variant, when
 * given, is what the line's downloads are granted for.
 */
final readonly class OrderLineSnapshot
{
    /**
     * @param list<AllocationSnapshot> $allocations a bundle line's components
     */
    public function __construct(
        public string $sku,
        public string $title,
        public string $format,
        public int $unitPrice,
        public int $quantity = 1,
        public int $discount = 0,
        public ?ProductVariant $variant = null,
        public array $allocations = [],
    ) {
        if ($unitPrice < 0) {
            throw new \InvalidArgumentException('A unit price cannot be negative.');
        }
        if (!array_is_list($allocations) || [] !== array_filter($allocations, static fn (mixed $allocation): bool => !$allocation instanceof AllocationSnapshot)) {
            throw new \InvalidArgumentException(\sprintf('A line\'s allocations are a list of %s.', AllocationSnapshot::class));
        }
    }
}
