<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Coupon;

use Silverback\EcommerceBundle\Entity\Basket;
use Silverback\EcommerceBundle\Entity\Coupon;
use Silverback\EcommerceBundle\Model\CustomerInterface;

interface CouponUsageInterface
{
    /**
     * @param Basket|null $ignoring a basket whose own unpaid order's reservation is not counted
     */
    public function countUses(Coupon $coupon, ?Basket $ignoring = null): int;

    /**
     * @param Basket|null $ignoring a basket whose own unpaid order's reservation is not counted
     */
    public function countUsesBy(Coupon $coupon, CustomerInterface $customer, ?Basket $ignoring = null): int;
}
