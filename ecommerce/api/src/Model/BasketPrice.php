<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Model;

final readonly class BasketPrice
{
    public int $total;

    public function __construct(
        public int $subtotal,
        public int $discount,
        public ?string $couponCode,
        public ?string $couponProblem,
    ) {
        $this->total = $subtotal - $discount;
    }
}
