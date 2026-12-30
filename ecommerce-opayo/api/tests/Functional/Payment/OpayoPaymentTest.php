<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Functional\Payment;

use Doctrine\DBAL\Connection;
use Ramsey\Uuid\Uuid;
use Silverback\EcommerceBundle\Event\OrderCancelledEvent;
use Silverback\EcommerceBundle\Event\OrderPaidEvent;
use Silverback\EcommerceBundle\Event\OrderRefundedEvent;
use Silverback\EcommerceBundle\Event\PaymentAlertEvent;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceOpayoBundle\Tests\Functional\Checkout\CheckoutTrait;
use Silverback\EcommerceOpayoBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\EventListener\EventRecorder;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Log\TestLogger;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Opayo\OpayoMock;
use Symfony\Component\Workflow\WorkflowInterface;

class OpayoPaymentTest extends FunctionalTestCase
{
    use CheckoutTrait;

    public function testMerchantSessionKeyIsOnlyIssuedForOwnAwaitingPaymentOrder(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        $session = $order['@id'] . '/payments/prepare';
        $body = ['json' => ['method' => 'card']];

        $client->request('POST', $session, self::OTHER_CUSTOMER + $body);
        self::assertResponseStatusCodeSame(404);
        $client->request('POST', $session, $body);
        self::assertResponseStatusCodeSame(404);
        self::assertSame([], OpayoMock::requests());

        OpayoMock::queue(OpayoMock::merchantSessionKey(self::MERCHANT_SESSION_KEY));
        $response = $client->request('POST', $session, self::CUSTOMER + $body);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['method' => 'card', 'clientData' => ['merchantSessionKey' => self::MERCHANT_SESSION_KEY, 'expiry' => '2026-11-23T12:06:40.000+00:00']], array_diff_key($response->toArray(), ['@context' => 1, '@id' => 1, '@type' => 1]));
        $request = OpayoMock::lastRequest();
        self::assertSame(['POST', OpayoMock::HOST . '/merchant-session-keys', ['vendorName' => 'testvendor']], [$request['method'], $request['url'], $request['body']]);
        self::assertSame(['Authorization: Basic ' . base64_encode('test-integration-key:test-integration-password')], $request['headers']['authorization']);

        OpayoMock::queue(OpayoMock::paid(1299));
        self::pay($client, $order);
        $client->request('POST', $session, self::CUSTOMER + $body);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(0, OpayoMock::pending());
    }

    public function testPaymentAmountIsTakenFromTheOrderNotTheRequest(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client, ['bee-pdf' => 1299, 'abc-pdf' => 2499]);
        OpayoMock::queue(OpayoMock::paid(3798));

        self::pay($client, $order, extra: ['amount' => 1, 'currency' => 'GBP']);

        self::assertResponseStatusCodeSame(201);
        $body = OpayoMock::lastRequest()['body'];
        self::assertSame([3798, 'EUR', 'Payment', 'Order ' . $order['number']], [$body['amount'], $body['currency'], $body['transactionType'], $body['description']]);
        self::assertSame('paid', self::readOrder($client, $order['@id'])['state']);
    }

    public function testFrictionlessPaymentMarksPaymentSucceededAndOrderPaid(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::paid(1299));

        $response = self::pay($client, $order);

        self::assertResponseStatusCodeSame(201);
        $outcome = $response->toArray();
        self::assertSame('succeeded', $outcome['status']);
        $request = OpayoMock::lastRequest();
        self::assertSame(['POST', OpayoMock::HOST . '/transactions'], [$request['method'], $request['url']]);
        self::assertSame($outcome['paymentId'], $request['body']['vendorTxCode']);
        self::assertSame(['merchantSessionKey' => self::MERCHANT_SESSION_KEY, 'cardIdentifier' => self::CARD_IDENTIFIER], $request['body']['paymentMethod']['card']);
        self::assertSame(['address1' => '12 St James\'s Square', 'city' => 'London', 'postalCode' => 'SW1Y 4LB', 'country' => 'GB'], $request['body']['billingAddress']);
        self::assertSame(['Ada', 'Lovelace', 'customer@example.com'], [$request['body']['customerFirstName'], $request['body']['customerLastName'], $request['body']['customerEmail']]);

        $read = self::readOrder($client, $order['@id']);
        self::assertSame('paid', $read['state']);
        self::assertNotNull($read['paidAt']);
        self::assertSame([['succeeded', 1299, 'EUR', 'Visa', '0006']], array_map(static fn (array $payment): array => [$payment['status'], $payment['amount'], $payment['currency'], $payment['cardType'], $payment['lastFourDigits']], $read['payments']));
        self::assertSame(OpayoMock::TRANSACTION_ID, self::findPayment($outcome['paymentId'])->getTransactionId());
        self::assertSame([[OrderPaidEvent::class, $order['number'], 'succeeded']], array_map(static fn (array $event): array => array_values($event), EventRecorder::of(OrderPaidEvent::class)));
        self::assertSame([], $client->request('GET', '/baskets/current', self::CUSTOMER)->toArray()['lines']);
    }

    public function testDeclinedPaymentMarksPaymentFailedAndOrderStillAwaitingPayment(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::declined(1299));

        $response = self::pay($client, $order);

        self::assertResponseStatusCodeSame(201);
        $outcome = $response->toArray();
        self::assertSame(['failed', 'The Authorisation was Declined by the bank.'], [$outcome['status'], $outcome['statusDetail']]);
        self::assertSame('awaiting_payment', self::readOrder($client, $order['@id'])['state']);
        self::assertSame('2000', self::findPayment($outcome['paymentId'])->getStatusCode());

        OpayoMock::queue(OpayoMock::paid(1299));
        self::assertSame('succeeded', self::pay($client, $order)->toArray()['status']);
        self::assertSame(['failed', 'succeeded'], array_column(self::readOrder($client, $order['@id'])['payments'], 'status'));
    }

    public function testOpayoValidationErrorsAreReturnedAs422FieldErrors(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::validationErrors());

        $response = self::pay($client, $order);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(
            [['payload.cardIdentifier', 'Your card details have expired. Please enter them again.']],
            array_map(static fn (array $violation): array => [$violation['propertyPath'], $violation['message']], $response->toArray(false)['violations']),
        );
        $read = self::readOrder($client, $order['@id']);
        self::assertSame(['awaiting_payment', ['failed']], [$read['state'], array_column($read['payments'], 'status')]);
    }

    public function testInvalidBrowserDataIsRefusedBeforeOpayoIsCalled(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);

        self::pay($client, $order, extra: ['browser' => ['colorDepth' => 31, 'language' => 'not a language'] + self::BROWSER]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], OpayoMock::requests());
        self::assertSame([], self::readOrder($client, $order['@id'])['payments']);
    }

    public function test3dsRequiredResponseReturnsAChallengeAction(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::challenge(1299));

        $response = self::pay($client, $order);

        self::assertResponseStatusCodeSame(201);
        $outcome = $response->toArray();
        self::assertSame(['paymentId', 'status', 'statusDetail', 'action'], array_values(array_filter(array_keys($outcome), static fn (string $key): bool => !str_starts_with($key, '@'))));
        self::assertSame('challenge', $outcome['status']);
        self::assertSame(['type' => 'challenge', 'url' => 'https://acs.example.com/challenge', 'fields' => ['creq' => 'eyJtZXNzYWdlVHlwZSI6IkNSZXEifQ', 'threeDSSessionData' => $outcome['paymentId']], 'data' => []], $outcome['action']);
        $sca = OpayoMock::lastRequest()['body']['strongCustomerAuthentication'];
        self::assertSame([
            'website' => 'https://app.example.com',
            'notificationURL' => 'http://example.com/payments/' . $outcome['paymentId'] . '/return',
            'browserAcceptHeader' => 'application/ld+json',
            'browserJavascriptEnabled' => true,
            'browserJavaEnabled' => false,
            'browserLanguage' => 'en-GB',
            'browserColorDepth' => 24,
            'browserScreenHeight' => '1080',
            'browserScreenWidth' => '1920',
            'browserTZ' => '-60',
            'browserUserAgent' => 'Mozilla/5.0 (Macintosh) Test',
            'challengeWindowSize' => 'Small',
            'threeDSRequestorChallengeInd' => '02',
            'requestSCAExemption' => false,
            'transType' => 'GoodsAndServicePurchase',
            'threeDSRequestorDecReqInd' => 'N',
        ], array_diff_key($sca, ['browserIP' => true]));
        self::assertNotEmpty($sca['browserIP']);
        self::assertSame('awaiting_payment', self::readOrder($client, $order['@id'])['state']);
    }

    public function testA3ds1ResponseFailsThePayment(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::threeDsVersionOne());

        $outcome = self::pay($client, $order)->toArray();

        self::assertSame(['failed', 'This card needs 3-D Secure version 1, which is no longer supported.'], [$outcome['status'], $outcome['statusDetail']]);
        self::assertNull($outcome['action']);
        self::assertSame('awaiting_payment', self::readOrder($client, $order['@id'])['state']);
    }

    public function test3dsNotificationCompletesChallengeAndMarksOrderPaid(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::challenge(1299));
        $paymentId = self::pay($client, $order)->toArray()['paymentId'];
        OpayoMock::queue(OpayoMock::paid(1299));

        $response = self::notifyThreeDs($client, $paymentId);

        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString(\sprintf('window.parent.postMessage({"paymentId":"%s","status":"succeeded"}, "https://app.example.com");', $paymentId), $response->getContent());
        $request = OpayoMock::lastRequest();
        self::assertSame(['POST', OpayoMock::HOST . '/transactions/' . OpayoMock::TRANSACTION_ID . '/3d-secure-challenge', ['cRes' => self::C_RES]], [$request['method'], $request['url'], $request['body']]);
        self::assertSame('paid', self::readOrder($client, $order['@id'])['state']);
        self::assertCount(1, EventRecorder::of(OrderPaidEvent::class));
    }

    public function testTheOld3dsAddressIsNeverKeptByASharedCache(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::challenge(1299));
        $paymentId = self::pay($client, $order)->toArray()['paymentId'];
        OpayoMock::queue(OpayoMock::paid(1299));

        $response = self::notifyThreeDs($client, $paymentId);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('no-store, private', $response->getHeaders()['cache-control'][0]);
    }

    public function testA3dsResultPostedToTheGenericReturnUrlCompletesTheChallenge(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::challenge(1299));
        $paymentId = self::pay($client, $order)->toArray()['paymentId'];
        OpayoMock::queue(OpayoMock::paid(1299));

        $response = self::notifyThreeDs($client, $paymentId, path: '/return');

        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString(\sprintf('window.parent.postMessage({"paymentId":"%s","status":"succeeded"}, "https://app.example.com");', $paymentId), $response->getContent());
        self::assertSame('no-store, private', $response->getHeaders()['cache-control'][0]);
        self::assertSame('paid', self::readOrder($client, $order['@id'])['state']);
        self::assertCount(1, EventRecorder::of(OrderPaidEvent::class));
    }

    public function testA3dsResultForAnotherPaymentIsRefusedAtTheGenericReturnUrl(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::challenge(1299));
        $paymentId = self::pay($client, $order)->toArray()['paymentId'];

        self::notifyThreeDs($client, $paymentId, '00000000-0000-4000-8000-000000000000', path: '/return');

        self::assertResponseStatusCodeSame(400);
        self::assertSame(1, \count(OpayoMock::requests()));
        self::assertSame('challenge', self::findPayment($paymentId)->getStatus()->value);
    }

    public function test3dsNotificationTwiceDoesNotPayTwice(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::challenge(1299));
        $paymentId = self::pay($client, $order)->toArray()['paymentId'];
        OpayoMock::queue(OpayoMock::paid(1299));
        self::notifyThreeDs($client, $paymentId);

        $response = self::notifyThreeDs($client, $paymentId);

        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString('"status":"succeeded"', $response->getContent());
        self::assertCount(2, OpayoMock::requests());
        self::assertCount(1, EventRecorder::of(OrderPaidEvent::class));
        self::assertSame(['succeeded'], array_column(self::readOrder($client, $order['@id'])['payments'], 'status'));
    }

    public function test3dsNotificationForPaymentNotInChallengeIsRejected(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::paid(1299));
        $paymentId = self::pay($client, $order)->toArray()['paymentId'];

        self::notifyThreeDs($client, $paymentId);
        self::assertResponseStatusCodeSame(409);

        $other = self::placeOrder($client, ['other-pdf' => 999], self::OTHER_CUSTOMER);
        OpayoMock::queue(OpayoMock::challenge(999));
        $challenged = self::pay($client, $other, self::OTHER_CUSTOMER)->toArray()['paymentId'];
        self::notifyThreeDs($client, $challenged, $paymentId);
        self::assertResponseStatusCodeSame(400);
        self::notifyThreeDs($client, '00000000-0000-4000-8000-000000000000');
        self::assertResponseStatusCodeSame(404);

        self::assertCount(2, OpayoMock::requests());
        self::assertSame('challenge', self::findPayment($challenged)->getStatus()->value);
    }

    public function test3dsNotificationPagePostsStatusToAppOriginOnly(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::challenge(1299));
        $paymentId = self::pay($client, $order)->toArray()['paymentId'];
        OpayoMock::queue(OpayoMock::declined(1299));

        $response = self::notifyThreeDs($client, $paymentId);

        $page = $response->getContent();
        self::assertSame(1, preg_match('#<script>(.*)</script>#', $page, $script));
        self::assertSame(\sprintf('window.parent.postMessage({"paymentId":"%s","status":"failed"}, "https://app.example.com");', $paymentId), $script[1]);
        self::assertStringNotContainsString('*', $script[1]);
        self::assertStringNotContainsString(OpayoMock::TRANSACTION_ID, $page);
        self::assertStringNotContainsString('Declined', $page);
        $headers = $response->getHeaders();
        self::assertStringStartsWith('text/html', $headers['content-type'][0]);
        self::assertSame(\sprintf("default-src 'none'; script-src 'sha256-%s'; frame-ancestors https://app.example.com", base64_encode(hash('sha256', $script[1], true))), $headers['content-security-policy'][0]);
        self::assertStringContainsString('no-store', $headers['cache-control'][0]);
        self::assertSame('awaiting_payment', self::readOrder($client, $order['@id'])['state']);
    }

    public function testSecondPaymentWhileOneIsPendingIsAConflict(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::challenge(1299));
        self::pay($client, $order);

        self::pay($client, $order);

        self::assertResponseStatusCodeSame(409);
        self::assertCount(1, OpayoMock::requests());
        self::assertSame(['challenge'], array_column(self::readOrder($client, $order['@id'])['payments'], 'status'));
    }

    public function testPaymentWithSameIdempotencyKeyReturnsTheSameOutcome(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::challenge(1299));
        $key = Uuid::uuid4()->toString();
        $first = self::pay($client, $order, idempotencyKey: $key)->toArray();

        $second = self::pay($client, $order, idempotencyKey: $key);

        self::assertResponseStatusCodeSame(201);
        self::assertSame($first, $second->toArray());
        self::assertSame('true', $second->getHeaders()['idempotent-replayed'][0]);
        self::assertCount(1, OpayoMock::requests());
    }

    public function testEveryOpayoRequestGivesUpWellWithinAMinute(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::challenge(1299));

        self::pay($client, $order);

        self::assertNotSame([], OpayoMock::requests());
        foreach (OpayoMock::requests() as $request) {
            self::assertGreaterThan(0, $request['maxDuration']);
            self::assertLessThanOrEqual(30, $request['maxDuration']);
        }
    }

    public function testPaymentForPaidOrderIsAConflict(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::paid(1299));
        self::pay($client, $order);

        self::pay($client, $order);

        self::assertResponseStatusCodeSame(409);
        self::assertCount(1, OpayoMock::requests());
    }

    public function testPaymentForAnotherCustomersOrderIsNotFound(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);

        self::pay($client, $order, self::OTHER_CUSTOMER);
        self::assertResponseStatusCodeSame(404);
        self::pay($client, $order, self::ADMIN);
        self::assertResponseStatusCodeSame(404);

        self::assertSame([], OpayoMock::requests());
    }

    public function testGatewayAmountMismatchFailsThePayment(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::paid(1));

        $outcome = self::pay($client, $order)->toArray();

        self::assertSame(['failed', 'The amount taken did not match the order.'], [$outcome['status'], $outcome['statusDetail']]);
        self::assertSame('awaiting_payment', self::readOrder($client, $order['@id'])['state']);
        self::assertSame([PaymentAlertEvent::AMOUNT_MISMATCH], array_column(EventRecorder::of(PaymentAlertEvent::class), 'detail'));
        self::assertSame([], EventRecorder::of(OrderPaidEvent::class));
        self::assertCount(1, TestLogger::records('critical'));
    }

    public function testAPaymentThatCannotBeSentIsFailedSoTheCustomerCanTryAgain(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);

        $_SERVER['TEST_APP_ORIGIN'] = 'https://app.example.com/shop/';
        try {
            self::pay($client, $order);
        } finally {
            unset($_SERVER['TEST_APP_ORIGIN']);
        }

        self::assertResponseStatusCodeSame(500);
        self::assertSame([], OpayoMock::requests());
        $payments = self::findOrder($order)->getPayments()->toArray();
        self::assertSame(['failed'], array_map(static fn ($payment): string => $payment->getStatus()->value, $payments));
        self::assertNotNull($payments[0]->getCompletedAt());
        $critical = array_values(array_filter(TestLogger::records('critical'), static fn (array $record): bool => ($record['context']['payment'] ?? null) === $payments[0]->getVendorTxCode()));
        self::assertCount(1, $critical);
        self::assertInstanceOf(\LogicException::class, $critical[0]['context']['exception']);

        OpayoMock::queue(OpayoMock::paid(1299));
        self::assertSame('succeeded', self::pay($client, $order)->toArray()['status']);
        self::assertSame('paid', self::readOrder($client, $order['@id'])['state']);
    }

    public function testAnUnreachableGatewayLeavesThePaymentPending(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::serverError());

        self::pay($client, $order);

        self::assertResponseStatusCodeSame(502);
        self::assertSame(['awaiting_payment', ['pending']], [self::readOrder($client, $order['@id'])['state'], array_column(self::readOrder($client, $order['@id'])['payments'], 'status')]);
        self::pay($client, $order);
        self::assertResponseStatusCodeSame(409);
    }

    public function testAPaymentWhoseConfirmationLookupWaitsForAChallengeStaysPending(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::json(201, ['transactionId' => OpayoMock::TRANSACTION_ID, 'status' => 'Ok', 'statusCode' => '0000']), OpayoMock::stillChallenging());

        self::pay($client, $order);

        self::assertResponseStatusCodeSame(502);
        self::assertSame(['pending'], array_column(self::readOrder($client, $order['@id'])['payments'], 'status'));
    }

    public function testChangingTheBasketDoesNotCancelAnOrderWithAPaymentInFlight(): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, self::createVariant($client, 'bee-pdf', 1299), 1, self::CUSTOMER);
        $order = self::checkout($client)->toArray();
        OpayoMock::queue(OpayoMock::challenge(1299));
        $paymentId = self::pay($client, $order)->toArray()['paymentId'];

        self::addLine($client, $basket, self::createVariant($client, 'abc-pdf', 2499), 1, self::CUSTOMER);

        self::assertSame('awaiting_payment', self::readOrder($client, $order['@id'])['state']);
        OpayoMock::queue(OpayoMock::declined(1299));
        self::notifyThreeDs($client, $paymentId);
        self::assertSame('cancelled', self::readOrder($client, $order['@id'])['state']);
        self::assertSame([OrderCancelledEvent::BASKET_CHANGED], array_column(EventRecorder::of(OrderCancelledEvent::class), 'detail'));
    }

    public function testAPaymentInFlightThatSucceedsAfterTheBasketChangedStillPaysTheOrder(): void
    {
        $client = static::createClient();
        $basket = self::createBasket($client, self::CUSTOMER);
        $line = self::addLine($client, $basket, self::createVariant($client, 'bee-pdf', 1299), 1, self::CUSTOMER);
        self::addLine($client, $basket, self::createVariant($client, 'abc-pdf', 2499), 1, self::CUSTOMER);
        $order = self::checkout($client)->toArray();
        OpayoMock::queue(OpayoMock::challenge(3798));
        $paymentId = self::pay($client, $order)->toArray()['paymentId'];
        $client->request('DELETE', $line['@id'], self::CUSTOMER);
        self::addLine($client, $basket, self::createVariant($client, 'tide-pdf', 799), 1, self::CUSTOMER);

        OpayoMock::queue(OpayoMock::paid(3798));
        self::notifyThreeDs($client, $paymentId);

        self::assertSame('paid', self::readOrder($client, $order['@id'])['state']);
        self::assertSame(['tide-pdf'], array_column($client->request('GET', $basket['@id'], self::CUSTOMER)->toArray()['lines'], 'title'));
    }

    public function testALateSuccessOnACancelledOrderIsRefundedAndAlerted(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::challenge(1299));
        $paymentId = self::pay($client, $order)->toArray()['paymentId'];
        $entity = self::findOrder($order);
        $workflow = static::getContainer()->get('state_machine.ecommerce_order');
        \assert($workflow instanceof WorkflowInterface);
        $workflow->apply($entity, OrderState::CANCEL);
        self::entityManager()->flush();
        OpayoMock::queue(OpayoMock::paid(1299), OpayoMock::refunded(1299));

        $response = self::notifyThreeDs($client, $paymentId);

        self::assertStringContainsString('"status":"refunded"', $response->getContent());
        $refund = OpayoMock::lastRequest();
        self::assertSame(['Refund', OpayoMock::TRANSACTION_ID, 1299], [$refund['body']['transactionType'], $refund['body']['referenceTransactionId'], $refund['body']['amount']]);
        $read = self::readOrder($client, $order['@id']);
        self::assertSame(['cancelled', ['refunded']], [$read['state'], array_column($read['payments'], 'status')]);
        self::assertSame([PaymentAlertEvent::LATE_SUCCESS_REFUNDED], array_column(EventRecorder::of(PaymentAlertEvent::class), 'detail'));
        self::assertSame([], EventRecorder::of(OrderPaidEvent::class));
        self::assertCount(1, TestLogger::records('critical'));
    }

    public function testRefundMarksPaymentAndOrderRefunded(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::paid(1299));
        self::pay($client, $order);

        $client->request('POST', $order['@id'] . '/refund', self::CUSTOMER + ['json' => []]);
        self::assertResponseStatusCodeSame(403);

        OpayoMock::queue(OpayoMock::refunded(1299));
        $response = $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => []]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame('refunded', $response->toArray()['state']);
        $refund = OpayoMock::lastRequest()['body'];
        self::assertSame(['Refund', OpayoMock::TRANSACTION_ID, 1299], [$refund['transactionType'], $refund['referenceTransactionId'], $refund['amount']]);
        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $refund['vendorTxCode']);
        $read = self::readOrder($client, $order['@id']);
        self::assertSame(['refunded', ['refunded']], [$read['state'], array_column($read['payments'], 'status')]);
        self::assertNotNull($read['refundedAt']);
        self::assertSame([[OrderRefundedEvent::class, $order['number'], 'refunded']], array_map(static fn (array $event): array => array_values($event), EventRecorder::of(OrderRefundedEvent::class)));

        $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => []]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(0, OpayoMock::pending());
    }

    public function testARefundOpayoRefusesOrDoesNotAnswerGivesItsReasonAndCanThenBeRecordedOnly(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::paid(1299));
        self::pay($client, $order);

        OpayoMock::queue(OpayoMock::json(400, ['statusCode' => '4005', 'statusDetail' => 'The refund amount is more than the original transaction amount.', 'status' => 'Rejected']));
        $refused = $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => ['refundedTotal' => 0]]);
        self::assertResponseStatusCodeSame(424);
        self::assertStringContainsString('The refund amount is more than the original transaction amount.', $refused->toArray(false)['detail']);

        OpayoMock::queue(OpayoMock::serverError());
        $unanswered = $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => ['refundedTotal' => 0]]);
        self::assertResponseStatusCodeSame(424);
        self::assertStringContainsString('Check with the payment provider', $unanswered->toArray(false)['detail']);
        self::assertSame(0, OpayoMock::pending());

        $requests = \count(OpayoMock::requests());
        $client->request('POST', $order['@id'] . '/refund', self::ADMIN + ['json' => ['refundedTotal' => 0, 'recordOnly' => true, 'reason' => 'Refunded in MyOpayo']]);

        self::assertResponseStatusCodeSame(200);
        self::assertCount($requests, OpayoMock::requests());
        $read = self::readOrder($client, $order['@id'], self::ADMIN);
        self::assertSame(['refunded', ['refunded']], [$read['state'], array_column($read['payments'], 'status')]);
        self::assertSame([[true, 'admin']], array_map(static fn (array $refund): array => [$refund['recordedOnly'], $refund['recordedBy']], $read['refunds']));
    }

    public function testCardSecretsAreNeverPersistedOrLogged(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(
            OpayoMock::merchantSessionKey(self::MERCHANT_SESSION_KEY),
            OpayoMock::validationErrors(),
            OpayoMock::declined(1299),
            OpayoMock::serverError(),
        );
        $client->request('POST', $order['@id'] . '/payments/prepare', self::CUSTOMER + ['json' => ['method' => 'card']]);
        self::pay($client, $order);
        self::pay($client, $order);
        self::pay($client, $order);
        $other = self::placeOrder($client, ['other-pdf' => 999], self::OTHER_CUSTOMER);
        OpayoMock::queue(OpayoMock::challenge(999), OpayoMock::paid(999));
        $paymentId = self::pay($client, $other, self::OTHER_CUSTOMER)->toArray()['paymentId'];
        self::notifyThreeDs($client, $paymentId);
        self::assertSame(0, OpayoMock::pending());

        $secrets = [self::MERCHANT_SESSION_KEY, self::CARD_IDENTIFIER, self::C_RES, 'test-integration-password', base64_encode('test-integration-key:test-integration-password')];
        $logs = json_encode(TestLogger::records(), \JSON_THROW_ON_ERROR | \JSON_PARTIAL_OUTPUT_ON_ERROR);
        $connection = static::getContainer()->get('doctrine.dbal.default_connection');
        \assert($connection instanceof Connection);
        $rows = [];
        foreach ($connection->createSchemaManager()->listTableNames() as $table) {
            $rows[$table] = $connection->fetchAllAssociative('SELECT * FROM ' . $table);
        }
        $database = json_encode($rows, \JSON_THROW_ON_ERROR | \JSON_PARTIAL_OUTPUT_ON_ERROR);
        self::assertNotSame([], TestLogger::records());
        self::assertArrayHasKey('ecommerce_payment', $rows);
        foreach ($secrets as $secret) {
            self::assertStringNotContainsString($secret, $logs);
            self::assertStringNotContainsString($secret, $database);
        }
    }
}
