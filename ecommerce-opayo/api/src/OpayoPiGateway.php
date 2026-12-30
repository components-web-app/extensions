<?php

/*
 * This file is part of the Silverback E-commerce Opayo Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceOpayoBundle;

use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Model\BrowserData;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Model\PaymentStatus;
use Silverback\EcommerceBundle\Payment\AppOrigin;
use Silverback\EcommerceBundle\Payment\Gateway\ClientData;
use Silverback\EcommerceBundle\Payment\Gateway\ConnectionTestingGatewayInterface;
use Silverback\EcommerceBundle\Payment\Gateway\ConnectionTestResult;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayAction;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayOutcome;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayResult;
use Silverback\EcommerceBundle\Payment\Gateway\PrepareContext;
use Silverback\EcommerceBundle\Payment\Gateway\PreparingGatewayInterface;
use Silverback\EcommerceBundle\Payment\Gateway\RefundingGatewayInterface;
use Silverback\EcommerceBundle\Payment\Gateway\ReturnHandlingGatewayInterface;
use Silverback\EcommerceBundle\Payment\Gateway\StartContext;
use Silverback\EcommerceBundle\Payment\Gateway\StatusFetchingGatewayInterface;
use Silverback\EcommerceBundle\Payment\Secret\Secret;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final readonly class OpayoPiGateway implements PreparingGatewayInterface, ReturnHandlingGatewayInterface, StatusFetchingGatewayInterface, RefundingGatewayInterface, ConnectionTestingGatewayInterface
{
    public const string THREE_DS_ROUTE = 'silverback_ecommerce_opayo_3ds';
    public const string PAYPAL_NOT_STARTED = 'The payment could not be started. Try again, or choose another way to pay.';

    private const float IDLE_TIMEOUT = 10.0;
    private const float MAX_DURATION = 30.0;
    private const string OK = 'Ok';
    private const string THREE_D_AUTH = '3DAuth';
    private const string REDIRECT = 'Redirect';
    private const string PAYPAL = 'PayPal';
    private const string CHALLENGE_REQUIRED = '2021';
    private const string THREE_DS_V1 = '2007';
    private const array FAILED = ['NotAuthed', 'Rejected', 'Malformed', 'Invalid', 'Error'];
    private const array CHALLENGED_KINDS = [PaymentMethodKind::Card, PaymentMethodKind::GooglePay];
    private const string BLANK = 'This value should not be blank.';
    private const int MAX_GOOGLE_PAY_TOKEN = 16384;
    private const int MAX_APPLE_PAY_DISPLAY_NAME = 20;

    public function __construct(
        private HttpClientInterface $client,
        private AppOrigin $appOrigin,
        private LoggerInterface $logger,
        private string $host,
        #[\SensitiveParameter]
        private Secret $integrationKey,
        #[\SensitiveParameter]
        private Secret $integrationPassword,
        private string $vendorName,
    ) {
    }

    public function prepare(Order $order, PaymentMethod $method, PrepareContext $context): ?ClientData
    {
        $kind = $method->getKind();
        if (!\in_array($kind, [PaymentMethodKind::Card, PaymentMethodKind::ApplePay, PaymentMethodKind::GooglePay], true)) {
            return new ClientData();
        }
        $session = $this->createMerchantSessionKey();
        if (null === $session) {
            return null;
        }
        if (PaymentMethodKind::Card === $kind) {
            return new ClientData($session);
        }
        if (PaymentMethodKind::GooglePay === $kind) {
            return new ClientData(['merchantSessionKey' => $session['merchantSessionKey']]);
        }
        $applePaySession = $this->createApplePaySession($context->domain ?? (string) parse_url($this->appOrigin->value(), \PHP_URL_HOST));

        return null === $applePaySession ? null : new ClientData(['merchantSessionKey' => $session['merchantSessionKey'], 'applePaySession' => $applePaySession]);
    }

    public function start(Payment $payment, PaymentMethod $method, array $payload, StartContext $context): GatewayResult
    {
        return match ($method->getKind()) {
            PaymentMethodKind::Card => $this->startCard($payment, $payload, $context),
            PaymentMethodKind::PayPal => $this->startPayPal($payment, $context->returnUrl),
            PaymentMethodKind::ApplePay => $this->startApplePay($payment, $payload, $context),
            PaymentMethodKind::GooglePay => $this->startGooglePay($payment, $payload, $context),
            default => GatewayResult::declined(null, null, 'Opayo does not take this payment method.'),
        };
    }

    public function acceptsReturn(Payment $payment, Request $request): bool
    {
        if (\in_array($payment->getKind(), self::CHALLENGED_KINDS, true)) {
            $cRes = $request->request->get('cres');
            $sessionData = $request->request->get('threeDSSessionData');

            return $request->isMethod('POST')
                && \is_string($cRes) && '' !== $cRes
                && \is_string($sessionData) && self::matchesSessionData($sessionData, $payment->getVendorTxCode())
                && (PaymentStatus::Challenge === $payment->getStatus() || null !== $payment->getChallengedAt());
        }
        $stored = $payment->getTransactionId();
        $given = $request->query->get('transactionId');

        return null !== $stored && (null === $given || '' === $given || (\is_string($given) && hash_equals($stored, $given)));
    }

    public function handleReturn(Payment $payment, Request $request): GatewayResult
    {
        if (!\in_array($payment->getKind(), self::CHALLENGED_KINDS, true)) {
            return $this->fetchStatus($payment);
        }
        $transactionId = $payment->getTransactionId();
        $cRes = $request->request->get('cres');
        if (null === $transactionId || !\is_string($cRes)) {
            return GatewayResult::pending();
        }

        return $this->transaction($payment, 'POST', '/transactions/' . rawurlencode($transactionId) . '/3d-secure-challenge', ['cRes' => $cRes], false, true);
    }

    public function testConnection(): ConnectionTestResult
    {
        try {
            $status = $this->request('POST', '/merchant-session-keys', ['vendorName' => $this->vendorName])->getStatusCode();
        } catch (ExceptionInterface $exception) {
            $this->logger->warning('Opayo could not be reached to test the connection.', ['exception_class' => $exception::class]);

            return new ConnectionTestResult(false, 'Opayo could not be reached.');
        }

        return match (true) {
            201 === $status => new ConnectionTestResult(true, 'Opayo accepted the vendor name and integration key.'),
            401 === $status, 403 === $status => new ConnectionTestResult(false, 'Opayo refused the vendor name, integration key or password.'),
            default => new ConnectionTestResult(false, \sprintf('Opayo answered with HTTP %d.', $status)),
        };
    }

    /**
     * @return array{merchantSessionKey: string, expiry: string}|null
     */
    private function createMerchantSessionKey(): ?array
    {
        try {
            $response = $this->request('POST', '/merchant-session-keys', ['vendorName' => $this->vendorName]);
            $data = $response->toArray(false);
            $status = $response->getStatusCode();
        } catch (ExceptionInterface $exception) {
            $this->logger->error('Opayo could not be reached for a merchant session key.', ['exception_class' => $exception::class]);

            return null;
        }
        $key = $data['merchantSessionKey'] ?? null;
        $expiry = $data['expiry'] ?? null;
        if (201 !== $status || !\is_string($key) || !\is_string($expiry)) {
            $this->logger->error('Opayo refused a merchant session key.', ['http_status' => $status, 'code' => self::scalar($data['code'] ?? null)]);

            return null;
        }

        return ['merchantSessionKey' => $key, 'expiry' => $expiry];
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function createApplePaySession(string $domain): ?array
    {
        try {
            $response = $this->request('POST', '/applepay/sessions', ['vendorName' => $this->vendorName, 'domainName' => $domain]);
            $data = $response->toArray(false);
            $status = $response->getStatusCode();
        } catch (ExceptionInterface $exception) {
            $this->logger->error('Opayo could not be reached for an Apple Pay session.', ['exception_class' => $exception::class]);

            return null;
        }
        if ($status < 200 || $status >= 300 || self::OK !== ($data['status'] ?? null) || !\is_string($data['sessionValidationToken'] ?? null)) {
            $this->logger->error('Opayo refused an Apple Pay session.', ['http_status' => $status, 'code' => self::scalar($data['code'] ?? null), 'status_detail' => self::scalar($data['statusDetail'] ?? $data['description'] ?? null)]);

            return null;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function startCard(Payment $payment, array $payload, StartContext $context): GatewayResult
    {
        $errors = self::tokenErrors($payload, ['merchantSessionKey', 'cardIdentifier']);
        if (null === $context->browser) {
            $errors[] = ['property' => 'browser', 'message' => 'This value should not be null.'];
        }
        if ([] !== $errors || null === $context->browser) {
            return GatewayResult::invalid($errors);
        }

        $body = $this->paymentBody($payment, ['card' => ['merchantSessionKey' => $payload['merchantSessionKey'], 'cardIdentifier' => $payload['cardIdentifier']]]) + [
            'apply3DSecure' => 'UseMSPSetting',
            'applyAvsCvcCheck' => 'UseMSPSetting',
            'entryMethod' => 'Ecommerce',
            'strongCustomerAuthentication' => $this->strongCustomerAuthentication($context->browser, $context->returnUrl),
        ];

        return $this->transaction($payment, 'POST', '/transactions', self::withEmail($body, $payment), false, true);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function startApplePay(Payment $payment, array $payload, StartContext $context): GatewayResult
    {
        $errors = self::tokenErrors($payload, ['merchantSessionKey', 'sessionValidationToken']);
        $paymentData = $payload['paymentData'] ?? null;
        if (!\is_array($paymentData) || [] === $paymentData || array_is_list($paymentData)) {
            $errors[] = ['property' => 'paymentData', 'message' => 'This value should be of type object.'];
        }
        $displayName = $payload['displayName'] ?? null;
        if (null !== $displayName && !\is_string($displayName)) {
            $errors[] = ['property' => 'displayName', 'message' => 'This value should be of type string.'];
        }
        if ([] !== $errors || !\is_array($paymentData)) {
            return GatewayResult::invalid($errors);
        }

        $applePay = array_filter([
            'merchantSessionKey' => $payload['merchantSessionKey'],
            'clientIpAddress' => $context->clientIp,
            'sessionValidationToken' => $payload['sessionValidationToken'],
            'paymentData' => base64_encode(json_encode($paymentData, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE)),
            'applicationData' => self::scalar($paymentData['header']['applicationData'] ?? null),
            'displayName' => \is_string($displayName) ? self::cut($displayName, self::MAX_APPLE_PAY_DISPLAY_NAME) : null,
        ], static fn (mixed $value): bool => null !== $value && '' !== $value);

        return $this->transaction($payment, 'POST', '/transactions', self::withEmail($this->paymentBody($payment, ['applePay' => $applePay]), $payment), false, true);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function startGooglePay(Payment $payment, array $payload, StartContext $context): GatewayResult
    {
        $errors = self::tokenErrors($payload, ['merchantSessionKey']);
        $token = $payload['token'] ?? null;
        if (!\is_string($token) || '' === $token || \strlen($token) > self::MAX_GOOGLE_PAY_TOKEN) {
            $errors[] = ['property' => 'token', 'message' => self::BLANK];
        }
        if (null === $context->browser) {
            $errors[] = ['property' => 'browser', 'message' => 'This value should not be null.'];
        }
        if ([] !== $errors || null === $context->browser || !\is_string($token)) {
            return GatewayResult::invalid($errors);
        }

        $googlePay = array_filter([
            'merchantSessionKey' => $payload['merchantSessionKey'],
            'clientIpAddress' => $context->clientIp,
            'payload' => base64_encode($token),
        ], static fn (mixed $value): bool => null !== $value && '' !== $value);
        $body = $this->paymentBody($payment, ['googlePay' => $googlePay]) + [
            'apply3DSecure' => 'UseMSPSetting',
            'strongCustomerAuthentication' => $this->strongCustomerAuthentication($context->browser, $context->returnUrl),
        ];

        return $this->transaction($payment, 'POST', '/transactions', self::withEmail($body, $payment), false, true);
    }

    /**
     * @param array<string, mixed> $paymentMethod
     *
     * @return array<string, mixed>
     */
    private function paymentBody(Payment $payment, array $paymentMethod): array
    {
        $order = $payment->getOrder();
        $address = $order->getBillingAddress();

        return [
            'transactionType' => 'Payment',
            'paymentMethod' => $paymentMethod,
            'vendorTxCode' => $payment->getVendorTxCode(),
            'amount' => $payment->getAmount(),
            'currency' => $payment->getCurrency(),
            'description' => self::cut('Order ' . $order->getNumber(), 100),
            'customerFirstName' => self::cut($address->firstName, 20),
            'customerLastName' => self::cut($address->lastName, 20),
            'billingAddress' => array_filter([
                'address1' => self::cut($address->address1, 50),
                'address2' => self::cut($address->address2, 50),
                'city' => self::cut($address->city, 40),
                'postalCode' => self::cut($address->postalCode, 10),
                'country' => $address->country,
                'state' => 'US' === $address->country ? $address->state : null,
            ], static fn (?string $value): bool => null !== $value && '' !== $value),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function strongCustomerAuthentication(BrowserData $browser, string $returnUrl): array
    {
        return [
            'website' => $this->appOrigin->value(),
            'notificationURL' => $returnUrl,
            'browserIP' => '' === $browser->ip ? '127.0.0.1' : $browser->ip,
            'browserAcceptHeader' => self::cut('' === $browser->acceptHeader ? '*/*' : $browser->acceptHeader, 2048),
            'browserJavascriptEnabled' => $browser->javascriptEnabled,
            'browserJavaEnabled' => $browser->javaEnabled,
            'browserLanguage' => $browser->language,
            'browserColorDepth' => $browser->schemeColourDepth(),
            'browserScreenHeight' => (string) $browser->screenHeight,
            'browserScreenWidth' => (string) $browser->screenWidth,
            'browserTZ' => $browser->schemeTimezone(),
            'browserUserAgent' => self::cut($browser->userAgent, 2048),
            'challengeWindowSize' => 'Small',
            'threeDSRequestorChallengeInd' => '02',
            'requestSCAExemption' => false,
            'transType' => 'GoodsAndServicePurchase',
            'threeDSRequestorDecReqInd' => 'N',
        ];
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private static function withEmail(array $body, Payment $payment): array
    {
        $email = self::cut($payment->getOrder()->getEmail(), 80);
        if (null !== $email && '' !== $email) {
            $body['customerEmail'] = $email;
        }

        return $body;
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<string>         $properties
     *
     * @return list<array{property: string, message: string}>
     */
    private static function tokenErrors(array $payload, array $properties): array
    {
        $errors = [];
        foreach ($properties as $property) {
            if (!\is_string($payload[$property] ?? null) || '' === $payload[$property] || \strlen($payload[$property]) > 128) {
                $errors[] = ['property' => $property, 'message' => self::BLANK];
            }
        }

        return $errors;
    }

    private function startPayPal(Payment $payment, string $returnUrl): GatewayResult
    {
        $session = $this->createMerchantSessionKey();
        $result = null === $session ? GatewayResult::declined(null, null, self::PAYPAL_NOT_STARTED)->withAdminMessage('Opayo did not give a merchant session key.') : $this->registerPayPal($payment, $session['merchantSessionKey'], $returnUrl);
        if (GatewayOutcome::ActionRequired === $result->outcome && null !== $result->action || GatewayOutcome::Paid === $result->outcome) {
            return $result;
        }
        $this->logger->error('Opayo did not start the PayPal payment, so it was failed.', [
            'order' => $payment->getOrder()->getNumber(),
            'payment' => $payment->getVendorTxCode(),
            'outcome' => $result->outcome->name,
            'status_code' => $result->statusCode,
        ]);

        return GatewayResult::declined($result->transactionId, $result->statusCode, self::PAYPAL_NOT_STARTED)->withAdminMessage($result->adminMessage);
    }

    private function registerPayPal(Payment $payment, #[\SensitiveParameter] string $merchantSessionKey, string $returnUrl): GatewayResult
    {
        $order = $payment->getOrder();
        $address = $order->getBillingAddress();

        return $this->transaction($payment, 'POST', '/transactions', [
            'transactionType' => 'Payment',
            'paymentMethod' => ['paypal' => ['merchantSessionKey' => $merchantSessionKey, 'callbackUrl' => $returnUrl]],
            'vendorTxCode' => $payment->getVendorTxCode(),
            'amount' => $payment->getAmount(),
            'currency' => $payment->getCurrency(),
            'description' => self::cut('Order ' . $order->getNumber(), 100),
            'customerFirstName' => self::cut($address->firstName, 20),
            'customerLastName' => self::cut($address->lastName, 20),
        ], false, true);
    }

    public function fetchStatus(Payment $payment): GatewayResult
    {
        $transactionId = $payment->getTransactionId();
        if (null === $transactionId) {
            return GatewayResult::pending();
        }

        return $this->transaction($payment, 'GET', '/transactions/' . rawurlencode($transactionId), null, true, false);
    }

    public function refund(Payment $payment, int $amount): GatewayResult
    {
        $transactionId = $payment->getTransactionId();
        if (null === $transactionId || $amount < 1 || $amount > $payment->getAmount()) {
            return GatewayResult::declined(null, null, 'This payment cannot be refunded.');
        }

        $result = $this->transaction($payment, 'POST', '/transactions', [
            'transactionType' => 'Refund',
            'referenceTransactionId' => $transactionId,
            'vendorTxCode' => Uuid::uuid4()->toString(),
            'amount' => $amount,
            'description' => self::cut('Refund of order ' . $payment->getOrder()->getNumber(), 100),
        ], false, false);

        return match ($result->outcome) {
            GatewayOutcome::Paid, GatewayOutcome::Declined => $result,
            default => GatewayResult::declined($result->transactionId, $result->statusCode, $result->statusDetail ?? 'The refund was not confirmed. Check with the payment provider before trying again, so the customer is not refunded twice.'),
        };
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function transaction(Payment $payment, string $method, string $path, ?array $body, bool $lookup, bool $confirmAmount): GatewayResult
    {
        $context = ['payment' => $payment->getVendorTxCode(), 'path' => $path];
        try {
            $response = $this->request($method, $path, $body);
            $status = $response->getStatusCode();
            $data = $response->toArray(false);
        } catch (ExceptionInterface $exception) {
            $this->logger->warning('Opayo gave no usable answer; the payment stays in progress.', $context + ['exception_class' => $exception::class]);

            return GatewayResult::pending()->withAdminMessage('Opayo gave no usable answer.');
        }
        $context['http_status'] = $status;

        try {
            $result = $this->interpret($payment, $status, $data, $lookup, $confirmAmount, $context);

            return null === $result->adminMessage && \in_array($result->outcome, [GatewayOutcome::Declined, GatewayOutcome::Pending], true) ? $result->withAdminMessage(self::answer($status, $data)) : $result;
        } catch (\Throwable $exception) {
            $this->logger->error('Opayo\'s answer could not be read; the payment stays in progress.', $context + ['exception_class' => $exception::class]);

            return GatewayResult::pending($payment->getTransactionId())->withAdminMessage(self::answer($status, $data));
        }
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function answer(int $status, array $data): string
    {
        $errors = \is_array($data['errors'] ?? null) && [] !== $data['errors'] ? $data['errors'] : [$data];
        $answers = [];
        foreach ($errors as $error) {
            if (!\is_array($error)) {
                continue;
            }
            $property = self::scalar($error['property'] ?? null);
            $answer = implode(': ', array_filter([
                self::scalar($error['statusCode'] ?? null) ?? self::scalar($error['code'] ?? null),
                self::scalar($error['statusDetail'] ?? null) ?? self::scalar($error['description'] ?? null) ?? self::scalar($error['clientMessage'] ?? null),
            ], static fn (?string $part): bool => null !== $part));
            $answers[] = $answer . (null === $property ? '' : ' (' . $property . ')');
        }

        return implode(', ', array_filter(['HTTP ' . $status, implode('; ', $answers)], static fn (string $part): bool => '' !== $part));
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, mixed>    $context
     */
    private function interpret(Payment $payment, int $status, array $data, bool $lookup, bool $confirmAmount, array $context): GatewayResult
    {
        if ($status >= 500) {
            $this->logger->warning('Opayo answered with a server error; the payment stays in progress.', $context + ['code' => self::scalar($data['code'] ?? null)]);

            return GatewayResult::pending();
        }

        $errors = $data['errors'] ?? null;
        if (\is_array($errors) && [] !== $errors) {
            $fieldErrors = [];
            foreach ($errors as $error) {
                if (!\is_array($error)) {
                    continue;
                }
                $fieldErrors[] = [
                    'property' => self::property($error['property'] ?? null),
                    'message' => self::scalar($error['clientMessage'] ?? null) ?? self::scalar($error['description'] ?? null) ?? 'The card details were not accepted.',
                ];
            }
            $this->logger->info('Opayo refused the request.', $context + ['codes' => array_map(static fn (mixed $error): ?string => \is_array($error) ? self::scalar($error['code'] ?? null) : null, $errors)]);

            return GatewayResult::invalid($fieldErrors);
        }

        $transactionStatus = self::scalar($data['status'] ?? null);
        $statusCode = self::scalar($data['statusCode'] ?? null);
        $statusDetail = self::scalar($data['statusDetail'] ?? null);
        $transactionId = self::scalar($data['transactionId'] ?? null) ?? $payment->getTransactionId();
        $card = \is_array($data['paymentMethod']['card'] ?? null) ? $data['paymentMethod']['card'] : [];
        $payPal = \is_array($data['paymentMethod']['paypal'] ?? null) ? $data['paymentMethod']['paypal'] : null;
        $cardType = null === $payPal ? self::scalar($card['cardType'] ?? null) : self::PAYPAL;
        $lastFourDigits = self::scalar($card['lastFourDigits'] ?? null);
        $context += ['status' => $transactionStatus, 'status_code' => $statusCode];

        $vendorTxCode = self::scalar($data['vendorTxCode'] ?? null);
        if (null !== $vendorTxCode && !hash_equals($payment->getVendorTxCode(), $vendorTxCode)) {
            $this->logger->critical('Opayo answered about another payment; the answer was ignored.', $context);

            return GatewayResult::pending($payment->getTransactionId());
        }

        if (self::OK === $transactionStatus && null !== $transactionId) {
            $amount = $data['amount']['totalAmount'] ?? null;
            $currency = self::scalar($data['currency'] ?? null);
            if ($confirmAmount && (!\is_int($amount) || null === $currency)) {
                $confirmed = $this->transaction($payment, 'GET', '/transactions/' . rawurlencode($transactionId), null, true, false);

                return GatewayOutcome::ActionRequired === $confirmed->outcome ? GatewayResult::pending($confirmed->transactionId, $confirmed->statusCode, $confirmed->statusDetail) : $confirmed;
            }

            return GatewayResult::paid($transactionId, \is_int($amount) ? $amount : null, $currency, $statusCode, $statusDetail, $cardType, $lastFourDigits);
        }

        if (self::THREE_D_AUTH === $transactionStatus) {
            if ($lookup) {
                return GatewayResult::awaitingCustomer($transactionId, $statusCode, $statusDetail);
            }
            $acsUrl = self::scalar($data['acsUrl'] ?? null);
            $cReq = self::scalar($data['cReq'] ?? null);
            if (self::CHALLENGE_REQUIRED === $statusCode && null !== $transactionId && null !== $acsUrl && str_starts_with($acsUrl, 'https://') && null !== $cReq) {
                return GatewayResult::actionRequired(GatewayAction::challenge($acsUrl, ['creq' => $cReq, 'threeDSSessionData' => $payment->getVendorTxCode()]), $transactionId, $statusCode, $statusDetail, $cardType);
            }
            $this->logger->notice('Opayo asked for a 3-D Secure step that is not supported.', $context);

            return GatewayResult::declined($transactionId, $statusCode, self::THREE_DS_V1 === $statusCode ? 'This card needs 3-D Secure version 1, which is no longer supported.' : 'The card could not be authenticated.');
        }

        if (self::REDIRECT === $transactionStatus) {
            if ($lookup) {
                return GatewayResult::awaitingCustomer($transactionId, $statusCode, $statusDetail);
            }
            $redirectUrl = self::scalar($payPal['redirectUrl'] ?? null);
            if (null !== $transactionId && null !== $redirectUrl && str_starts_with($redirectUrl, 'https://')) {
                return GatewayResult::actionRequired(GatewayAction::redirect($redirectUrl), $transactionId, $statusCode, $statusDetail, $cardType);
            }
            $this->logger->error('Opayo asked for a redirect without a secure URL.', $context);

            return GatewayResult::declined($transactionId, $statusCode, 'The payment could not be started.');
        }

        if (\in_array($transactionStatus, self::FAILED, true)) {
            $this->logger->info('Opayo did not authorise the payment.', $context);

            return GatewayResult::declined($transactionId, $statusCode, $statusDetail, $cardType, $lastFourDigits);
        }

        if ($lookup || $status < 400) {
            $this->logger->warning('Opayo gave a transaction status that is not final.', $context);

            return GatewayResult::pending($transactionId, $statusCode, $statusDetail);
        }

        $this->logger->error('Opayo refused the request.', $context + ['code' => self::scalar($data['code'] ?? null)]);

        return GatewayResult::declined($transactionId, $statusCode, 'The payment could not be processed.');
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function request(string $method, string $path, ?array $body): ResponseInterface
    {
        $options = [
            'auth_basic' => [$this->integrationKey->reveal(), $this->integrationPassword->reveal()],
            'headers' => ['Accept' => 'application/json'],
            'timeout' => self::IDLE_TIMEOUT,
            'max_duration' => self::MAX_DURATION,
        ];
        if (null !== $body) {
            $options['json'] = $body;
        }

        return $this->client->request($method, rtrim($this->host, '/') . $path, $options);
    }

    private static function matchesSessionData(string $sessionData, string $paymentId): bool
    {
        if (hash_equals($paymentId, $sessionData)) {
            return true;
        }
        $decoded = base64_decode(strtr($sessionData, '-_', '+/'), true);

        return false !== $decoded && hash_equals($paymentId, $decoded);
    }

    private static function cut(?string $value, int $length): ?string
    {
        return null === $value ? null : mb_substr(trim($value), 0, $length);
    }

    private static function scalar(mixed $value): ?string
    {
        return \is_string($value) || \is_int($value) ? (string) $value : null;
    }

    private static function property(mixed $property): string
    {
        $property = self::scalar($property) ?? '';

        return str_starts_with($property, 'paymentMethod.card.') ? substr($property, \strlen('paymentMethod.card.')) : $property;
    }
}
