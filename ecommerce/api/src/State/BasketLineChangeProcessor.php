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

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use Silverback\EcommerceBundle\Checkout\BasketChangeHandler;
use Silverback\EcommerceBundle\Entity\BasketLine;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @implements ProcessorInterface<BasketLine, BasketLine|null>
 */
final readonly class BasketLineChangeProcessor implements ProcessorInterface
{
    /**
     * @param ProcessorInterface<BasketLine, BasketLine> $persistProcessor
     * @param ProcessorInterface<BasketLine, null>       $removeProcessor
     */
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persistProcessor,
        #[Autowire(service: 'api_platform.doctrine.orm.state.remove_processor')]
        private ProcessorInterface $removeProcessor,
        private BasketChangeHandler $changes,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?BasketLine
    {
        \assert($data instanceof BasketLine);
        $basket = $data->getBasket();

        $result = $operation instanceof DeleteOperationInterface
            ? $this->removeProcessor->process($data, $operation, $uriVariables, $context)
            : $this->persistProcessor->process($data, $operation, $uriVariables, $context);
        $this->changes->basketChanged($basket);

        return $result;
    }
}
