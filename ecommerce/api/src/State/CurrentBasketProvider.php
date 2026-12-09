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
use Silverback\EcommerceBundle\Basket\BasketOwner;
use Silverback\EcommerceBundle\Entity\Basket;

/**
 * @implements ProviderInterface<Basket>
 */
final readonly class CurrentBasketProvider implements ProviderInterface
{
    public function __construct(private BasketOwner $owner)
    {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?Basket
    {
        return $this->owner->currentBasket();
    }
}
