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

use Symfony\Component\Validator\Constraint;

/**
 * A variant that is part of a bundle cannot be given components, and cannot be repriced so that a bundle including it
 * has no component with a price left.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class BundleMembership extends Constraint
{
    public const string NESTED = 'A variant that is part of a bundle cannot be a bundle itself.';
    public const string NO_PRICED_COMPONENT = 'The bundle %s would have no component with a price to share its revenue by.';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
