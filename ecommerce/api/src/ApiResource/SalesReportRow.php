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
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use Silverback\EcommerceBundle\State\SalesReportProvider;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The units and revenue of one variant over a period, sold on its own or as part of one bundle, as sales or as refunds.
 * A bundle line is counted only through its components, with the revenue its allocations were given at the time of sale.
 */
#[ApiResource(
    operations: [
        new GetCollection(
            uriTemplate: '/reports/sales{._format}',
            outputFormats: ['jsonld' => ['application/ld+json'], 'csv' => ['text/csv']],
            paginationEnabled: false,
            security: "is_granted('ROLE_ADMIN')",
            provider: SalesReportProvider::class,
            parameters: [
                'month' => new QueryParameter(
                    schema: ['type' => 'string', 'pattern' => self::MONTH],
                    description: 'The calendar month, such as 2026-07, in the report timezone. Use it or from and to.',
                    constraints: [new Assert\Regex(pattern: '/' . self::MONTH . '/D', message: 'Use a month such as 2026-07.')],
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
            ],
        ),
    ],
    normalizationContext: ['groups' => [self::READ], 'skip_null_values' => false],
)]
final readonly class SalesReportRow
{
    public const string READ = 'sales_report:read';
    public const string SALE = 'sale';
    public const string REFUND = 'refund';
    public const string MONTH = '^\d{4}-(0[1-9]|1[0-2])$';

    /**
     * @param string $kind     sale, or refund with negative amounts
     * @param int    $gross    the list price times the units
     * @param int    $discount the gross less the net
     * @param int    $net      the revenue taken
     */
    public function __construct(
        #[Groups([self::READ])]
        public string $kind,
        #[Groups([self::READ])]
        public string $sku,
        #[Groups([self::READ])]
        public string $title,
        #[Groups([self::READ])]
        public string $format,
        #[Groups([self::READ])]
        public ?string $bundleSku,
        #[Groups([self::READ])]
        public ?string $bundleTitle,
        #[Groups([self::READ])]
        public string $currency,
        #[Groups([self::READ])]
        public int $units,
        #[Groups([self::READ])]
        public int $gross,
        #[Groups([self::READ])]
        public int $discount,
        #[Groups([self::READ])]
        public int $net,
    ) {
    }
}
