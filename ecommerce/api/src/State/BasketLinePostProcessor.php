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
use ApiPlatform\Validator\Exception\ValidationException;
use Silverback\EcommerceBundle\Checkout\BasketChangeHandler;
use Silverback\EcommerceBundle\Entity\BasketLine;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * @implements ProcessorInterface<BasketLine, BasketLine>
 */
final readonly class BasketLinePostProcessor implements ProcessorInterface
{
    /**
     * @param ProcessorInterface<BasketLine, BasketLine> $persistProcessor
     */
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persistProcessor,
        private BasketChangeHandler $changes,
        private ValidatorInterface $validator,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): BasketLine
    {
        \assert($data instanceof BasketLine);

        $line = $data->getBasket()->addLine($data);
        if ($line !== $data) {
            $line->setQuantity($line->getQuantity() + $data->getQuantity());
            $violations = $this->validator->validate($line);
            if (\count($violations) > 0) {
                throw new ValidationException($violations);
            }
        }
        $line = $this->persistProcessor->process($line, $operation, $uriVariables, $context);
        $this->changes->basketChanged($line->getBasket());

        return $line;
    }
}
