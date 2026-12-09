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
use Silverback\EcommerceBundle\Basket\BasketToken;
use Silverback\EcommerceBundle\Entity\Basket;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @implements ProcessorInterface<Basket, Basket>
 */
final readonly class BasketPostProcessor implements ProcessorInterface
{
    /**
     * @param ProcessorInterface<Basket, Basket> $persistProcessor
     */
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persistProcessor,
        private BasketToken $token,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Basket
    {
        \assert($data instanceof Basket);

        if (null === $data->getId() && null === $data->getCustomer()) {
            $this->token->issue($data);
        }

        return $this->persistProcessor->process($data, $operation, $uriVariables, $context);
    }
}
