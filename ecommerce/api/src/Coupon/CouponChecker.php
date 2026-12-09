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
use Silverback\EcommerceBundle\Money\MoneyFormat;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class CouponChecker
{
    /** Given for unknown codes and for codes outside their dates alike, so codes cannot be found by guessing. */
    public const string NOT_VALID = 'This code is not valid.';
    public const string USED_UP = 'This code has been used up.';
    public const string USED_BY_CUSTOMER = 'You have already used this code.';
    public const string NOTHING_ELIGIBLE = 'This code does not apply to anything in your basket.';
    public const string BELOW_MINIMUM = 'Spend at least %s to use this code.';

    public function __construct(
        private CouponUsageInterface $usage,
        private ClockInterface $clock,
        #[Autowire(param: 'kernel.default_locale')]
        private string $locale,
    ) {
    }

    public function problemWith(Coupon $coupon, Basket $basket): ?string
    {
        $now = $this->clock->now();
        $startsAt = $coupon->getStartsAt();
        $endsAt = $coupon->getEndsAt();
        if ((null !== $startsAt && $now < $startsAt) || (null !== $endsAt && $now >= $endsAt)) {
            return self::NOT_VALID;
        }

        $limit = $coupon->getUsageLimit();
        if (null !== $limit && $this->usage->countUses($coupon, $basket) >= $limit) {
            return self::USED_UP;
        }
        $customerLimit = $coupon->getUsageLimitPerCustomer();
        $customer = $basket->getCustomer();
        if (null !== $customerLimit && null !== $customer && $this->usage->countUsesBy($coupon, $customer, $basket) >= $customerLimit) {
            return self::USED_BY_CUSTOMER;
        }

        if (0 === $coupon->eligibleAmount($basket)) {
            return self::NOTHING_ELIGIBLE;
        }
        if ($basket->getSubtotal() < $coupon->getMinimumSubtotal()) {
            return \sprintf(self::BELOW_MINIMUM, MoneyFormat::format($coupon->getMinimumSubtotal(), $basket->getCurrency(), $this->locale));
        }

        return null;
    }
}
