<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Payment\Gateway;

use Silverback\EcommerceBundle\Model\PaymentMethodKind;

interface ValidatingGatewayFactoryInterface extends GatewayFactoryInterface
{
    /**
     * @param array<string, mixed> $values
     *
     * @return list<array{field: string, message: string}>
     */
    public function configViolations(PaymentMethodKind $kind, array $values): array;
}
