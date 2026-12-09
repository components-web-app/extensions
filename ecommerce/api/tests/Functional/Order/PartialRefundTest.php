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
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Receipt\ReceiptFactory;
use Silverback\EcommerceBundle\Receipt\ReceiptPdf;
use Silverback\EcommerceBundle\Tests\Functional\Download\DownloadTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

class PartialRefundTest extends FunctionalTestCase
{
    use DownloadTrait;

    public function test_part_of_one_product_is_refunded_with_a_reason_and_keeps_the_downloads(): void
    {
        $client = static::createClient();
        $order = self::twoBooks($client);

        self::refundPart($client, $order, [['position' => 0, 'amount' => 500]], 500, ['reason' => 'Goodwill gesture', 'note' => 'Rang on Monday', 'removeDownloads' => false]);

        self::assertResponseIsSuccessful();
        $email = self::lastEmails()[0];
        self::assertInstanceOf(Email::class, $email);
        foreach ([(string) $email->getHtmlBody(), (string) $email->getTextBody()] as $body) {
            self::assertStringContainsString('€5.00', $body);
            self::assertStringContainsString('Goodwill gesture', $body);
            self::assertStringNotContainsString('Rang on Monday', $body);
            self::assertStringNotContainsString('Atlas of Coastal Birds', $body);
            self::assertStringNotContainsString('no longer be downloaded', $body);
        }
        self::assertContains($order['number'] . '-R1.pdf', array_map(static fn (DataPart $part): ?string => $part->getFilename(), $email->getAttachments()));
        $read = self::readOrder($client, $order['@id']);
        self::assertSame(['paid', 500, null], [$read['state'], $read['refundedTotal'], $read['refundedAt'] ?? null]);
        self::assertSame([500, 0], array_column($read['lines'], 'refundedAmount'));
        self::assertSame([[1, 500, 'Goodwill gesture']], array_map(static fn (array $refund): array => [$refund['number'], $refund['amount'], $refund['reason']], $read['refunds']));
        self::assertArrayNotHasKey('note', $read['refunds'][0]);
        self::assertSame('Rang on Monday', self::readOrder($client, $order['@id'], self::ADMIN)['refunds'][0]['note']);
        self::assertSame(['abc-pdf', 'bee-pdf'], self::activeDownloads($client, $order));
    }

    public function test_refunding_one_product_removes_only_its_downloads(): void
    {
        $client = static::createClient();
        $order = self::twoBooks($client);

        self::refundPart($client, $order, [['position' => 0, 'amount' => 1299]], 1299, ['removeDownloads' => true]);

        self::assertResponseIsSuccessful();
        self::assertSame(['abc-pdf'], self::activeDownloads($client, $order));
    }

    public function test_a_file_also_bought_in_a_bundle_is_kept(): void
    {
        $client = static::createClient();
        $bee = self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        $abc = self::createDownloadableVariant($client, 'abc-pdf', 999, 'ebooks/abc.pdf');
        $order = self::paidOrder($client, [$bee, self::createBundleVariant($client, 'bundle', 2000, [$bee, $abc])]);

        self::refundPart($client, $order, [['position' => 0, 'amount' => 1299]], 1299, ['removeDownloads' => true]);

        self::assertSame(['abc-pdf', 'bee-pdf'], self::activeDownloads($client, $order));
    }

    public function test_the_order_is_refunded_once_nothing_is_left_and_each_refund_keeps_its_own_receipt(): void
    {
        $client = static::createClient();
        $order = self::twoBooks($client);
        self::refundPart($client, $order, [['position' => 0, 'amount' => 500]], 500, ['reason' => 'Goodwill gesture', 'removeDownloads' => false]);
        $first = self::receiptText($order, 1);

        self::refundPart($client, $order, null, 1798, ['reason' => 'Bought twice', 'refundedTotal' => 500]);

        self::assertResponseIsSuccessful();
        $read = self::readOrder($client, $order['@id']);
        self::assertSame(['refunded', 2298, ['refunded']], [$read['state'], $read['refundedTotal'], array_column($read['payments'], 'status')]);
        self::assertSame([], self::activeDownloads($client, $order));
        self::assertSame($first, self::receiptText($order, 1));
        self::assertStringContainsString($order['number'] . '-R1', $first);
        self::assertStringContainsString('Reason: Goodwill gesture', $first);
        self::assertStringContainsString('Total refunded €5.00', $first);
        self::assertStringNotContainsString('Atlas of Coastal Birds', $first);
        $second = self::receiptText($order, 2);
        self::assertStringContainsString($order['number'] . '-R2', $second);
        self::assertStringContainsString('Total refunded €17.98', $second);
        self::assertStringNotContainsString('efund', self::receiptText($order, null));
        $receipt = $client->request('GET', $order['@id'] . '/receipt', self::CUSTOMER)->toArray();
        self::assertSame([$order['number'] . '-R1', $order['number'] . '-R2'], array_column($receipt['refunds'], 'number'));
        foreach ($receipt['refunds'] as $refund) {
            self::assertStringStartsWith('%PDF-', $client->request('GET', $refund['pdfUrl'], self::CUSTOMER)->getContent());
        }
        $client->request('GET', $receipt['refunds'][0]['pdfUrl'], self::OTHER_CUSTOMER);
        self::assertResponseStatusCodeSame(404);
    }

    public function test_no_more_than_is_left_is_refunded(): void
    {
        $client = static::createClient();
        $order = self::twoBooks($client);
        self::refundPart($client, $order, [['position' => 0, 'amount' => 1000]], 1000);
        $requests = \count(FakeProvider::$calls);

        foreach ([[['position' => 0, 'amount' => 300]], [['position' => 1, 'amount' => 0]], [['position' => 1, 'amount' => -5]], [['position' => 9, 'amount' => 5]], [['position' => 1, 'amount' => 5], ['position' => 1, 'amount' => 5]], [], [['position' => 1]], ['x']] as $lines) {
            $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => ['lines' => $lines]]);
            self::assertResponseStatusCodeSame(422);
        }

        self::assertSame($requests, \count(FakeProvider::$calls));
        self::assertSame(1000, self::readOrder($client, $order['@id'])['refundedTotal']);
    }

    public function test_a_second_admin_working_from_an_old_total_is_stopped(): void
    {
        $client = static::createClient();
        $order = self::twoBooks($client);
        self::refundPart($client, $order, [['position' => 0, 'amount' => 500]], 500, ['refundedTotal' => 0]);
        $requests = \count(FakeProvider::$calls);

        $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => ['lines' => [['position' => 0, 'amount' => 500]], 'refundedTotal' => 0]]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame($requests, \count(FakeProvider::$calls));
    }

    public function test_a_declined_or_unconfirmed_refund_changes_nothing(): void
    {
        $client = static::createClient();
        $order = self::twoBooks($client);

        foreach ([['refuseRefunds', true], ['unconfirmedRefunds', true]] as [$answer, $value]) {
            FakeProvider::reset();
            FakeProvider::${$answer} = $value;
            $response = $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => ['lines' => [['position' => 0, 'amount' => 500]]]]);
            self::assertResponseStatusCodeSame(424);
        }

        self::assertStringContainsString('Check with the payment provider before trying again', $response->toArray(false)['detail']);
        $read = self::readOrder($client, $order['@id']);
        self::assertSame(['paid', 0, []], [$read['state'], $read['refundedTotal'], $read['refunds']]);
        self::assertCount(2, self::activeDownloads($client, $order));
    }

    public function test_the_reports_count_each_refund_and_split_a_bundles(): void
    {
        $client = static::createClient();
        $bee = self::createDownloadableVariant($client, 'bee-pdf', 1299, null);
        $abc = self::createDownloadableVariant($client, 'abc-pdf', 999, null);
        $order = self::paidOrder($client, [self::createBundleVariant($client, 'bundle', 2000, [$bee, $abc])]);
        self::refundPart($client, $order, [['position' => 0, 'amount' => 333]], 333);
        self::refundedAt($order, '2026-03-10 12:00:00', 1);
        self::refundPart($client, $order, null, 1667);
        self::refundedAt($order, '2026-04-10 12:00:00', 2);

        $march = self::refundRows($client, '2026-03');
        $april = self::refundRows($client, '2026-04');

        self::assertSame([['abc-pdf', 0, 0, -145], ['bee-pdf', 0, 0, -188]], array_map(static fn (array $row): array => [$row['sku'], $row['units'], $row['gross'], $row['net']], $march));
        self::assertSame(-333, array_sum(array_column($march, 'net')));
        self::assertSame(333, array_sum(array_column($march, 'discount')));
        self::assertSame([-1, -1], array_column($april, 'units'));
        self::assertSame(-1667, array_sum(array_column($april, 'net')));
        $totals = $client->request('GET', '/reports/sales/summary?month=2026-03', self::ADMIN)->toArray()['totals'];
        self::assertSame([-333, 333, 1, 0], [$totals['netRevenue'], $totals['refunds'], $totals['refundCount'], $totals['units']]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function refundRows(Client $client, string $month): array
    {
        return array_values(array_filter($client->request('GET', '/reports/sales?month=' . $month, self::ADMIN)->toArray()['member'], static fn (array $row): bool => 'refund' === $row['kind']));
    }

    /**
     * @return array<string, mixed>
     */
    private static function twoBooks(Client $client): array
    {
        return self::paidOrder($client, [
            self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf', 'PDF', 'The Beekeeping Handbook'),
            self::createDownloadableVariant($client, 'abc-pdf', 999, 'ebooks/abc.pdf', 'PDF', 'Atlas of Coastal Birds'),
        ]);
    }

    /**
     * @param array<string, mixed>                         $order
     * @param list<array{position: int, amount: int}>|null $lines
     * @param array<string, mixed>                         $extra
     */
    private static function refundPart(Client $client, array $order, ?array $lines, int $amount, array $extra = []): void
    {
        $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => $extra + (null === $lines ? [] : ['lines' => $lines])]);
        self::assertResponseIsSuccessful();
        self::assertSame(['refund', $amount], [FakeProvider::$calls[array_key_last(FakeProvider::$calls)]['call'], FakeProvider::$calls[array_key_last(FakeProvider::$calls)]['amount'] ?? null]);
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
     * @param array<string, mixed> $order
     */
    private static function receiptText(array $order, ?int $refund): string
    {
        $container = static::getContainer();
        $stored = $container->get('doctrine')->getManager()->find(Order::class, basename($order['@id']));
        $html = $container->get(ReceiptPdf::class)->html($container->get(ReceiptFactory::class)->create($stored), $refund);

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) preg_replace('#<style>.*?</style>#s', '', $html)))));
    }
}
