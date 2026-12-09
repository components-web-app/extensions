<?php

/*
 * This file is part of the Silverback E-commerce Bundle Project
 *
 * (c) Daniel West <daniel@silverback.is>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Silverback\EcommerceBundle\Validator;

use Silverback\EcommerceBundle\Entity\PaymentMethod;
use Silverback\EcommerceBundle\Payment\Gateway\PaymentMethodConfigurator;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class ValidGatewayConfigValidator extends ConstraintValidator
{
    public function __construct(private readonly PaymentMethodConfigurator $configurator)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ValidGatewayConfig) {
            throw new UnexpectedTypeException($constraint, ValidGatewayConfig::class);
        }
        if (!$value instanceof PaymentMethod) {
            return;
        }
        foreach ($this->configurator->violations($value) as $violation) {
            $this->context->buildViolation($violation['message'])->atPath($violation['path'])->addViolation();
        }
    }
}
