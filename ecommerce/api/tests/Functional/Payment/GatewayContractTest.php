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

use Silverback\EcommerceBundle\Event\OrderPaidEvent;
use Silverback\EcommerceBundle\Event\OrderRefundedEvent;
use Silverback\EcommerceBundle\Event\PaymentFailedEvent;
use Silverback\EcommerceBundle\Event\PaymentRefundedEvent;
use Silverback\EcommerceBundle\Event\PaymentStartedEvent;
use Silverback\EcommerceBundle\Event\PaymentSucceededEvent;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayActionType;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayOutcome;
use Silverback\EcommerceBundle\Tests\Functional\Checkout\CheckoutTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\EventListener\EventRecorder;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Log\TestLogger;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeGatewayFactory;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class GatewayContractTest extends FunctionalTestCase
{
    use CheckoutTrait;
    use PaymentMethodTrait;

    public function testAPaidStartPaysTheOrderAndRecordsTheMethodSnapshot(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);

        [$payment, $result] = self::startWith($order, 'fake-card', ['outcome' => 'paid', 'token' => 'tok_visa']);

        self::assertSame(GatewayOutcome::Paid, $result->outcome);
        $payment = self::findPayment($payment->getVendorTxCode());
        self::assertSame(
            ['succeeded', FakeGatewayFactory::NAME, PaymentMethodKind::Card, 'fake-card', 'Fake card', 'Visa ending 4242', self::fakeTransaction($payment)],
            [$payment->getStatus()->value, $payment->getGateway(), $payment->getKind(), $payment->getMethodCode(), $payment->getMethodName(), $payment->getLabel(), $payment->getTransactionId()],
        );
        self::assertSame('fake-card', $payment->getPaymentMethod()?->getCode());
        self::assertSame('paid', self::readOrder($client, $order['@id'])['state']);
        $start = FakeProvider::$calls[0];
        self::assertSame(['start', ['outcome' => 'paid', 'token' => 'tok_visa'], 'http://example.com/payments/' . $payment->getVendorTxCode() . '/return'], [$start['call'], $start['payload'] ?? null, $start['returnUrl'] ?? null]);
        self::assertSame(
            [[PaymentStartedEvent::class, 'pending'], [PaymentSucceededEvent::class, 'succeeded'], [OrderPaidEvent::class, 'succeeded']],
            array_map(static fn (array $event): array => [$event['class'], $event['detail']], EventRecorder::all()),
        );
    }

    public function testTheSnapshotSurvivesTheMethodBeingRenamed(): void
    {
        $client = static::createClient();
        $method = self::createFakeMethod($client);
        $order = self::placeOrder($client);
        [$payment] = self::startWith($order, 'fake-card', ['outcome' => 'paid']);

        $client->request('PATCH', $method['@id'], self::ADMIN + ['json' => ['name' => 'Renamed card']] + self::MERGE_PATCH);
        self::assertResponseIsSuccessful();

        $read = self::readOrder($client, $order['@id']);
        self::assertSame([['card', 'Fake card', 'Visa ending 4242', 'Your fake card is charged at once.']], array_map(static fn (array $p): array => [$p['kind'], $p['methodName'], $p['label'], $p['instructions']], $read['payments']));
        self::assertSame('Fake card', self::findPayment($payment->getVendorTxCode())->getMethodName());
    }

    public function testADeclinedStartFailsThePaymentAndTheOrderCanBePaidAgain(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);

        [$payment, $result] = self::startWith($order, 'fake-card', ['outcome' => 'declined']);

        self::assertSame([GatewayOutcome::Declined, []], [$result->outcome, $result->fieldErrors]);
        self::assertSame(['failed', 'Do not honour.'], [self::findPayment($payment->getVendorTxCode())->getStatus()->value, self::findPayment($payment->getVendorTxCode())->getStatusDetail()]);
        self::assertSame([[PaymentFailedEvent::class, 'failed']], array_map(static fn (array $event): array => [$event['class'], $event['detail']], EventRecorder::of(PaymentFailedEvent::class)));
        self::assertSame('awaiting_payment', self::readOrder($client, $order['@id'])['state']);

        self::startWith($order, 'fake-card', ['outcome' => 'paid']);
        self::assertSame('paid', self::readOrder($client, $order['@id'])['state']);
    }

    public function testADeclineWithFieldErrorsFailsThePaymentAndReturnsTheErrors(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);

        [$payment, $result] = self::startWith($order, 'fake-card', ['outcome' => 'invalid']);

        self::assertSame([GatewayOutcome::Declined, [['property' => 'token', 'message' => 'The token has expired.']]], [$result->outcome, $result->fieldErrors]);
        self::assertSame('failed', self::findPayment($payment->getVendorTxCode())->getStatus()->value);
    }

    public function testAPendingStartLeavesThePaymentInFlightForTheReconcileCommand(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);

        [$payment, $result] = self::startWith($order, 'fake-card', ['outcome' => 'pending']);

        self::assertTrue($result->isOutcomeUnknown());
        self::assertSame('pending', self::findPayment($payment->getVendorTxCode())->getStatus()->value);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\ConflictHttpException::class);
        self::startWith($order, 'fake-card', ['outcome' => 'paid']);
    }

    public function testTheReconcileCommandSettlesAPendingPaymentWithTheGatewaysStatus(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);
        [$payment] = self::startWith($order, 'fake-card', ['outcome' => 'pending']);
        self::backdate(\Silverback\EcommerceBundle\Entity\Payment::class, $payment->getVendorTxCode(), 'requestedAt', '-20 minutes');
        FakeProvider::settle(self::fakeTransaction($payment), 'paid');

        $status = self::paymentManager()->reconcile(self::findPayment($payment->getVendorTxCode()), new \DateTimeImmutable('-1 hour'));

        self::assertSame(['succeeded', 'Mastercard ending 5100'], [$status->value, self::findPayment($payment->getVendorTxCode())->getLabel()]);
        self::assertContains('fetchStatus', FakeProvider::callNames());
        self::assertSame('paid', self::readOrder($client, $order['@id'])['state']);
    }

    public function testARedirectActionKeepsThePaymentPendingAndGivesTheUrl(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);

        [$payment, $result] = self::startWith($order, 'fake-card', ['outcome' => 'redirect']);

        self::assertSame([GatewayOutcome::ActionRequired, GatewayActionType::Redirect], [$result->outcome, $result->action?->type]);
        self::assertStringStartsWith('https://pay.fake.test/tok-', (string) $result->action->url);
        self::assertSame(['pending', 'Fake Pay'], [self::findPayment($payment->getVendorTxCode())->getStatus()->value, self::findPayment($payment->getVendorTxCode())->getLabel()]);
    }

    public function testAChallengeActionPutsThePaymentInChallenge(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);

        [$payment, $result] = self::startWith($order, 'fake-card', ['outcome' => 'challenge']);

        self::assertSame([GatewayActionType::Challenge, 'https://acs.fake.test/challenge', 'fake-creq'], [$result->action?->type, $result->action?->url, $result->action?->fields['creq'] ?? null]);
        $stored = self::findPayment($payment->getVendorTxCode());
        self::assertSame('challenge', $stored->getStatus()->value);
        self::assertNotNull($stored->getChallengedAt());
    }

    public function testAClientActionKeepsThePaymentPendingAndGivesTheData(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);

        [$payment, $result] = self::startWith($order, 'fake-card', ['outcome' => 'client']);

        self::assertSame(GatewayActionType::Client, $result->action?->type);
        self::assertStringStartsWith('tok-', (string) ($result->action->data['clientSecret'] ?? ''));
        self::assertSame('pending', self::findPayment($payment->getVendorTxCode())->getStatus()->value);
    }

    public function testAGatewayThatThrowsHasSentNothingSoThePaymentIsFailedAndTheSecretIsNotLogged(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);

        try {
            self::startWith($order, 'fake-card', ['outcome' => 'throw']);
            self::fail('The gateway did not throw.');
        } catch (\RuntimeException $exception) {
            self::assertStringNotContainsString(FakeProvider::API_KEY, $exception->getMessage());
        }

        $payments = self::findOrder($order)->getPayments()->toArray();
        self::assertSame(['failed'], array_map(static fn ($payment): string => $payment->getStatus()->value, $payments));
        self::assertCount(1, TestLogger::records('critical'));
        self::assertStringNotContainsString(FakeProvider::API_KEY, self::logText());
        self::assertSame([PaymentFailedEvent::class], array_column(EventRecorder::of(PaymentFailedEvent::class), 'class'));
    }

    public function testADisabledMethodCannotBeStarted(): void
    {
        $client = static::createClient();
        $method = self::createFakeMethod($client);
        $client->request('PATCH', $method['@id'], self::ADMIN + ['json' => ['enabled' => false]] + self::MERGE_PATCH);
        $order = self::placeOrder($client);

        $this->expectException(UnprocessableEntityHttpException::class);

        self::startWith($order, 'fake-card', ['outcome' => 'paid']);
    }

    public function testAVerifiedRedirectReturnRecordsTheProvidersOutcomeAndSendsTheBrowserOn(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);
        [$payment] = self::startWith($order, 'fake-card', ['outcome' => 'redirect']);
        $transaction = self::fakeTransaction($payment);
        FakeProvider::settle($transaction, 'paid');

        $response = $client->request('GET', '/payments/' . $payment->getVendorTxCode() . '/return?token=' . FakeProvider::$tokens[$transaction]);

        self::assertResponseStatusCodeSame(302);
        self::assertSame('https://app.example.com/checkout/complete/' . basename($order['@id']) . '?payment=' . $payment->getVendorTxCode() . '&status=succeeded', $response->getHeaders(false)['location'][0]);
        self::assertPrivateNoStore($response->getHeaders(false)['cache-control'][0]);
        self::assertSame('paid', self::readOrder($client, $order['@id'])['state']);
        self::assertSame(['start', 'handleReturn'], FakeProvider::callNames());
    }

    public function testAVerifiedChallengeReturnPostsTheStatusToTheAppWindow(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);
        [$payment] = self::startWith($order, 'fake-card', ['outcome' => 'challenge']);
        $transaction = self::fakeTransaction($payment);
        FakeProvider::settle($transaction, 'declined');

        $response = $client->request('POST', '/payments/' . $payment->getVendorTxCode() . '/return', [
            'headers' => ['Content-Type' => 'application/x-www-form-urlencoded'],
            'extra' => ['parameters' => ['token' => FakeProvider::$tokens[$transaction]]],
        ]);

        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString(\sprintf('window.parent.postMessage({"paymentId":"%s","status":"failed"}, "https://app.example.com");', $payment->getVendorTxCode()), $response->getContent());
        self::assertPrivateNoStore($response->getHeaders()['cache-control'][0]);
        self::assertSame('failed', self::findPayment($payment->getVendorTxCode())->getStatus()->value);
    }

    public function testAReturnNeverTrustsTheQueryString(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);
        [$payment] = self::startWith($order, 'fake-card', ['outcome' => 'redirect']);
        $transaction = self::fakeTransaction($payment);

        $response = $client->request('GET', '/payments/' . $payment->getVendorTxCode() . '/return?status=succeeded&token=' . FakeProvider::$tokens[$transaction]);

        self::assertStringEndsWith('&status=pending', $response->getHeaders(false)['location'][0]);
        self::assertSame('pending', self::findPayment($payment->getVendorTxCode())->getStatus()->value);
    }

    public function testAReturnTheGatewayDoesNotRecogniseIsRefusedWithoutAskingTheProvider(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);
        [$payment] = self::startWith($order, 'fake-card', ['outcome' => 'redirect']);
        FakeProvider::settle(self::fakeTransaction($payment), 'paid');

        $response = $client->request('GET', '/payments/' . $payment->getVendorTxCode() . '/return?token=forged');

        self::assertResponseStatusCodeSame(400);
        self::assertPrivateNoStore($response->getHeaders(false)['cache-control'][0]);
        self::assertSame(['start'], FakeProvider::callNames());
        self::assertSame('pending', self::findPayment($payment->getVendorTxCode())->getStatus()->value);
        $client->request('GET', '/payments/' . self::newKey() . '/return');
        self::assertResponseStatusCodeSame(404);
    }

    public function testARepeatedReturnDoesNotAskTheProviderAgain(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);
        [$payment] = self::startWith($order, 'fake-card', ['outcome' => 'redirect']);
        $transaction = self::fakeTransaction($payment);
        FakeProvider::settle($transaction, 'paid');
        $url = '/payments/' . $payment->getVendorTxCode() . '/return?token=' . FakeProvider::$tokens[$transaction];
        $client->request('GET', $url);

        $response = $client->request('GET', $url);

        self::assertStringEndsWith('&status=succeeded', $response->getHeaders(false)['location'][0]);
        self::assertSame(['start', 'handleReturn'], FakeProvider::callNames());
        self::assertCount(1, EventRecorder::of(OrderPaidEvent::class));
    }

    public function testAnAdminRefundGoesThroughThePaymentsGatewayAndDispatchesTheEvents(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);
        [$payment] = self::startWith($order, 'fake-card', ['outcome' => 'paid']);

        $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => []]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['start', 'refund'], FakeProvider::callNames());
        self::assertSame('fake-refund-' . $payment->getVendorTxCode(), self::findPayment($payment->getVendorTxCode())->getRefundTransactionId());
        self::assertSame([PaymentRefundedEvent::class, OrderRefundedEvent::class], array_values(array_filter(array_column(EventRecorder::all(), 'class'), static fn (string $class): bool => \in_array($class, [PaymentRefundedEvent::class, OrderRefundedEvent::class], true))));
    }

    public function testARefundTheProviderRefusesIsA424AndChangesNothing(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);
        self::startWith($order, 'fake-card', ['outcome' => 'paid']);
        FakeProvider::$refuseRefunds = true;

        $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => []]);

        self::assertResponseStatusCodeSame(424);
        self::assertSame('paid', self::readOrder($client, $order['@id'])['state']);
        self::assertSame([], EventRecorder::of(PaymentRefundedEvent::class));
    }

    private static function assertPrivateNoStore(string $cacheControl): void
    {
        $directives = array_map('trim', explode(',', $cacheControl));
        sort($directives);
        self::assertSame(['no-store', 'private'], $directives);
    }
}
