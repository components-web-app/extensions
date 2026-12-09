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
use Silverback\EcommerceBundle\Entity\BillingAddress;
use Silverback\EcommerceBundle\Entity\Customer;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\OrderLine;
use Silverback\EcommerceBundle\Entity\OrderLineAllocation;
use Silverback\EcommerceBundle\Entity\ProductVariant;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\User;

class OrderLineTest extends TestCase
{
    public function test_a_bundle_line_is_split_between_its_components_by_list_price(): void
    {
        $bundle = self::variant('bundle', 1000);
        foreach (['b' => 300, 'a' => 100] as $sku => $price) {
            $bundle->addComponent(self::variant($sku, $price));
        }

        $line = new OrderLine(self::order(), 0, $bundle, 1, 0);

        self::assertSame([['a', 100, 250], ['b', 300, 750]], self::allocations($line));
    }

    public function test_a_bundle_whose_components_have_no_price_is_split_equally(): void
    {
        $bundle = self::variant('bundle', 1000);
        foreach (['c', 'a', 'b'] as $sku) {
            $bundle->addComponent(self::variant($sku, 0));
        }

        $line = new OrderLine(self::order(), 0, $bundle, 1, 0);

        self::assertSame([['a', 0, 334], ['b', 0, 333], ['c', 0, 333]], self::allocations($line));
    }

    /**
     * @return list<array{string, int, int}>
     */
    private static function allocations(OrderLine $line): array
    {
        return array_map(static fn (OrderLineAllocation $allocation): array => [$allocation->getSku(), $allocation->getListPrice(), $allocation->getAmount()], array_values($line->getAllocations()->toArray()));
    }

    private static function order(): Order
    {
        return new Order('1', new Customer(new User('ada', 'secret')), null, 'GBP', new BillingAddress(), new \DateTimeImmutable());
    }

    private static function variant(string $sku, int $price): ProductVariant
    {
        $variant = new ProductVariant();
        $variant->setSku($sku);
        $variant->setPrice($price);

        return $variant;
    }
}
