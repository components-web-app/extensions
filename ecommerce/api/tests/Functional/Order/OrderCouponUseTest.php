<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Order;

use ApiPlatform\Test\Client;
use Silverback\EcommerceBundle\Coupon\OrderCouponUsage;
use Silverback\EcommerceBundle\Entity\Coupon;
use Silverback\EcommerceBundle\Tests\Functional\Checkout\CheckoutTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\User;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;
use Symfony\Contracts\HttpClient\ResponseInterface;

class OrderCouponUseTest extends FunctionalTestCase
{
    use CheckoutTrait;

    public function test_paid_order_counts_the_coupon_use(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 2000);
        self::postAsAdmin($client, '/coupons', ['code' => 'ONCE', 'type' => 'fixed', 'value' => 500, 'usageLimit' => 2, 'usageLimitPerCustomer' => 1]);
        $order = self::orderWithCoupon($client, $variant, self::CUSTOMER);
        FakeProvider::answerWith('paid');

        self::pay($client, $order);

        self::assertSame('paid', self::readOrder($client, $order['@id'])['state']);
        self::assertSame([1, 1], self::uses('ONCE'));
        $basket = self::createBasket($client, self::CUSTOMER);
        self::assertNull($basket['couponCode']);
        self::addLine($client, $basket, $variant, 1, self::CUSTOMER);
        self::assertSame('You have already used this code.', self::applyCoupon($client, $basket, self::CUSTOMER)->toArray(false)['violations'][0]['message']);
        $other = self::createBasket($client, self::OTHER_CUSTOMER);
        self::addLine($client, $other, $variant, 1, self::OTHER_CUSTOMER);
        self::applyCoupon($client, $other, self::OTHER_CUSTOMER);
        self::assertResponseIsSuccessful();
        self::checkout($client, self::OTHER_CUSTOMER);
        self::assertSame([2, 1], self::uses('ONCE'));
    }

    public function test_cancelled_order_releases_the_coupon_reservation(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 2000);
        self::postAsAdmin($client, '/coupons', ['code' => 'ONCE', 'type' => 'fixed', 'value' => 500, 'usageLimit' => 1]);
        $order = self::orderWithCoupon($client, $variant, self::CUSTOMER);
        $other = self::createBasket($client, self::OTHER_CUSTOMER);
        self::addLine($client, $other, $variant, 1, self::OTHER_CUSTOMER);
        self::applyCoupon($client, $other, self::OTHER_CUSTOMER);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([1, 1], self::uses('ONCE'));

        $client->request('DELETE', self::basketOf($client, self::CUSTOMER)['@id'] . '/coupon', self::CUSTOMER);

        self::assertSame('cancelled', self::readOrder($client, $order['@id'])['state']);
        self::assertSame([0, 0], self::uses('ONCE'));
        self::applyCoupon($client, $other, self::OTHER_CUSTOMER);
        self::assertResponseIsSuccessful();
    }

    public function test_a_basket_does_not_count_its_own_unpaid_order_against_the_coupon(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 2000);
        self::postAsAdmin($client, '/coupons', ['code' => 'ONCE', 'type' => 'fixed', 'value' => 500, 'usageLimit' => 1, 'usageLimitPerCustomer' => 1]);
        $first = self::orderWithCoupon($client, $variant, self::CUSTOMER);

        $basket = self::basketOf($client, self::CUSTOMER);
        $second = self::checkout($client)->toArray();

        self::assertSame([500, null], [$basket['discount'], $basket['couponProblem']]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame([500, 'ONCE'], [$second['discount'], $second['couponCode']]);
        self::assertSame('cancelled', self::readOrder($client, $first['@id'])['state']);
        self::assertSame([1, 1], self::uses('ONCE'));
    }

    /**
     * @param array<string, mixed> $variant
     * @param array<string, mixed> $auth
     *
     * @return array<string, mixed>
     */
    private static function orderWithCoupon(Client $client, array $variant, array $auth): array
    {
        $basket = self::createBasket($client, $auth);
        self::addLine($client, $basket, $variant, 1, $auth);
        self::applyCoupon($client, $basket, $auth);
        self::assertResponseIsSuccessful();
        $order = self::checkout($client, $auth)->toArray();
        self::assertSame('ONCE', $order['couponCode']);

        return $order;
    }

    /**
     * @param array<string, mixed> $basket
     * @param array<string, mixed> $auth
     */
    private static function applyCoupon(Client $client, array $basket, array $auth): ResponseInterface
    {
        return $client->request('POST', $basket['@id'] . '/coupon', $auth + ['json' => ['code' => 'ONCE']]);
    }

    /**
     * @param array<string, mixed> $auth
     *
     * @return array<string, mixed>
     */
    private static function basketOf(Client $client, array $auth): array
    {
        return $client->request('GET', '/baskets/current', $auth)->toArray();
    }

    /**
     * @return array{int, int}
     */
    private static function uses(string $code): array
    {
        $usage = static::getContainer()->get(OrderCouponUsage::class);
        \assert($usage instanceof OrderCouponUsage);
        $coupon = self::entityManager()->getRepository(Coupon::class)->findOneBy(['code' => $code]);
        \assert($coupon instanceof Coupon);
        $customer = self::entityManager()->getRepository(User::class)->findOneBy(['username' => 'customer']);
        \assert(null !== $customer);

        return [$usage->countUses($coupon), $usage->countUsesBy($coupon, $customer)];
    }
}
