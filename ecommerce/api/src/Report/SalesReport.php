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
use Doctrine\ORM\QueryBuilder;
use Silverback\EcommerceBundle\ApiResource\SalesReportRow;
use Silverback\EcommerceBundle\Entity\OrderLine;
use Silverback\EcommerceBundle\Entity\OrderRefundLine;
use Silverback\EcommerceBundle\Model\OrderState;

/**
 * Sales count in the period an order was paid in, whatever happened to it later, and refunds in the period it was
 * refunded in, as negatives.
 */
final readonly class SalesReport
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @param \DateTimeImmutable $until the end of the period, excluded
     *
     * @return list<SalesReportRow>
     */
    public function rows(\DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        $totals = [];
        foreach ($this->soldLines($from, $until) as $line) {
            self::addSale($totals, $line);
        }
        foreach ($this->refundLines($from, $until) as $line) {
            self::addRefund($totals, $line);
        }
        uasort($totals, static fn (array $a, array $b): int => [$a['sku'], $a['bundleSku'] ?? '', SalesReportRow::REFUND === $a['kind'], $a['currency']] <=> [$b['sku'], $b['bundleSku'] ?? '', SalesReportRow::REFUND === $b['kind'], $b['currency']]);

        return array_values(array_map(static fn (array $row): SalesReportRow => new SalesReportRow(...$row), $totals));
    }

    /**
     * @return list<OrderLine>
     */
    private function soldLines(\DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        return self::within($this->entityManager->createQueryBuilder()
            ->select('line', 'o', 'allocation')
            ->from(OrderLine::class, 'line')
            ->innerJoin('line.order', 'o')
            ->leftJoin('line.allocations', 'allocation')
            ->where('o.state IN (:states)')
            ->setParameter('states', [OrderState::Paid->value, OrderState::Refunded->value]), 'o.paidAt', $from, $until);
    }

    /**
     * @return list<OrderRefundLine>
     */
    private function refundLines(\DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        return self::within($this->entityManager->createQueryBuilder()
            ->select('refundLine', 'refund', 'line', 'o', 'allocation')
            ->from(OrderRefundLine::class, 'refundLine')
            ->innerJoin('refundLine.refund', 'refund')
            ->innerJoin('refundLine.line', 'line')
            ->innerJoin('line.order', 'o')
            ->leftJoin('line.allocations', 'allocation'), 'refund.refundedAt', $from, $until);
    }

    /**
     * @return list<mixed>
     */
    private static function within(QueryBuilder $queryBuilder, string $at, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        $timezone = new \DateTimeZone(date_default_timezone_get());

        return $queryBuilder
            ->andWhere(\sprintf('%1$s >= :from AND %1$s < :until', $at))
            ->setParameter('from', $from->setTimezone($timezone), Types::DATETIME_IMMUTABLE)
            ->setParameter('until', $until->setTimezone($timezone), Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getResult();
    }

    /**
     * @param array<string, array{kind: string, sku: string, title: string, format: string, bundleSku: ?string, bundleTitle: ?string, currency: string, units: int, gross: int, discount: int, net: int}> $totals
     */
    private static function addSale(array &$totals, OrderLine $line): void
    {
        $currency = $line->getOrder()->getCurrency();
        $units = $line->getQuantity();
        if ($line->getAllocations()->isEmpty()) {
            self::addRow($totals, SalesReportRow::SALE, $line->getSku(), $line->getTitle(), $line->getFormat(), null, null, $currency, $units, $line->getSubtotal(), $line->getTotal());

            return;
        }
        foreach ($line->getAllocations() as $allocation) {
            self::addRow($totals, SalesReportRow::SALE, $allocation->getSku(), $allocation->getTitle(), $allocation->getFormat(), $line->getSku(), $line->getTitle(), $currency, $units, $units * $allocation->getListPrice(), $allocation->getAmount());
        }
    }

    /**
     * Copies and their gross come back with the refund that leaves nothing on the line. Money back before that is a
     * discount given after the sale.
     *
     * @param array<string, array{kind: string, sku: string, title: string, format: string, bundleSku: ?string, bundleTitle: ?string, currency: string, units: int, gross: int, discount: int, net: int}> $totals
     */
    private static function addRefund(array &$totals, OrderRefundLine $refund): void
    {
        $line = $refund->getLine();
        $currency = $line->getOrder()->getCurrency();
        $units = -$refund->getUnits();
        if ($line->getAllocations()->isEmpty()) {
            self::addRow($totals, SalesReportRow::REFUND, $line->getSku(), $line->getTitle(), $line->getFormat(), null, null, $currency, $units, $units * $line->getUnitPrice(), -$refund->getAmount());

            return;
        }
        foreach (array_values($line->getAllocations()->toArray()) as $index => $allocation) {
            self::addRow($totals, SalesReportRow::REFUND, $allocation->getSku(), $allocation->getTitle(), $allocation->getFormat(), $line->getSku(), $line->getTitle(), $currency, $units, $units * $allocation->getListPrice(), -($refund->getAllocations()[$index] ?? 0));
        }
    }

    /**
     * @param array<string, array{kind: string, sku: string, title: string, format: string, bundleSku: ?string, bundleTitle: ?string, currency: string, units: int, gross: int, discount: int, net: int}> $totals
     */
    private static function addRow(array &$totals, string $kind, string $sku, string $title, string $format, ?string $bundleSku, ?string $bundleTitle, string $currency, int $units, int $gross, int $net): void
    {
        $key = implode("\0", [$kind, $sku, $bundleSku ?? '', $currency]);
        $totals[$key] ??= ['kind' => $kind, 'sku' => $sku, 'title' => $title, 'format' => $format, 'bundleSku' => $bundleSku, 'bundleTitle' => $bundleTitle, 'currency' => $currency, 'units' => 0, 'gross' => 0, 'discount' => 0, 'net' => 0];
        $totals[$key]['units'] += $units;
        $totals[$key]['gross'] += $gross;
        $totals[$key]['discount'] += $gross - $net;
        $totals[$key]['net'] += $net;
    }
}
