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
use ApiPlatform\Validator\Exception\ValidationException;
use Silverback\EcommerceBundle\Report\ReportPeriod;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Reads a report operation's `month`, or `from` and `to`, in the report timezone.
 */
final readonly class ReportPeriodReader
{
    public const string PERIOD = 'Give a month, or from and to.';
    public const string TO_BEFORE_FROM = 'to cannot be before from.';

    public function __construct(
        #[Autowire(param: 'silverback_ecommerce.reports.timezone')]
        private string $timezone,
    ) {
    }

    public function read(Operation $operation): ReportPeriod
    {
        $values = [];
        foreach (['month', 'from', 'to'] as $key) {
            $value = $operation->getParameters()?->get($key)?->getValue();
            $values[$key] = \is_string($value) ? $value : null;
        }
        $timezone = new \DateTimeZone($this->timezone);

        if (null !== $values['month'] && null === $values['from'] && null === $values['to']) {
            $from = new \DateTimeImmutable($values['month'] . '-01', $timezone);

            return new ReportPeriod($from, $from->modify('+1 month'));
        }
        if (null === $values['month'] && null !== $values['from'] && null !== $values['to']) {
            $from = new \DateTimeImmutable($values['from'], $timezone);
            $to = new \DateTimeImmutable($values['to'], $timezone);
            if ($to < $from) {
                throw self::invalid(self::TO_BEFORE_FROM, 'to');
            }

            return new ReportPeriod($from, $to->modify('+1 day'));
        }

        throw self::invalid(self::PERIOD, 'month');
    }

    private static function invalid(string $message, string $path): ValidationException
    {
        return new ValidationException(new ConstraintViolationList([new ConstraintViolation($message, $message, [], null, $path, null)]));
    }
}
