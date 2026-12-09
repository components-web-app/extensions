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

use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Event\OrderPaidEvent;
use Silverback\EcommerceBundle\Event\PaymentSucceededEvent;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayOutcome;
use Silverback\EcommerceBundle\Tests\Functional\Checkout\CheckoutTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\EventListener\EventRecorder;

class OfflinePaymentTest extends FunctionalTestCase
{
    use CheckoutTrait;
    use PaymentMethodTrait;

    public function testAnOfflinePaymentWaitsForTheCustomerAndShowsTheInstructions(): void
    {
        $client = static::createClient();
        self::createOfflineMethod($client);
        $order = self::placeOrder($client);

        [$payment, $result] = self::startWith($order, 'bank', []);

        self::assertSame([GatewayOutcome::ActionRequired, null], [$result->outcome, $result->action]);
        self::assertSame('pending', self::findPayment($payment->getVendorTxCode())->getStatus()->value);
        $read = self::readOrder($client, $order['@id']);
        self::assertSame('awaiting_payment', $read['state']);
        self::assertSame([['offline', 'Bank transfer', 'Bank transfer', 'Pay to sort code 00-00-00, account 12345678.']], array_map(static fn (array $p): array => [$p['kind'], $p['methodName'], $p['label'], $p['instructions']], $read['payments']));
    }

    public function testTheReconcileCommandLeavesAnOfflinePaymentAlone(): void
    {
        $client = static::createClient();
        self::createOfflineMethod($client);
        $order = self::placeOrder($client);
        [$payment] = self::startWith($order, 'bank', []);
        self::backdate(Payment::class, $payment->getVendorTxCode(), 'requestedAt', '-3 days');

        $status = self::paymentManager()->reconcile(self::findPayment($payment->getVendorTxCode()), new \DateTimeImmutable('-1 hour'));

        self::assertSame('pending', $status->value);
    }

    public function testAnAdminMarksItPaidThroughTheNormalFinaliser(): void
    {
        $client = static::createClient();
        self::createOfflineMethod($client);
        $order = self::placeOrder($client);
        self::startWith($order, 'bank', []);

        $client->request('POST', $order['@id'] . '/mark-paid', self::CUSTOMER + ['json' => []]);
        self::assertResponseStatusCodeSame(403);
        $response = $client->request('POST', $order['@id'] . '/mark-paid', self::ADMIN + ['json' => []]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('paid', $response->toArray()['state']);
        self::assertSame(['succeeded'], array_column(self::readOrder($client, $order['@id'])['payments'], 'status'));
        self::assertCount(1, EventRecorder::of(PaymentSucceededEvent::class));
        self::assertCount(1, EventRecorder::of(OrderPaidEvent::class));

        $client->request('POST', $order['@id'] . '/mark-paid', self::ADMIN + ['json' => []]);
        self::assertResponseStatusCodeSame(409);
    }

    public function testOnlyAnOfflinePaymentCanBeMarkedPaid(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);
        self::startWith($order, 'fake-card', ['outcome' => 'pending']);

        $client->request('POST', $order['@id'] . '/mark-paid', self::ADMIN + ['json' => []]);

        self::assertResponseStatusCodeSame(409);
        self::assertSame(['pending'], array_column(self::readOrder($client, $order['@id'])['payments'], 'status'));
    }

}
