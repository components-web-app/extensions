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
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Payment\Gateway\PaymentMethodConfigurator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * @implements ProcessorInterface<PaymentMethod, PaymentMethod>
 */
final readonly class PaymentMethodConfigProcessor implements ProcessorInterface
{
    /**
     * @param ProcessorInterface<PaymentMethod, PaymentMethod> $persist
     */
    public function __construct(
        private PaymentMethodConfigurator $configurator,
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persist,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): PaymentMethod
    {
        \assert($data instanceof PaymentMethod);
        $this->configurator->apply($data);
        $persisted = $this->persist->process($data, $operation, $uriVariables, $context);
        \assert($persisted instanceof PaymentMethod);

        return $persisted;
    }
}
