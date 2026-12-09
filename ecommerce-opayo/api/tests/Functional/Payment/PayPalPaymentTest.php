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

use ApiPlatform\Test\Client;
use PHPUnit\Framework\Attributes\DataProvider;
use Ramsey\Uuid\Uuid;
use Silverback\EcommerceBundle\Event\OrderPaidEvent;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceOpayoBundle\Tests\Functional\Checkout\CheckoutTrait;
use Silverback\EcommerceOpayoBundle\Tests\Functional\FunctionalTestCase;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\EventListener\EventRecorder;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Log\TestLogger;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Opayo\OpayoMock;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\HttpClient\ResponseInterface;

class PayPalPaymentTest extends FunctionalTestCase
{
    use CheckoutTrait;

    private const string REDIRECT_URL = 'https://www.sandbox.paypal.com/checkoutnow?token=7A745039NY355690Y';
    private const string OTHER_TRANSACTION_ID = 'E1B2C3D4-0000-1111-2222-333344445555';

    public function testStartingAPaypalPaymentReturnsARedirectAction(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::merchantSessionKey(self::MERCHANT_SESSION_KEY), OpayoMock::payPalRedirect());

        $response = self::startPayPal($client, $order);

        self::assertResponseStatusCodeSame(201);
        $outcome = $response->toArray();
        self::assertSame(['paymentId', 'status', 'statusDetail', 'action'], self::keys($outcome));
        self::assertSame(['pending', ['type' => 'redirect', 'url' => self::REDIRECT_URL, 'fields' => [], 'data' => []]], [$outcome['status'], $outcome['action']]);

        [$session, $transaction] = OpayoMock::requests();
        self::assertSame(['POST', OpayoMock::HOST . '/merchant-session-keys'], [$session['method'], $session['url']]);
        self::assertSame(['POST', OpayoMock::HOST . '/transactions'], [$transaction['method'], $transaction['url']]);
        self::assertSame([
            'transactionType' => 'Payment',
            'paymentMethod' => ['paypal' => [
                'merchantSessionKey' => self::MERCHANT_SESSION_KEY,
                'callbackUrl' => 'http://example.com/payments/' . $outcome['paymentId'] . '/return',
            ]],
            'vendorTxCode' => $outcome['paymentId'],
            'amount' => 1299,
            'currency' => 'EUR',
            'description' => 'Order ' . $order['number'],
            'customerFirstName' => 'Ada',
            'customerLastName' => 'Lovelace',
        ], $transaction['body']);

        $payment = self::findPayment($outcome['paymentId']);
        self::assertSame([PaymentMethodKind::PayPal, 'PayPal', OpayoMock::TRANSACTION_ID], [$payment->getKind(), $payment->getCardType(), $payment->getTransactionId()]);
        $read = self::readOrder($client, $order['@id']);
        self::assertSame(['awaiting_payment', [['pending', 'paypal']]], [$read['state'], array_map(static fn (array $payment): array => [$payment['status'], $payment['kind']], $read['payments'])]);
    }

    public function testACardPaymentHasNoAction(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::paid(1299));

        $outcome = self::pay($client, $order)->toArray();

        self::assertSame('succeeded', $outcome['status']);
        self::assertNull($outcome['action']);
        self::assertSame([['card', 'Visa']], array_map(static fn (array $payment): array => [$payment['kind'], $payment['cardType']], self::readOrder($client, $order['@id'])['payments']));
    }

    public function testAnUnknownPaymentMethodIsRefused(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);

        $response = self::startPayPal($client, $order, ['method' => 'bitcoin']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['method'], array_column($response->toArray(false)['violations'], 'propertyPath'));
        self::assertSame([], OpayoMock::requests());
    }

    public function testPaypalNeedsTheImmediateAccessAgreementForDownloads(): void
    {
        $client = static::createClient();
        $product = self::postProduct($client, ['title' => 'BEE', 'active' => true]);
        $variant = self::postAsAdmin($client, '/product_variants', ['product' => $product['@id'], 'sku' => 'bee-pdf', 'format' => 'PDF', 'price' => 1299, 'filePath' => 'ebooks/bee.pdf']);
        $basket = self::createBasket($client, self::CUSTOMER);
        self::addLine($client, $basket, $variant, 1, self::CUSTOMER);
        $order = self::checkout($client)->toArray();

        $response = self::startPayPal($client, $order, ['immediateAccessConsent' => false]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['immediateAccessConsent'], array_column($response->toArray(false)['violations'], 'propertyPath'));
        self::assertSame([], OpayoMock::requests());
        self::assertSame([], self::readOrder($client, $order['@id'])['payments']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int, string}>
     */
    public static function refusals(): iterable
    {
        yield 'an error' => [['description' => 'Vendor not enrolled with this wallet type', 'code' => 1030], 500, 'HTTP 500, 1030: Vendor not enrolled with this wallet type'];
        yield 'field errors' => [['errors' => [['code' => 1009, 'property' => 'paymentMethod.paypal.callbackUrl', 'description' => 'The value is not valid']]], 422, 'HTTP 422, 1009: The value is not valid (paymentMethod.paypal.callbackUrl)'];
        yield 'a status' => [['status' => 'Invalid', 'statusCode' => '4020', 'statusDetail' => 'Information received from an invalid IP address.'], 201, 'HTTP 201, 4020: Information received from an invalid IP address.'];
    }

    /**
     * @param array<string, mixed> $answer
     */
    #[DataProvider('refusals')]
    public function testOnlyAdminsSeeWhyOpayoRefusedAPaypalPayment(array $answer, int $status, string $message): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::merchantSessionKey(self::MERCHANT_SESSION_KEY), OpayoMock::json($status, $answer));

        self::startPayPal($client, $order);

        self::assertStringNotContainsString('gatewayMessage', (string) $client->getResponse()?->getContent());
        self::assertArrayNotHasKey('gatewayMessage', self::readOrder($client, $order['@id'])['payments'][0]);
        $payment = $client->request('GET', $order['@id'], self::ADMIN)->toArray()['payments'][0];
        self::assertSame(['failed', $message], [$payment['status'], $payment['gatewayMessage']]);
    }

    public function testPaypalThatCannotBeStartedFailsThePaymentSoTheCustomerCanTryAgain(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::merchantSessionKey(self::MERCHANT_SESSION_KEY), OpayoMock::walletNotEnrolled());

        $outcome = self::startPayPal($client, $order)->toArray();

        self::assertResponseStatusCodeSame(201);
        self::assertSame(['failed', 'The payment could not be started. Try again, or choose another way to pay.'], [$outcome['status'], $outcome['statusDetail']]);
        self::assertNull($outcome['action']);
        self::assertSame(['Opayo did not start the PayPal payment, so it was failed.'], array_column(TestLogger::records('error'), 'message'));

        OpayoMock::queue(OpayoMock::paid(1299));
        self::assertSame('succeeded', self::pay($client, $order)->toArray()['status']);
    }

    public function testPaypalWithoutAMerchantSessionKeyFailsThePayment(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::serverError());

        $outcome = self::startPayPal($client, $order)->toArray();

        self::assertSame('failed', $outcome['status']);
        self::assertCount(1, OpayoMock::requests());
    }

    public function testAnInsecurePaypalRedirectUrlFailsThePayment(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::merchantSessionKey(self::MERCHANT_SESSION_KEY), OpayoMock::payPalRedirect('http://www.sandbox.paypal.com/checkoutnow?token=abc'));

        $outcome = self::startPayPal($client, $order)->toArray();

        self::assertSame('failed', $outcome['status']);
        self::assertNull($outcome['action']);
    }

    public function testASuccessfulReturnFromPaypalMarksTheOrderPaid(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        $paymentId = self::startedPayPal($client, $order);
        OpayoMock::queue(OpayoMock::payPalPaid(1299));

        $response = self::returnFromPayPal($client, $paymentId);

        self::assertResponseStatusCodeSame(302);
        self::assertSame('https://app.example.com/checkout/complete/' . basename($order['@id']) . '?payment=' . $paymentId . '&status=succeeded', $response->getHeaders(false)['location'][0]);
        self::assertSame('no-store, private', $response->getHeaders(false)['cache-control'][0]);
        $lookup = OpayoMock::lastRequest();
        self::assertSame(['GET', OpayoMock::HOST . '/transactions/' . OpayoMock::TRANSACTION_ID], [$lookup['method'], $lookup['url']]);
        $read = self::readOrder($client, $order['@id']);
        self::assertSame('paid', $read['state']);
        self::assertSame([['succeeded', 'paypal', 'PayPal']], array_map(static fn (array $payment): array => [$payment['status'], $payment['kind'], $payment['cardType']], $read['payments']));
        self::assertSame([[OrderPaidEvent::class, $order['number'], 'succeeded']], array_map(static fn (array $event): array => array_values($event), EventRecorder::of(OrderPaidEvent::class)));
        self::assertSame([], $client->request('GET', '/baskets/current', self::CUSTOMER)->toArray()['lines']);
    }

    public function testTheReceiptNamesPaypal(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        $paymentId = self::startedPayPal($client, $order);
        OpayoMock::queue(OpayoMock::payPalPaid(1299));
        self::returnFromPayPal($client, $paymentId);

        $receipt = $client->request('GET', $order['@id'] . '/receipt', self::CUSTOMER)->toArray();

        self::assertSame(['cardType' => 'PayPal', 'lastFourDigits' => null], $receipt['payment']);
    }

    public function testTheAdminOrderEmailNamesPaypalWithoutCardDigits(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        $paymentId = self::startedPayPal($client, $order);
        OpayoMock::queue(OpayoMock::payPalPaid(1299));

        self::returnFromPayPal($client, $paymentId);

        $emails = array_values(array_filter(self::lastEmails(), static fn (object $message): bool => $message instanceof Email && \in_array('orders@example.com', array_map(static fn (Address $to): string => $to->getAddress(), $message->getTo()), true)));
        self::assertCount(1, $emails);
        foreach ([(string) $emails[0]->getTextBody(), (string) $emails[0]->getHtmlBody()] as $body) {
            self::assertStringContainsString('Paid with: PayPal', $body);
            self::assertStringNotContainsString('ending', $body);
        }
    }

    public function testACancelledOrDeclinedReturnLeavesTheOrderUnpaidForAnotherTry(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        $paymentId = self::startedPayPal($client, $order);
        OpayoMock::queue(OpayoMock::payPalCancelled(1299));

        $response = self::returnFromPayPal($client, $paymentId);

        self::assertResponseStatusCodeSame(302);
        self::assertStringEndsWith('?payment=' . $paymentId . '&status=failed', $response->getHeaders(false)['location'][0]);
        self::assertSame('awaiting_payment', self::readOrder($client, $order['@id'])['state']);
        self::assertSame([], EventRecorder::of(OrderPaidEvent::class));

        $retry = self::startedPayPal($client, $order);
        self::assertNotSame($paymentId, $retry);
    }

    public function testAReturnTheGatewayHasNoAnswerForYetLeavesThePaymentPending(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        $paymentId = self::startedPayPal($client, $order);
        OpayoMock::queue(OpayoMock::serverError());

        $response = self::returnFromPayPal($client, $paymentId);

        self::assertStringEndsWith('&status=pending', $response->getHeaders(false)['location'][0]);
        self::assertSame('pending', self::findPayment($paymentId)->getStatus()->value);
    }

    public function testAReturnWithAForgedOrMismatchedTransactionIdIsRejected(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        $paymentId = self::startedPayPal($client, $order);
        $other = self::placeOrder($client, ['other-pdf' => 999], self::OTHER_CUSTOMER);
        OpayoMock::queue(OpayoMock::merchantSessionKey(self::MERCHANT_SESSION_KEY), OpayoMock::payPalRedirect(transactionId: self::OTHER_TRANSACTION_ID));
        $otherPaymentId = self::startPayPal($client, $other, auth: self::OTHER_CUSTOMER)->toArray()['paymentId'];
        $requests = \count(OpayoMock::requests());

        self::returnFromPayPal($client, $paymentId, self::OTHER_TRANSACTION_ID);
        self::assertResponseStatusCodeSame(400);
        self::returnFromPayPal($client, $otherPaymentId, OpayoMock::TRANSACTION_ID);
        self::assertResponseStatusCodeSame(400);
        self::returnFromPayPal($client, Uuid::uuid4()->toString());
        self::assertResponseStatusCodeSame(404);

        self::assertCount($requests, OpayoMock::requests());
        self::assertSame(['pending', 'pending'], [self::findPayment($paymentId)->getStatus()->value, self::findPayment($otherPaymentId)->getStatus()->value]);
    }

    public function testAReturnWithoutATransactionIdLooksUpThePaymentsOwnTransaction(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        $paymentId = self::startedPayPal($client, $order);
        OpayoMock::queue(OpayoMock::payPalCancelled(1299));

        $response = $client->request('GET', '/payments/' . $paymentId . '/return');

        self::assertStringEndsWith('&status=failed', $response->getHeaders(false)['location'][0]);
        self::assertSame(OpayoMock::HOST . '/transactions/' . OpayoMock::TRANSACTION_ID, OpayoMock::lastRequest()['url']);
    }

    public function testAReturnForACardPaymentIsRejected(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        OpayoMock::queue(OpayoMock::challenge(1299));
        $paymentId = self::pay($client, $order)->toArray()['paymentId'];

        self::returnFromPayPal($client, $paymentId);

        self::assertResponseStatusCodeSame(400);
        self::assertCount(1, OpayoMock::requests());
        self::assertSame('challenge', self::findPayment($paymentId)->getStatus()->value);
    }

    public function testARepeatedReturnDoesNothingMore(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        $paymentId = self::startedPayPal($client, $order);
        OpayoMock::queue(OpayoMock::payPalPaid(1299));
        self::returnFromPayPal($client, $paymentId);
        $requests = \count(OpayoMock::requests());

        $response = self::returnFromPayPal($client, $paymentId);

        self::assertResponseStatusCodeSame(302);
        self::assertStringEndsWith('&status=succeeded', $response->getHeaders(false)['location'][0]);
        self::assertCount($requests, OpayoMock::requests());
        self::assertCount(1, EventRecorder::of(OrderPaidEvent::class));
        self::assertSame(['succeeded'], array_column(self::readOrder($client, $order['@id'])['payments'], 'status'));
    }

    public function testAPaypalAmountThatDoesNotMatchTheOrderIsNotAccepted(): void
    {
        $client = static::createClient();
        $order = self::placeOrder($client);
        $paymentId = self::startedPayPal($client, $order);
        OpayoMock::queue(OpayoMock::payPalPaid(1));

        $response = self::returnFromPayPal($client, $paymentId);

        self::assertStringEndsWith('&status=failed', $response->getHeaders(false)['location'][0]);
        self::assertSame('awaiting_payment', self::readOrder($client, $order['@id'])['state']);
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $extra
     * @param array<string, mixed> $auth
     */
    private static function startPayPal(Client $client, array $order, array $extra = [], array $auth = self::CUSTOMER): ResponseInterface
    {
        return $client->request('POST', $order['@id'] . '/payments', $auth + [
            'json' => $extra + ['method' => 'paypal', 'immediateAccessConsent' => true],
            'headers' => ['Idempotency-Key' => Uuid::uuid4()->toString(), 'Accept' => 'application/ld+json'],
        ]);
    }

    /**
     * @param array<string, mixed> $order
     */
    private static function startedPayPal(Client $client, array $order): string
    {
        OpayoMock::queue(OpayoMock::merchantSessionKey(self::MERCHANT_SESSION_KEY), OpayoMock::payPalRedirect());
        $response = self::startPayPal($client, $order);
        self::assertResponseStatusCodeSame(201);

        return $response->toArray()['paymentId'];
    }

    private static function returnFromPayPal(Client $client, string $paymentId, string $transactionId = OpayoMock::TRANSACTION_ID): ResponseInterface
    {
        return $client->request('GET', '/payments/' . $paymentId . '/return?transactionId=' . rawurlencode($transactionId));
    }

    /**
     * @param array<string, mixed> $outcome
     *
     * @return list<string>
     */
    private static function keys(array $outcome): array
    {
        return array_values(array_filter(array_keys($outcome), static fn (string $key): bool => !str_starts_with($key, '@')));
    }
}
