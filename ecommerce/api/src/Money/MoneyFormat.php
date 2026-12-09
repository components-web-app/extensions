<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Money;

final class MoneyFormat
{
    public static function format(int $minorUnits, string $currency, string $locale): string
    {
        $formatter = new \NumberFormatter($locale . '@currency=' . $currency, \NumberFormatter::CURRENCY);
        $fractionDigits = (int) $formatter->getAttribute(\NumberFormatter::FRACTION_DIGITS);
        $formatted = $formatter->formatCurrency($minorUnits / 10 ** $fractionDigits, $currency);

        return false === $formatted ? \sprintf('%d %s', $minorUnits, $currency) : $formatted;
    }
}
