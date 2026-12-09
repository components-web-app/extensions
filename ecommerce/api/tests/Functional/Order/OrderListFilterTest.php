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
use Silverback\EcommerceBundle\Entity\BillingAddress;
use Silverback\EcommerceBundle\Import\OrderImporter;
use Silverback\EcommerceBundle\Import\OrderLineSnapshot;
use Silverback\EcommerceBundle\Import\OrderSnapshot;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceBundle\Tests\Functional\Checkout\CheckoutTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\User;

class OrderListFilterTest extends FunctionalTestCase
{
    use CheckoutTrait;

    public function test_state_keeps_the_orders_in_the_given_states(): void
    {
        $client = self::orders();

        self::assertSame(['TEST-000002'], self::numbers($client, '/orders?state=paid'));
        self::assertSame(['TEST-000004', 'TEST-000002'], self::numbers($client, '/orders?state[]=paid&state[]=refunded'));
        self::assertSame(['TEST-000003'], self::numbers($client, '/orders?state[]=awaiting_payment'));
        self::assertSame(['TEST-000001'], self::numbers($client, '/orders?state=cancelled'));
        foreach (OrderState::cases() as $state) {
            self::assertCount(1, self::numbers($client, '/orders?state=' . $state->value));
        }
    }

    public function test_an_unknown_state_is_a_422(): void
    {
        $client = self::orders();

        $client->request('GET', '/orders?state[]=paid&state[]=shipped', self::ADMIN);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['state[1]'], array_column($client->getResponse()->toArray(false)['violations'], 'propertyPath'));
    }

    public function test_search_matches_part_of_the_number_or_email_whatever_the_case(): void
    {
        $client = self::orders();

        self::assertSame(['TEST-000003'], self::numbers($client, '/orders?search=test-000003'));
        self::assertSame(['TEST-000004', 'TEST-000003'], self::numbers($client, '/orders?search=OTHER@'));
        self::assertSame(['TEST-000002', 'TEST-000001'], self::numbers($client, '/orders?search=Customer%40Example'));
        self::assertSame([], self::numbers($client, '/orders?search=nobody'));
        self::assertSame([], self::numbers($client, '/orders?search=%25'));
    }

    public function test_a_customer_cannot_search_for_another_customers_orders(): void
    {
        $client = self::orders();

        self::assertSame([], self::numbers($client, '/orders?search=other', self::CUSTOMER));
        self::assertSame([], self::numbers($client, '/orders?search=TEST-000003', self::CUSTOMER));
        self::assertSame([], self::numbers($client, '/orders?search=other&state=paid', self::CUSTOMER));
        self::assertSame(['TEST-000002'], self::numbers($client, '/orders?search=TEST-00000&state=paid', self::CUSTOMER));
    }

    public function test_number_finds_one_of_the_customers_own_orders_by_its_exact_number(): void
    {
        $client = self::orders();

        self::assertSame(['TEST-000002'], self::numbers($client, '/orders?number=TEST-000002', self::CUSTOMER));
        self::assertSame([], self::numbers($client, '/orders?number=TEST-00000', self::CUSTOMER));
        self::assertSame([], self::numbers($client, '/orders?number=TEST-000003', self::CUSTOMER));
        self::assertSame(['TEST-000003'], self::numbers($client, '/orders?number=TEST-000003', self::OTHER_CUSTOMER));
    }

    public function test_created_at_after_and_before_are_inclusive(): void
    {
        $client = self::orders();

        self::assertSame(['TEST-000004', 'TEST-000003', 'TEST-000002'], self::numbers($client, '/orders?createdAt[after]=2026-02-01T00:00:00Z'));
        self::assertSame(['TEST-000002', 'TEST-000001'], self::numbers($client, '/orders?createdAt[before]=2026-02-01T00:00:00Z'));
        self::assertSame(['TEST-000002', 'TEST-000001'], self::numbers($client, '/orders?createdAt[before]=2026-02-01T01:00:00%2B01:00'));
        self::assertSame(['TEST-000001'], self::numbers($client, '/orders?createdAt[before]=2026-02-01T00:59:59%2B01:00'));
        self::assertSame(['TEST-000003', 'TEST-000002'], self::numbers($client, '/orders?createdAt[after]=2026-02-01&createdAt[before]=2026-03-01T00:00:00%2B00:00'));
    }

    public function test_a_created_at_that_is_not_iso_8601_is_a_422(): void
    {
        $client = self::orders();

        $client->request('GET', '/orders?createdAt[after]=yesterday', self::ADMIN);

        self::assertResponseStatusCodeSame(422);
    }

    public function test_orders_sort_by_created_at_or_total(): void
    {
        $client = self::orders();

        self::assertSame(['TEST-000004', 'TEST-000003', 'TEST-000002', 'TEST-000001'], self::numbers($client, '/orders'));
        self::assertSame(['TEST-000001', 'TEST-000002', 'TEST-000003', 'TEST-000004'], self::numbers($client, '/orders?order[createdAt]=asc'));
        self::assertSame(['TEST-000003', 'TEST-000001', 'TEST-000004', 'TEST-000002'], self::numbers($client, '/orders?order[total]=desc'));
        self::assertSame(['TEST-000002', 'TEST-000004', 'TEST-000001', 'TEST-000003'], self::numbers($client, '/orders?order[total]=asc'));
    }

    public function test_an_unknown_sort_direction_is_a_422(): void
    {
        $client = self::orders();

        $client->request('GET', '/orders?order[total]=sideways', self::ADMIN);

        self::assertResponseStatusCodeSame(422);
    }

    /**
     * TEST-000001 customer, cancelled, 2026-01-15, 1500
     * TEST-000002 customer, paid, 2026-02-01, 500
     * TEST-000003 other, awaiting payment, 2026-03-01, 2500
     * TEST-000004 other, refunded, 2026-04-10, 1000.
     */
    private static function orders(): Client
    {
        $client = static::createClient();
        self::importOrder('TEST-000001', 'customer', OrderState::Cancelled, '2026-01-15 09:00:00', 1500);
        self::importOrder('TEST-000002', 'customer', OrderState::Paid, '2026-02-01 00:00:00', 500);
        self::importOrder('TEST-000003', 'other', OrderState::AwaitingPayment, '2026-03-01 00:00:00', 2500);
        self::importOrder('TEST-000004', 'other', OrderState::Refunded, '2026-04-10 12:00:00', 1000);
        self::entityManager()->clear();

        return $client;
    }

    private static function importOrder(string $number, string $username, OrderState $state, string $createdAt, int $total): void
    {
        $address = new BillingAddress();
        $address->firstName = 'Ada';
        $address->lastName = 'Lovelace';
        $address->address1 = '12 St James\'s Square';
        $address->city = 'London';
        $address->postalCode = 'SW1Y 4LB';
        $address->country = 'GB';
        $customer = self::entityManager()->getRepository(User::class)->findOneBy(['username' => $username]);
        \assert($customer instanceof User);
        $at = new \DateTimeImmutable($createdAt, new \DateTimeZone('UTC'));
        $importer = static::getContainer()->get('test.order_importer');
        \assert($importer instanceof OrderImporter);
        $order = $importer->import(new OrderSnapshot(
            number: $number,
            customer: $customer,
            currency: 'EUR',
            billingAddress: $address,
            createdAt: $at,
            paidAt: $at,
            lines: [new OrderLineSnapshot('sku-' . $number, 'A Book', 'PDF', $total)],
            state: OrderState::Refunded === $state ? OrderState::Refunded : OrderState::Paid,
            refundedAt: OrderState::Refunded === $state ? $at : null,
        ));
        if (\in_array($state, [OrderState::Cancelled, OrderState::AwaitingPayment], true)) {
            $order->setState($state);
        }
        self::entityManager()->flush();
    }

    /**
     * @param array<string, mixed> $auth
     *
     * @return list<string>
     */
    private static function numbers(Client $client, string $uri, array $auth = self::ADMIN): array
    {
        $response = $client->request('GET', $uri, $auth);
        self::assertResponseIsSuccessful();

        return array_column($response->toArray()['member'], 'number');
    }
}
