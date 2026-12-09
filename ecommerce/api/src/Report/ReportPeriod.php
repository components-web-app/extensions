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

/**
 * Whole days in the report timezone, from the start of the first day to the start of the day after the last.
 */
final readonly class ReportPeriod
{
    public function __construct(public \DateTimeImmutable $from, public \DateTimeImmutable $until)
    {
    }

    public function lastDay(): \DateTimeImmutable
    {
        return $this->until->modify('-1 day');
    }

    public function days(): int
    {
        return (int) $this->from->diff($this->until)->days;
    }

    public function months(): ?int
    {
        if ('01' !== $this->from->format('d') || '01' !== $this->until->format('d')) {
            return null;
        }

        return ((int) $this->until->format('Y') - (int) $this->from->format('Y')) * 12 + (int) $this->until->format('n') - (int) $this->from->format('n');
    }

    /**
     * The same number of whole calendar months before it, or else the same number of days.
     */
    public function previous(): self
    {
        $months = $this->months();

        return new self($this->from->modify(null === $months ? \sprintf('-%d days', $this->days()) : \sprintf('-%d months', $months)), $this->from);
    }
}
