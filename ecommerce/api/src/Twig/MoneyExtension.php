<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Twig;

use Silverback\EcommerceBundle\Money\MoneyFormat;
use Silverback\EcommerceBundle\Receipt\VatCalculator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * `{{ 1299|ecommerce_money('GBP') }}` gives £12.99.
 */
final class MoneyExtension extends AbstractExtension
{
    public function __construct(
        #[Autowire(param: 'kernel.default_locale')]
        private readonly string $locale,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('ecommerce_vat', VatCalculator::included(...))];
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('ecommerce_money', fn (int $minorUnits, string $currency): string => MoneyFormat::format($minorUnits, $currency, $this->locale)),
        ];
    }
}
