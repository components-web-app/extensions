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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Event\OrderCancelledEvent;
use Silverback\EcommerceBundle\Event\OrderPaidEvent;
use Silverback\EcommerceBundle\Event\PaymentAlertEvent;
use Silverback\EcommerceBundle\Event\PaymentFailedEvent;
use Silverback\EcommerceBundle\Event\PaymentRefundedEvent;
use Silverback\EcommerceBundle\Event\PaymentSucceededEvent;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceBundle\Model\PaymentStatus;
use Silverback\EcommerceBundle\Order\OrderTransaction;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayActionType;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayOutcome;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayResult;
use Silverback\EcommerceBundle\Payment\Gateway\RefundingGatewayInterface;
use Silverback\EcommerceBundle\Receipt\ReceiptFactory;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Workflow\WorkflowInterface;

final readonly class PaymentFinaliser
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private OrderTransaction $transaction,
        private PaymentGateways $gateways,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private ReceiptFactory $receipts,
        #[Autowire(service: 'state_machine.ecommerce_order')]
        private WorkflowInterface $orders,
        #[Autowire(service: 'state_machine.ecommerce_payment')]
        private WorkflowInterface $payments,
    ) {
    }

    public function apply(Payment $payment, GatewayResult $result): void
    {
        if (!$payment->getStatus()->isInFlight()) {
            return;
        }
        if (null !== $result->transactionId) {
            $payment->setTransactionId($result->transactionId);
        }
        $payment->describe($result->statusCode, $result->statusDetail);
        $payment->setGatewayMessage($result->adminMessage);
        $payment->identify($result->cardType, $result->lastFourDigits, $result->label);

        match ($result->outcome) {
            GatewayOutcome::Paid => $this->succeed($payment, $result),
            GatewayOutcome::ActionRequired => GatewayActionType::Challenge === $result->action?->type ? $this->challenge($payment) : null,
            GatewayOutcome::Declined => $this->fail($payment),
            GatewayOutcome::Pending => null,
        };
    }

    public function abandon(Payment $payment, bool $outcomeUnknown): void
    {
        if (!$payment->getStatus()->isInFlight()) {
            return;
        }
        $this->payments->apply($payment, PaymentStatus::ABANDON);
        $payment->describe(null, 'The payment was not completed in time.');
        $payment->markCompletedAt($this->clock->now());
        if ($outcomeUnknown) {
            $this->logger->critical('A payment the gateway never answered about was abandoned: check with the gateway whether the card was charged.', [
                'order' => $payment->getOrder()->getNumber(),
                'payment' => $payment->getVendorTxCode(),
                'transaction' => $payment->getTransactionId(),
            ]);
            $this->transaction->defer(new PaymentAlertEvent($payment, PaymentAlertEvent::OUTCOME_UNKNOWN_ABANDONED));
        }
        $this->cancelIfBasketChanged($payment->getOrder());
    }

    public function cancel(Order $order, string $reason): void
    {
        $this->orders->apply($order, OrderState::CANCEL);
        $order->markCancelledAt($this->clock->now());
        $this->transaction->defer(new OrderCancelledEvent($order, $reason));
    }

    public function markFreeOrderPaid(Order $order): void
    {
        $this->pay($order, null);
    }

    public function hasPaymentInFlight(Order $order): bool
    {
        if (null === $order->getId()) {
            return false;
        }
        $this->entityManager->flush();

        return 0 < (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(payment.id)')
            ->from(Payment::class, 'payment')
            ->where('payment.order = :order')
            ->andWhere('payment.status IN (:statuses)')
            ->setParameter('order', $order->getId(), 'uuid')
            ->setParameter('statuses', array_map(static fn (PaymentStatus $status): string => $status->value, PaymentStatus::inFlight()), ArrayParameterType::STRING)
            ->getQuery()
            ->getSingleScalarResult();
    }

    private function challenge(Payment $payment): void
    {
        if (!$this->payments->can($payment, PaymentStatus::CHALLENGE)) {
            return;
        }
        $this->payments->apply($payment, PaymentStatus::CHALLENGE);
        $payment->markChallengedAt($this->clock->now());
    }

    private function succeed(Payment $payment, GatewayResult $result): void
    {
        if ($result->amount !== $payment->getAmount() || $result->currency !== $payment->getCurrency()) {
            $payment->describe(null, 'The amount taken did not match the order.');
            $this->payments->apply($payment, PaymentStatus::FAIL);
            $payment->markCompletedAt($this->clock->now());
            $this->logger->critical('The gateway reported a payment amount that does not match the order; the payment was not accepted.', [
                'order' => $payment->getOrder()->getNumber(),
                'payment' => $payment->getVendorTxCode(),
                'transaction' => $payment->getTransactionId(),
                'expected' => [$payment->getAmount(), $payment->getCurrency()],
                'reported' => [$result->amount, $result->currency],
            ]);
            $this->transaction->defer(new PaymentFailedEvent($payment));
            $this->transaction->defer(new PaymentAlertEvent($payment, PaymentAlertEvent::AMOUNT_MISMATCH));
            $this->cancelIfBasketChanged($payment->getOrder());

            return;
        }

        $this->payments->apply($payment, PaymentStatus::SUCCEED);
        $payment->markCompletedAt($this->clock->now());
        $this->transaction->defer(new PaymentSucceededEvent($payment));
        $order = $payment->getOrder();
        if ($this->orders->can($order, OrderState::PAY)) {
            $this->pay($order, $payment);

            return;
        }
        $this->refundLateSuccess($payment);
    }

    private function pay(Order $order, ?Payment $payment): void
    {
        $this->orders->apply($order, OrderState::PAY);
        $order->markPaidAt($this->clock->now());
        $this->receipts->issue($order);
        $this->removePurchasedLinesFromBasket($order);
        $this->transaction->defer(new OrderPaidEvent($order, $payment));
    }

    private function refundLateSuccess(Payment $payment): void
    {
        $context = ['order' => $payment->getOrder()->getNumber(), 'order_state' => $payment->getOrder()->getState()->value, 'payment' => $payment->getVendorTxCode(), 'transaction' => $payment->getTransactionId()];
        $gateway = $this->gateways->forPayment($payment);
        $refund = $gateway instanceof RefundingGatewayInterface ? $gateway->refund($payment, $payment->getAmount()) : null;
        if (GatewayOutcome::Paid === $refund?->outcome) {
            $this->payments->apply($payment, PaymentStatus::REFUND);
            $payment->markRefunded($refund->transactionId, $this->clock->now());
            $this->transaction->defer(new PaymentRefundedEvent($payment));
            $this->logger->critical('A payment succeeded for an order that could no longer be paid, so it was refunded.', $context);
            $this->transaction->defer(new PaymentAlertEvent($payment, PaymentAlertEvent::LATE_SUCCESS_REFUNDED));

            return;
        }
        $this->logger->critical('A payment succeeded for an order that could no longer be paid, and the refund failed: refund it by hand.', $context);
        $this->transaction->defer(new PaymentAlertEvent($payment, PaymentAlertEvent::LATE_SUCCESS_NOT_REFUNDED));
    }

    private function fail(Payment $payment): void
    {
        $this->payments->apply($payment, PaymentStatus::FAIL);
        $payment->markCompletedAt($this->clock->now());
        $this->transaction->defer(new PaymentFailedEvent($payment));
        $this->cancelIfBasketChanged($payment->getOrder());
    }

    private function cancelIfBasketChanged(Order $order): void
    {
        if ($order->isBasketChanged() && OrderState::AwaitingPayment === $order->getState() && !$this->hasPaymentInFlight($order)) {
            $this->cancel($order, OrderCancelledEvent::BASKET_CHANGED);
        }
    }

    private function removePurchasedLinesFromBasket(Order $order): void
    {
        $basket = $order->getBasket();
        if (null === $basket) {
            return;
        }
        $purchased = [];
        foreach ($order->getLines() as $line) {
            $purchased[] = $line->getVariant();
        }
        foreach ($basket->getLines()->toArray() as $line) {
            if (\in_array($line->getVariant(), $purchased, true)) {
                $basket->removeLine($line);
                $this->entityManager->remove($line);
            }
        }
        if (null !== $order->getCoupon() && $basket->getCoupon() === $order->getCoupon()) {
            $basket->applyCoupon(null);
        }
    }
}
