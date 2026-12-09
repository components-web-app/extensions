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
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Report\PaymentReport;
use Silverback\EcommerceBundle\Report\PaymentReportRow;
use Silverback\EcommerceBundle\Report\SalesReport;
use Silverback\EcommerceBundle\Tests\Functional\Download\DownloadTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;

class PaymentReportTest extends FunctionalTestCase
{
    use DownloadTrait;

    public function test_sales_are_totalled_by_the_payment_method_that_paid_them(): void
    {
        $client = static::createClient();
        $bcw = self::createDownloadableVariant($client, 'bcw-pdf', 1299, null);
        $abc = self::createDownloadableVariant($client, 'abc-pdf', 2499, null);
        self::paidAt(self::paidOrder($client, [$bcw]), '2026-07-15 09:00:00');
        self::paidAt(self::paidOrder($client, [$bcw, $abc]), '2026-07-15 10:00:00');
        self::paidAt(self::paidByPayPal($client, [$abc]), '2026-07-15 11:00:00');
        self::paidAt(self::paidOrder($client, [$abc]), '2026-07-16 09:00:00');

        self::assertSame([
            ['sale', 'card', 'EUR', 1299 + 1299 + 2499],
            ['sale', 'paypal', 'EUR', 2499],
        ], self::rows('2026-07-15'));
    }

    public function test_each_part_refund_counts_on_its_own_day_under_the_method_that_paid_the_order(): void
    {
        $client = static::createClient();
        $order = self::paidByPayPal($client, [self::createDownloadableVariant($client, 'bcw-pdf', 1299, null), self::createDownloadableVariant($client, 'abc-pdf', 2499, null)]);
        self::paidAt($order, '2026-07-10 09:00:00');
        self::refundPart($client, $order, [['position' => 0, 'amount' => 500]], 500);
        self::refundedAt($order, '2026-07-15 10:00:00', 1);
        self::refundPart($client, $order, [['position' => 1, 'amount' => 2499]], 2499);
        self::refundedAt($order, '2026-07-16 10:00:00', 2);

        self::assertSame([['refund', 'paypal', 'EUR', 500]], self::rows('2026-07-15'));
        self::assertSame([['refund', 'paypal', 'EUR', 2499]], self::rows('2026-07-16'));
        self::assertSame([['sale', 'paypal', 'EUR', 3798]], self::rows('2026-07-10'));
    }

    public function test_a_fully_refunded_order_still_counts_as_a_sale_on_the_day_it_was_paid(): void
    {
        $client = static::createClient();
        $order = self::paidByPayPal($client, [self::createDownloadableVariant($client, 'bcw-pdf', 1299, null)]);
        self::refund($client, $order);
        self::paidAt($order, '2026-07-10 09:00:00');
        self::refundedAt($order, '2026-07-15 10:00:00');

        self::assertSame('refunded', self::readOrder($client, $order['@id'])['state']);
        self::assertSame([['sale', 'paypal', 'EUR', 1299]], self::rows('2026-07-10'));
        self::assertSame([['refund', 'paypal', 'EUR', 1299]], self::rows('2026-07-15'));
    }

    public function test_free_and_unpaid_orders_and_failed_attempts_add_nothing(): void
    {
        $client = static::createClient();
        $bcw = self::createDownloadableVariant($client, 'bcw-pdf', 1299, null);
        self::postAsAdmin($client, '/coupons', ['code' => 'FREE', 'type' => 'percentage', 'value' => 100]);
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, $bcw, 1, self::CUSTOMER);
        $client->request('POST', $basket['@id'] . '/coupon', self::CUSTOMER + ['json' => ['code' => 'FREE']]);
        $free = self::checkout($client)->toArray();
        self::assertSame(['paid', 0], [$free['state'], $free['total']]);
        self::paidAt($free, '2026-07-15 09:00:00');
        self::unpaidOrder($client, [$bcw]);
        $order = self::unpaidOrder($client, [$bcw]);
        FakeProvider::answerWith('declined');
        self::pay($client, $order);
        self::returnFromPayPal($client, $order, 'declined');
        FakeProvider::answerWith('paid');
        self::pay($client, $order);
        self::assertResponseIsSuccessful();
        self::assertSame(['paid', 3], [self::readOrder($client, $order['@id'])['state'], \count(self::readOrder($client, $order['@id'])['payments'])]);
        self::paidAt($order, '2026-07-15 10:00:00');

        self::assertSame([['sale', 'card', 'EUR', $order['total']]], self::rows('2026-07-15'));
    }

    public function test_the_totals_match_the_sales_reports_net_for_the_same_period(): void
    {
        $client = static::createClient();
        $bcw = self::createDownloadableVariant($client, 'bcw-pdf', 1299, null);
        $abc = self::createDownloadableVariant($client, 'abc-pdf', 2499, null);
        $bundle = self::createBundleVariant($client, 'bundle-pdf', 3000, [$bcw, $abc]);
        self::postAsAdmin($client, '/coupons', ['code' => 'TENOFF', 'type' => 'percentage', 'value' => 10]);
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, $bundle, 1, self::CUSTOMER);
        self::addLine($client, $basket, $abc, 1, self::CUSTOMER);
        $client->request('POST', $basket['@id'] . '/coupon', self::CUSTOMER + ['json' => ['code' => 'TENOFF']]);
        $discounted = self::checkout($client)->toArray();
        FakeProvider::answerWith('paid');
        self::pay($client, $discounted);
        self::paidAt($discounted, '2026-07-15 00:10:00');
        self::refundPart($client, $discounted, [['position' => 0, 'amount' => 700]], 700);
        self::refundedAt($discounted, '2026-07-15 22:30:00', 1);
        self::paidAt(self::paidByPayPal($client, [$bundle]), '2026-07-15 22:59:00');
        self::paidAt(self::paidOrder($client, [$bcw]), '2026-07-14 23:30:00');
        self::paidAt(self::paidOrder($client, [$abc]), '2026-07-15 23:30:00');
        self::paidAt(self::paidOrder($client, [$abc]), '2026-07-14 22:30:00');

        $day = new \DateTimeImmutable('2026-07-15', new \DateTimeZone('Europe/London'));
        $sales = static::getContainer()->get('test.sales_report');
        \assert($sales instanceof SalesReport);
        $net = array_sum(array_map(static fn ($row): int => $row->net, $sales->rows($day, $day->modify('+1 day'))));
        $rows = self::rows('2026-07-15');

        self::assertSame([['refund', 'card', 'EUR', 700], ['sale', 'card', 'EUR', $discounted['total'] + 1299], ['sale', 'paypal', 'EUR', 3000]], self::sorted($rows));
        self::assertSame($net, array_sum(array_map(static fn (array $row): int => 'refund' === $row[0] ? -$row[3] : $row[3], $rows)));
    }

    /**
     * @return list<array{string, string, string, int}> kind, method, currency and amount of each row
     */
    private static function rows(string $day): array
    {
        $from = new \DateTimeImmutable($day, new \DateTimeZone('Europe/London'));
        $report = static::getContainer()->get('test.payment_report');
        \assert($report instanceof PaymentReport);

        return array_map(static fn (PaymentReportRow $row): array => [$row->kind, $row->method, $row->currency, $row->amount], $report->rows($from, $from->modify('+1 day')));
    }

    /**
     * @param list<array{string, string, string, int}> $rows
     *
     * @return list<array{string, string, string, int}>
     */
    private static function sorted(array $rows): array
    {
        usort($rows, static fn (array $a, array $b): int => [$a[1], $a[0]] <=> [$b[1], $b[0]]);

        return $rows;
    }

    /**
     * @param list<array<string, mixed>> $variants
     *
     * @return array<string, mixed>
     */
    private static function paidByPayPal(Client $client, array $variants): array
    {
        $order = self::unpaidOrder($client, $variants);
        self::returnFromPayPal($client, $order, 'paid');
        $read = self::readOrder($client, $order['@id']);
        self::assertSame('paid', $read['state']);

        return $read;
    }

    /**
     * @param array<string, mixed> $order
     */
    private static function returnFromPayPal(Client $client, array $order, string $status): void
    {
        $response = self::pay($client, $order, extra: ['method' => self::SEEDED_PAYPAL, 'payload' => ['outcome' => 'redirect']]);
        self::assertResponseStatusCodeSame(201);
        $transaction = 'fake-tx-' . $response->toArray()['paymentId'];
        FakeProvider::settle($transaction, $status);
        $client->request('GET', '/payments/' . $response->toArray()['paymentId'] . '/return?token=' . FakeProvider::$tokens[$transaction]);
        self::assertResponseStatusCodeSame(302);
    }

    /**
     * @param array<string, mixed>                    $order
     * @param list<array{position: int, amount: int}> $lines
     */
    private static function refundPart(Client $client, array $order, array $lines, int $amount): void
    {
        $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => ['lines' => $lines]]);
        self::assertResponseIsSuccessful();
    }

    /**
     * @param array<string, mixed> $order
     */
    private static function paidAt(array $order, string $when): void
    {
        self::backdate(Order::class, basename($order['@id']), 'paidAt', $when);
    }
}
