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
use Silverback\EcommerceBundle\Download\DownloadEntitlements;
use Silverback\EcommerceBundle\Entity\BillingAddress;
use Silverback\EcommerceBundle\Entity\Customer;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\ProductVariant;
use Silverback\EcommerceBundle\Import\OrderImporter;
use Silverback\EcommerceBundle\Import\OrderLineSnapshot;
use Silverback\EcommerceBundle\Import\OrderSnapshot;
use Silverback\EcommerceBundle\Import\PaymentSnapshot;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceBundle\Report\PaymentReport;
use Silverback\EcommerceBundle\Report\PaymentReportRow;
use Silverback\EcommerceBundle\Tests\Functional\Download\DownloadTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\User;
use Symfony\Component\Mime\Email;

class PostageTest extends FunctionalTestCase
{
    use DownloadTrait;

    private const int POSTAGE = 350;

    public function test_an_order_with_postage_totals_its_lines_less_discount_plus_postage(): void
    {
        $client = static::createClient();

        $order = self::importOrder($client);

        $read = self::readOrder($client, '/orders/' . $order->getId(), self::ADMIN);
        self::assertSame([1899, 250, self::POSTAGE, 1999, 0, 0], [$read['subtotal'], $read['discount'], $read['postage'], $read['total'], $read['refundedTotal'], $read['refundedPostage']]);
        self::assertSame([1999], array_column($read['payments'], 'amount'));
    }

    public function test_an_order_without_postage_has_none(): void
    {
        $client = static::createClient();

        $read = self::readOrder($client, self::paidOrder($client, [self::createDownloadableVariant($client, 'bee-pdf', 1299, null)])['@id'], self::ADMIN);

        self::assertSame([0, 1299], [$read['postage'], $read['total']]);
    }

    public function test_imported_postage_cannot_be_negative(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OrderSnapshot('1', new Customer(new User('ada', 'secret')), 'GBP', new BillingAddress(), new \DateTimeImmutable(), new \DateTimeImmutable(), [new OrderLineSnapshot('sku', 'Title', 'Paperback', 100)], postage: -1);
    }

    public function test_a_line_with_no_file_on_an_inactive_variant_grants_nothing_and_is_still_reported(): void
    {
        $client = static::createClient();
        $order = self::importOrder($client);

        self::assertSame(1, self::entitlements()->grant(self::findOrder(['@id' => '/orders/' . $order->getId()])));

        self::assertSame(['bee-paperback' => 899, 'bee-pdf' => 750], self::salesByProduct($client));
    }

    public function test_a_refund_can_include_postage(): void
    {
        $client = static::createClient();
        $order = self::importOrder($client);

        self::recordRefund($client, $order, ['lines' => [['position' => 0, 'amount' => 750]], 'postage' => self::POSTAGE]);

        $read = self::readOrder($client, '/orders/' . $order->getId(), self::ADMIN);
        self::assertSame(['paid', 1100, self::POSTAGE], [$read['state'], $read['refundedTotal'], $read['refundedPostage']]);
        self::assertSame([[1100, self::POSTAGE]], array_map(static fn (array $refund): array => [$refund['amount'], $refund['postage']], $read['refunds']));
    }

    public function test_a_refund_can_be_postage_only(): void
    {
        $client = static::createClient();
        $order = self::importOrder($client);

        self::recordRefund($client, $order, ['lines' => [], 'postage' => 200]);

        $read = self::readOrder($client, '/orders/' . $order->getId(), self::ADMIN);
        self::assertSame([200, 200], [$read['refundedTotal'], $read['refundedPostage']]);
        self::assertSame([[200, 200, []]], array_map(static fn (array $refund): array => [$refund['amount'], $refund['postage'], $refund['lines']], $read['refunds']));
    }

    public function test_a_refund_with_neither_products_nor_postage_is_refused(): void
    {
        $client = static::createClient();
        $order = self::importOrder($client);

        $response = self::recordRefund($client, $order, ['lines' => [], 'postage' => 0], 422);

        self::assertStringContainsString('Choose at least one product to refund.', $response->getContent(false));
    }

    public function test_no_more_postage_can_be_refunded_than_is_left(): void
    {
        $client = static::createClient();
        $order = self::importOrder($client);

        $response = self::recordRefund($client, $order, ['lines' => [], 'postage' => self::POSTAGE + 1], 422);
        self::assertStringContainsString('There is less than that left to refund on postage.', $response->getContent(false));

        self::recordRefund($client, $order, ['lines' => [], 'postage' => 200]);
        self::recordRefund($client, $order, ['lines' => [], 'postage' => 151, 'refundedTotal' => 200], 422);
        self::recordRefund($client, $order, ['lines' => [], 'postage' => 150, 'refundedTotal' => 200]);

        self::assertSame(self::POSTAGE, self::readOrder($client, '/orders/' . $order->getId(), self::ADMIN)['refundedPostage']);
    }

    public function test_negative_postage_cannot_be_refunded(): void
    {
        $client = static::createClient();
        $order = self::importOrder($client);

        self::recordRefund($client, $order, ['lines' => [['position' => 0, 'amount' => 750]], 'postage' => -1], 422);
    }

    public function test_refunding_everything_left_includes_the_postage_and_refunds_the_order(): void
    {
        $client = static::createClient();
        $order = self::importOrder($client);
        self::recordRefund($client, $order, ['lines' => [['position' => 0, 'amount' => 750]]]);

        self::recordRefund($client, $order, ['refundedTotal' => 750]);

        $read = self::readOrder($client, '/orders/' . $order->getId(), self::ADMIN);
        self::assertSame(['refunded', 1999, self::POSTAGE], [$read['state'], $read['refundedTotal'], $read['refundedPostage']]);
        self::assertSame([[750, 0], [1249, self::POSTAGE]], array_map(static fn (array $refund): array => [$refund['amount'], $refund['postage']], $read['refunds']));
    }

    public function test_an_order_is_not_refunded_until_its_postage_is(): void
    {
        $client = static::createClient();
        $order = self::importOrder($client);

        self::recordRefund($client, $order, ['lines' => [['position' => 0, 'amount' => 750], ['position' => 1, 'amount' => 899]]]);
        self::assertSame('paid', self::readOrder($client, '/orders/' . $order->getId(), self::ADMIN)['state']);

        self::recordRefund($client, $order, ['lines' => [], 'postage' => self::POSTAGE, 'refundedTotal' => 1649]);
        self::assertSame('refunded', self::readOrder($client, '/orders/' . $order->getId(), self::ADMIN)['state']);
    }

    public function test_an_imported_refunded_order_refunds_its_postage(): void
    {
        $client = static::createClient();

        $order = self::importOrder($client, OrderState::Refunded, new \DateTimeImmutable('2026-03-20 12:00:00'));

        $read = self::readOrder($client, '/orders/' . $order->getId(), self::ADMIN);
        self::assertSame(['refunded', 1999, self::POSTAGE], [$read['state'], $read['refundedTotal'], $read['refundedPostage']]);
    }

    public function test_recording_a_refund_of_an_imported_order_refunds_its_postage(): void
    {
        $client = static::createClient();
        $order = self::importOrder($client);

        self::importer()->recordRefund(self::findOrder(['@id' => '/orders/' . $order->getId()]), new \DateTimeImmutable('2026-03-20 12:00:00'));
        self::entityManager()->flush();

        self::assertSame([1999, self::POSTAGE], array_values(array_intersect_key(self::readOrder($client, '/orders/' . $order->getId(), self::ADMIN), ['refundedTotal' => true, 'refundedPostage' => true])));
    }

    public function test_the_sales_summary_includes_postage_and_shows_it_net_of_postage_refunds(): void
    {
        $client = static::createClient();
        $order = self::importOrder($client);
        self::recordRefund($client, $order, ['lines' => [], 'postage' => 100]);
        self::refundedAt(['@id' => '/orders/' . $order->getId()], '2026-03-20 12:00:00');

        $march = $client->request('GET', '/reports/sales/summary?month=2026-03&compare=previous', self::ADMIN)->toArray()['totals'];

        self::assertSame([1899, 1999, self::POSTAGE - 100, 100], [$march['netRevenue'], $march['averageOrderValue'], $march['postage'], $march['refunds']]);
    }

    public function test_sales_by_product_leave_postage_out_and_the_payment_report_includes_it(): void
    {
        $client = static::createClient();
        $order = self::importOrder($client);
        self::recordRefund($client, $order, ['lines' => [['position' => 0, 'amount' => 750]], 'postage' => 100]);
        self::refundedAt(['@id' => '/orders/' . $order->getId()], '2026-03-20 12:00:00');

        self::assertSame(['bee-paperback' => 899, 'bee-pdf' => 0], self::salesByProduct($client));

        $report = static::getContainer()->get('test.payment_report');
        \assert($report instanceof PaymentReport);
        $rows = $report->rows(new \DateTimeImmutable('2026-03-01', new \DateTimeZone('Europe/London')), new \DateTimeImmutable('2026-04-01', new \DateTimeZone('Europe/London')));
        self::assertSame([['sale', 'sylius', 'EUR', 1999], ['refund', 'sylius', 'EUR', 850]], array_map(static fn (PaymentReportRow $row): array => [$row->kind, $row->method, $row->currency, $row->amount], $rows));
    }

    public function test_the_receipt_shows_postage_and_its_vat(): void
    {
        $client = static::createClient();
        $order = self::importOrder($client, vatRate: 20.0);
        self::recordRefund($client, $order, ['lines' => [['position' => 1, 'amount' => 899]], 'postage' => self::POSTAGE]);

        $receipt = $client->request('GET', '/orders/' . $order->getId() . '/receipt', self::CUSTOMER)->toArray();

        self::assertSame([1899, 250, self::POSTAGE, 1999], [$receipt['subtotal'], $receipt['discount'], $receipt['postage'], $receipt['total']]);
        self::assertSame(125 + 150 + 58, $receipt['vat']);
        self::assertSame([[1249, self::POSTAGE, 150 + 58]], array_map(static fn (array $refund): array => [$refund['amount'], $refund['postage'], $refund['vat']], $receipt['refunds']));
    }

    public function test_the_refund_email_shows_the_postage_refunded(): void
    {
        $client = static::createClient();
        $order = self::importOrder($client);

        self::recordRefund($client, $order, ['lines' => [], 'postage' => self::POSTAGE]);

        $emails = array_values(array_filter(self::lastEmails(), static fn (object $email): bool => $email instanceof Email && str_contains((string) $email->getSubject(), 'refund')));
        self::assertCount(1, $emails);
        self::assertStringContainsString('Postage: €3.50', (string) $emails[0]->getTextBody());
        self::assertStringContainsString('Postage', (string) $emails[0]->getHtmlBody());
    }

    private static function importOrder(Client $client, OrderState $state = OrderState::Paid, ?\DateTimeImmutable $refundedAt = null, float $vatRate = 0.0): Order
    {
        self::createDownloadableVariant($client, 'bee-pdf', 1000, 'ebooks/bee.pdf', 'PDF', 'The Beekeeping Handbook');
        self::createDownloadableVariant($client, 'bee-paperback', 899, null, 'Paperback', 'The Beekeeping Handbook');
        $book = self::variant('bee-pdf');
        $paperback = self::variant('bee-paperback');
        $paperback->setActive(false);
        $address = new BillingAddress();
        $address->firstName = 'Ada';
        $address->lastName = 'Lovelace';
        $address->address1 = '12 St James\'s Square';
        $address->city = 'London';
        $address->postalCode = 'SW1Y 4LB';
        $address->country = 'GB';
        $paidAt = new \DateTimeImmutable('2026-03-10 12:00:00');

        $order = self::importer()->import(new OrderSnapshot(
            number: 'SYL-000200',
            customer: self::customerOf('customer'),
            currency: 'EUR',
            billingAddress: $address,
            createdAt: $paidAt->modify('-5 minutes'),
            paidAt: $paidAt,
            lines: [
                new OrderLineSnapshot('bee-pdf', 'The Beekeeping Handbook', 'PDF', 1000, 1, 250, $book),
                new OrderLineSnapshot('bee-paperback', 'The Beekeeping Handbook', 'Paperback', 899, 1, 0, $paperback),
            ],
            payment: new PaymentSnapshot('sylius', $paidAt),
            state: $state,
            refundedAt: $refundedAt,
            postage: self::POSTAGE,
        ));
        self::entityManager()->flush();
        self::entityManager()->createQueryBuilder()
            ->update(Order::class, 'o')
            ->set('o.receiptDetails', ':details')
            ->where('o.id = :id')
            ->setParameter('details', ['sellerName' => 'Test Books Ltd', 'sellerAddress' => ['1 Test Street'], 'vatNumber' => 'GB123456789', 'vatWording' => null, 'vatRate' => $vatRate], 'json')
            ->setParameter('id', $order->getId(), 'uuid')
            ->getQuery()
            ->execute();

        return $order;
    }

    private static function variant(string $sku): ProductVariant
    {
        $variant = self::entityManager()->getRepository(ProductVariant::class)->findOneBy(['sku' => $sku]);
        \assert($variant instanceof ProductVariant);

        return $variant;
    }

    /**
     * @param array<string, mixed> $json
     */
    private static function recordRefund(Client $client, Order $order, array $json, int $status = 200): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        $response = $client->request('POST', '/orders/' . $order->getId() . '/refund', self::ADMIN + ['json' => $json + ['recordOnly' => true, 'reason' => 'Refunded in the old shop', 'refundedTotal' => 0]]);
        self::assertResponseStatusCodeSame($status, $response->getContent(false));

        return $response;
    }

    /**
     * @return array<string, int> each product's net sales less refunds in March 2026, by SKU
     */
    private static function salesByProduct(Client $client): array
    {
        $totals = [];
        foreach ($client->request('GET', '/reports/sales?month=2026-03', self::ADMIN)->toArray()['member'] as $row) {
            $totals[$row['sku']] = ($totals[$row['sku']] ?? 0) + $row['net'];
        }
        ksort($totals);

        return $totals;
    }

    private static function entitlements(): DownloadEntitlements
    {
        $entitlements = static::getContainer()->get(DownloadEntitlements::class);
        \assert($entitlements instanceof DownloadEntitlements);

        return $entitlements;
    }

    private static function importer(): OrderImporter
    {
        $importer = static::getContainer()->get('test.order_importer');
        \assert($importer instanceof OrderImporter);

        return $importer;
    }
}
