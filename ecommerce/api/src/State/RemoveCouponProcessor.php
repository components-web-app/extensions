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
use ApiPlatform\State\ProcessorInterface;
use Doctrine\ORM\EntityManagerInterface;
use Silverback\EcommerceBundle\Checkout\BasketChangeHandler;
use Silverback\EcommerceBundle\Entity\Basket;

/**
 * @implements ProcessorInterface<Basket, null>
 */
final readonly class RemoveCouponProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BasketChangeHandler $changes,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        \assert($data instanceof Basket);

        $data->applyCoupon(null);
        $this->entityManager->flush();
        $this->changes->basketChanged($data);

        return null;
    }
}
