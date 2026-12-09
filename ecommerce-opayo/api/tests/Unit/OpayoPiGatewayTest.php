<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Ramsey\Uuid\Uuid;
use Silverback\EcommerceBundle\Entity\BillingAddress;
use Silverback\EcommerceBundle\Entity\Customer;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\OrderLine;
use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Entity\ProductVariant;
use Silverback\EcommerceBundle\Model\BrowserData;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\AppOrigin;
use Silverback\EcommerceBundle\Payment\Gateway\ConnectionTestResult;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayActionType;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayConfig;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayOutcome;
use Silverback\EcommerceBundle\Payment\Gateway\PrepareContext;
use Silverback\EcommerceBundle\Payment\Gateway\StartContext;
use Silverback\EcommerceBundle\Payment\Secret\Secret;
use Silverback\EcommerceOpayoBundle\OpayoGatewayFactory;
use Silverback\EcommerceOpayoBundle\OpayoPiGateway;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Entity\Product;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Entity\User;
use Silverback\EcommerceOpayoBundle\Tests\Functional\TestBundle\Opayo\OpayoMock;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;

class OpayoPiGatewayTest extends TestCase
{
    private const string RETURN_URL = 'https://api.example.com/payments/x/return';
    private const string SANDBOX = 'https://sandbox.test/api/v1';
    private const string LIVE = 'https://live.test/api/v1';

    /**
     * @var list<array{string, string, mixed}>
     */
    private array $requests = [];

    public function testTheFactoryDeclaresItsSettingsAndKinds(): void
    {
        $factory = new OpayoGatewayFactory(new MockHttpClient(), new AppOrigin('https://app.example.com'), new NullLogger());

        self::assertSame(['opayo', 'Opayo Pi', [PaymentMethodKind::Card, PaymentMethodKind::PayPal, PaymentMethodKind::ApplePay, PaymentMethodKind::GooglePay]], [$factory->getName(), $factory->getLabel(), $factory->getSupportedKinds()]);
        self::assertSame(
            [
                ['vendorName', 'string', true, false, false, []],
                ['integrationKey', 'string', true, true, false, []],
                ['integrationPassword', 'string', true, true, false, []],
                ['sandbox', 'bool', false, false, true, []],
                ['applePayDomainAssociation', 'text', false, false, false, [PaymentMethodKind::ApplePay]],
                ['googlePayGatewayMerchantId', 'string', true, false, true, [PaymentMethodKind::GooglePay]],
                ['googlePayMerchantId', 'string', false, false, true, [PaymentMethodKind::GooglePay]],
                ['googlePayEnvironment', 'string', false, false, true, [PaymentMethodKind::GooglePay]],
            ],
            array_map(static fn ($field): array => [$field->name, $field->type, $field->required, $field->secret, $field->public, $field->kinds], $factory->getConfigFields()),
        );
    }

    public function testTheSandboxSettingChoosesTheHostAndTheSecretsAuthenticate(): void
    {
        $this->gateway(true, OpayoMock::paid(1299))->start(self::payment(), self::method(), self::card(), self::context());
        $this->gateway(false, OpayoMock::paid(1299))->start(self::payment(), self::method(), self::card(), self::context());

        self::assertSame([self::SANDBOX . '/transactions', self::LIVE . '/transactions'], [$this->requests[0][1], $this->requests[1][1]]);
    }

    public function testAFactoryWithoutCredentialsRefusesToBuildAGateway(): void
    {
        $this->expectException(\LogicException::class);

        (new OpayoGatewayFactory(new MockHttpClient(), new AppOrigin('https://app.example.com'), new NullLogger()))->create(new GatewayConfig(['vendorName' => 'vendor']));
    }

    public function testPrepareGivesACardMethodTheMerchantSessionKeyAndPaypalNothing(): void
    {
        $card = $this->gateway(true, OpayoMock::merchantSessionKey('msk-1'))->prepare(self::payment()->getOrder(), self::method(), new PrepareContext());
        $paypal = $this->gateway(true)->prepare(self::payment()->getOrder(), self::method(PaymentMethodKind::PayPal), new PrepareContext());

        self::assertSame([['merchantSessionKey' => 'msk-1', 'expiry' => '2026-11-23T12:06:40.000+00:00'], []], [$card?->data, $paypal?->data]);
    }

    public function testPrepareIsNullWhenOpayoCannotBeReached(): void
    {
        self::assertNull($this->gateway(true, new MockResponse('', ['error' => 'Connection refused']))->prepare(self::payment()->getOrder(), self::method(), new PrepareContext()));
    }

    public function testACardWithoutItsIdentifiersOrBrowserIsAFieldErrorAndSendsNothing(): void
    {
        $result = $this->gateway(true)->start(self::payment(), self::method(), ['cardIdentifier' => ''], new StartContext(self::RETURN_URL, null));

        self::assertSame([GatewayOutcome::Declined, ['merchantSessionKey', 'cardIdentifier', 'browser']], [$result->outcome, array_column($result->fieldErrors, 'property')]);
        self::assertSame([], $this->requests);
    }

    public function testAnUnreachableGatewayIsPending(): void
    {
        self::assertSame(GatewayOutcome::Pending, $this->gateway(true, new MockResponse('', ['error' => 'Connection refused']))->start(self::payment(), self::method(), self::card(), self::context())->outcome);
    }

    public function testATransportExceptionIsPending(): void
    {
        $client = new MockHttpClient(static fn () => throw new TransportException('Timeout'));
        $gateway = (new OpayoGatewayFactory($client, new AppOrigin('https://app.example.com'), new NullLogger()))->create(self::config(true));

        self::assertSame(GatewayOutcome::Pending, $gateway->start(self::payment(), self::method(), self::card(), self::context())->outcome);
    }

    public function testAServerErrorIsPending(): void
    {
        self::assertSame(GatewayOutcome::Pending, $this->gateway(true, OpayoMock::serverError())->start(self::payment(), self::method(), self::card(), self::context())->outcome);
    }

    public function testARefusedRequestWithoutFieldErrorsDeclinesThePayment(): void
    {
        $result = $this->gateway(true, OpayoMock::json(401, ['code' => 1001, 'description' => 'Authentication failed']))->start(self::payment(), self::method(), self::card(), self::context());

        self::assertSame([GatewayOutcome::Declined, 'The payment could not be processed.'], [$result->outcome, $result->statusDetail]);
    }

    public function testASuccessWithoutAnAmountIsConfirmedByLookingTheTransactionUp(): void
    {
        $result = $this->gateway(
            true,
            OpayoMock::json(201, ['transactionId' => OpayoMock::TRANSACTION_ID, 'status' => 'Ok', 'statusCode' => '0000']),
            OpayoMock::paid(1299),
        )->start(self::payment(), self::method(), self::card(), self::context());

        self::assertSame([GatewayOutcome::Paid, 1299, 'EUR'], [$result->outcome, $result->amount, $result->currency]);
        self::assertSame(['GET', self::SANDBOX . '/transactions/' . OpayoMock::TRANSACTION_ID], \array_slice($this->requests[1], 0, 2));
    }

    public function testASuccessWhoseAmountCannotBeConfirmedHasNoAmount(): void
    {
        $unconfirmed = OpayoMock::json(200, ['transactionId' => OpayoMock::TRANSACTION_ID, 'status' => 'Ok', 'statusCode' => '0000']);
        $result = $this->gateway(true, OpayoMock::json(201, ['transactionId' => OpayoMock::TRANSACTION_ID, 'status' => 'Ok', 'statusCode' => '0000']), $unconfirmed)
            ->start(self::payment(), self::method(), self::card(), self::context());

        self::assertSame([GatewayOutcome::Paid, null], [$result->outcome, $result->amount]);
    }

    public function testASuccessWhoseLookupSaysTheCustomerIsStillNeededIsPending(): void
    {
        $result = $this->gateway(true, OpayoMock::json(201, ['transactionId' => OpayoMock::TRANSACTION_ID, 'status' => 'Ok', 'statusCode' => '0000']), OpayoMock::stillChallenging())
            ->start(self::payment(), self::method(), self::card(), self::context());

        self::assertSame(GatewayOutcome::Pending, $result->outcome);
    }

    public function testA3dsChallengeIsAChallengeActionPostingToTheReturnUrl(): void
    {
        $result = $this->gateway(true, OpayoMock::challenge(1299))->start($payment = self::payment(), self::method(), self::card(), self::context());

        self::assertSame([GatewayOutcome::ActionRequired, GatewayActionType::Challenge, $payment->getVendorTxCode()], [$result->outcome, $result->action?->type, $result->action?->fields['threeDSSessionData'] ?? null]);
        self::assertSame(self::RETURN_URL, $this->requests[0][2]['strongCustomerAuthentication']['notificationURL']);
    }

    public function testAChallengeWithAnInsecureAcsUrlIsDeclined(): void
    {
        $response = OpayoMock::json(202, ['statusCode' => '2021', 'transactionId' => OpayoMock::TRANSACTION_ID, 'status' => '3DAuth', 'acsUrl' => 'http://acs.example.com', 'cReq' => 'abc']);

        self::assertSame(GatewayOutcome::Declined, $this->gateway(true, $response)->start(self::payment(), self::method(), self::card(), self::context())->outcome);
    }

    public function testAChallengeReturnIsAcceptedOnlyWithItsSessionDataAndACres(): void
    {
        $gateway = $this->gateway(true);
        $payment = self::payment();
        $payment->markChallengedAt(new \DateTimeImmutable());
        $id = $payment->getVendorTxCode();

        self::assertSame(
            [true, true, false, false, false],
            [
                $gateway->acceptsReturn($payment, self::post(['cres' => 'c', 'threeDSSessionData' => $id])),
                $gateway->acceptsReturn($payment, self::post(['cres' => 'c', 'threeDSSessionData' => rtrim(strtr(base64_encode($id), '+/', '-_'), '=')])),
                $gateway->acceptsReturn($payment, self::post(['cres' => 'c', 'threeDSSessionData' => Uuid::uuid4()->toString()])),
                $gateway->acceptsReturn($payment, self::post(['threeDSSessionData' => $id])),
                $gateway->acceptsReturn(self::payment(), self::post(['cres' => 'c', 'threeDSSessionData' => $id])),
            ],
        );
    }

    public function testAChallengeReturnSendsTheCresToOpayo(): void
    {
        $payment = self::payment();
        $payment->setTransactionId(OpayoMock::TRANSACTION_ID);
        $payment->markChallengedAt(new \DateTimeImmutable());

        $result = $this->gateway(true, OpayoMock::paid(1299))->handleReturn($payment, self::post(['cres' => 'the-cres', 'threeDSSessionData' => $payment->getVendorTxCode()]));

        self::assertSame(GatewayOutcome::Paid, $result->outcome);
        self::assertSame(['POST', self::SANDBOX . '/transactions/' . OpayoMock::TRANSACTION_ID . '/3d-secure-challenge', ['cRes' => 'the-cres']], $this->requests[0]);
    }

    public function testPaypalIsARedirectActionWithTheReturnUrlAsItsCallback(): void
    {
        $result = $this->gateway(true, OpayoMock::merchantSessionKey('msk'), OpayoMock::payPalRedirect())->start(self::payment(PaymentMethodKind::PayPal), self::method(PaymentMethodKind::PayPal), [], self::context());

        self::assertSame([GatewayOutcome::ActionRequired, GatewayActionType::Redirect], [$result->outcome, $result->action?->type]);
        self::assertSame(['merchantSessionKey' => 'msk', 'callbackUrl' => self::RETURN_URL], $this->requests[1][2]['paymentMethod']['paypal']);
    }

    public function testPaypalThatOpayoWillNotStartIsDeclined(): void
    {
        $result = $this->gateway(true, OpayoMock::merchantSessionKey('msk'), OpayoMock::walletNotEnrolled())->start(self::payment(PaymentMethodKind::PayPal), self::method(PaymentMethodKind::PayPal), [], self::context());

        self::assertSame([GatewayOutcome::Declined, OpayoPiGateway::PAYPAL_NOT_STARTED], [$result->outcome, $result->statusDetail]);
    }

    public function testAPaypalReturnIsBoundToTheTransactionStoredAtStart(): void
    {
        $gateway = $this->gateway(true);
        $payment = self::payment(PaymentMethodKind::PayPal);

        self::assertFalse($gateway->acceptsReturn($payment, Request::create('/')));
        $payment->setTransactionId(OpayoMock::TRANSACTION_ID);
        self::assertSame(
            [true, true, false],
            [
                $gateway->acceptsReturn($payment, Request::create('/')),
                $gateway->acceptsReturn($payment, Request::create('/', 'GET', ['transactionId' => OpayoMock::TRANSACTION_ID])),
                $gateway->acceptsReturn($payment, Request::create('/', 'GET', ['transactionId' => 'another'])),
            ],
        );
    }

    public function testAPaypalReturnLooksTheTransactionUp(): void
    {
        $payment = self::payment(PaymentMethodKind::PayPal);
        $payment->setTransactionId(OpayoMock::TRANSACTION_ID);

        $result = $this->gateway(true, OpayoMock::payPalPaid(1299))->handleReturn($payment, Request::create('/', 'GET', ['status' => 'succeeded']));

        self::assertSame(GatewayOutcome::Paid, $result->outcome);
        self::assertSame(['GET', self::SANDBOX . '/transactions/' . OpayoMock::TRANSACTION_ID], \array_slice($this->requests[0], 0, 2));
    }

    public function testAChallengeThatIsStillOpenIsAwaitingTheCustomerWhenLookedUp(): void
    {
        $payment = self::payment();
        $payment->setTransactionId(OpayoMock::TRANSACTION_ID);

        $result = $this->gateway(true, OpayoMock::stillChallenging())->fetchStatus($payment);

        self::assertSame([GatewayOutcome::ActionRequired, null, false], [$result->outcome, $result->action, $result->isOutcomeUnknown()]);
    }

    public function testAStatusLookupThatErrorsIsPending(): void
    {
        $payment = self::payment();
        $payment->setTransactionId(OpayoMock::TRANSACTION_ID);

        self::assertSame(GatewayOutcome::Pending, $this->gateway(true, OpayoMock::serverError())->fetchStatus($payment)->outcome);
    }

    public function testAnAnswerAboutAnotherPaymentIsIgnored(): void
    {
        $payment = self::payment();
        $payment->setTransactionId(OpayoMock::TRANSACTION_ID);
        $answer = OpayoMock::json(200, ['transactionId' => OpayoMock::TRANSACTION_ID, 'vendorTxCode' => Uuid::uuid4()->toString(), 'status' => 'Ok', 'statusCode' => '0000', 'amount' => ['totalAmount' => 1299], 'currency' => 'EUR']);

        self::assertSame(GatewayOutcome::Pending, $this->gateway(true, $answer)->fetchStatus($payment)->outcome);
    }

    public function testLongCustomerDetailsAreCutToOpayosLimits(): void
    {
        $this->gateway(true, OpayoMock::paid(1299))->start(self::payment(PaymentMethodKind::Card, str_repeat('Á', 30), str_repeat('b', 60)), self::method(), self::card(), self::context());

        $body = $this->requests[0][2];
        self::assertSame([str_repeat('Á', 20), str_repeat('b', 50)], [$body['customerFirstName'], $body['billingAddress']['address1']]);
    }

    public function testMoreThanThePaymentCannotBeRefunded(): void
    {
        $payment = self::payment();
        $payment->setTransactionId(OpayoMock::TRANSACTION_ID);

        self::assertSame(GatewayOutcome::Declined, $this->gateway(true)->refund($payment, 1300)->outcome);
        self::assertSame([], $this->requests);
    }

    public function testTheConnectionTestAsksForAMerchantSessionKey(): void
    {
        self::assertEquals(
            [
                new ConnectionTestResult(true, 'Opayo accepted the vendor name and integration key.'),
                new ConnectionTestResult(false, 'Opayo refused the vendor name, integration key or password.'),
                new ConnectionTestResult(false, 'Opayo answered with HTTP 500.'),
                new ConnectionTestResult(false, 'Opayo could not be reached.'),
            ],
            [
                $this->gateway(true, OpayoMock::merchantSessionKey('msk'))->testConnection(),
                $this->gateway(true, OpayoMock::json(401, ['code' => 1001]))->testConnection(),
                $this->gateway(true, OpayoMock::serverError())->testConnection(),
                $this->gateway(true, new MockResponse('', ['error' => 'Connection refused']))->testConnection(),
            ],
        );
        self::assertSame(['vendorName' => 'vendor'], $this->requests[0][2]);
    }

    public function testGooglePaysPublicConfigNamesItsEnvironmentFromTheSandboxFlagUnlessSet(): void
    {
        $factory = new OpayoGatewayFactory(new MockHttpClient(), new AppOrigin('https://app.example.com'), new NullLogger());
        $values = ['sandbox' => true, 'googlePayGatewayMerchantId' => 'gw-1', 'googlePayMerchantId' => null, 'googlePayEnvironment' => null];

        self::assertSame(['gatewayMerchantId' => 'gw-1', 'environment' => 'TEST', 'merchantId' => null], $factory->publicConfig(PaymentMethodKind::GooglePay, $values));
        self::assertSame('PRODUCTION', $factory->publicConfig(PaymentMethodKind::GooglePay, ['sandbox' => false] + $values)['environment']);
        self::assertSame('PRODUCTION', $factory->publicConfig(PaymentMethodKind::GooglePay, ['googlePayEnvironment' => 'PRODUCTION'] + $values)['environment']);
        self::assertSame(['sandbox' => true], $factory->publicConfig(PaymentMethodKind::Card, ['sandbox' => true]));
    }

    public function testOnlyGooglePayHasRulesAcrossItsSettings(): void
    {
        $factory = new OpayoGatewayFactory(new MockHttpClient(), new AppOrigin('https://app.example.com'), new NullLogger());

        self::assertSame([], $factory->configViolations(PaymentMethodKind::GooglePay, ['sandbox' => true]));
        self::assertSame([], $factory->configViolations(PaymentMethodKind::GooglePay, ['sandbox' => false, 'googlePayMerchantId' => 'BCR2']));
        self::assertSame([['field' => 'googlePayMerchantId', 'message' => 'This value should not be blank.']], $factory->configViolations(PaymentMethodKind::GooglePay, ['sandbox' => false, 'googlePayMerchantId' => '']));
        self::assertSame([['field' => 'googlePayEnvironment', 'message' => 'Choose TEST or PRODUCTION.']], $factory->configViolations(PaymentMethodKind::GooglePay, ['googlePayEnvironment' => 'test']));
        self::assertSame([], $factory->configViolations(PaymentMethodKind::Card, ['sandbox' => false]));
    }

    public function testAnApplePaySessionWithoutAValidationTokenIsNotPrepared(): void
    {
        $gateway = $this->gateway(true, OpayoMock::merchantSessionKey('msk-1'), OpayoMock::json(201, ['status' => 'Ok', 'merchantSessionIdentifier' => 'x']));

        self::assertNull($gateway->prepare(self::payment()->getOrder(), self::method(PaymentMethodKind::ApplePay), new PrepareContext('shop.example.com')));
        self::assertSame([self::SANDBOX . '/applepay/sessions', ['vendorName' => 'vendor', 'domainName' => 'shop.example.com']], [$this->requests[1][1], $this->requests[1][2]]);
    }

    public function testAnApplePaySessionOpayoCannotBeReachedForIsNotPrepared(): void
    {
        $gateway = $this->gateway(true, OpayoMock::merchantSessionKey('msk-1'), new MockResponse('', ['error' => 'Connection refused']));

        self::assertNull($gateway->prepare(self::payment()->getOrder(), self::method(PaymentMethodKind::ApplePay), new PrepareContext()));
        self::assertSame('app.example.com', $this->requests[1][2]['domainName']);
    }

    private function gateway(bool $sandbox, MockResponse ...$responses): OpayoPiGateway
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->requests[] = [$method, $url, isset($options['body']) && \is_string($options['body']) ? json_decode($options['body'], true) : null];

            return array_shift($responses) ?? throw new \LogicException('Unexpected request');
        });
        $gateway = (new OpayoGatewayFactory($client, new AppOrigin('https://app.example.com'), new NullLogger(), self::SANDBOX, self::LIVE))->create(self::config($sandbox));
        \assert($gateway instanceof OpayoPiGateway);

        return $gateway;
    }

    private static function config(bool $sandbox): GatewayConfig
    {
        return new GatewayConfig(['vendorName' => 'vendor', 'integrationKey' => new Secret('key'), 'integrationPassword' => new Secret('password'), 'sandbox' => $sandbox]);
    }

    /**
     * @return array{merchantSessionKey: string, cardIdentifier: string}
     */
    private static function card(): array
    {
        return ['merchantSessionKey' => 'msk', 'cardIdentifier' => 'card'];
    }

    private static function context(): StartContext
    {
        return new StartContext(self::RETURN_URL, new BrowserData());
    }

    /**
     * @param array<string, string> $fields
     */
    private static function post(array $fields): Request
    {
        return Request::create('/', 'POST', $fields);
    }

    private static function method(PaymentMethodKind $kind = PaymentMethodKind::Card): PaymentMethod
    {
        $method = new PaymentMethod();
        $method->setCode($kind->value);
        $method->setName($kind->name);
        $method->setGatewayFactory(OpayoGatewayFactory::NAME);
        $method->setKind($kind);

        return $method;
    }

    private static function payment(PaymentMethodKind $kind = PaymentMethodKind::Card, string $firstName = 'Ada', string $address1 = '1 High Street'): Payment
    {
        $product = new Product();
        $product->setTitle('Book');
        $variant = new ProductVariant();
        $variant->setProduct($product);
        $variant->setSku('book-pdf');
        $variant->setFormat('PDF');
        $variant->setPrice(1299);
        $address = new BillingAddress();
        $address->firstName = $firstName;
        $address->lastName = 'Lovelace';
        $address->address1 = $address1;
        $address->city = 'London';
        $address->postalCode = 'SW1Y 4LB';
        $address->country = 'GB';
        $order = new Order('TEST-000001', new Customer(new User('customer', 'customer')), null, 'EUR', $address, new \DateTimeImmutable());
        $order->addLine(new OrderLine($order, 0, $variant, 1, 0));
        $payment = Payment::forMethod($order, self::method($kind), new \DateTimeImmutable());
        (new \ReflectionProperty(Payment::class, 'id'))->setValue($payment, Uuid::uuid4());

        return $payment;
    }
}
