<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Entity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Coupon\CouponType;
use Silverback\EcommerceBundle\Entity\Basket;
use Silverback\EcommerceBundle\Entity\BasketLine;
use Silverback\EcommerceBundle\Entity\Coupon;
use Silverback\EcommerceBundle\Entity\ProductVariant;

class CouponTest extends TestCase
{
    public function test_codes_are_trimmed_and_upper_cased(): void
    {
        $coupon = new Coupon();
        $coupon->setCode('  summer10 ');

        self::assertSame('SUMMER10', $coupon->getCode());
        self::assertSame('SUMMER10', Coupon::normaliseCode(' Summer10'));
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function percentages(): iterable
    {
        yield 'an exact amount' => [2000, 10, 200];
        yield 'a fraction of a minor unit, rounded up' => [2997, 15, 450];
        yield 'just over a whole minor unit, rounded up' => [1001, 10, 101];
        yield 'the whole amount' => [2997, 100, 2997];
    }

    #[DataProvider('percentages')]
    public function test_a_percentage_discount_is_rounded_up_to_whole_minor_units(int $price, int $percentage, int $discount): void
    {
        $basket = self::basket([$price]);

        self::assertSame($discount, self::coupon(CouponType::Percentage, $percentage)->discountFor($basket));
    }

    public function test_a_fixed_discount_never_exceeds_the_eligible_lines(): void
    {
        self::assertSame(500, self::coupon(CouponType::Fixed, 500)->discountFor(self::basket([1299, 999])));
        self::assertSame(998, self::coupon(CouponType::Fixed, 1000)->discountFor(self::basket([499, 499])));
    }

    public function test_a_coupon_limited_to_variants_discounts_only_their_lines(): void
    {
        $eligible = self::variant(1299);
        $basket = new Basket('GBP');
        $basket->addLine(new BasketLine($basket, $eligible, 1));
        $basket->addLine(new BasketLine($basket, self::variant(2499), 1));

        $percentage = self::coupon(CouponType::Percentage, 50);
        $percentage->addVariant($eligible);
        $fixed = self::coupon(CouponType::Fixed, 2000);
        $fixed->addVariant($eligible);

        self::assertSame(1299, $percentage->eligibleAmount($basket));
        self::assertSame(650, $percentage->discountFor($basket));
        self::assertSame(1299, $fixed->discountFor($basket));
        self::assertSame(3798, self::coupon(CouponType::Percentage, 50)->eligibleAmount($basket));
    }

    public function test_a_coupon_discounts_nothing_in_an_empty_basket(): void
    {
        self::assertSame(0, self::coupon(CouponType::Fixed, 500)->discountFor(new Basket('GBP')));
        self::assertSame(0, self::coupon(CouponType::Percentage, 10)->discountFor(new Basket('GBP')));
    }

    public function test_the_window_is_kept_in_utc(): void
    {
        $coupon = new Coupon();
        $coupon->setStartsAt(new \DateTimeImmutable('2026-11-23 12:00:00', new \DateTimeZone('+05:00')));
        $coupon->setEndsAt(new \DateTimeImmutable('2026-11-23 12:00:00', new \DateTimeZone('America/New_York')));

        self::assertSame('2026-11-23T07:00:00+00:00', $coupon->getStartsAt()?->format(\DATE_ATOM));
        self::assertSame('2026-11-23T17:00:00+00:00', $coupon->getEndsAt()?->format(\DATE_ATOM));
        $coupon->setStartsAt(null);
        self::assertNull($coupon->getStartsAt());
    }

    private static function coupon(CouponType $type, int $value): Coupon
    {
        $coupon = new Coupon();
        $coupon->setType($type);
        $coupon->setValue($value);

        return $coupon;
    }

    /**
     * @param list<int> $prices
     */
    private static function basket(array $prices): Basket
    {
        $basket = new Basket('GBP');
        foreach ($prices as $price) {
            $basket->addLine(new BasketLine($basket, self::variant($price), 1));
        }

        return $basket;
    }

    private static function variant(int $price): ProductVariant
    {
        $variant = new ProductVariant();
        $variant->setPrice($price);

        return $variant;
    }
}
