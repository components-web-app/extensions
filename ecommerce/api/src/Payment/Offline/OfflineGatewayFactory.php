<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Payment\Offline;

use Silverback\EcommerceBundle\Model\PaymentMethodKind;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayConfig;
use Silverback\EcommerceBundle\Payment\Gateway\GatewayFactoryInterface;
use Silverback\EcommerceBundle\Payment\Gateway\PaymentGatewayInterface;

final readonly class OfflineGatewayFactory implements GatewayFactoryInterface
{
    public const string NAME = 'offline';

    public function getName(): string
    {
        return self::NAME;
    }

    public function getLabel(): string
    {
        return 'Offline / bank transfer';
    }

    public function getConfigFields(): array
    {
        return [];
    }

    public function getSupportedKinds(): array
    {
        return [PaymentMethodKind::Offline];
    }

    public function create(GatewayConfig $config): PaymentGatewayInterface
    {
        return new OfflineGateway();
    }
}
