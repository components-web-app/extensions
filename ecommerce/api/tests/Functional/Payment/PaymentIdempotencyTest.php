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

use ApiPlatform\Test\Client;
use Ramsey\Uuid\Uuid;
use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Event\PaymentStartedEvent;
use Silverback\EcommerceBundle\Tests\Functional\Checkout\CheckoutTrait;
use Silverback\EcommerceBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\EventListener\EventRecorder;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FailAfterStartPaymentProcessor;
use Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment\FakeProvider;
use Symfony\Contracts\HttpClient\ResponseInterface;

class PaymentIdempotencyTest extends FunctionalTestCase
{
    use CheckoutTrait;
    use PaymentMethodTrait;

    public function test_a_payment_the_gateway_refuses_stays_failed_and_a_retry_gets_the_same_refusal(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);
        $key = Uuid::uuid4()->toString();

        $first = self::start($client, $order, 'invalid', $key);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(['failed'], self::paymentStatuses($order));

        $retry = self::start($client, $order, 'invalid', $key);
        self::assertResponseStatusCodeSame(422);
        self::assertSame($first->toArray(false), $retry->toArray(false));
        self::assertSame('true', $retry->getHeaders(false)['idempotent-replayed'][0]);
        self::assertSame(1, self::gatewayStarts());
        self::assertSame(['failed'], self::paymentStatuses($order));
    }

    public function test_a_payment_the_gateway_never_answers_stays_pending_and_a_retry_gets_the_same_error(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);
        $key = Uuid::uuid4()->toString();

        $first = self::start($client, $order, 'unanswered', $key);
        self::assertResponseStatusCodeSame(502);
        self::assertSame(['pending'], self::paymentStatuses($order));

        $retry = self::start($client, $order, 'unanswered', $key);
        self::assertResponseStatusCodeSame(502);
        self::assertSame($first->toArray(false), $retry->toArray(false));
        self::assertSame('true', $retry->getHeaders(false)['idempotent-replayed'][0]);
        self::assertSame(1, self::gatewayStarts());
    }

    public function test_a_retry_of_a_challenged_payment_gets_the_same_challenge(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);
        $key = Uuid::uuid4()->toString();

        $first = self::start($client, $order, 'challenge', $key);
        self::assertResponseStatusCodeSame(201);
        $retry = self::start($client, $order, 'challenge', $key);

        self::assertResponseStatusCodeSame(201);
        self::assertSame($first->toArray(), $retry->toArray());
        self::assertSame('https://acs.fake.test/challenge', $retry->toArray()['action']['url']);
        self::assertSame('true', $retry->getHeaders()['idempotent-replayed'][0]);
        self::assertSame(1, self::gatewayStarts());
    }

    public function test_the_gateway_is_called_with_no_database_transaction_open(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);

        self::start($client, $order, 'paid', Uuid::uuid4()->toString());

        self::assertResponseStatusCodeSame(201);
        $starts = array_values(array_filter(FakeProvider::$calls, static fn (array $call): bool => 'start' === $call['call']));
        self::assertCount(1, $starts);
        self::assertFalse($starts[0]['inTransaction'] ?? null);
    }

    public function test_a_payment_request_rolled_back_after_its_write_calls_no_gateway_and_sends_no_event(): void
    {
        $client = static::createClient();
        self::createFakeMethod($client);
        $order = self::placeOrder($client);
        FailAfterStartPaymentProcessor::$fail = true;

        self::start($client, $order, 'paid', Uuid::uuid4()->toString());

        self::assertResponseStatusCodeSame(500);
        self::assertSame([], self::paymentStatuses($order));
        self::assertSame(0, self::gatewayStarts());
        self::assertSame([], EventRecorder::of(PaymentStartedEvent::class));
    }

    private static function start(Client $client, array $order, string $outcome, string $key): ResponseInterface
    {
        return $client->request('POST', $order['@id'] . '/payments', self::CUSTOMER + [
            'json' => ['method' => 'fake-card', 'payload' => ['outcome' => $outcome]],
            'headers' => ['Idempotency-Key' => $key, 'Accept' => 'application/ld+json'],
        ]);
    }

    /**
     * @return list<string>
     */
    private static function paymentStatuses(array $order): array
    {
        return array_values(array_map(static fn (Payment $payment): string => $payment->getStatus()->value, self::findOrder($order)->getPayments()->toArray()));
    }

    private static function gatewayStarts(): int
    {
        return \count(array_filter(FakeProvider::callNames(), static fn (string $call): bool => 'start' === $call));
    }
}
