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

interface PublicConfigGatewayFactoryInterface extends GatewayFactoryInterface
{
    /**
     * @param array<string, string|int|bool|null> $values
     *
     * @return array<string, string|int|bool|null>
     */
    public function publicConfig(PaymentMethodKind $kind, array $values): array;
}
