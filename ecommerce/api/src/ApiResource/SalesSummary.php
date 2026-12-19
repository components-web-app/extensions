<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\QueryParameter;
use Silverback\EcommerceBundle\State\SalesSummaryProvider;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A period's totals and revenue over time in the shop's currency, counted like the sales report, in minor units.
 */
#[ApiResource(
    operations: [
        new Get(
            uriTemplate: '/reports/sales/summary',
            security: "is_granted('ROLE_ADMIN')",
            provider: SalesSummaryProvider::class,
            parameters: [
                'month' => new QueryParameter(
                    schema: ['type' => 'string', 'pattern' => SalesReportRow::MONTH],
                    description: 'The calendar month, such as 2026-07, in the report timezone. Use it or from and to.',
                    constraints: [new Assert\Regex(pattern: '/' . SalesReportRow::MONTH . '/D', message: 'Use a month such as 2026-07.')],
                ),
                'from' => new QueryParameter(
                    schema: ['type' => 'string', 'format' => 'date'],
                    description: 'The first day, such as 2026-07-01, in the report timezone.',
                    constraints: [new Assert\Date(message: 'Use a date such as 2026-07-01.')],
                ),
                'to' => new QueryParameter(
                    schema: ['type' => 'string', 'format' => 'date'],
                    description: 'The last day, included, such as 2026-07-31, in the report timezone.',
                    constraints: [new Assert\Date(message: 'Use a date such as 2026-07-31.')],
                ),
                'compare' => new QueryParameter(
                    schema: ['type' => 'string', 'enum' => [self::COMPARE_PREVIOUS]],
                    description: 'previous adds the totals and series of the period before, of the same number of calendar months for whole months, or else of days.',
                    constraints: [new Assert\Choice(choices: [self::COMPARE_PREVIOUS], message: 'Use previous.')],
                ),
            ],
        ),
    ],
    normalizationContext: ['groups' => [self::READ], 'skip_null_values' => false],
)]
final readonly class SalesSummary
{
    public const string READ = 'sales_summary:read';
    public const string COMPARE_PREVIOUS = 'previous';

    /**
     * @param string                                                                                                                                                               $from     the first day
     * @param string                                                                                                                                                               $to       the last day, included
     * @param string                                                                                                                                                               $interval day, or month for a period over 92 days
     * @param array{netRevenue: int, orders: int, units: int, refunds: int, refundCount: int, averageOrderValue: ?int, postage: int}                                               $totals   orders paid in the period; net revenue, units and postage less what was refunded in it
     * @param array{from: string, to: string, totals: array{netRevenue: int, orders: int, units: int, refunds: int, refundCount: int, averageOrderValue: ?int, postage: int}, series: list<array{period: string, netRevenue: int, refunds: int}>}|null $previous
     * @param list<array{period: string, netRevenue: int, refunds: int}>                                                                                                           $series   a point per day or month, empty ones included
     */
    public function __construct(
        #[Groups([self::READ])]
        public string $from,
        #[Groups([self::READ])]
        public string $to,
        #[Groups([self::READ])]
        public string $interval,
        #[Groups([self::READ])]
        public string $currency,
        #[Groups([self::READ])]
        public array $totals,
        #[Groups([self::READ])]
        public ?array $previous,
        #[Groups([self::READ])]
        public array $series,
    ) {
    }
}
