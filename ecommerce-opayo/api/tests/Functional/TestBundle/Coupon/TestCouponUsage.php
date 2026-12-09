<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Coupon;

use Silverback\EcommerceBundle\Coupon\CouponUsageInterface;
use Silverback\EcommerceBundle\Entity\Basket;
use Silverback\EcommerceBundle\Entity\Coupon;
use Silverback\EcommerceBundle\Model\CustomerInterface;

final class TestCouponUsage implements CouponUsageInterface
{
    /**
     * @var array<string, int>
     */
    private static array $uses = [];

    /**
     * @var array<string, array<string, int>>
     */
    private static array $customerUses = [];

    public function __construct(private readonly CouponUsageInterface $orders)
    {
    }

    public static function record(string $code, int $times, ?string $customer = null): void
    {
        self::$uses[$code] = (self::$uses[$code] ?? 0) + $times;
        if (null !== $customer) {
            self::$customerUses[$code][$customer] = (self::$customerUses[$code][$customer] ?? 0) + $times;
        }
    }

    public static function reset(): void
    {
        self::$uses = [];
        self::$customerUses = [];
    }

    public function countUses(Coupon $coupon, ?Basket $ignoring = null): int
    {
        return (self::$uses[$coupon->getCode()] ?? 0) + $this->orders->countUses($coupon, $ignoring);
    }

    public function countUsesBy(Coupon $coupon, CustomerInterface $customer, ?Basket $ignoring = null): int
    {
        return (self::$customerUses[$coupon->getCode()][$customer->getUserIdentifier()] ?? 0) + $this->orders->countUsesBy($coupon, $customer, $ignoring);
    }
}
