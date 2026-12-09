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
use Silverback\EcommerceBundle\ApiResource\SalesReportRow;
use Silverback\EcommerceBundle\Entity\BillingAddress;
use Silverback\EcommerceBundle\Entity\ProductVariant;
use Silverback\EcommerceBundle\Event\OrderRefundedEvent;
use Silverback\EcommerceBundle\Event\PaymentRefundedEvent;
use Silverback\EcommerceBundle\Import\OrderImporter;
use Silverback\EcommerceBundle\Import\OrderLineSnapshot;
use Silverback\EcommerceBundle\Import\OrderSnapshot;
use Silverback\EcommerceBundle\Import\PaymentSnapshot;
use Silverback\EcommerceBundle\Report\PaymentReport;
use Silverback\EcommerceBundle\Report\PaymentReportRow;
use Silverback\EcommerceBundle\Report\SalesReport;
use Silverback\EcommerceBundle\Tests\Functional\Download\DownloadTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\Payment\PaymentMethodTrait;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\EventListener\EventRecorder;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;
use Symfony\Component\Mime\Email;

class RecordOnlyRefundTest extends FunctionalTestCase
{
    use DownloadTrait;
    use PaymentMethodTrait;

    public function test_an_imported_order_is_refunded_by_recording_it_without_calling_the_provider(): void
    {
        $client = static::createClient();
        $order = self::importedOrder($client);

        $response = $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => ['recordOnly' => true, 'reason' => 'Refunded in PayPal', 'refundedTotal' => 0]]);

        self::assertResponseIsSuccessful();
        self::assertSame([], FakeProvider::$calls);
        self::assertSame(['refunded', 1299], [$response->toArray()['state'], $response->toArray()['refundedTotal']]);
        $read = self::readOrder($client, $order['@id'], self::ADMIN);
        self::assertSame(['refunded'], array_column($read['payments'], 'status'));
        self::assertSame([[1, 1299, 'Refunded in PayPal', true, 'admin']], array_map(static fn (array $refund): array => [$refund['number'], $refund['amount'], $refund['reason'], $refund['recordedOnly'], $refund['recordedBy']], $read['refunds']));
        self::assertNull($read['refunds'][0]['transactionId'] ?? null);
        self::assertSame([[OrderRefundedEvent::class, 'SYL-000777', 'refunded']], array_map(static fn (array $event): array => array_values($event), EventRecorder::of(OrderRefundedEvent::class)));
        self::assertCount(1, EventRecorder::of(PaymentRefundedEvent::class));
    }

    public function test_an_imported_order_still_cannot_be_refunded_through_a_provider(): void
    {
        $client = static::createClient();
        $order = self::importedOrder($client);

        $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => ['reason' => 'Bought twice']]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame([], FakeProvider::$calls);
    }

    public function test_a_payment_whose_gateway_cannot_refund_is_recorded_only(): void
    {
        $client = static::createClient();
        self::createOfflineMethod($client);
        $order = self::unpaidOrder($client, [self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf')]);
        self::pay($client, $order, extra: ['method' => 'bank', 'payload' => []]);
        $client->request('POST', $order['@id'] . '/mark-paid', self::ADMIN + ['json' => []]);
        self::assertResponseIsSuccessful();
        self::assertFalse(self::readOrder($client, $order['@id'], self::ADMIN)['refundableThroughProvider']);

        $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => ['recordOnly' => true, 'reason' => 'Paid twice', 'refundedTotal' => 0]]);

        self::assertResponseIsSuccessful();
        self::assertSame([], array_values(array_filter(FakeProvider::callNames(), static fn (string $call): bool => 'refund' === $call)));
        self::assertSame('refunded', self::readOrder($client, $order['@id'])['state']);
    }

    public function test_the_order_tells_an_admin_whether_its_provider_can_refund_it(): void
    {
        $client = static::createClient();
        $card = self::paidOrder($client, [self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf')]);
        $imported = self::importedOrder($client);

        self::assertTrue(self::readOrder($client, $card['@id'], self::ADMIN)['refundableThroughProvider']);
        self::assertFalse(self::readOrder($client, $imported['@id'], self::ADMIN)['refundableThroughProvider']);
        self::assertArrayNotHasKey('refundableThroughProvider', self::readOrder($client, $card['@id']));
    }

    public function test_only_an_admin_records_a_refund(): void
    {
        $client = static::createClient();
        $order = self::importedOrder($client);

        $client->request('POST', $order['@id'] . '/refund', self::CUSTOMER + ['json' => ['recordOnly' => true, 'reason' => 'Mine', 'refundedTotal' => 0]]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, self::readOrder($client, $order['@id'], self::ADMIN)['refundedTotal']);
    }

    public function test_a_recorded_refund_needs_a_reason_and_the_total_the_admin_saw_and_no_more_than_is_left(): void
    {
        $client = static::createClient();
        $order = self::importedOrder($client);

        foreach ([
            ['recordOnly' => true, 'refundedTotal' => 0],
            ['recordOnly' => true, 'reason' => '  ', 'refundedTotal' => 0],
            ['recordOnly' => true, 'reason' => 'Refunded in PayPal'],
            ['recordOnly' => true, 'reason' => 'Refunded in PayPal', 'refundedTotal' => 0, 'lines' => [['position' => 0, 'amount' => 1300]]],
        ] as $body) {
            $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => $body]);
            self::assertResponseStatusCodeSame(422);
        }
        $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => ['recordOnly' => true, 'reason' => 'Refunded in PayPal', 'refundedTotal' => 0, 'lines' => [['position' => 0, 'amount' => 1000]]]]);
        self::assertResponseIsSuccessful();
        $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => ['recordOnly' => true, 'reason' => 'Again', 'refundedTotal' => 1000, 'lines' => [['position' => 0, 'amount' => 300]]]]);
        self::assertResponseStatusCodeSame(422);

        self::assertSame(1000, self::readOrder($client, $order['@id'], self::ADMIN)['refundedTotal']);
    }

    public function test_a_refund_the_provider_refuses_or_cannot_be_reached_for_says_why_and_can_then_be_recorded(): void
    {
        $client = static::createClient();
        $order = self::twoBooks($client);

        foreach (['refuseRefunds' => 'The fake provider refused the refund.', 'unreachable' => 'could not be reached'] as $answer => $reason) {
            FakeProvider::reset();
            FakeProvider::${$answer} = true;
            $response = $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => ['lines' => [['position' => 0, 'amount' => 500]], 'refundedTotal' => 0]]);
            self::assertResponseStatusCodeSame(424);
            self::assertStringContainsString($reason, $response->toArray(false)['detail']);
        }
        self::assertSame(0, self::readOrder($client, $order['@id'], self::ADMIN)['refundedTotal']);
        $calls = \count(FakeProvider::$calls);

        $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => ['lines' => [['position' => 0, 'amount' => 500]], 'refundedTotal' => 0, 'recordOnly' => true, 'reason' => 'Refunded in the provider\'s dashboard']]);

        self::assertResponseIsSuccessful();
        self::assertCount($calls, FakeProvider::$calls);
        $read = self::readOrder($client, $order['@id'], self::ADMIN);
        self::assertSame(['paid', 500], [$read['state'], $read['refundedTotal']]);
        self::assertSame([true], array_column($read['refunds'], 'recordedOnly'));
    }

    public function test_a_refund_the_provider_made_is_never_recorded_again(): void
    {
        $client = static::createClient();
        $order = self::twoBooks($client);
        $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => ['lines' => [['position' => 0, 'amount' => 500]], 'refundedTotal' => 0]]);
        self::assertResponseIsSuccessful();

        $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => ['lines' => [['position' => 0, 'amount' => 500]], 'refundedTotal' => 0, 'recordOnly' => true, 'reason' => 'Refunded in the provider\'s dashboard']]);

        self::assertResponseStatusCodeSame(409);
        $read = self::readOrder($client, $order['@id'], self::ADMIN);
        self::assertSame(500, $read['refundedTotal']);
        self::assertSame([[false, null]], array_map(static fn (array $refund): array => [$refund['recordedOnly'], $refund['recordedBy'] ?? null], $read['refunds']));

        $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => ['refundedTotal' => 500]]);
        self::assertResponseIsSuccessful();
        $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => ['refundedTotal' => 2298, 'recordOnly' => true, 'reason' => 'Again']]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(2298, self::readOrder($client, $order['@id'], self::ADMIN)['refundedTotal']);
    }

    public function test_a_recorded_refund_counts_in_the_reports_stops_the_downloads_and_emails_the_customer(): void
    {
        $client = static::createClient();
        $order = self::twoBooks($client);
        FakeProvider::$refuseRefunds = true;

        $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => ['refundedTotal' => 0, 'recordOnly' => true, 'reason' => 'Bought twice']]);

        self::assertResponseIsSuccessful();
        $email = self::lastEmails()[0];
        self::assertInstanceOf(Email::class, $email);
        self::assertStringContainsString('€22.98', (string) $email->getTextBody());
        self::assertStringContainsString('Bought twice', (string) $email->getTextBody());
        self::assertSame([], self::activeDownloads($client, $order));
        self::assertSame(['refunded', ['refunded']], [self::readOrder($client, $order['@id'])['state'], array_column(self::readOrder($client, $order['@id'])['payments'], 'status')]);

        self::assertSame([['refund', 'card', 'EUR', 2298]], array_values(array_filter(self::paymentRows(), static fn (array $row): bool => 'refund' === $row[0])));
        $refunds = array_values(array_filter(self::salesRows(), static fn (SalesReportRow $row): bool => 'refund' === $row->kind));
        self::assertSame([['abc-pdf', -1, -999], ['bee-pdf', -1, -1299]], array_map(static fn (SalesReportRow $row): array => [$row->sku, $row->units, $row->net], $refunds));
    }

    /**
     * @return array<string, mixed>
     */
    private static function importedOrder(Client $client): array
    {
        if (null === self::entityManager()->getRepository(ProductVariant::class)->findOneBy(['sku' => 'bee-pdf'])) {
            self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        }
        $variant = self::entityManager()->getRepository(ProductVariant::class)->findOneBy(['sku' => 'bee-pdf']);
        \assert($variant instanceof ProductVariant);
        $address = new BillingAddress();
        $address->firstName = 'Ada';
        $address->lastName = 'Lovelace';
        $address->address1 = '12 St James\'s Square';
        $address->city = 'London';
        $address->postalCode = 'SW1Y 4LB';
        $address->country = 'GB';
        $importer = static::getContainer()->get('test.order_importer');
        \assert($importer instanceof OrderImporter);
        $order = $importer->import(new OrderSnapshot(
            number: 'SYL-000777',
            customer: self::customerOf('customer'),
            currency: 'EUR',
            billingAddress: $address,
            createdAt: new \DateTimeImmutable('2021-03-04 09:55:00'),
            paidAt: new \DateTimeImmutable('2021-03-04 10:05:00'),
            lines: [new OrderLineSnapshot('bee-pdf', 'The Beekeeping Handbook', 'PDF', 1299, 1, 0, $variant)],
            payment: new PaymentSnapshot('sylius', new \DateTimeImmutable('2021-03-04 10:00:00')),
        ));
        self::entityManager()->flush();
        EventRecorder::reset();

        return ['@id' => '/orders/' . $order->getId()];
    }

    /**
     * @return array<string, mixed>
     */
    private static function twoBooks(Client $client): array
    {
        $order = self::paidOrder($client, [
            self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf', 'PDF', 'The Beekeeping Handbook'),
            self::createDownloadableVariant($client, 'abc-pdf', 999, 'ebooks/abc.pdf', 'PDF', 'Atlas of Coastal Birds'),
        ]);
        self::assertTrue(self::readOrder($client, $order['@id'], self::ADMIN)['refundableThroughProvider']);

        return $order;
    }

    /**
     * @param array<string, mixed> $order
     *
     * @return list<string>
     */
    private static function activeDownloads(Client $client, array $order): array
    {
        $skus = array_column(array_filter($client->request('GET', $order['@id'] . '/downloads', self::ADMIN)->toArray()['member'], static fn (array $download): bool => null === ($download['revokedAt'] ?? null)), 'sku');
        sort($skus);

        return $skus;
    }

    /**
     * @return list<array{string, string, string, int}>
     */
    private static function paymentRows(): array
    {
        $report = static::getContainer()->get('test.payment_report');
        \assert($report instanceof PaymentReport);

        return array_map(static fn (PaymentReportRow $row): array => [$row->kind, $row->method, $row->currency, $row->amount], $report->rows(new \DateTimeImmutable('-1 day'), new \DateTimeImmutable('+1 day')));
    }

    /**
     * @return list<SalesReportRow>
     */
    private static function salesRows(): array
    {
        $report = static::getContainer()->get('test.sales_report');
        \assert($report instanceof SalesReport);
        $rows = $report->rows(new \DateTimeImmutable('-1 day'), new \DateTimeImmutable('+1 day'));
        usort($rows, static fn (SalesReportRow $a, SalesReportRow $b): int => [$a->kind, $a->sku] <=> [$b->kind, $b->sku]);

        return $rows;
    }
}
