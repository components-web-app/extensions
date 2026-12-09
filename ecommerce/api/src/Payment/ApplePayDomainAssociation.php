<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Payment;

use Silverback\EcommerceBundle\Model\PaymentMethodKind;

final readonly class ApplePayDomainAssociation
{
    public const string SETTING = 'applePayDomainAssociation';

    public function __construct(private PaymentMethods $methods)
    {
    }

    public function contents(): ?string
    {
        $value = $this->methods->firstEnabled(PaymentMethodKind::ApplePay)?->getStoredConfig()[self::SETTING] ?? null;

        return \is_string($value) && '' !== $value ? $value : null;
    }
}
