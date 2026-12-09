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
use Silverback\EcommerceBundle\Entity\DownloadEntitlement;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\ProductVariant;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\User;

class DownloadEntitlementTest extends TestCase
{
    private const string CUSTOMER_ID = '0b9c2d1e-6f0a-4c3b-9d8e-7f6a5b4c3d2e';
    private const string OTHER_ID = '1c0d3e2f-7a1b-4d4c-8e9f-8a7b6c5d4e3f';

    public function test_it_belongs_to_the_customer_with_the_same_id_whatever_their_username(): void
    {
        $entitlement = self::entitlementFor(self::user('ada', self::CUSTOMER_ID));

        self::assertTrue($entitlement->belongsTo(self::user('ada.lovelace', self::CUSTOMER_ID)));
        self::assertFalse($entitlement->belongsTo(self::user('ada', self::OTHER_ID)));
        self::assertFalse($entitlement->belongsTo(new User('ada', 'secret')));
        self::assertFalse($entitlement->belongsTo(null));
    }

    private static function entitlementFor(User $user): DownloadEntitlement
    {
        $customer = new Customer($user);
        $order = new Order('1', $customer, null, 'GBP', new BillingAddress(), new \DateTimeImmutable());

        return new DownloadEntitlement($order, $customer, new ProductVariant(), 'sku', 'Title', 'PDF', new \DateTimeImmutable());
    }

    private static function user(string $username, string $id): User
    {
        $user = new User($username, 'secret');
        new \ReflectionProperty(User::class, 'id')->setValue($user, Uuid::fromString($id));

        return $user;
    }
}
