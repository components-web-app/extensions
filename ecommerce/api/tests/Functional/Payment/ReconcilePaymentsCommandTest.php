<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\Payment;

use Doctrine\DBAL\Connection;
use Silverback\EcommerceBundle\Entity\IdempotencyRecord;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Event\OrderCancelledEvent;
use Silverback\EcommerceBundle\Event\OrderPaidEvent;
use Silverback\EcommerceBundle\Event\PaymentAlertEvent;
use Silverback\EcommerceBundle\Tests\Functional\Checkout\CheckoutTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\EventListener\EventRecorder;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Log\TestLogger;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

class ReconcilePaymentsCommandTest extends FunctionalTestCase
{
    use CheckoutTrait;

    public function test_reconcile_finalises_a_pending_payment_that_the_gateway_reports_successful(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        FakeProvider::answerWith('challenge');
        $paymentId = self::pay($client, $order)->toArray()['paymentId'];
        $recent = self::placeOrder($client, ['other-pdf' => 999], self::OTHER_CUSTOMER);
        FakeProvider::answerWith('challenge');
        $recentPaymentId = self::pay($client, $recent, self::OTHER_CUSTOMER)->toArray()['paymentId'];
        self::backdate(Payment::class, $paymentId, 'requestedAt', '-16 minutes');
        self::backdate(Payment::class, $recentPaymentId, 'requestedAt', '-14 minutes');
        FakeProvider::settle('fake-tx-' . $paymentId, 'paid');

        $display = self::reconcile();

        self::assertStringContainsString('Settled 1 payments, abandoned 0, cancelled 0 expired orders', $display);
        self::assertSame([['call' => 'fetchStatus', 'payment' => $paymentId]], array_values(array_filter(FakeProvider::$calls, static fn (array $call): bool => 'fetchStatus' === $call['call'])));
        self::assertSame('paid', self::readOrder($client, $order['@id'])['state']);
        self::assertSame('challenge', self::findPayment($recentPaymentId)->getStatus()->value);
        self::assertSame([$order['number']], array_column(EventRecorder::of(OrderPaidEvent::class), 'order'));
    }

    public function test_reconcile_abandons_stale_payments_and_cancels_expired_orders(): void
    {
        $client = static::createClient();
        $challenged = self::placeOrder($client);
        FakeProvider::answerWith('challenge');
        $challengedPayment = self::pay($client, $challenged)->toArray()['paymentId'];
        $unanswered = self::placeOrder($client, ['other-pdf' => 999], self::OTHER_CUSTOMER);
        FakeProvider::answerWith('unanswered');
        self::pay($client, $unanswered, self::OTHER_CUSTOMER);
        $unansweredPayment = (string) self::findOrder($unanswered)->getPayments()->first()->getId();
        self::backdate(Payment::class, $challengedPayment, 'requestedAt', '-61 minutes');
        self::backdate(Payment::class, $unansweredPayment, 'requestedAt', '-61 minutes');
        self::backdate(Order::class, basename($challenged['@id']), 'createdAt', '-25 hours');
        FakeProvider::settle('fake-tx-' . $challengedPayment, 'awaiting');

        $display = self::reconcile();

        self::assertStringContainsString('Settled 0 payments, abandoned 2, cancelled 1 expired orders', $display);
        self::assertSame(['start', 'start', 'fetchStatus'], FakeProvider::callNames());
        self::assertSame(['abandoned', 'abandoned'], [self::findPayment($challengedPayment)->getStatus()->value, self::findPayment($unansweredPayment)->getStatus()->value]);
        self::assertSame('cancelled', self::readOrder($client, $challenged['@id'])['state']);
        self::assertSame('awaiting_payment', self::readOrder($client, $unanswered['@id'], self::OTHER_CUSTOMER)['state']);
        self::assertSame([[$challenged['number'], OrderCancelledEvent::EXPIRED]], array_map(static fn (array $event): array => [$event['order'], $event['detail']], EventRecorder::of(OrderCancelledEvent::class)));

        FakeProvider::settle('fake-tx-' . $challengedPayment, 'paid');
        self::returnFromChallenge($client, $challengedPayment);
        self::assertResponseStatusCodeSame(200);
        self::assertNotContains('handleReturn', FakeProvider::callNames());
        self::assertSame('abandoned', self::findPayment($challengedPayment)->getStatus()->value);
    }

    public function test_abandoning_a_payment_the_gateway_never_answered_alerts_an_admin(): void
    {
        $client = static::createClient();
        $challenged = self::placeOrder($client);
        FakeProvider::answerWith('challenge');
        $challengedPayment = self::pay($client, $challenged)->toArray()['paymentId'];
        $unanswered = self::placeOrder($client, ['other-pdf' => 999], self::OTHER_CUSTOMER);
        FakeProvider::answerWith('unanswered');
        self::pay($client, $unanswered, self::OTHER_CUSTOMER);
        $unansweredPayment = (string) self::findOrder($unanswered)->getPayments()->first()->getId();
        self::backdate(Payment::class, $challengedPayment, 'requestedAt', '-61 minutes');
        self::backdate(Payment::class, $unansweredPayment, 'requestedAt', '-61 minutes');
        FakeProvider::settle('fake-tx-' . $challengedPayment, 'awaiting');

        self::reconcile();

        self::assertSame([[$unanswered['number'], PaymentAlertEvent::OUTCOME_UNKNOWN_ABANDONED]], array_map(static fn (array $event): array => [$event['order'], $event['detail']], EventRecorder::of(PaymentAlertEvent::class)));
        $critical = array_values(array_filter(TestLogger::records('critical'), static fn (array $record): bool => ($record['context']['payment'] ?? null) === $unansweredPayment));
        self::assertCount(1, $critical);
        self::assertSame($unanswered['number'], $critical[0]['context']['order']);
        self::assertSame([], array_filter(TestLogger::records('critical'), static fn (array $record): bool => ($record['context']['payment'] ?? null) === $challengedPayment));
    }

    public function test_abandoning_a_challenged_payment_whose_status_lookup_failed_alerts_an_admin(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        FakeProvider::answerWith('challenge');
        $paymentId = self::pay($client, $order)->toArray()['paymentId'];
        self::backdate(Payment::class, $paymentId, 'requestedAt', '-61 minutes');

        $display = self::reconcile();

        self::assertStringContainsString('abandoned 1', $display);
        self::assertSame('abandoned', self::findPayment($paymentId)->getStatus()->value);
        self::assertSame([[$order['number'], PaymentAlertEvent::OUTCOME_UNKNOWN_ABANDONED]], array_map(static fn (array $event): array => [$event['order'], $event['detail']], EventRecorder::of(PaymentAlertEvent::class)));
        $critical = array_values(array_filter(TestLogger::records('critical'), static fn (array $record): bool => ($record['context']['payment'] ?? null) === $paymentId));
        self::assertCount(1, $critical);
        self::assertSame('fake-tx-' . $paymentId, $critical[0]['context']['transaction']);
    }

    public function test_abandoning_a_payment_the_gateway_says_is_waiting_for_its_challenge_does_not_alert(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        FakeProvider::answerWith('pending');
        self::pay($client, $order);
        $payment = self::findOrder($order)->getPayments()->first();
        self::assertSame(['pending', 'fake-tx-' . $payment->getId()], [$payment->getStatus()->value, $payment->getTransactionId()]);
        self::backdate(Payment::class, (string) $payment->getId(), 'requestedAt', '-61 minutes');
        FakeProvider::settle('fake-tx-' . $payment->getId(), 'awaiting');
        TestLogger::reset();

        $display = self::reconcile();

        self::assertStringContainsString('abandoned 1', $display);
        self::assertSame([], EventRecorder::of(PaymentAlertEvent::class));
        self::assertSame([], TestLogger::records('critical'));
    }

    public function test_reconcile_keeps_an_expired_order_whose_payment_is_still_in_flight(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        FakeProvider::answerWith('challenge');
        self::pay($client, $order);
        self::backdate(Order::class, basename($order['@id']), 'createdAt', '-25 hours');

        $display = self::reconcile();

        self::assertStringContainsString('cancelled 0 expired orders', $display);
        self::assertSame('awaiting_payment', self::readOrder($client, $order['@id'])['state']);
    }

    public function test_reconcile_removes_idempotency_keys_older_than_a_day(): void
    {
        $client = static::createClient();
        self::placeOrder($client);
        $connection = static::getContainer()->get('doctrine.dbal.default_connection');
        \assert($connection instanceof Connection);
        $connection->executeStatement(\sprintf("UPDATE %s SET created_at = '2000-01-01 00:00:00'", IdempotencyRecord::TABLE));
        self::placeOrder($client, ['other-pdf' => 999], self::OTHER_CUSTOMER);

        $display = self::reconcile();

        self::assertStringContainsString('removed 1 idempotency keys', $display);
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM ' . IdempotencyRecord::TABLE));
    }

    private static function reconcile(): string
    {
        $tester = new CommandTester((new Application(static::$kernel))->find('ecommerce:payments:reconcile'));
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();

        return $tester->getDisplay();
    }
}
