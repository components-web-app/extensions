<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Tests\Functional\TestBundle\Payment;

use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Payment\Gateway\ClientData;
use Silverback\EcommerceBundle\Payment\Gateway\ConnectionTestingGatewayInterface;
use Silverback\EcommerceBundle\Payment\Gateway\ConnectionTestResult;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayAction;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayResult;
use Silverback\EcommerceBundle\Payment\Gateway\PrepareContext;
use Silverback\EcommerceBundle\Payment\Gateway\PreparingGatewayInterface;
use Silverback\EcommerceBundle\Payment\Gateway\RefundingGatewayInterface;
use Silverback\EcommerceBundle\Payment\Gateway\ReturnHandlingGatewayInterface;
use Silverback\EcommerceBundle\Payment\Gateway\StartContext;
use Silverback\EcommerceBundle\Payment\Gateway\StatusFetchingGatewayInterface;
use Silverback\EcommerceBundle\Payment\Secret\Secret;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Request;

final readonly class FakeGateway implements PreparingGatewayInterface, ReturnHandlingGatewayInterface, StatusFetchingGatewayInterface, RefundingGatewayInterface, ConnectionTestingGatewayInterface
{
    public function __construct(
        #[\SensitiveParameter]
        private Secret $apiKey,
        private ?string $publicKey,
        private ?Connection $connection = null,
    ) {
    }

    public function prepare(Order $order, PaymentMethod $method, PrepareContext $context): ?ClientData
    {
        FakeProvider::$calls[] = ['call' => 'prepare', 'payment' => null];

        return FakeProvider::$unreachable ? null : new ClientData(['publicKey' => $this->publicKey, 'session' => 'fake-session-' . $order->getNumber()]);
    }

    public function start(Payment $payment, PaymentMethod $method, array $payload, StartContext $context): GatewayResult
    {
        FakeProvider::$calls[] = ['call' => 'start', 'payment' => $payment->getVendorTxCode(), 'payload' => $payload, 'returnUrl' => $context->returnUrl, 'browser' => null !== $context->browser, 'inTransaction' => $this->connection?->isTransactionActive()];
        $transactionId = 'fake-tx-' . $payment->getVendorTxCode();

        return match ($payload['outcome'] ?? array_shift(FakeProvider::$outcomes)) {
            'paid' => GatewayResult::paid($transactionId, $payment->getAmount(), $payment->getCurrency(), '00', 'Approved', 'Visa', '4242'),
            'underpaid' => GatewayResult::paid($transactionId, $payment->getAmount() - 300, $payment->getCurrency(), '00', 'Approved', 'Visa', '4242'),
            'declined' => GatewayResult::declined($transactionId, '05', 'Do not honour.', 'Visa', '4242'),
            'invalid' => GatewayResult::invalid([['property' => 'token', 'message' => 'The token has expired.']]),
            'pending' => GatewayResult::pending($transactionId),
            'unanswered' => GatewayResult::pending(),
            'awaiting' => GatewayResult::awaitingCustomer($transactionId),
            'redirect' => GatewayResult::actionRequired(GatewayAction::redirect('https://pay.fake.test/' . FakeProvider::issueToken($transactionId)), $transactionId, label: 'Fake Pay'),
            'challenge' => GatewayResult::actionRequired(GatewayAction::challenge('https://acs.fake.test/challenge', ['creq' => 'fake-creq', 'session' => FakeProvider::issueToken($transactionId)]), $transactionId),
            'client' => GatewayResult::actionRequired(GatewayAction::client(['clientSecret' => FakeProvider::issueToken($transactionId)]), $transactionId),
            'throw' => throw new \RuntimeException('The fake provider refused the key ' . $this->apiKey),
            default => GatewayResult::invalid([['property' => 'outcome', 'message' => 'Choose an outcome.']]),
        };
    }

    public function acceptsReturn(Payment $payment, Request $request): bool
    {
        $token = FakeProvider::$tokens[(string) $payment->getTransactionId()] ?? null;
        $given = $request->isMethod('POST') ? $request->request->get('token') : $request->query->get('token');

        return null !== $token && \is_string($given) && hash_equals($token, $given);
    }

    public function handleReturn(Payment $payment, Request $request): GatewayResult
    {
        FakeProvider::$calls[] = ['call' => 'handleReturn', 'payment' => $payment->getVendorTxCode()];

        return $this->status($payment);
    }

    public function fetchStatus(Payment $payment): GatewayResult
    {
        FakeProvider::$calls[] = ['call' => 'fetchStatus', 'payment' => $payment->getVendorTxCode()];

        return $this->status($payment);
    }

    public function refund(Payment $payment, int $amount): GatewayResult
    {
        FakeProvider::$calls[] = ['call' => 'refund', 'payment' => $payment->getVendorTxCode(), 'amount' => $amount];
        if (FakeProvider::$unreachable) {
            throw new \RuntimeException('The fake provider timed out.');
        }
        if (FakeProvider::$unconfirmedRefunds) {
            return GatewayResult::pending(null, null, 'The fake provider did not confirm the refund. Check with the payment provider before trying again.');
        }

        return FakeProvider::$refuseRefunds ? GatewayResult::declined(null, '91', 'The fake provider refused the refund.') : GatewayResult::paid('fake-refund-' . $payment->getVendorTxCode(), $amount, $payment->getCurrency());
    }

    public function testConnection(): ConnectionTestResult
    {
        FakeProvider::$calls[] = ['call' => 'testConnection', 'payment' => null];

        return hash_equals(FakeProvider::GOOD_KEY, $this->apiKey->reveal())
            ? new ConnectionTestResult(true, 'The fake provider accepted the API key.')
            : new ConnectionTestResult(false, 'The fake provider refused the API key.');
    }

    private function status(Payment $payment): GatewayResult
    {
        $transactionId = (string) $payment->getTransactionId();

        return match (FakeProvider::$statuses[$transactionId] ?? null) {
            'paid' => GatewayResult::paid($transactionId, $payment->getAmount(), $payment->getCurrency(), cardType: 'Mastercard', lastFourDigits: '5100'),
            'declined' => GatewayResult::declined($transactionId, '05', 'Declined at the fake provider.'),
            'awaiting' => GatewayResult::awaitingCustomer($transactionId),
            default => GatewayResult::pending($transactionId),
        };
    }
}
