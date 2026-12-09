<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Import;

use ApiPlatform\Test\Client;
use PHPUnit\Framework\Attributes\DataProvider;
use Silverback\EcommerceBundle\Download\DownloadEntitlements;
use Silverback\EcommerceBundle\Entity\BillingAddress;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\ProductVariant;
use Silverback\EcommerceBundle\Event\OrderPaidEvent;
use Silverback\EcommerceBundle\Event\OrderRefundedEvent;
use Silverback\EcommerceBundle\Import\AllocationSnapshot;
use Silverback\EcommerceBundle\Import\OrderImporter;
use Silverback\EcommerceBundle\Import\OrderLineSnapshot;
use Silverback\EcommerceBundle\Import\OrderSnapshot;
use Silverback\EcommerceBundle\Import\PaymentSnapshot;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceBundle\Tests\Functional\Download\DownloadTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Entity\User;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\EventListener\EventRecorder;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeGatewayFactory;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;

class OrderImporterTest extends FunctionalTestCase
{
    use DownloadTrait;

    public function testAnImportedOrderKeepsTheValuesItWasSoldWithAndRunsNoWorkflow(): void
    {
        $client = static::createClient();
        self::catalogue($client);

        $order = self::import(self::snapshot(self::variant('bee-pdf'), self::variant('bundle'), new PaymentSnapshot('sylius', new \DateTimeImmutable('2021-03-04 10:00:00'), transactionId: 'SYL-TX-1', statusDetail: 'Imported from Sylius (paypal)')));

        $read = self::readOrder($client, '/orders/' . $order->getId(), self::ADMIN);
        self::assertSame(['SYL-000123', 'paid', 'ada@example.com', 'EUR', 'SUMMER10', 4000, 250, 3750], [$read['number'], $read['state'], $read['email'], $read['currency'], $read['couponCode'], $read['subtotal'], $read['discount'], $read['total']]);
        self::assertSame('2021-03-04T10:05:00+00:00', $read['paidAt']);
        self::assertSame('2021-03-04T09:55:00+00:00', $read['createdAt']);
        self::assertSame(['Ada', 'GB'], [$read['billingAddress']['firstName'], $read['billingAddress']['country']]);
        self::assertSame(
            [['old-bee', 'The Old Wheel', 'PDF', 1000, 1, 250, 750], ['old-bundle', 'The Old Bundle', 'PDF bundle', 3000, 1, 0, 3000]],
            array_map(static fn (array $line): array => [$line['sku'], $line['title'], $line['format'], $line['unitPrice'], $line['quantity'], $line['discount'], $line['total']], $read['lines']),
        );
        self::assertSame([['a-old', 1, 1000], ['b-old', 2, 2000]], array_map(static fn (array $allocation): array => [$allocation['sku'], $allocation['listPrice'], $allocation['amount']], $read['lines'][1]['allocations']));
        self::assertSame([['succeeded', 3750, 'EUR', 'Imported from Sylius (paypal)']], array_map(static fn (array $payment): array => [$payment['status'], $payment['amount'], $payment['currency'], $payment['statusDetail']], $read['payments']));
        self::assertSame(['SYL-000123'], array_column($client->request('GET', '/orders', self::CUSTOMER)->toArray()['member'], 'number'));

        $payment = self::findOrder(['@id' => '/orders/' . $order->getId()])->getPayments()->first();
        self::assertSame(['sylius', 'SYL-TX-1'], [$payment->getGateway(), $payment->getTransactionId()]);
        self::assertSame(1299, self::variant('bee-pdf')->getPrice());
        self::assertSame('bee-pdf', self::variant('bee-pdf')->getSku());
        self::assertSame([], EventRecorder::of(OrderPaidEvent::class));
        self::assertSame([], self::downloads($client));
    }

    public function testARefundedOrderIsImportedRefundedWithItsPayment(): void
    {
        $client = static::createClient();
        self::catalogue($client);

        $order = self::import(self::snapshot(self::variant('bee-pdf'), self::variant('bundle'), new PaymentSnapshot('sylius', new \DateTimeImmutable('2021-03-04 10:00:00')), OrderState::Refunded, new \DateTimeImmutable('2021-04-01 12:00:00')));

        $read = self::readOrder($client, '/orders/' . $order->getId(), self::ADMIN);
        self::assertSame(['refunded', '2021-04-01T12:00:00+00:00'], [$read['state'], $read['refundedAt']]);
        self::assertSame([['refunded', '2021-04-01T12:00:00+00:00']], array_map(static fn (array $payment): array => [$payment['status'], $payment['refundedAt']], $read['payments']));
        self::assertSame([], EventRecorder::of(OrderRefundedEvent::class));
    }

    public function testARefundMadeWhereAnImportedPaymentWasTakenIsRecordedWithoutAWorkflow(): void
    {
        $client = static::createClient();
        self::catalogue($client);
        $order = self::import(self::snapshot(self::variant('bee-pdf'), self::variant('bundle'), new PaymentSnapshot('sylius', new \DateTimeImmutable('2021-03-04 10:00:00'))));

        $managed = self::findOrder(['@id' => '/orders/' . $order->getId()]);
        self::importer()->recordRefund($managed, new \DateTimeImmutable('2021-05-06 07:08:09'));
        self::entityManager()->flush();

        $read = self::readOrder($client, '/orders/' . $order->getId(), self::ADMIN);
        self::assertSame(['refunded', '2021-05-06T07:08:09+00:00', ['refunded']], [$read['state'], $read['refundedAt'], array_column($read['payments'], 'status')]);
        self::assertSame([], EventRecorder::of(OrderRefundedEvent::class));
        self::assertSame([], FakeProvider::$calls);
    }

    public function testRecordingARefundRevokesTheOrdersDownloads(): void
    {
        $client = static::createClient();
        self::catalogue($client);
        $order = self::import(self::snapshot(self::variant('bee-pdf'), self::variant('bundle'), new PaymentSnapshot('sylius', new \DateTimeImmutable('2021-03-04 10:00:00'))));
        self::assertSame(3, self::entitlements()->grant(self::findOrder(['@id' => '/orders/' . $order->getId()])));
        self::assertCount(3, self::downloads($client));

        $managed = self::findOrder(['@id' => '/orders/' . $order->getId()]);
        self::importer()->recordRefund($managed, new \DateTimeImmutable('2021-05-06 07:08:09'));
        self::entityManager()->flush();

        self::assertSame([], self::downloads($client));
        self::assertSame(0, self::entitlements()->countFor($managed, includeRevoked: false));
        self::assertSame('refunded', self::readOrder($client, '/orders/' . $order->getId(), self::ADMIN)['state']);
    }

    public function testARefundIsNotRecordedForAnOrderPaidThroughTheConfiguredGateway(): void
    {
        $client = static::createClient();
        $order = self::paidOrder($client, [self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf')]);

        $this->expectException(\LogicException::class);

        self::importer()->recordRefund(self::findOrder($order), new \DateTimeImmutable());
    }

    public function testAnImportedPaymentCannotClaimAnInstalledGateway(): void
    {
        self::catalogue(static::createClient());

        $this->expectException(\InvalidArgumentException::class);

        self::importer()->import(self::snapshot(self::variant('bee-pdf'), self::variant('bundle'), new PaymentSnapshot(FakeGatewayFactory::NAME, new \DateTimeImmutable())));
    }

    public function testAnImportedOrderIsRefundedThroughTheShopItCameFromNotTheGateway(): void
    {
        $client = static::createClient();
        self::catalogue($client);
        $order = self::import(self::snapshot(self::variant('bee-pdf'), self::variant('bundle'), new PaymentSnapshot('sylius', new \DateTimeImmutable('2021-03-04 10:00:00'))));

        $response = $client->request('POST', '/orders/' . $order->getId() . '/refund', self::ADMIN + ['json' => []]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('This payment was taken through sylius, not this site\'s gateway, so refund it there.', $response->toArray(false)['detail']);
        self::assertSame([], FakeProvider::$calls);
        self::assertSame('paid', self::readOrder($client, '/orders/' . $order->getId(), self::ADMIN)['state']);
    }

    /**
     * @return iterable<string, array{OrderState, ?\DateTimeImmutable}>
     */
    public static function inconsistentStates(): iterable
    {
        yield 'refunded without a date' => [OrderState::Refunded, null];
        yield 'paid with a refund date' => [OrderState::Paid, new \DateTimeImmutable()];
        yield 'awaiting payment' => [OrderState::AwaitingPayment, null];
        yield 'cancelled' => [OrderState::Cancelled, null];
    }

    #[DataProvider('inconsistentStates')]
    public function testOnlyAPaidOrRefundedOrderWithMatchingDatesCanBeImported(OrderState $state, ?\DateTimeImmutable $refundedAt): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OrderSnapshot('1', new User('ada', 'secret'), 'GBP', new BillingAddress(), new \DateTimeImmutable(), new \DateTimeImmutable(), [new OrderLineSnapshot('sku', 'Title', 'PDF', 100)], state: $state, refundedAt: $refundedAt);
    }

    private static function catalogue(Client $client): void
    {
        $components = [self::createDownloadableVariant($client, 'a', 500, 'ebooks/a.pdf'), self::createDownloadableVariant($client, 'b', 700, 'ebooks/b.pdf')];
        self::createDownloadableVariant($client, 'bee-pdf', 1299, 'ebooks/bee.pdf');
        self::createBundleVariant($client, 'bundle', 999, $components);
    }

    private static function snapshot(ProductVariant $book, ProductVariant $bundle, ?PaymentSnapshot $payment, OrderState $state = OrderState::Paid, ?\DateTimeImmutable $refundedAt = null): OrderSnapshot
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
        $components = $bundle->getComponents()->toArray();
        usort($components, static fn (ProductVariant $a, ProductVariant $b): int => $a->getSku() <=> $b->getSku());

        return new OrderSnapshot(
            number: 'SYL-000123',
            customer: $customer,
            currency: 'EUR',
            billingAddress: $address,
            createdAt: new \DateTimeImmutable('2021-03-04 09:55:00'),
            paidAt: new \DateTimeImmutable('2021-03-04 10:05:00'),
            lines: [
                new OrderLineSnapshot('old-bee', 'The Old Wheel', 'PDF', 1000, 1, 250, $book),
                new OrderLineSnapshot('old-bundle', 'The Old Bundle', 'PDF bundle', 3000, 1, 0, $bundle, [
                    new AllocationSnapshot('a-old', 'A', 'PDF', 1, $components[0]),
                    new AllocationSnapshot('b-old', 'B', 'PDF', 2, $components[1]),
                ]),
            ],
            payment: $payment,
            state: $state,
            refundedAt: $refundedAt,
            email: 'ada@example.com',
            couponCode: ' summer10 ',
        );
    }

    private static function import(OrderSnapshot $snapshot): Order
    {
        $order = self::importer()->import($snapshot);
        self::entityManager()->flush();

        return $order;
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

    private static function variant(string $sku): ProductVariant
    {
        $variant = self::entityManager()->getRepository(ProductVariant::class)->findOneBy(['sku' => $sku]);
        \assert($variant instanceof ProductVariant);

        return $variant;
    }
}
