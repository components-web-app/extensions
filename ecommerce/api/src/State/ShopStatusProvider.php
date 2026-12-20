<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Silverback\EcommerceBundle\ApiResource\ShopStatus;
use Silverback\EcommerceBundle\Payment\AppOrigin;

/**
 * @implements ProviderInterface<ShopStatus>
 */
final readonly class ShopStatusProvider implements ProviderInterface
{
    public function __construct(private AppOrigin $appOrigin)
    {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ShopStatus
    {
        return new ShopStatus($this->appOrigin->problem());
    }
}
