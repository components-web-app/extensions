<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Report;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\OrderRefund;
use Silverback\EcommerceBundle\Entity\Payment;
use Silverback\EcommerceBundle\Model\OrderState;
use Silverback\EcommerceBundle\Model\PaymentStatus;

/**
 * What was taken and given back by payment method, over the same orders and periods as the SalesReport: an order's total
 * in the period it was paid in, and each refund in the period it was made in, under the method of the payment that paid
 * the order. An order with nothing to pay adds nothing.
 */
final readonly class PaymentReport
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @param \DateTimeImmutable $until the end of the period, excluded
     *
     * @return list<PaymentReportRow> sales first, then refunds, each by method and currency
     */
    public function rows(\DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        $totals = [];
        foreach ($this->paidOrders($from, $until) as $order) {
            self::add($totals, PaymentReportRow::SALE, $order, $order->getTotal());
        }
        foreach ($this->refunds($from, $until) as $refund) {
            self::add($totals, PaymentReportRow::REFUND, $refund->getOrder(), $refund->getAmount());
        }
        uasort($totals, static fn (array $a, array $b): int => [PaymentReportRow::REFUND === $a['kind'], $a['method'], $a['currency']] <=> [PaymentReportRow::REFUND === $b['kind'], $b['method'], $b['currency']]);

        return array_values(array_map(static fn (array $row): PaymentReportRow => new PaymentReportRow(...$row), $totals));
    }

    /**
     * The payment that paid the order: its earliest completed one for the order's amount and currency, whether or not it
     * has since been refunded.
     */
    public static function payingPayment(Order $order): ?Payment
    {
        $paying = null;
        foreach ($order->getPayments() as $payment) {
            if (
                \in_array($payment->getStatus(), [PaymentStatus::Succeeded, PaymentStatus::Refunded], true)
                && $payment->getAmount() === $order->getTotal()
                && $payment->getCurrency() === $order->getCurrency()
                && (null === $paying || ($payment->getCompletedAt() ?? $payment->getRequestedAt()) < ($paying->getCompletedAt() ?? $paying->getRequestedAt()))
            ) {
                $paying = $payment;
            }
        }

        return $paying;
    }

    /**
     * @param array<string, array{kind: string, method: string, currency: string, amount: int}> $totals
     */
    private static function add(array &$totals, string $kind, Order $order, int $amount): void
    {
        if ($amount < 1) {
            return;
        }
        $payment = self::payingPayment($order);
        $method = $payment?->getMethodCode() ?? $payment?->getGateway() ?? '';
        $key = implode("\0", [$kind, $method, $order->getCurrency()]);
        $totals[$key] ??= ['kind' => $kind, 'method' => $method, 'currency' => $order->getCurrency(), 'amount' => 0];
        $totals[$key]['amount'] += $amount;
    }

    /**
     * @return list<Order>
     */
    private function paidOrders(\DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('o', 'payment')
            ->from(Order::class, 'o')
            ->leftJoin('o.payments', 'payment')
            ->where('o.state IN (:states)')
            ->andWhere('o.paidAt >= :from AND o.paidAt < :until')
            ->setParameter('states', [OrderState::Paid->value, OrderState::Refunded->value])
            ->setParameter('from', self::stored($from), Types::DATETIME_IMMUTABLE)
            ->setParameter('until', self::stored($until), Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<OrderRefund>
     */
    private function refunds(\DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('refund', 'o', 'payment')
            ->from(OrderRefund::class, 'refund')
            ->innerJoin('refund.order', 'o')
            ->leftJoin('o.payments', 'payment')
            ->where('refund.refundedAt >= :from AND refund.refundedAt < :until')
            ->setParameter('from', self::stored($from), Types::DATETIME_IMMUTABLE)
            ->setParameter('until', self::stored($until), Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getResult();
    }

    private static function stored(\DateTimeImmutable $at): \DateTimeImmutable
    {
        return $at->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }
}
