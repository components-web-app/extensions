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
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag(self::TAG)]
interface GatewayFactoryInterface
{
    public const string TAG = 'silverback_ecommerce.gateway_factory';

    public function getName(): string;

    public function getLabel(): string;

    /**
     * @return list<GatewayConfigField>
     */
    public function getConfigFields(): array;

    /**
     * @return list<PaymentMethodKind>
     */
    public function getSupportedKinds(): array;

    public function create(GatewayConfig $config): PaymentGatewayInterface;
}
