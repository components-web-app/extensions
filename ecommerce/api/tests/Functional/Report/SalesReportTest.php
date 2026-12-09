<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Report;

use ApiPlatform\Test\Client;
use PHPUnit\Framework\Attributes\DataProvider;
use Silverback\EcommerceBundle\Entity\BillingAddress;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Import\OrderImporter;
use Silverback\EcommerceBundle\Import\OrderLineSnapshot;
use Silverback\EcommerceBundle\Import\OrderSnapshot;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceBundle\Tests\Functional\Download\DownloadTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\User;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;

class SalesReportTest extends FunctionalTestCase
{
    use DownloadTrait;

    private const string REPORT = '/reports/sales';

    /**
     * @return iterable<string, array{array<string, mixed>, int}>
     */
    public static function nonAdmins(): iterable
    {
        yield 'an anonymous visitor' => [[], 401];
        yield 'a customer' => [self::CUSTOMER, 403];
    }

    #[DataProvider('nonAdmins')]
    public function test_only_admins_can_read_the_report(array $auth, int $status): void
    {
        $client = static::createClient();

        $client->request('GET', self::REPORT . '?month=2026-07', $auth);
        self::assertResponseStatusCodeSame($status);
        $client->request('GET', self::REPORT . '?month=2026-07', $auth + ['headers' => ['Accept' => 'text/csv']]);
        self::assertResponseStatusCodeSame($status);
    }

    public function test_a_single_book_sold_with_a_coupon(): void
    {
        $client = static::createClient();
        $bee = self::createDownloadableVariant($client, 'bee-pdf', 1299, null, 'PDF', 'The Beekeeping Handbook');
        self::postAsAdmin($client, '/coupons', ['code' => 'TENOFF', 'type' => 'percentage', 'value' => 10]);
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, $bee, 1, self::CUSTOMER);
        $client->request('POST', $basket['@id'] . '/coupon', self::CUSTOMER + ['json' => ['code' => 'TENOFF']]);
        $order = self::checkout($client)->toArray();
        FakeProvider::answerWith('paid');
        self::pay($client, $order);
        self::paidAt($order, '2026-03-15 12:00:00');

        self::assertSame([self::row('bee-pdf', 'The Beekeeping Handbook', units: 1, gross: 1299, discount: 130, net: 1169)], self::report($client, '?month=2026-03'));
    }

    public function test_a_bundle_counts_against_each_of_its_books(): void
    {
        $client = static::createClient();
        $components = [
            self::createDownloadableVariant($client, 'bee-pdf', 1299, null),
            self::createDownloadableVariant($client, 'abc-pdf', 2499, null),
            self::createDownloadableVariant($client, 'tide-pdf', 799, null),
            self::createDownloadableVariant($client, 'cbc-pdf', 499, null),
        ];
        $bundle = self::createBundleVariant($client, 'bundle-pdf', 4699, $components);
        $order = self::paidOrder($client, [$bundle, $components[0]]);
        self::paidAt($order, '2026-03-15 12:00:00');

        $rows = self::report($client, '?month=2026-03');

        self::assertSame([
            self::row('abc-pdf', 'abc-pdf', units: 1, gross: 2499, discount: 195, net: 2304, bundle: 'bundle-pdf'),
            self::row('bee-pdf', 'bee-pdf', units: 1, gross: 1299, discount: 0, net: 1299),
            self::row('bee-pdf', 'bee-pdf', units: 1, gross: 1299, discount: 101, net: 1198, bundle: 'bundle-pdf'),
            self::row('cbc-pdf', 'cbc-pdf', units: 1, gross: 499, discount: 39, net: 460, bundle: 'bundle-pdf'),
            self::row('tide-pdf', 'tide-pdf', units: 1, gross: 799, discount: 62, net: 737, bundle: 'bundle-pdf'),
        ], $rows);
        self::assertSame(4699 + 1299, array_sum(array_column($rows, 'net')));
    }

    public function test_a_month_is_read_in_the_configured_timezone(): void
    {
        $client = static::createClient();
        $order = self::paidOrder($client, [self::createDownloadableVariant($client, 'bee-pdf', 1299, null)]);
        self::paidAt($order, '2026-06-30 23:30:00');

        self::assertSame(['bee-pdf'], array_column(self::report($client, '?month=2026-07'), 'sku'));
        self::assertSame([], self::report($client, '?month=2026-06'));
        self::assertSame(['bee-pdf'], array_column(self::report($client, '?from=2026-07-01&to=2026-07-01'), 'sku'));
        self::assertSame([], self::report($client, '?from=2026-06-01&to=2026-06-30'));
    }

    public function test_only_paid_orders_count(): void
    {
        $client = static::createClient();
        self::importOrder('TEST-000001', OrderState::Paid, 'paid-pdf');
        self::importOrder('TEST-000002', OrderState::AwaitingPayment, 'unpaid-pdf');
        self::importOrder('TEST-000003', OrderState::Cancelled, 'cancelled-pdf');

        self::assertSame(['paid-pdf'], array_column(self::report($client, '?month=2026-03'), 'sku'));
    }

    public function test_a_refund_counts_against_the_month_it_was_refunded(): void
    {
        $client = static::createClient();
        $order = self::paidOrder($client, [self::createDownloadableVariant($client, 'bee-pdf', 1299, null)]);
        self::refund($client, $order);
        self::paidAt($order, '2026-05-20 12:00:00');
        self::refundedAt($order, '2026-06-03 12:00:00');

        self::assertSame([self::row('bee-pdf', 'bee-pdf', units: 1, gross: 1299, discount: 0, net: 1299)], self::report($client, '?month=2026-05'));
        self::assertSame([self::row('bee-pdf', 'bee-pdf', units: -1, gross: -1299, discount: 0, net: -1299, kind: 'refund')], self::report($client, '?month=2026-06'));
        self::assertSame(0, array_sum(array_column(self::report($client, '?from=2026-05-01&to=2026-06-30'), 'net')));
    }

    public function test_the_csv_has_the_same_rows(): void
    {
        $client = static::createClient();
        $components = [self::createDownloadableVariant($client, 'bee-pdf', 1299, null), self::createDownloadableVariant($client, 'abc-pdf', 2499, null)];
        $order = self::paidOrder($client, [self::createBundleVariant($client, 'bundle-pdf', 3000, $components), $components[0]]);
        self::paidAt($order, '2026-03-15 12:00:00');
        $rows = self::report($client, '?month=2026-03');

        $response = $client->request('GET', self::REPORT . '?month=2026-03', self::ADMIN + ['headers' => ['Accept' => 'text/csv']]);

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('text/csv', (string) $response->getHeaders()['content-type'][0]);
        $lines = array_map(static fn (string $line): array => str_getcsv($line, escape: ''), explode("\n", trim($response->getContent())));
        $header = array_shift($lines);
        self::assertSame(array_keys($rows[0]), $header);
        self::assertSame(
            array_map(static fn (array $row): array => array_map(static fn (mixed $value): string => (string) $value, array_values($row)), $rows),
            $lines,
        );
    }

    public function test_a_period_is_required_and_must_be_valid(): void
    {
        $client = static::createClient();

        foreach (['', '?month=2026-13', '?month=July', '?from=2026-07-01', '?from=2026-07-02&to=2026-07-01', '?from=2026-07-01&to=2026-07-31&month=2026-07'] as $query) {
            $client->request('GET', self::REPORT . $query, self::ADMIN);
            self::assertResponseStatusCodeSame(422, $query);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function row(string $sku, string $title, int $units, int $gross, int $discount, int $net, ?string $bundle = null, string $kind = 'sale'): array
    {
        return [
            'kind' => $kind,
            'sku' => $sku,
            'title' => $title,
            'format' => 'PDF',
            'bundleSku' => $bundle,
            'bundleTitle' => null === $bundle ? null : 'The Ultimate Bundle',
            'currency' => 'EUR',
            'units' => $units,
            'gross' => $gross,
            'discount' => $discount,
            'net' => $net,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function report(Client $client, string $query): array
    {
        $response = $client->request('GET', self::REPORT . $query, self::ADMIN);
        self::assertResponseIsSuccessful();

        return array_map(static fn (array $row): array => array_diff_key($row, ['@id' => true, '@type' => true]), $response->toArray()['member']);
    }

    /**
     * @param array<string, mixed> $order
     */
    private static function paidAt(array $order, string $when): void
    {
        self::backdate(Order::class, basename($order['@id']), 'paidAt', $when);
    }

    private static function importOrder(string $number, OrderState $state, string $sku): void
    {
        $address = new BillingAddress();
        $address->firstName = 'Ada';
        $address->lastName = 'Lovelace';
        $address->address1 = '12 St James\'s Square';
        $address->city = 'London';
        $address->postalCode = 'SW1Y 4LB';
        $address->country = 'GB';
        $customer = self::entityManager()->getRepository(User::class)->findOneBy(['username' => 'customer']);
        \assert($customer instanceof User);
        $at = new \DateTimeImmutable('2026-03-15 12:00:00');
        $importer = static::getContainer()->get('test.order_importer');
        \assert($importer instanceof OrderImporter);
        $order = $importer->import(new OrderSnapshot(
            number: $number,
            customer: $customer,
            currency: 'EUR',
            billingAddress: $address,
            createdAt: $at,
            paidAt: $at,
            lines: [new OrderLineSnapshot($sku, $sku, 'PDF', 1000)],
        ));
        if (OrderState::Paid !== $state) {
            $order->setState($state);
        }
        self::entityManager()->flush();
        self::entityManager()->clear();
    }
}
