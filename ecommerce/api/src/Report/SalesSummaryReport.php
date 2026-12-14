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
use Silverback\EcommerceBundle\Entity\Order;
use Silverback\EcommerceBundle\Entity\OrderRefund;
use Silverback\EcommerceBundle\Model\OrderState;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Orders in the shop's currency, counted like the sales report: a sale in the period it was paid in and a refund in
 * the period it was refunded in.
 */
final readonly class SalesSummaryReport
{
    public const string DAY = 'day';
    public const string MONTH = 'month';
    public const int MAX_DAILY_DAYS = 92;

    public function __construct(
        private EntityManagerInterface $entityManager,
        #[Autowire(param: 'silverback_ecommerce.currency')]
        private string $currency,
        #[Autowire(param: 'silverback_ecommerce.reports.timezone')]
        private string $timezone,
    ) {
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public static function interval(ReportPeriod $period): string
    {
        return $period->days() > self::MAX_DAILY_DAYS ? self::MONTH : self::DAY;
    }

    /**
     * @return array{netRevenue: int, orders: int, units: int, refunds: int, refundCount: int, averageOrderValue: ?int, postage: int}
     */
    public function totals(ReportPeriod $period): array
    {
        return self::sum($this->sales($period), $this->refunds($period));
    }

    /**
     * @return array{totals: array{netRevenue: int, orders: int, units: int, refunds: int, refundCount: int, averageOrderValue: ?int, postage: int}, series: list<array{period: string, netRevenue: int, refunds: int}>}
     */
    public function summarise(ReportPeriod $period): array
    {
        $sales = $this->sales($period);
        $refunds = $this->refunds($period);
        $daily = self::DAY === self::interval($period);
        $format = $daily ? 'Y-m-d' : 'Y-m';
        $points = [];
        for ($at = $daily ? $period->from : $period->from->modify('first day of this month'); $at < $period->until; $at = $at->modify($daily ? '+1 day' : '+1 month')) {
            $points[$at->format($format)] = ['period' => $at->format($format), 'netRevenue' => 0, 'refunds' => 0];
        }
        $timezone = new \DateTimeZone($this->timezone);
        foreach ($sales as $sale) {
            $points[$sale['at']->setTimezone($timezone)->format($format)]['netRevenue'] += $sale['amount'];
        }
        foreach ($refunds as $refund) {
            $key = $refund['at']->setTimezone($timezone)->format($format);
            $points[$key]['netRevenue'] -= $refund['amount'];
            $points[$key]['refunds'] += $refund['amount'];
        }

        return ['totals' => self::sum($sales, $refunds), 'series' => array_values($points)];
    }

    /**
     * @param list<array{at: \DateTimeImmutable, amount: int, units: int, postage: int}> $sales
     * @param list<array{at: \DateTimeImmutable, amount: int, units: int, postage: int}> $refunds
     *
     * @return array{netRevenue: int, orders: int, units: int, refunds: int, refundCount: int, averageOrderValue: ?int, postage: int}
     */
    private static function sum(array $sales, array $refunds): array
    {
        $sold = array_sum(array_column($sales, 'amount'));
        $refunded = array_sum(array_column($refunds, 'amount'));

        return [
            'netRevenue' => $sold - $refunded,
            'orders' => \count($sales),
            'units' => array_sum(array_column($sales, 'units')) - array_sum(array_column($refunds, 'units')),
            'refunds' => $refunded,
            'refundCount' => \count($refunds),
            'averageOrderValue' => [] === $sales ? null : (int) round($sold / \count($sales)),
            'postage' => array_sum(array_column($sales, 'postage')) - array_sum(array_column($refunds, 'postage')),
        ];
    }

    /**
     * @return list<array{at: \DateTimeImmutable, amount: int, units: int, postage: int}>
     */
    private function sales(ReportPeriod $period): array
    {
        return $this->within($period, 'o.paidAt', $this->entityManager->createQueryBuilder()
            ->select('o.paidAt AS at', 'o.total AS amount', 'COALESCE(SUM(line.quantity), 0) AS units', 'o.postage AS postage')
            ->from(Order::class, 'o')
            ->leftJoin('o.lines', 'line')
            ->where('o.state IN (:states)')
            ->groupBy('o.id')
            ->setParameter('states', [OrderState::Paid->value, OrderState::Refunded->value]));
    }

    /**
     * @return list<array{at: \DateTimeImmutable, amount: int, units: int, postage: int}>
     */
    private function refunds(ReportPeriod $period): array
    {
        return $this->within($period, 'refund.refundedAt', $this->entityManager->createQueryBuilder()
            ->select('refund.refundedAt AS at', 'refund.amount AS amount', 'COALESCE(SUM(line.units), 0) AS units', 'refund.postage AS postage')
            ->from(OrderRefund::class, 'refund')
            ->innerJoin('refund.order', 'o')
            ->leftJoin('refund.lines', 'line')
            ->groupBy('refund.id'));
    }

    /**
     * @return list<array{at: \DateTimeImmutable, amount: int, units: int, postage: int}>
     */
    private function within(ReportPeriod $period, string $at, QueryBuilder $queryBuilder): array
    {
        $timezone = new \DateTimeZone(date_default_timezone_get());
        $rows = $queryBuilder
            ->andWhere('o.currency = :currency')
            ->andWhere(\sprintf('%1$s >= :from AND %1$s < :until', $at))
            ->setParameter('currency', $this->currency)
            ->setParameter('from', $period->from->setTimezone($timezone), Types::DATETIME_IMMUTABLE)
            ->setParameter('until', $period->until->setTimezone($timezone), Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->getResult();

        return array_map(static fn (array $row): array => ['at' => $row['at'], 'amount' => (int) $row['amount'], 'units' => (int) $row['units'], 'postage' => (int) $row['postage']], $rows);
    }
}
