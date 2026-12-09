<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Receipt;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final class VatCalculator
{
    /**
     * The VAT inside an amount that includes it, in minor units.
     */
    public static function included(int $amount, float $rate): int
    {
        return (int) round($amount * $rate / (100 + $rate));
    }
}
