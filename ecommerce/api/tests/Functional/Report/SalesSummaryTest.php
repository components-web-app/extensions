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
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Tests\Functional\Download\DownloadTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;

class SalesSummaryTest extends FunctionalTestCase
{
    use DownloadTrait;

    private const string SUMMARY = '/reports/sales/summary';

    /**
     * @return iterable<string, array{array<string, mixed>, int}>
     */
    public static function nonAdmins(): iterable
    {
        yield 'an anonymous visitor' => [[], 401];
        yield 'a customer' => [self::CUSTOMER, 403];
    }

    #[DataProvider('nonAdmins')]
    public function test_only_admins_can_read_the_summary(array $auth, int $status): void
    {
        $client = static::createClient();

        $client->request('GET', self::SUMMARY . '?month=2026-07', $auth);
        self::assertResponseStatusCodeSame($status);
    }

    public function test_the_totals_count_sales_when_paid_and_refunds_when_refunded(): void
    {
        $client = static::createClient();
        $bee = self::createDownloadableVariant($client, 'bee-pdf', 1299, null);
        $abc = self::createDownloadableVariant($client, 'abc-pdf', 2499, null);
        $tide = self::createDownloadableVariant($client, 'tide-pdf', 799, null);
        self::paidAt(self::paidOrder($client, [$bee]), '2026-03-10 12:00:00');
        self::paidAt(self::paidOrder($client, [$abc, $bee]), '2026-03-12 12:00:00');
        $refunded = self::paidOrder($client, [$tide]);
        self::refund($client, $refunded);
        self::paidAt($refunded, '2026-03-14 12:00:00');
        self::refundedAt($refunded, '2026-03-20 12:00:00');

        $march = self::summary($client, '?month=2026-03');

        self::assertSame(['from' => '2026-03-01', 'to' => '2026-03-31', 'interval' => 'day', 'currency' => 'EUR'], array_intersect_key($march, array_flip(['from', 'to', 'interval', 'currency'])));
        self::assertSame(self::totals(netRevenue: 1299 + 3798, orders: 3, units: 3, refunds: 799, refundCount: 1, averageOrderValue: 1965), $march['totals']);
        self::assertNull($march['previous']);

        self::refundedAt($refunded, '2026-04-03 12:00:00');

        self::assertSame(self::totals(netRevenue: 1299 + 3798 + 799, orders: 3, units: 4, refunds: 0, refundCount: 0, averageOrderValue: 1965), self::summary($client, '?month=2026-03')['totals']);
        self::assertSame(self::totals(netRevenue: -799, orders: 0, units: -1, refunds: 799, refundCount: 1, averageOrderValue: null), self::summary($client, '?month=2026-04')['totals']);
    }

    public function test_compare_previous_gives_the_previous_months_totals(): void
    {
        $client = static::createClient();
        $bee = self::createDownloadableVariant($client, 'bee-pdf', 1299, null);
        self::paidAt(self::paidOrder($client, [$bee]), '2026-02-27 12:00:00');
        self::paidAt(self::paidOrder($client, [$bee, self::createDownloadableVariant($client, 'abc-pdf', 2499, null)]), '2026-03-02 12:00:00');

        $summary = self::summary($client, '?month=2026-03&compare=previous');

        self::assertSame(self::totals(netRevenue: 3798, orders: 1, units: 2, refunds: 0, refundCount: 0, averageOrderValue: 3798), $summary['totals']);
        self::assertSame([
            'from' => '2026-02-01',
            'to' => '2026-02-28',
            'totals' => self::totals(netRevenue: 1299, orders: 1, units: 1, refunds: 0, refundCount: 0, averageOrderValue: 1299),
        ], array_diff_key($summary['previous'], ['series' => true]));
    }

    public function test_compare_previous_gives_the_previous_periods_series_too(): void
    {
        $client = static::createClient();
        $bee = self::createDownloadableVariant($client, 'bee-pdf', 1299, null);
        self::paidAt(self::paidOrder($client, [$bee]), '2026-02-27 12:00:00');
        $refunded = self::paidOrder($client, [$bee]);
        self::refund($client, $refunded);
        self::paidAt($refunded, '2026-01-10 12:00:00');
        self::refundedAt($refunded, '2026-02-03 12:00:00');

        $daily = self::summary($client, '?month=2026-03&compare=previous')['previous']['series'];
        self::assertCount(28, $daily);
        self::assertSame(['period' => '2026-02-01', 'netRevenue' => 0, 'refunds' => 0], $daily[0]);
        self::assertSame(['period' => '2026-02-03', 'netRevenue' => -1299, 'refunds' => 1299], $daily[2]);
        self::assertSame(['period' => '2026-02-27', 'netRevenue' => 1299, 'refunds' => 0], $daily[26]);

        $monthly = self::summary($client, '?from=2027-01-01&to=2027-12-31&compare=previous')['previous']['series'];
        self::assertSame(['2026-01', '2026-02'], \array_slice(array_column($monthly, 'period'), 0, 2));
        self::assertCount(12, $monthly);
    }

    public function test_a_custom_range_compares_to_the_same_days_or_whole_months_before_it(): void
    {
        $client = static::createClient();

        $summary = self::summary($client, '?from=2026-03-10&to=2026-03-16&compare=previous');

        self::assertSame(['2026-03-03', '2026-03-09'], [$summary['previous']['from'], $summary['previous']['to']]);
        $quarter = self::summary($client, '?from=2026-04-01&to=2026-06-30&compare=previous')['previous'];
        self::assertSame(['2026-01-01', '2026-03-31'], [$quarter['from'], $quarter['to']]);
    }

    public function test_a_month_has_a_point_per_day_in_the_configured_timezone(): void
    {
        $client = static::createClient();
        $bee = self::createDownloadableVariant($client, 'bee-pdf', 1299, null);
        self::paidAt(self::paidOrder($client, [$bee]), '2026-06-30 23:30:00');
        $refunded = self::paidOrder($client, [$bee]);
        self::refund($client, $refunded);
        self::paidAt($refunded, '2026-06-10 12:00:00');
        self::refundedAt($refunded, '2026-07-15 08:00:00');

        $series = self::summary($client, '?month=2026-07')['series'];

        self::assertCount(31, $series);
        self::assertSame(['period' => '2026-07-01', 'netRevenue' => 1299, 'refunds' => 0], $series[0]);
        self::assertSame(['period' => '2026-07-02', 'netRevenue' => 0, 'refunds' => 0], $series[1]);
        self::assertSame(['period' => '2026-07-15', 'netRevenue' => -1299, 'refunds' => 1299], $series[14]);
        self::assertSame('2026-07-31', $series[30]['period']);
        self::assertSame([], array_values(array_filter(self::summary($client, '?month=2026-06')['series'], static fn (array $point): bool => '2026-06-30' === $point['period'] && 0 !== $point['netRevenue'])));
    }

    public function test_a_year_has_a_point_per_month(): void
    {
        $client = static::createClient();
        self::paidAt(self::paidOrder($client, [self::createDownloadableVariant($client, 'bee-pdf', 1299, null)]), '2026-03-15 12:00:00');

        $summary = self::summary($client, '?from=2026-01-01&to=2026-12-31');

        self::assertSame('month', $summary['interval']);
        self::assertSame(['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'], array_column($summary['series'], 'period'));
        self::assertSame(1299, $summary['series'][2]['netRevenue']);
        self::assertSame('day', self::summary($client, '?from=2026-01-01&to=2026-04-02')['interval']);
        self::assertSame('month', self::summary($client, '?from=2026-01-01&to=2026-04-03')['interval']);
    }

    public function test_a_period_is_required_and_must_be_valid(): void
    {
        $client = static::createClient();

        foreach (['', '?month=2026-13', '?from=2026-07-01', '?from=2026-07-02&to=2026-07-01', '?from=2026-07-01&to=2026-07-31&month=2026-07', '?month=2026-07&compare=last-year'] as $query) {
            $client->request('GET', self::SUMMARY . $query, self::ADMIN);
            self::assertResponseStatusCodeSame(422, $query);
        }
    }

    /**
     * @return array<string, ?int>
     */
    private static function totals(int $netRevenue, int $orders, int $units, int $refunds, int $refundCount, ?int $averageOrderValue, int $postage = 0): array
    {
        return ['netRevenue' => $netRevenue, 'orders' => $orders, 'units' => $units, 'refunds' => $refunds, 'refundCount' => $refundCount, 'averageOrderValue' => $averageOrderValue, 'postage' => $postage];
    }

    /**
     * @return array<string, mixed>
     */
    private static function summary(Client $client, string $query): array
    {
        $response = $client->request('GET', self::SUMMARY . $query, self::ADMIN);
        self::assertResponseIsSuccessful();

        return $response->toArray();
    }

    /**
     * @param array<string, mixed> $order
     */
    private static function paidAt(array $order, string $when): void
    {
        self::backdate(Order::class, basename($order['@id']), 'paidAt', $when);
    }
}
