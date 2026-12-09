<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Silverback\EcommerceBundle\ApiResource\SalesReportRow;
use Silverback\EcommerceBundle\Report\SalesReport;

/**
 * @implements ProviderInterface<SalesReportRow>
 */
final readonly class SalesReportProvider implements ProviderInterface
{
    public function __construct(private SalesReport $report, private ReportPeriodReader $periods)
    {
    }

    /**
     * @return list<SalesReportRow>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $period = $this->periods->read($operation);

        return $this->report->rows($period->from, $period->until);
    }
}
