<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Validator;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * An ISO 8601 date, or a date and time with an optional fraction of a second and an optional offset or Z.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class Iso8601 extends Assert\Compound
{
    public const string MESSAGE = 'Use an ISO 8601 date, or a date and time such as 2026-11-25T09:30:00Z.';

    protected function getConstraints(array $options): array
    {
        return [new Assert\AtLeastOneOf(
            constraints: [
                new Assert\Date(),
                new Assert\DateTime(format: 'Y-m-d\TH:i:sP'),
                new Assert\DateTime(format: 'Y-m-d\TH:i:s.uP'),
                new Assert\DateTime(format: 'Y-m-d\TH:i:s'),
                new Assert\DateTime(format: 'Y-m-d\TH:i:s.u'),
            ],
            message: self::MESSAGE,
            includeInternalMessages: false,
        )];
    }
}
