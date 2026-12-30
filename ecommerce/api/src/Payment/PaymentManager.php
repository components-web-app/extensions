<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Payment;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Silverback\EcommerceBundle\Controller\PaymentReturnController;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\OrderRefund;
use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Event\OrderCancelledEvent;
use Silverback\EcommerceBundle\Event\OrderRefundedEvent;
use Silverback\EcommerceBundle\Event\PaymentRefundedEvent;
use Silverback\EcommerceBundle\Event\PaymentStartedEvent;
use Silverback\EcommerceBundle\Exception\RefundNotPossibleException;
use Silverback\EcommerceBundle\Model\BrowserData;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceBundle\Model\PaymentStatus;
use Silverback\EcommerceBundle\Model\RefundInput;
use Silverback\EcommerceBundle\Order\OrderTransaction;
use Silverback\EcommerceBundle\Payment\Gateway\ClientData;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayOutcome;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayResult;
use Silverback\EcommerceBundle\Payment\Gateway\ManuallySettledGatewayInterface;
use Silverback\EcommerceBundle\Payment\Gateway\PrepareContext;
use Silverback\EcommerceBundle\Payment\Gateway\PreparingGatewayInterface;
use Silverback\EcommerceBundle\Payment\Gateway\RefundingGatewayInterface;
use Silverback\EcommerceBundle\Payment\Gateway\ReturnHandlingGatewayInterface;
use Silverback\EcommerceBundle\Payment\Gateway\StartContext;
use Silverback\EcommerceBundle\Payment\Gateway\StatusFetchingGatewayInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Workflow\WorkflowInterface;

final readonly class PaymentManager
{
    public const string NOT_PAYABLE = 'This order cannot be paid.';
    public const string PAYMENT_IN_PROGRESS = 'A payment for this order is already in progress.';
    public const string REFUNDED_SINCE = 'This order was refunded since you opened it. Reload it to see what is left.';
    public const string NOT_REFUNDABLE = 'Only a paid order can be refunded.';
    public const string OTHER_GATEWAY = 'This payment was taken through %s, not this site\'s gateway, so refund it there.';
    public const string NO_REFUNDS = 'This payment was taken through %s, which cannot refund it from here, so refund it there.';
    public const string PROVIDER_UNREACHABLE = 'The payment provider could not be reached, so the refund may not have been made. Check with it before trying again.';
    public const string METHOD_UNAVAILABLE = 'This payment method is not available.';
    public const string NOT_PREPARED = 'The payment service is not available. Please try again shortly.';
    public const string NOTHING_TO_MARK_PAID = 'This order has no offline payment waiting to be marked as paid.';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private OrderTransaction $transaction,
        private PaymentFinaliser $finaliser,
        private PaymentGateways $gateways,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private UrlGeneratorInterface $urls,
        #[Autowire(service: 'state_machine.ecommerce_order')]
        private WorkflowInterface $orders,
        #[Autowire(service: 'state_machine.ecommerce_payment')]
        private WorkflowInterface $payments,
    ) {
    }

    public function assertPayable(Order $order): void
    {
        if (OrderState::AwaitingPayment !== $order->getState()) {
            throw new ConflictHttpException(self::NOT_PAYABLE);
        }
    }

    public function prepare(Order $order, PaymentMethod $method, PrepareContext $context = new PrepareContext()): ClientData
    {
        $this->assertPayable($order);
        $this->assertAvailable($method);
        $gateway = $this->gateways->forMethod($method);
        if (!$gateway instanceof PreparingGatewayInterface) {
            return new ClientData();
        }

        return $gateway->prepare($order, $method, $context) ?? throw new HttpException(502, self::NOT_PREPARED);
    }

    public function begin(Order $order, PaymentMethod $method): Payment
    {
        $this->assertAvailable($method);
        $this->gateways->forMethod($method);
        $payment = $this->transaction->run(function () use ($order, $method): Payment|string {
            $this->transaction->lock($order);
            if (OrderState::AwaitingPayment !== $order->getState()) {
                return self::NOT_PAYABLE;
            }
            if ($this->finaliser->hasPaymentInFlight($order)) {
                return self::PAYMENT_IN_PROGRESS;
            }
            $payment = Payment::forMethod($order, $method, $this->clock->now());
            $this->entityManager->persist($payment);
            $this->payments->apply($payment, PaymentStatus::SUBMIT);
            $this->transaction->defer(new PaymentStartedEvent($payment));

            return $payment;
        });
        if (\is_string($payment)) {
            throw new ConflictHttpException($payment);
        }

        return $payment;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function send(Payment $payment, PaymentMethod $method, array $payload, ?BrowserData $browser, ?string $clientIp = null): GatewayResult
    {
        $gateway = $this->gateways->forMethod($method);
        try {
            $returnUrl = $this->urls->generate(PaymentReturnController::ROUTE, ['paymentId' => $payment->getVendorTxCode()], UrlGeneratorInterface::ABSOLUTE_URL);
            $result = $gateway->start($payment, $method, $payload, new StartContext($returnUrl, $browser, $clientIp));
        } catch (\Throwable $exception) {
            $this->failUnsent($payment, $exception);
            throw $exception;
        }
        $this->transaction->run(function () use ($payment, $result): void {
            $this->transaction->lock($payment->getOrder());
            $this->entityManager->refresh($payment);
            $this->finaliser->apply($payment, $result);
        });

        return $result;
    }

    public function handleReturn(Payment $payment, Request $request): ?PaymentStatus
    {
        $gateway = $this->gateways->forPayment($payment);
        if (!$gateway instanceof ReturnHandlingGatewayInterface) {
            return null;
        }

        return $this->transaction->run(function () use ($payment, $request, $gateway): ?PaymentStatus {
            $this->transaction->lock($payment->getOrder());
            $this->entityManager->refresh($payment);
            if (!$gateway->acceptsReturn($payment, $request)) {
                return null;
            }
            if ($payment->getStatus()->isInFlight()) {
                $this->finaliser->apply($payment, $gateway->handleReturn($payment, $request));
            }

            return $payment->getStatus();
        });
    }

    public function reconcile(Payment $payment, \DateTimeImmutable $abandonRequestedBefore): PaymentStatus
    {
        $gateway = $this->gateways->forPayment($payment);

        return $this->transaction->run(function () use ($payment, $gateway, $abandonRequestedBefore): PaymentStatus {
            $this->transaction->lock($payment->getOrder());
            $this->entityManager->refresh($payment);
            if (!$payment->getStatus()->isInFlight() || $gateway instanceof ManuallySettledGatewayInterface) {
                return $payment->getStatus();
            }
            $outcomeUnknown = true;
            if (null !== $payment->getTransactionId() && $gateway instanceof StatusFetchingGatewayInterface) {
                $result = $gateway->fetchStatus($payment);
                $outcomeUnknown = $result->isOutcomeUnknown();
                $this->finaliser->apply($payment, $result);
            }
            if ($payment->getStatus()->isInFlight() && $payment->getRequestedAt() < $abandonRequestedBefore) {
                $this->finaliser->abandon($payment, $outcomeUnknown);
            }

            return $payment->getStatus();
        });
    }

    public function expire(Order $order, \DateTimeImmutable $createdBefore): bool
    {
        return $this->transaction->run(function () use ($order, $createdBefore): bool {
            $this->transaction->lock($order);
            if (OrderState::AwaitingPayment !== $order->getState() || $order->getCreatedAt() >= $createdBefore || $this->finaliser->hasPaymentInFlight($order)) {
                return false;
            }
            $this->finaliser->cancel($order, OrderCancelledEvent::EXPIRED);

            return true;
        });
    }

    public function markPaid(Order $order): void
    {
        $this->transaction->run(function () use ($order): void {
            $this->transaction->lock($order);
            foreach ($order->getPayments() as $payment) {
                $this->entityManager->refresh($payment);
                if ($payment->getStatus()->isInFlight() && $this->gateways->forPayment($payment) instanceof ManuallySettledGatewayInterface) {
                    $this->finaliser->apply($payment, GatewayResult::paid(null, $payment->getAmount(), $payment->getCurrency()));

                    return;
                }
            }
            throw new ConflictHttpException(self::NOTHING_TO_MARK_PAID);
        });
    }

    /**
     * @param string|null $recordedBy who recorded a refund made at the provider, when `$input->recordOnly`
     *
     * @return string|null why the provider did not refund it, or null once it is done
     *
     * @throws ConflictHttpException      when the order is not paid, was refunded since the admin looked, or its payment cannot be refunded through its gateway
     * @throws RefundNotPossibleException when the lines or amounts cannot be refunded
     */
    public function refund(Order $order, RefundInput $input = new RefundInput(), ?string $recordedBy = null): ?string
    {
        $outcome = $this->transaction->run(function () use ($order, $input, $recordedBy): ConflictHttpException|RefundNotPossibleException|string|null {
            $this->transaction->lock($order);
            $payment = null;
            foreach ($order->getPayments() as $candidate) {
                $this->entityManager->refresh($candidate);
                if ($order->isPaidBy($candidate)) {
                    $payment = $candidate;
                }
            }
            if (OrderState::Paid !== $order->getState() || null === $payment) {
                return new ConflictHttpException(self::NOT_REFUNDABLE);
            }
            $gateway = null;
            if (!$input->recordOnly) {
                $gateway = $this->gateways->forPayment($payment);
                if (null === $gateway) {
                    return new ConflictHttpException(\sprintf(self::OTHER_GATEWAY, $payment->getGateway()));
                }
                if (!$gateway instanceof RefundingGatewayInterface) {
                    return new ConflictHttpException(\sprintf(self::NO_REFUNDS, $payment->getGateway()));
                }
            }

            if (null !== $input->refundedTotal && $input->refundedTotal !== $order->getRefundedTotal()) {
                return new ConflictHttpException(self::REFUNDED_SINCE);
            }
            $now = \DateTimeImmutable::createFromInterface($this->clock->now());
            try {
                $refund = new OrderRefund($order, $input->amounts(), $now, self::text($input->reason), self::text($input->note), $input->removeDownloads, $input->postage);
            } catch (RefundNotPossibleException $exception) {
                return $exception;
            }
            if ($refund->getAmount() < 1) {
                return new RefundNotPossibleException('Nothing was paid for these products, so there is nothing to refund.');
            }

            if (null === $gateway) {
                $refund->markRecordedOnly($recordedBy);
            } else {
                try {
                    $result = $gateway->refund($payment, $refund->getAmount());
                } catch (\Throwable $exception) {
                    $this->logger->error('The payment provider could not be reached to refund an order.', ['order' => $order->getNumber(), 'payment' => $payment->getVendorTxCode(), 'exception' => $exception]);

                    return self::PROVIDER_UNREACHABLE;
                }
                if (GatewayOutcome::Paid !== $result->outcome) {
                    return $result->statusDetail ?? 'The refund was not accepted.';
                }
                $refund->setTransactionId($result->transactionId);
            }
            $order->addRefund($refund);
            $this->entityManager->persist($refund);
            if ($order->getRefundedTotal() === $order->getTotal()) {
                $this->payments->apply($payment, PaymentStatus::REFUND);
                $payment->markRefunded($refund->getTransactionId(), $now);
                $this->orders->apply($order, OrderState::REFUND);
                $order->markRefundedAt($now);
                $this->transaction->defer(new PaymentRefundedEvent($payment));
            }
            $this->transaction->defer(new OrderRefundedEvent($order, $payment, $refund));

            return null;
        });
        if ($outcome instanceof \Throwable) {
            throw $outcome;
        }

        return $outcome;
    }

    private static function text(?string $text): ?string
    {
        $text = trim((string) $text);

        return '' === $text ? null : $text;
    }

    private function assertAvailable(PaymentMethod $method): void
    {
        if (!$method->isEnabled() || !$this->gateways->isInstalled($method->getGatewayFactory())) {
            throw new UnprocessableEntityHttpException(self::METHOD_UNAVAILABLE);
        }
    }

    private function failUnsent(Payment $payment, \Throwable $exception): void
    {
        $this->logger->critical('The payment could not be sent to the gateway, so it was failed.', [
            'order' => $payment->getOrder()->getNumber(),
            'payment' => $payment->getVendorTxCode(),
            'exception' => $exception,
        ]);
        $this->transaction->run(function () use ($payment): void {
            $this->transaction->lock($payment->getOrder());
            $this->entityManager->refresh($payment);
            $this->finaliser->apply($payment, GatewayResult::declined(null, null, 'The payment could not be started.'));
        });
    }
}
