<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Import;

use Doctrine\ORM\EntityManagerInterface;
use Silverback\EcommerceBundle\Download\DownloadEntitlements;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayRegistry;
use Silverback\EcommerceBundle\Receipt\ReceiptFactory;
use Silverback\EcommerceBundle\Report\PaymentReport;

final readonly class OrderImporter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private GatewayRegistry $gateways,
        private DownloadEntitlements $entitlements,
        private ReceiptFactory $receipts,
    ) {
    }

    /**
     * @throws \InvalidArgumentException when the payment claims an installed gateway, or a line cannot be built
     */
    public function import(OrderSnapshot $snapshot): Order
    {
        if (null !== $snapshot->payment && $this->gateways->has($snapshot->payment->gateway)) {
            throw new \InvalidArgumentException(\sprintf('An imported payment is marked with the system it was taken through, not the installed gateway "%s".', $snapshot->payment->gateway));
        }

        $order = Order::fromSnapshot($snapshot);
        $this->receipts->issue($order);
        $this->entityManager->persist($order);
        foreach ($order->getPayments() as $payment) {
            $this->entityManager->persist($payment);
        }

        return $order;
    }

    /**
     * @throws \LogicException when the order is not paid, or was paid through an installed gateway
     */
    public function recordRefund(Order $order, \DateTimeImmutable $refundedAt): void
    {
        if (OrderState::Paid !== $order->getState()) {
            throw new \LogicException(\sprintf('Order %s is not paid, so it cannot be refunded.', $order->getNumber()));
        }
        $payment = null;
        foreach ($order->getPayments() as $candidate) {
            if ($order->isPaidBy($candidate)) {
                $payment = $candidate;
            }
        }
        if (null === $payment ? $order->getTotal() > 0 : $this->gateways->has($payment->getGateway())) {
            throw new \LogicException(\sprintf('Order %s was not paid by an imported payment: refund it through the site.', $order->getNumber()));
        }

        $this->entitlements->revoke($order);
        $payment?->recordImportedRefund($refundedAt);
        $order->recordImportedRefund($refundedAt);
    }

    /**
     * Corrects how the imported payment that paid the order was taken. Card details and a label left out are cleared, and
     * the label is then built as on import.
     *
     * @throws \LogicException           when the order was not paid by an imported payment
     * @throws \InvalidArgumentException when the method code is empty or over 64 characters
     */
    public function correctPayment(Order $order, PaymentMethodKind $kind, ?string $methodCode, ?string $methodName, ?string $cardType = null, ?string $lastFourDigits = null, ?string $label = null): void
    {
        $payment = PaymentReport::payingPayment($order);
        if (null === $payment || $this->gateways->has($payment->getGateway())) {
            throw new \LogicException(\sprintf('Order %s was not paid by an imported payment: it cannot be corrected.', $order->getNumber()));
        }

        $payment->correctImported($kind, $methodCode, $methodName, $cardType, $lastFourDigits, $label);
    }
}
