<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Checkout;

use ApiPlatform\Test\Client;
use PHPUnit\Framework\Attributes\DataProvider;
use Ramsey\Uuid\Uuid;
use Silverback\EcommerceBundle\Entity\BasketLine;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\OrderSequence;
use Silverback\EcommerceBundle\Event\OrderCancelledEvent;
use Silverback\EcommerceBundle\Event\OrderPaidEvent;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Coupon\TestCouponUsage;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Doctrine\OrderSequenceRace;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\EventListener\EventRecorder;

class CheckoutTest extends FunctionalTestCase
{
    use CheckoutTrait;

    public function test_checkout_requires_a_signed_in_customer(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        $basket = self::createBasket($client);
        self::addLine($client, $basket, $variant, 1);

        self::checkout($client, []);

        self::assertResponseStatusCodeSame(401);
        self::assertSame(0, self::entityManager()->getRepository(Order::class)->count([]));
    }

    public function test_checkout_creates_an_order_awaiting_payment_from_the_basket(): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, self::createVariant($client, 'bee-pdf', 1299), 1, self::CUSTOMER);

        $response = self::checkout($client);

        self::assertResponseStatusCodeSame(201);
        $order = $response->toArray();
        self::assertMatchesRegularExpression('#^/orders/[0-9a-f-]{36}$#', $order['@id']);
        self::assertSame(['awaiting_payment', 'EUR', 1299, 0, 1299, 'customer@example.com'], [$order['state'], $order['currency'], $order['subtotal'], $order['discount'], $order['total'], $order['email']]);
        self::assertSame(self::ADDRESS, array_intersect_key($order['billingAddress'], self::ADDRESS));
        self::assertSame([], $order['payments']);
        self::assertSame($order['@id'], self::readOrder($client, $order['@id'])['@id']);
        $read = $client->request('GET', $basket['@id'], self::CUSTOMER)->toArray();
        self::assertCount(1, $read['lines']);
    }

    public function test_a_customer_the_entity_manager_does_not_hold_can_check_out(): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, self::createVariant($client, 'bee-pdf', 1299), 1, self::CUSTOMER);

        $response = $client->request('POST', '/checkout', self::CUSTOMER + [
            'json' => ['billingAddress' => self::ADDRESS],
            'headers' => ['Idempotency-Key' => Uuid::uuid4()->toString()] + self::DETACHED_USER['headers'],
        ]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame('customer@example.com', $response->toArray()['email']);
        self::assertSame('customer', self::findOrder($response->toArray())->getCustomer()?->getUser()->getUserIdentifier());
    }

    public function test_checkout_snapshots_line_prices_titles_and_skus(): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        $bee = self::createVariant($client, 'bee-pdf', 1299);
        self::addLine($client, $basket, $bee, 1, self::CUSTOMER);
        self::addLine($client, $basket, self::createVariant($client, 'abc-epub', 2499), 1, self::CUSTOMER);

        $order = self::checkout($client)->toArray();
        $client->request('PATCH', $bee['@id'], self::ADMIN + self::MERGE_PATCH + ['json' => ['price' => 9999, 'sku' => 'bee-pdf-2', 'format' => 'Hardback']]);
        self::assertResponseIsSuccessful();
        $client->request('PATCH', $bee['product'], self::ADMIN + self::MERGE_PATCH + ['json' => ['title' => 'Renamed']]);
        self::assertResponseIsSuccessful();

        $lines = self::readOrder($client, $order['@id'])['lines'];
        self::assertSame(
            [['bee-pdf', 'bee-pdf', 'PDF', 1299, 1, 1299, 0, 1299], ['abc-epub', 'abc-epub', 'PDF', 2499, 1, 2499, 0, 2499]],
            array_map(static fn (array $line): array => [$line['sku'], $line['title'], $line['format'], $line['unitPrice'], $line['quantity'], $line['subtotal'], $line['discount'], $line['total']], $lines),
        );
        self::assertArrayNotHasKey('allocations', $lines[0]);
    }

    public function test_checkout_records_bundle_revenue_allocations_by_list_price(): void
    {
        $client = static::createClient();
        $components = [];
        foreach (['a-bee' => 1299, 'b-abc' => 2499, 'c-tide' => 799, 'd-cbc' => 499] as $sku => $price) {
            $components[] = self::createVariant($client, $sku, $price)['@id'];
        }
        $product = self::postProduct($client, ['title' => 'The Ultimate Bundle', 'active' => true]);
        $bundle = self::postAsAdmin($client, '/product_variants', ['product' => $product['@id'], 'sku' => 'bundle-pdf', 'format' => 'PDF bundle', 'price' => 4699, 'components' => $components]);
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, $bundle, 1, self::CUSTOMER);

        $order = self::checkout($client)->toArray();

        $line = self::readOrder($client, $order['@id'], self::ADMIN)['lines'][0];
        self::assertSame(4699, $line['total']);
        self::assertSame(
            [['a-bee', 1299, 1198], ['b-abc', 2499, 2304], ['c-tide', 799, 737], ['d-cbc', 499, 460]],
            array_map(static fn (array $allocation): array => [$allocation['sku'], $allocation['listPrice'], $allocation['amount']], $line['allocations']),
        );
    }

    public function test_bundle_allocations_split_the_line_total_after_its_coupon_discount(): void
    {
        $client = static::createClient();
        $components = [self::createVariant($client, 'a-one', 1000)['@id'], self::createVariant($client, 'b-two', 2000)['@id']];
        $product = self::postProduct($client, ['title' => 'Bundle', 'active' => true]);
        $bundle = self::postAsAdmin($client, '/product_variants', ['product' => $product['@id'], 'sku' => 'bundle', 'format' => 'PDF', 'price' => 2500, 'components' => $components]);
        $other = self::createVariant($client, 'other', 1000);
        self::postAsAdmin($client, '/coupons', ['code' => 'TENOFF', 'type' => 'fixed', 'value' => 1001]);
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, $bundle, 1, self::CUSTOMER);
        self::addLine($client, $basket, $other, 1, self::CUSTOMER);
        $client->request('POST', $basket['@id'] . '/coupon', self::CUSTOMER + ['json' => ['code' => 'TENOFF']]);
        self::assertResponseIsSuccessful();

        $order = self::readOrder($client, self::checkout($client)->toArray()['@id'], self::ADMIN);

        self::assertSame([3500, 1001, 2499], [$order['subtotal'], $order['discount'], $order['total']]);
        self::assertSame([[2500, 715, 1785], [1000, 286, 714]], array_map(static fn (array $line): array => [$line['subtotal'], $line['discount'], $line['total']], $order['lines']));
        self::assertSame([595, 1190], array_column($order['lines'][0]['allocations'], 'amount'));
    }

    public function test_checkout_applies_a_valid_coupon_and_reserves_a_use(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1999);
        self::postAsAdmin($client, '/coupons', ['code' => 'ONCE', 'type' => 'percentage', 'value' => 15, 'usageLimit' => 1]);
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, $variant, 1, self::CUSTOMER);
        $client->request('POST', $basket['@id'] . '/coupon', self::CUSTOMER + ['json' => ['code' => 'once']]);
        self::assertResponseIsSuccessful();

        $order = self::checkout($client)->toArray();

        self::assertSame([1999, 300, 1699, 'ONCE'], [$order['subtotal'], $order['discount'], $order['total'], $order['couponCode']]);
        self::assertSame([300], array_column($order['lines'], 'discount'));
        $read = $client->request('GET', $basket['@id'], self::CUSTOMER)->toArray();
        self::assertSame([300, null], [$read['discount'], $read['couponProblem']]);
        $otherBasket = self::createBasket($client, self::OTHER_CUSTOMER);
        self::addLine($client, $otherBasket, $variant, 1, self::OTHER_CUSTOMER);
        $response = $client->request('POST', $otherBasket['@id'] . '/coupon', self::OTHER_CUSTOMER + ['json' => ['code' => 'ONCE']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('This code has been used up.', $response->toArray(false)['violations'][0]['message']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int, string}>
     */
    public static function unusableCoupons(): iterable
    {
        yield 'an expired coupon' => [['endsAt' => '-1 minute'], 0, 'This code is not valid.'];
        yield 'an exhausted coupon' => [[], 1, 'This code has been used up.'];
    }

    /**
     * @param array<string, mixed> $change
     */
    #[DataProvider('unusableCoupons')]
    public function test_checkout_rejects_an_expired_or_exhausted_coupon(array $change, int $usesElsewhere, string $message): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1999);
        $coupon = self::postAsAdmin($client, '/coupons', ['code' => 'ONCE', 'type' => 'percentage', 'value' => 10, 'usageLimit' => 1]);
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, $variant, 1, self::CUSTOMER);
        $client->request('POST', $basket['@id'] . '/coupon', self::CUSTOMER + ['json' => ['code' => 'ONCE']]);
        self::assertResponseIsSuccessful();
        if ([] !== $change) {
            $client->request('PATCH', $coupon['@id'], self::ADMIN + self::MERGE_PATCH + ['json' => ['endsAt' => (new \DateTimeImmutable($change['endsAt']))->format(\DATE_ATOM)]]);
            self::assertResponseIsSuccessful();
        }
        TestCouponUsage::record('ONCE', $usesElsewhere);

        $response = self::checkout($client);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([['couponCode', $message]], array_map(static fn (array $violation): array => [$violation['propertyPath'], $violation['message']], $response->toArray(false)['violations']));
        self::assertSame(0, self::entityManager()->getRepository(Order::class)->count([]));
    }

    public function test_checkout_rejects_an_empty_basket(): void
    {
        $client = static::createClient();

        $response = self::checkout($client);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Your basket is empty.', $response->toArray(false)['violations'][0]['message']);

        $basket = self::createBasket($client, self::CUSTOMER);
        $line = self::addLine($client, $basket, self::createVariant($client, 'bee-pdf', 1299), 1, self::CUSTOMER);
        $client->request('DELETE', $line['@id'], self::CUSTOMER);
        $response = self::checkout($client);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([['lines', 'Your basket is empty.']], array_map(static fn (array $violation): array => [$violation['propertyPath'], $violation['message']], $response->toArray(false)['violations']));
        self::assertSame(0, self::entityManager()->getRepository(Order::class)->count([]));
    }

    public function test_checkout_keeps_each_lines_quantity_in_its_totals_and_bundle_allocations(): void
    {
        $client = static::createClient();
        $components = [self::createVariant($client, 'a-one', 1000)['@id'], self::createVariant($client, 'b-two', 2000)['@id']];
        $product = self::postProduct($client, ['title' => 'Bundle', 'active' => true]);
        $bundle = self::postAsAdmin($client, '/product_variants', ['product' => $product['@id'], 'sku' => 'bundle', 'format' => 'PDF', 'price' => 2500, 'components' => $components]);
        self::postAsAdmin($client, '/coupons', ['code' => 'TENPC', 'type' => 'percentage', 'value' => 10]);
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, $bundle, 3, self::CUSTOMER);
        self::addLine($client, $basket, self::createVariant($client, 'other', 1299), 2, self::CUSTOMER);
        $client->request('POST', $basket['@id'] . '/coupon', self::CUSTOMER + ['json' => ['code' => 'TENPC']]);
        self::assertResponseIsSuccessful();

        $order = self::readOrder($client, self::checkout($client)->toArray()['@id'], self::ADMIN);

        self::assertSame([10098, 1010, 9088], [$order['subtotal'], $order['discount'], $order['total']]);
        self::assertSame(
            [[3, 2500, 7500, 750, 6750], [2, 1299, 2598, 260, 2338]],
            array_map(static fn (array $line): array => [$line['quantity'], $line['unitPrice'], $line['subtotal'], $line['discount'], $line['total']], $order['lines']),
        );
        self::assertSame([2250, 4500], array_column($order['lines'][0]['allocations'], 'amount'));
    }

    public function test_checkout_rejects_a_line_with_more_than_the_most_copies(): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, self::createVariant($client, 'bee-pdf', 1299), 1, self::CUSTOMER);
        $line = self::addLine($client, $basket, self::createVariant($client, 'abc-pdf', 2499), 1, self::CUSTOMER);
        self::entityManager()->createQueryBuilder()
            ->update(BasketLine::class, 'line')
            ->set('line.quantity', 100)
            ->where('line.id = :id')
            ->setParameter('id', basename($line['@id']), 'uuid')
            ->getQuery()
            ->execute();

        $response = self::checkout($client);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([['lines', 'You can buy up to 99 of abc-pdf. Change its quantity in your basket to check out.']], array_map(static fn (array $violation): array => [$violation['propertyPath'], $violation['message']], $response->toArray(false)['violations']));
        self::assertSame(0, self::entityManager()->getRepository(Order::class)->count([]));
    }

    public function test_checkout_rejects_an_inactive_variant(): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        self::addLine($client, $basket, $variant, 1, self::CUSTOMER);
        self::addLine($client, $basket, self::createVariant($client, 'abc-pdf', 2499), 1, self::CUSTOMER);
        $client->request('PATCH', $variant['product'], self::ADMIN + self::MERGE_PATCH + ['json' => ['active' => false]]);
        self::assertResponseIsSuccessful();

        $response = self::checkout($client);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(
            [['lines', 'bee-pdf is no longer available. Remove it from your basket to check out.']],
            array_map(static fn (array $violation): array => [$violation['propertyPath'], $violation['message']], $response->toArray(false)['violations']),
        );
        self::assertSame(0, self::entityManager()->getRepository(Order::class)->count([]));
    }

    public function test_checkout_rejects_a_variant_made_inactive_after_it_was_added(): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        self::addLine($client, $basket, $variant, 1, self::CUSTOMER);
        $client->request('PATCH', $variant['@id'], self::ADMIN + self::MERGE_PATCH + ['json' => ['active' => false]]);
        self::assertResponseIsSuccessful();

        $response = self::checkout($client);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(
            [['lines', 'bee-pdf is no longer available. Remove it from your basket to check out.']],
            array_map(static fn (array $violation): array => [$violation['propertyPath'], $violation['message']], $response->toArray(false)['violations']),
        );
        self::assertSame(0, self::entityManager()->getRepository(Order::class)->count([]));
    }

    /**
     * @return iterable<string, array{array<string, mixed>|null, list<string>}>
     */
    public static function incompleteBillingAddresses(): iterable
    {
        yield 'no address' => [null, ['billingAddress']];
        yield 'no name, street, city or postcode' => [['country' => 'GB'], ['billingAddress.firstName', 'billingAddress.lastName', 'billingAddress.address1', 'billingAddress.city', 'billingAddress.postalCode']];
        yield 'a country that is not a code' => [['country' => 'United Kingdom'] + self::ADDRESS, ['billingAddress.country']];
        yield 'a US address without a state' => [['country' => 'US'] + self::ADDRESS, ['billingAddress.state']];
    }

    /**
     * @param array<string, mixed>|null $address
     * @param list<string>              $paths
     */
    #[DataProvider('incompleteBillingAddresses')]
    public function test_checkout_requires_billing_address_for_card_payment(?array $address, array $paths): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, self::createVariant($client, 'bee-pdf', 1299), 1, self::CUSTOMER);

        $response = self::checkout($client, json: null === $address ? [] : ['billingAddress' => $address]);

        self::assertResponseStatusCodeSame(422);
        self::assertEqualsCanonicalizing($paths, array_column($response->toArray(false)['violations'], 'propertyPath'));
    }

    public function test_an_irish_address_needs_no_postcode(): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, self::createVariant($client, 'bee-pdf', 1299), 1, self::CUSTOMER);
        $address = self::ADDRESS;
        unset($address['postalCode']);

        self::checkout($client, json: ['billingAddress' => ['country' => 'IE'] + $address]);

        self::assertResponseStatusCodeSame(201);
    }

    public function test_checkout_records_the_customers_notes_trimmed_for_them_and_admins(): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, self::createVariant($client, 'bee-pdf', 1299), 1, self::CUSTOMER);

        $order = self::checkout($client, json: ['billingAddress' => self::ADDRESS, 'notes' => "  Please put our PO 4471 on the receipt.\n  "])->toArray();

        self::assertResponseStatusCodeSame(201);
        self::assertSame('Please put our PO 4471 on the receipt.', $order['notes']);
        self::assertSame('Please put our PO 4471 on the receipt.', self::readOrder($client, $order['@id'])['notes']);
        self::assertSame('Please put our PO 4471 on the receipt.', self::readOrder($client, $order['@id'], self::ADMIN)['notes']);
        self::assertSame('Please put our PO 4471 on the receipt.', self::findOrder($order)->getNotes());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function noNotes(): iterable
    {
        yield 'none sent' => [[]];
        yield 'null' => [['notes' => null]];
        yield 'only spaces' => [['notes' => "  \n\t "]];
    }

    /**
     * @param array<string, mixed> $notes
     */
    #[DataProvider('noNotes')]
    public function test_an_order_without_notes_has_none(array $notes): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, self::createVariant($client, 'bee-pdf', 1299), 1, self::CUSTOMER);

        $order = self::checkout($client, json: ['billingAddress' => self::ADDRESS] + $notes)->toArray();

        self::assertResponseStatusCodeSame(201);
        self::assertNull($order['notes'] ?? null);
        self::assertNull(self::findOrder($order)->getNotes());
    }

    public function test_notes_longer_than_the_limit_are_refused(): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, self::createVariant($client, 'bee-pdf', 1299), 1, self::CUSTOMER);

        self::checkout($client, json: ['billingAddress' => self::ADDRESS, 'notes' => '  ' . str_repeat('a', Order::NOTES_MAX_LENGTH) . '  ']);
        self::assertResponseStatusCodeSame(201);

        $response = self::checkout($client, json: ['billingAddress' => self::ADDRESS, 'notes' => str_repeat('é', Order::NOTES_MAX_LENGTH + 1)]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['notes'], array_column($response->toArray(false)['violations'], 'propertyPath'));
    }

    public function test_checkout_with_same_idempotency_key_returns_the_same_order(): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, self::createVariant($client, 'bee-pdf', 1299), 1, self::CUSTOMER);

        $key = Uuid::uuid4()->toString();
        $first = self::checkout($client, idempotencyKey: $key);
        self::assertResponseStatusCodeSame(201);
        $second = self::checkout($client, idempotencyKey: $key);

        self::assertResponseStatusCodeSame(201);
        self::assertSame($first->toArray(), $second->toArray());
        self::assertSame('true', $second->getHeaders()['idempotent-replayed'][0]);
        self::assertSame($first->getHeaders()['content-location'] ?? null, $second->getHeaders()['content-location'] ?? null);
        self::assertSame(1, self::entityManager()->getRepository(Order::class)->count([]));
    }

    public function test_checkout_with_reused_idempotency_key_and_different_body_is_refused(): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, self::createVariant($client, 'bee-pdf', 1299), 1, self::CUSTOMER);
        $key = Uuid::uuid4()->toString();
        self::checkout($client, idempotencyKey: $key);

        $response = self::checkout($client, idempotencyKey: $key, json: ['billingAddress' => ['city' => 'Bath'] + self::ADDRESS]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('idempotency_key_reused', $response->toArray(false)['reason']);
        self::assertSame(1, self::entityManager()->getRepository(Order::class)->count([]));
    }

    public function test_the_same_idempotency_key_from_another_customer_is_refused(): void
    {
        $client = static::createClient();
        foreach ([self::CUSTOMER, self::OTHER_CUSTOMER] as $auth) {
            $basket = self::createBasket($client, $auth);
            self::addLine($client, $basket, self::createVariant($client, 'bee-pdf-' . $auth['auth_basic'][0], 1299), 1, $auth);
        }
        $key = Uuid::uuid4()->toString();
        self::checkout($client, self::CUSTOMER, $key);

        $response = self::checkout($client, self::OTHER_CUSTOMER, $key);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('idempotency_key_other_user', $response->toArray(false)['reason']);
        self::assertSame(1, self::entityManager()->getRepository(Order::class)->count([]));
    }

    public function test_checkout_with_an_idempotency_key_that_is_not_a_uuid_is_refused(): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, self::createVariant($client, 'bee-pdf', 1299), 1, self::CUSTOMER);

        $response = self::checkout($client, idempotencyKey: 'press-1');

        self::assertResponseStatusCodeSame(400);
        self::assertSame('idempotency_key_invalid', $response->toArray(false)['reason']);
        self::assertSame(0, self::entityManager()->getRepository(Order::class)->count([]));
    }

    public function test_checkout_without_an_idempotency_key_is_refused(): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, self::createVariant($client, 'bee-pdf', 1299), 1, self::CUSTOMER);

        $client->request('POST', '/checkout', self::CUSTOMER + ['json' => ['billingAddress' => self::ADDRESS]]);

        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, self::entityManager()->getRepository(Order::class)->count([]));
    }

    public function test_checking_out_again_replaces_the_unpaid_order(): void
    {
        $client = static::createClient();
        $first = self::placeOrder($client);

        $second = self::checkout($client)->toArray();

        self::assertResponseStatusCodeSame(201);
        self::assertSame('cancelled', self::readOrder($client, $first['@id'])['state']);
        self::assertSame('awaiting_payment', $second['state']);
        self::assertSame([[OrderCancelledEvent::class, $first['number'], OrderCancelledEvent::REPLACED]], array_map(static fn (array $event): array => array_values($event), EventRecorder::of(OrderCancelledEvent::class)));
    }

    /**
     * @return iterable<string, array{callable(Client, array<string, mixed>, array<string, mixed>): void}>
     */
    public static function basketChanges(): iterable
    {
        yield 'adding a line' => [static function (Client $client, array $basket): void {
            self::addLine($client, $basket, self::createVariant($client, 'abc-pdf', 2499), 1, self::CUSTOMER);
        }];
        yield 'removing a line' => [static function (Client $client, array $basket, array $line): void {
            $client->request('DELETE', $line['@id'], self::CUSTOMER);
            self::assertResponseStatusCodeSame(204);
        }];
        yield 'applying a coupon' => [static function (Client $client, array $basket): void {
            self::postAsAdmin($client, '/coupons', ['code' => 'SAVE10', 'type' => 'percentage', 'value' => 10]);
            $client->request('POST', $basket['@id'] . '/coupon', self::CUSTOMER + ['json' => ['code' => 'SAVE10']]);
            self::assertResponseIsSuccessful();
        }];
    }

    #[DataProvider('basketChanges')]
    public function test_changing_the_basket_cancels_the_awaiting_payment_order(callable $change): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        $line = self::addLine($client, $basket, self::createVariant($client, 'bee-pdf', 1299), 1, self::CUSTOMER);
        $order = self::checkout($client)->toArray();

        $change($client, $basket, $line);

        $read = self::readOrder($client, $order['@id']);
        self::assertSame('cancelled', $read['state']);
        self::assertNotNull($read['cancelledAt']);
        self::assertSame([OrderCancelledEvent::BASKET_CHANGED], array_column(EventRecorder::of(OrderCancelledEvent::class), 'detail'));
    }

    public function test_removing_the_coupon_cancels_the_awaiting_payment_order(): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, self::createVariant($client, 'bee-pdf', 1299), 1, self::CUSTOMER);
        self::postAsAdmin($client, '/coupons', ['code' => 'SAVE10', 'type' => 'percentage', 'value' => 10]);
        $client->request('POST', $basket['@id'] . '/coupon', self::CUSTOMER + ['json' => ['code' => 'SAVE10']]);
        $order = self::checkout($client)->toArray();

        $client->request('DELETE', $basket['@id'] . '/coupon', self::CUSTOMER);

        self::assertResponseStatusCodeSame(204);
        self::assertSame('cancelled', self::readOrder($client, $order['@id'])['state']);
    }

    public function test_order_is_readable_only_by_its_customer_and_admins(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        self::placeOrder($client, ['other-pdf' => 999], self::OTHER_CUSTOMER);

        $client->request('GET', $order['@id'], self::OTHER_CUSTOMER);
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', $order['@id']);
        self::assertResponseStatusCodeSame(404);
        self::assertSame($order['number'], self::readOrder($client, $order['@id'], self::ADMIN)['number']);
        self::assertSame([$order['@id']], array_column($client->request('GET', '/orders', self::CUSTOMER)->toArray()['member'], '@id'));
        self::assertSame([], $client->request('GET', '/orders')->toArray()['member']);
        self::assertCount(2, $client->request('GET', '/orders', self::ADMIN)->toArray()['member']);
        self::assertArrayNotHasKey('customer', $order);
    }

    public function test_mine_limits_the_orders_to_the_requesters_own_even_for_admins(): void
    {
        $client = static::createClient();
        $customers = self::placeOrder($client);
        $admins = self::placeOrder($client, ['admin-pdf' => 999], self::ADMIN);
        $ids = static fn (string $uri, array $auth): array => array_column($client->request('GET', $uri, $auth)->toArray()['member'], '@id');

        self::assertSame([$admins['@id']], $ids('/orders?mine=true', self::ADMIN));
        self::assertSame([$customers['@id']], $ids('/orders?mine=true', self::CUSTOMER));
        self::assertSame([], $ids('/orders?mine=true', self::OTHER_CUSTOMER));
        self::assertSame([], $ids('/orders?mine=true', []));
        self::assertEqualsCanonicalizing([$customers['@id'], $admins['@id']], $ids('/orders?mine=false', self::ADMIN));
        self::assertEqualsCanonicalizing([$customers['@id'], $admins['@id']], $ids('/orders', self::ADMIN));
    }

    public function test_mine_must_be_true_or_false(): void
    {
        $client = static::createClient();
        self::placeOrder($client);

        $response = $client->request('GET', '/orders?mine=maybe', self::ADMIN);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([['mine', 'Use true or false.']], array_map(static fn (array $violation): array => [$violation['propertyPath'], $violation['message']], $response->toArray(false)['violations']));
    }

    public function test_order_number_is_sequential_with_configured_prefix(): void
    {
        $client = static::createClient();

        $first = self::placeOrder($client);
        $second = self::placeOrder($client, ['other-pdf' => 999], self::OTHER_CUSTOMER);
        $third = self::checkout($client, self::OTHER_CUSTOMER)->toArray();

        self::assertSame(['TEST-000001', 'TEST-000002', 'TEST-000003'], [$first['number'], $second['number'], $third['number']]);
    }

    public function test_the_first_order_number_is_not_lost_to_a_checkout_that_creates_the_sequence_at_the_same_time(): void
    {
        $client = static::createClient();
        OrderSequenceRace::arm();

        $order = self::placeOrder($client);

        self::assertTrue(OrderSequenceRace::happened());
        self::assertSame('TEST-000002', $order['number']);
        $sequence = self::entityManager()->find(OrderSequence::class, OrderSequence::ORDERS);
        self::assertInstanceOf(OrderSequence::class, $sequence);
        self::assertSame(2, $sequence->getLast());
    }

    public function test_checkout_of_a_free_order_marks_it_paid_without_a_payment(): void
    {
        $client = static::createClient();
        $variant = self::createVariant($client, 'bee-pdf', 1299);
        self::postAsAdmin($client, '/coupons', ['code' => 'FREE', 'type' => 'percentage', 'value' => 100]);
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, $variant, 1, self::CUSTOMER);
        $client->request('POST', $basket['@id'] . '/coupon', self::CUSTOMER + ['json' => ['code' => 'FREE']]);

        $order = self::checkout($client)->toArray();

        self::assertSame(['paid', 0, []], [$order['state'], $order['total'], $order['payments']]);
        self::assertSame([[OrderPaidEvent::class, $order['number'], null]], array_map(static fn (array $event): array => array_values($event), EventRecorder::of(OrderPaidEvent::class)));
        self::assertSame([], $client->request('GET', $basket['@id'], self::CUSTOMER)->toArray()['lines']);
    }
}
