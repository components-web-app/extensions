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
use Silverback\EcommerceBundle\ApiResource\SalesSummary;
use Silverback\EcommerceBundle\Report\SalesSummaryReport;

/**
 * @implements ProviderInterface<SalesSummary>
 */
final readonly class SalesSummaryProvider implements ProviderInterface
{
    public function __construct(private SalesSummaryReport $report, private ReportPeriodReader $periods)
    {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): SalesSummary
    {
        $period = $this->periods->read($operation);
        $summary = $this->report->summarise($period);
        $previous = null;
        if (SalesSummary::COMPARE_PREVIOUS === $operation->getParameters()?->get('compare')?->getValue()) {
            $before = $period->previous();
            $previous = ['from' => $before->from->format('Y-m-d'), 'to' => $before->lastDay()->format('Y-m-d'), 'totals' => $this->report->totals($before)];
        }

        return new SalesSummary(
            $period->from->format('Y-m-d'),
            $period->lastDay()->format('Y-m-d'),
            SalesSummaryReport::interval($period),
            $this->report->currency(),
            $summary['totals'],
            $previous,
            $summary['series'],
        );
    }
}
