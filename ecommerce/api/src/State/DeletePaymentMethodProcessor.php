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
use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Payment\PaymentMethods;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * @implements ProcessorInterface<PaymentMethod, null>
 */
final readonly class DeletePaymentMethodProcessor implements ProcessorInterface
{
    public const string HAS_PAYMENTS = 'This payment method has payments, so it cannot be deleted. Disable it instead.';

    /**
     * @param ProcessorInterface<PaymentMethod, null> $remove
     */
    public function __construct(
        private PaymentMethods $methods,
        #[Autowire(service: 'api_platform.doctrine.orm.state.remove_processor')]
        private ProcessorInterface $remove,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        \assert($data instanceof PaymentMethod);
        if ($this->methods->countPayments($data) > 0) {
            throw new ValidationException(new ConstraintViolationList([new ConstraintViolation(self::HAS_PAYMENTS, self::HAS_PAYMENTS, [], $data, '', $data->getCode())]));
        }
        $this->remove->process($data, $operation, $uriVariables, $context);

        return null;
    }
}
