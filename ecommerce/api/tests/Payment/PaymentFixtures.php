<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Payment;

use Ramsey\Uuid\Uuid;
use Silverback\EcommerceBundle\Entity\BillingAddress;
use Silverback\EcommerceBundle\Entity\Customer;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\OrderLine;
use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Entity\ProductVariant;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Catalogue\Product;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\User;

final class PaymentFixtures
{
    public static function method(string $code = 'card', string $gateway = 'stub', PaymentMethodKind $kind = PaymentMethodKind::Card, string $name = 'Card'): PaymentMethod
    {
        $method = new PaymentMethod();
        $method->setCode($code);
        $method->setName($name);
        $method->setGatewayFactory($gateway);
        $method->setKind($kind);

        return $method;
    }

    public static function order(): Order
    {
        $product = new Product();
        $product->setTitle('Book');
        $variant = new ProductVariant();
        $variant->setProduct($product);
        $variant->setSku('book-pdf');
        $variant->setFormat('PDF');
        $variant->setPrice(1299);
        $address = new BillingAddress();
        $address->firstName = 'Ada';
        $address->lastName = 'Lovelace';
        $address->address1 = '1 High Street';
        $address->city = 'London';
        $address->postalCode = 'SW1Y 4LB';
        $address->country = 'GB';
        $order = new Order('TEST-000001', new Customer(new User('customer', 'customer')), null, 'EUR', $address, new \DateTimeImmutable());
        (new \ReflectionProperty(Order::class, 'id'))->setValue($order, Uuid::fromString('11111111-1111-4111-8111-111111111111'));
        $order->addLine(new OrderLine($order, 0, $variant, 1, 0));

        return $order;
    }

    public static function payment(?PaymentMethod $method = null): Payment
    {
        $payment = Payment::forMethod(self::order(), $method ?? self::method(), new \DateTimeImmutable());
        (new \ReflectionProperty(Payment::class, 'id'))->setValue($payment, Uuid::fromString('22222222-2222-4222-8222-222222222222'));

        return $payment;
    }
}
