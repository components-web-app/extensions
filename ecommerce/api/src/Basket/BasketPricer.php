<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Basket;

use Silverback\EcommerceBundle\Coupon\CouponChecker;
use Silverback\EcommerceBundle\Entity\Basket;
use Silverback\EcommerceBundle\Model\BasketPrice;

final readonly class BasketPricer
{
    public function __construct(private CouponChecker $checker)
    {
    }

    public function price(Basket $basket): BasketPrice
    {
        $subtotal = $basket->getSubtotal();
        $coupon = $basket->getCoupon();
        if (null === $coupon) {
            return new BasketPrice($subtotal, 0, null, null);
        }

        $problem = $this->checker->problemWith($coupon, $basket);

        return new BasketPrice($subtotal, null === $problem ? $coupon->discountFor($basket) : 0, $coupon->getCode(), $problem);
    }
}
