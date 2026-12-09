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
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @implements ProviderInterface<Basket>
 */
final readonly class BasketPostProvider implements ProviderInterface
{
    public function __construct(
        private BasketOwner $owner,
        #[Autowire(param: 'silverback_ecommerce.currency')]
        private string $currency,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): Basket
    {
        $basket = $this->owner->currentBasket();
        if (null !== $basket) {
            return $basket;
        }

        $basket = new Basket($this->currency);
        $customer = $this->owner->customer();
        if (null !== $customer) {
            $basket->assignTo($customer);
        }

        return $basket;
    }
}
