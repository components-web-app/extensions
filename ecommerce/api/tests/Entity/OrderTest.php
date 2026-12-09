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
use Ramsey\Uuid\Uuid;
use Silverback\EcommerceBundle\Entity\BillingAddress;
use Silverback\EcommerceBundle\Entity\Customer;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\User;

class OrderTest extends TestCase
{
    private const string CUSTOMER_ID = '0b9c2d1e-6f0a-4c3b-9d8e-7f6a5b4c3d2e';
    private const string OTHER_ID = '1c0d3e2f-7a1b-4d4c-8e9f-8a7b6c5d4e3f';

    public function test_it_belongs_to_the_customer_with_the_same_id_whatever_their_username(): void
    {
        $order = self::orderFor(self::user('ada', self::CUSTOMER_ID));

        self::assertTrue($order->belongsTo(self::user('ada.lovelace', self::CUSTOMER_ID)));
        self::assertFalse($order->belongsTo(self::user('ada', self::OTHER_ID)));
        self::assertFalse($order->belongsTo(new User('ada', 'secret')));
        self::assertFalse($order->belongsTo(null));
    }

    public function test_an_order_whose_customer_was_deleted_belongs_to_no_one(): void
    {
        $order = self::orderFor(self::user('ada', self::CUSTOMER_ID));
        new \ReflectionProperty(Order::class, 'customer')->setValue($order, null);

        self::assertFalse($order->belongsTo(self::user('ada', self::CUSTOMER_ID)));
        self::assertFalse($order->belongsTo(new User('ada', 'secret')));
    }

    private static function orderFor(User $customer): Order
    {
        return new Order('1', new Customer($customer), null, 'GBP', new BillingAddress(), new \DateTimeImmutable());
    }

    private static function user(string $username, string $id): User
    {
        $user = new User($username, 'secret');
        new \ReflectionProperty(User::class, 'id')->setValue($user, Uuid::fromString($id));

        return $user;
    }
}
