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

use PHPUnit\Framework\TestCase;
use Silverback\EcommerceBundle\Entity\Basket;
use Silverback\EcommerceBundle\Entity\BasketLine;
use Silverback\EcommerceBundle\Entity\Coupon;
use Silverback\EcommerceBundle\Entity\Customer;
use Silverback\EcommerceBundle\Entity\ProductVariant;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\User;

class BasketTest extends TestCase
{
    public function test_adding_a_new_variant_adds_the_line(): void
    {
        $basket = new Basket('GBP');
        $line = new BasketLine($basket, self::variant(1299));

        self::assertSame($line, $basket->addLine($line));
        self::assertSame([$line], $basket->getLines()->toArray());
    }

    public function test_adding_a_variant_already_in_the_basket_keeps_the_existing_line_at_one_unit(): void
    {
        $basket = new Basket('GBP');
        $variant = self::variant(1299);
        $existing = $basket->addLine(new BasketLine($basket, $variant));

        self::assertSame($existing, $basket->addLine(new BasketLine($basket, $variant)));
        self::assertSame([$existing], $basket->getLines()->toArray());
        self::assertSame(1, $existing->getQuantity());
    }

    public function test_the_subtotal_is_the_sum_of_line_totals_at_current_variant_prices(): void
    {
        $basket = new Basket('GBP');
        $first = self::variant(1299);
        $basket->addLine(new BasketLine($basket, $first));
        $basket->addLine(new BasketLine($basket, self::variant(2499)));

        self::assertSame(3798, $basket->getSubtotal());
        $first->setPrice(1000);
        self::assertSame(3499, $basket->getSubtotal());
        self::assertSame(0, (new Basket('GBP'))->getSubtotal());
    }

    public function test_absorbing_a_basket_copies_its_lines_with_one_unit_of_each_variant(): void
    {
        $shared = self::variant(1299);
        $other = self::variant(2499);
        $target = new Basket('GBP');
        $kept = $target->addLine(new BasketLine($target, $shared));
        $source = new Basket('GBP');
        $source->addLine(new BasketLine($source, $shared));
        $source->addLine(new BasketLine($source, $other, 4));

        $target->absorb($source);

        $lines = $target->getLines()->toArray();
        self::assertCount(2, $lines);
        self::assertSame($kept, $lines[0]);
        self::assertSame(1, $kept->getQuantity());
        self::assertSame($other, $lines[1]->getVariant());
        self::assertSame(1, $lines[1]->getQuantity());
        self::assertSame($target, $lines[1]->getBasket());
        self::assertCount(2, $source->getLines());
    }

    public function test_absorbing_a_basket_with_a_coupon_takes_that_coupon(): void
    {
        $kept = new Coupon();
        $target = new Basket('GBP');
        $target->applyCoupon($kept);

        $target->absorb(new Basket('GBP'));
        self::assertSame($kept, $target->getCoupon());

        $source = new Basket('GBP');
        $taken = new Coupon();
        $source->applyCoupon($taken);
        $target->absorb($source);
        self::assertSame($taken, $target->getCoupon());
    }

    public function test_assigning_a_basket_to_a_customer_drops_its_guest_token(): void
    {
        $basket = new Basket('GBP');
        $basket->setTokenHash('hash');
        $customer = new Customer(new User('ada', 'secret'));

        $basket->assignTo($customer);

        self::assertSame($customer, $basket->getCustomer());
        self::assertNull($basket->getTokenHash());
    }

    private static function variant(int $price): ProductVariant
    {
        $variant = new ProductVariant();
        $variant->setPrice($price);

        return $variant;
    }
}
